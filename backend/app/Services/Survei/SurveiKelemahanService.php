<?php

declare(strict_types=1);

namespace App\Services\Survei;

use App\Enums\Survei\SubUnsurCee;
use App\Models\Master\MasterSumberData;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Survei\SurveiKelemahan;
use App\Models\Survei\SurveiKelemahanItem;
use App\Models\Survei\SurveiKelemahanSumber;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\Survei\CeeKuesioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SurveiKelemahanService
{
    public function __construct(
        protected SurveiContextService $context,
        protected AuditLogService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function get(?string $periodePenilaianId, ?string $opdId, User $user): array
    {
        $periode = $this->context->resolvePeriode($periodePenilaianId);
        $opd = $this->context->resolveOpd($opdId, $user);

        Gate::authorize('view', [SurveiKelemahan::class, $opd]);

        return $this->payload($this->find($periode, $opd), $periode, $opd, $user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(array $data, User $user): array
    {
        $periode = $this->context->resolvePeriode($data['periode_penilaian_id'] ?? null);
        $opd = $this->context->resolveOpd($data['opd_id'] ?? null, $user);

        $existing = $this->find($periode, $opd);
        Gate::authorize($existing instanceof SurveiKelemahan ? 'update' : 'create', [SurveiKelemahan::class, $opd]);

        $kelemahan = DB::transaction(function () use ($data, $periode, $opd, $user, $existing): SurveiKelemahan {
            $kelemahan = $existing ?? new SurveiKelemahan([
                'periode_penilaian_id' => $periode->id,
                'opd_id' => $opd->id,
                'created_by' => $user->id,
            ]);

            $kelemahan->master_urusan_pemerintahan_id = $data['master_urusan_pemerintahan_id'] ?? null;
            $kelemahan->updated_by = $user->id;
            $kelemahan->save();

            $kelemahan->sumbers()->delete();

            /** @var array<int, array<string, mixed>> $sumbers */
            $sumbers = $data['sumbers'] ?? [];
            $sumberIds = array_values(array_unique(array_filter(array_map(
                static fn (array $row): ?string => isset($row['master_sumber_data_id']) ? (string) $row['master_sumber_data_id'] : null,
                $sumbers
            ))));
            $masterSumbers = $sumberIds !== []
                ? MasterSumberData::query()->whereIn('id', $sumberIds)->get()->keyBy('id')
                : collect();

            $nomorUrutSumber = 1;

            foreach ($sumbers as $sumberData) {
                $masterSumber = $masterSumbers->get((string) $sumberData['master_sumber_data_id']);

                /** @var SurveiKelemahanSumber $sumber */
                $sumber = SurveiKelemahanSumber::create([
                    'survei_kelemahan_id' => $kelemahan->id,
                    'master_sumber_data_id' => $masterSumber?->id,
                    'nama_sumber' => (string) ($masterSumber?->nama ?? ''),
                    'urutan' => $nomorUrutSumber++,
                ]);

                /** @var array<int, array<string, mixed>> $items */
                $items = $sumberData['items'] ?? [];
                $nomorUrutItem = 1;

                foreach ($items as $itemData) {
                    SurveiKelemahanItem::create([
                        'survei_kelemahan_sumber_id' => $sumber->id,
                        'uraian_kelemahan' => (string) $itemData['uraian_kelemahan'],
                        'klasifikasi_sub_unsur' => array_values(array_unique($itemData['klasifikasi_sub_unsur'] ?? [])),
                        'urutan' => $nomorUrutItem++,
                    ]);
                }
            }

            return $kelemahan;
        });

        $payload = $this->payload($kelemahan->fresh(), $periode, $opd, $user);
        $totalItems = $payload['total_items'];

        $this->audit->log(
            action: 'SURVEI_1B_SAVED',
            module: 'Survei 1B',
            description: "Menyimpan kelemahan berdasarkan dokumen (Form 1B) OPD {$opd->nama} periode {$periode->nama_periode}.",
            user: $user,
            context: [
                'periode_penilaian_id' => (string) $periode->id,
                'opd_id' => (string) $opd->id,
                'total_sumber' => count($payload['sumbers']),
                'total_items' => $totalItems,
            ],
            auditableType: SurveiKelemahan::class,
            auditableId: $kelemahan->id,
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function delete(string $periodePenilaianId, string $opdId, User $user): array
    {
        $periode = $this->context->resolvePeriode($periodePenilaianId);
        $opd = $this->context->resolveOpd($opdId, $user);

        Gate::authorize('delete', [SurveiKelemahan::class, $opd]);

        $kelemahan = $this->find($periode, $opd);

        if ($kelemahan instanceof SurveiKelemahan) {
            $kelemahanId = (string) $kelemahan->id;
            $kelemahan->delete();

            $this->audit->log(
                action: 'SURVEI_1B_DELETED',
                module: 'Survei 1B',
                description: "Menghapus kelemahan berdasarkan dokumen (Form 1B) OPD {$opd->nama} periode {$periode->nama_periode}.",
                user: $user,
                context: [
                    'periode_penilaian_id' => (string) $periode->id,
                    'opd_id' => (string) $opd->id,
                ],
                auditableType: SurveiKelemahan::class,
                auditableId: $kelemahanId,
            );
        }

        return [
            'deleted' => true,
            'periode' => $this->context->periodePayload($periode),
            'opd' => $this->context->opdPayload($opd),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(?SurveiKelemahan $kelemahan, PeriodePenilaian $periode, Opd $opd, User $user): array
    {
        $sumbers = [];
        $totalItems = 0;

        if ($kelemahan instanceof SurveiKelemahan) {
            $kelemahan->loadMissing(['urusanPemerintahan', 'sumbers.sumberData', 'sumbers.items']);

            foreach ($kelemahan->sumbers as $sumber) {
                $items = [];

                foreach ($sumber->items as $item) {
                    $items[] = [
                        'id' => (string) $item->id,
                        'uraian_kelemahan' => (string) $item->uraian_kelemahan,
                        'klasifikasi_sub_unsur' => array_values($item->klasifikasi_sub_unsur ?? []),
                        'urutan' => (int) $item->urutan,
                    ];
                    $totalItems++;
                }

                $sumbers[] = [
                    'id' => (string) $sumber->id,
                    'master_sumber_data_id' => $sumber->master_sumber_data_id ? (string) $sumber->master_sumber_data_id : null,
                    'nama_sumber' => (string) ($sumber->sumberData?->nama ?? $sumber->nama_sumber),
                    'urutan' => (int) $sumber->urutan,
                    'items' => $items,
                ];
            }
        }

        $editable = $this->context->isPeriodEditable($periode);

        return [
            'id' => $kelemahan?->id,
            'master_urusan_pemerintahan_id' => $kelemahan?->master_urusan_pemerintahan_id
                ? (string) $kelemahan->master_urusan_pemerintahan_id
                : null,
            'urusan_pemerintahan' => $kelemahan?->urusanPemerintahan
                ? [
                    'id' => (string) $kelemahan->urusanPemerintahan->id,
                    'kode' => (string) $kelemahan->urusanPemerintahan->kode,
                    'nama' => (string) $kelemahan->urusanPemerintahan->nama,
                ]
                : null,
            'periode' => $this->context->periodePayload($periode),
            'opd' => $this->context->opdPayload($opd),
            'sub_unsur_options' => SubUnsurCee::options(),
            'sumbers' => $sumbers,
            'total_items' => $totalItems,
            'permissions' => [
                'can_create' => $editable && Gate::allows('create', [SurveiKelemahan::class, $opd]),
                'can_edit' => $editable && Gate::allows('update', [SurveiKelemahan::class, $opd]),
                'can_delete' => $editable && Gate::allows('delete', [SurveiKelemahan::class, $opd]),
            ],
            'updated_at' => $kelemahan?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Kumpulan uraian kelemahan per sub-unsur untuk dipakai Form 1C.
     *
     * @return array<string, list<string>>|null Null ketika Form 1B belum dibuat.
     */
    public function uraianBySubUnsur(PeriodePenilaian $periode, Opd $opd): ?array
    {
        $kelemahan = $this->find($periode, $opd);

        if (! $kelemahan instanceof SurveiKelemahan) {
            return null;
        }

        $result = [];
        foreach (CeeKuesioner::subUnsurQuestionNumbers() as $kode => $_) {
            $result[$kode] = [];
        }

        $kelemahan->loadMissing('sumbers.items');

        foreach ($kelemahan->sumbers as $sumber) {
            foreach ($sumber->items as $item) {
                foreach ($item->klasifikasi_sub_unsur ?? [] as $kode) {
                    if (array_key_exists($kode, $result)) {
                        $result[$kode][] = (string) $item->uraian_kelemahan;
                    }
                }
            }
        }

        return $result;
    }

    private function find(PeriodePenilaian $periode, Opd $opd): ?SurveiKelemahan
    {
        return SurveiKelemahan::query()
            ->with(['urusanPemerintahan', 'sumbers.sumberData', 'sumbers.items'])
            ->where('periode_penilaian_id', $periode->id)
            ->where('opd_id', $opd->id)
            ->first();
    }
}

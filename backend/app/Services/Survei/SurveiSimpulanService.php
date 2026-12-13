<?php

declare(strict_types=1);

namespace App\Services\Survei;

use App\Enums\Survei\HasilCee;
use App\Enums\Survei\HasilSimpulan;
use App\Enums\Survei\SubUnsurCee;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Survei\SurveiSimpulan;
use App\Models\Survei\SurveiSimpulanItem;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SurveiSimpulanService
{
    public function __construct(
        protected SurveiContextService $context,
        protected SurveiCeeService $cee,
        protected SurveiKelemahanService $kelemahan,
        protected AuditLogService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function get(?string $periodePenilaianId, ?string $opdId, User $user): array
    {
        $periode = $this->context->resolvePeriode($periodePenilaianId);
        $opd = $this->context->resolveOpd($opdId, $user);

        Gate::authorize('view', [SurveiSimpulan::class, $opd]);

        return $this->payload($this->find($periode, $opd), $periode, $opd, $user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(array $data, User $user, bool $synchronizeOnly = false): array
    {
        $periode = $this->context->resolvePeriode($data['periode_penilaian_id'] ?? null);
        $opd = $this->context->resolveOpd($data['opd_id'] ?? null, $user);

        $existing = $this->find($periode, $opd);
        Gate::authorize($existing instanceof SurveiSimpulan ? 'update' : 'create', [SurveiSimpulan::class, $opd]);

        $simpulan = DB::transaction(function () use ($data, $periode, $opd, $user, $existing, $synchronizeOnly): SurveiSimpulan {
            $simpulan = $existing ?? new SurveiSimpulan([
                'periode_penilaian_id' => $periode->id,
                'opd_id' => $opd->id,
                'created_by' => $user->id,
            ]);

            $simpulan->updated_by = $user->id;
            $simpulan->save();

            $existingItems = $simpulan->items()->get()->keyBy('sub_unsur');
            $manualItems = [];

            if (! $synchronizeOnly) {
                /** @var array<int, array<string, mixed>> $items */
                $items = $data['items'] ?? [];
                foreach ($items as $item) {
                    $manualItems[$item['sub_unsur']] = $item;
                }
            }

            $computed = $this->computedItems($periode, $opd);

            foreach (SubUnsurCee::cases() as $index => $subUnsur) {
                $manual = $manualItems[$subUnsur->value] ?? [];
                $saved = $existingItems->get($subUnsur->value);
                $auto = $computed[$subUnsur->value];

                $uraianSurveiPersepsi = $synchronizeOnly
                    ? $saved?->uraian_survei_persepsi
                    : ($manual['uraian_survei_persepsi'] ?? null);
                $penjelasan = $synchronizeOnly
                    ? $saved?->penjelasan
                    : ($manual['penjelasan'] ?? null);

                SurveiSimpulanItem::updateOrCreate(
                    [
                        'survei_simpulan_id' => $simpulan->id,
                        'sub_unsur' => $subUnsur->value,
                    ],
                    [
                        'urutan' => $index + 1,
                        'hasil_reviu_dokumen' => $auto['hasil_reviu_dokumen']?->value,
                        'uraian_reviu_dokumen' => $auto['uraian_reviu_dokumen'],
                        'hasil_survei_persepsi' => $auto['hasil_survei_persepsi']?->value,
                        'uraian_survei_persepsi' => $uraianSurveiPersepsi,
                        'simpulan' => $auto['simpulan']?->value,
                        'penjelasan' => $penjelasan,
                    ]
                );
            }

            return $simpulan;
        });

        $payload = $this->payload($simpulan->fresh(), $periode, $opd, $user);

        $this->audit->log(
            action: $synchronizeOnly ? 'SURVEI_1C_SYNCED' : 'SURVEI_1C_SAVED',
            module: 'Survei 1C',
            description: $synchronizeOnly
                ? "Menyinkronkan simpulan survei persepsi (Form 1C) OPD {$opd->nama} periode {$periode->nama_periode} dari Form 1A dan 1B."
                : "Menyimpan simpulan survei persepsi (Form 1C) OPD {$opd->nama} periode {$periode->nama_periode}.",
            user: $user,
            context: [
                'periode_penilaian_id' => (string) $periode->id,
                'opd_id' => (string) $opd->id,
                'items' => $payload['items'],
            ],
            auditableType: SurveiSimpulan::class,
            auditableId: $simpulan->id,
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

        Gate::authorize('delete', [SurveiSimpulan::class, $opd]);

        $simpulan = $this->find($periode, $opd);

        if ($simpulan instanceof SurveiSimpulan) {
            $simpulanId = (string) $simpulan->id;
            $simpulan->delete();

            $this->audit->log(
                action: 'SURVEI_1C_DELETED',
                module: 'Survei 1C',
                description: "Menghapus simpulan survei persepsi (Form 1C) OPD {$opd->nama} periode {$periode->nama_periode}.",
                user: $user,
                context: [
                    'periode_penilaian_id' => (string) $periode->id,
                    'opd_id' => (string) $opd->id,
                ],
                auditableType: SurveiSimpulan::class,
                auditableId: $simpulanId,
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
    public function payload(?SurveiSimpulan $simpulan, PeriodePenilaian $periode, Opd $opd, User $user): array
    {
        $computed = $this->computedItems($periode, $opd);
        $savedItems = $simpulan?->items->keyBy('sub_unsur') ?? collect();
        $items = [];

        $labels = SubUnsurCee::resolvedLabels();

        foreach (SubUnsurCee::cases() as $index => $subUnsur) {
            $saved = $savedItems->get($subUnsur->value);
            $auto = $computed[$subUnsur->value];

            $items[] = [
                'sub_unsur' => $subUnsur->value,
                'label' => $labels[$subUnsur->value] ?? $subUnsur->label(),
                'urutan' => $index + 1,
                'hasil_reviu_dokumen' => $auto['hasil_reviu_dokumen']?->value,
                'uraian_reviu_dokumen' => $auto['uraian_reviu_dokumen'],
                'hasil_survei_persepsi' => $auto['hasil_survei_persepsi']?->value,
                'uraian_survei_persepsi' => $saved?->uraian_survei_persepsi,
                'simpulan' => $auto['simpulan']?->value,
                'penjelasan' => $saved?->penjelasan,
                'has_reviu_dokumen' => $auto['has_reviu_dokumen'],
                'has_survei_persepsi' => $auto['has_survei_persepsi'],
            ];
        }

        $editable = $this->context->isPeriodEditable($periode);
        $hasCee = collect($computed)->contains(static fn (array $row): bool => $row['has_survei_persepsi']);
        $hasKelemahan = collect($computed)->contains(static fn (array $row): bool => $row['has_reviu_dokumen']);

        return [
            'id' => $simpulan?->id,
            'periode' => $this->context->periodePayload($periode),
            'opd' => $this->context->opdPayload($opd),
            'items' => $items,
            'has_cee' => $hasCee,
            'has_kelemahan' => $hasKelemahan,
            'permissions' => [
                'can_create' => $editable && Gate::allows('create', [SurveiSimpulan::class, $opd]),
                'can_edit' => $editable && Gate::allows('update', [SurveiSimpulan::class, $opd]),
                'can_delete' => $editable && Gate::allows('delete', [SurveiSimpulan::class, $opd]),
            ],
            'updated_at' => $simpulan?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, array{hasil_reviu_dokumen: HasilSimpulan|null, uraian_reviu_dokumen: string|null, hasil_survei_persepsi: HasilSimpulan|null, simpulan: HasilSimpulan|null, has_reviu_dokumen: bool, has_survei_persepsi: bool}>
     */
    private function computedItems(PeriodePenilaian $periode, Opd $opd): array
    {
        $uraianKelemahan = $this->kelemahan->uraianBySubUnsur($periode, $opd);
        $ceeSummary = $this->cee->summaryByOpd($periode, $opd);

        $result = [];

        foreach (SubUnsurCee::cases() as $subUnsur) {
            $uraian = $uraianKelemahan[$subUnsur->value] ?? [];

            $hasilReviu = $uraianKelemahan === null
                ? null
                : (count($uraian) > 0 ? HasilSimpulan::KURANG_MEMADAI : HasilSimpulan::MEMADAI);

            $ceeHasil = $ceeSummary[$subUnsur->value] ?? null;
            $hasilPersepsi = match ($ceeHasil) {
                HasilCee::MEMADAI->value => HasilSimpulan::MEMADAI,
                HasilCee::TIDAK_MEMADAI->value => HasilSimpulan::KURANG_MEMADAI,
                default => null,
            };

            $result[$subUnsur->value] = [
                'hasil_reviu_dokumen' => $hasilReviu,
                'uraian_reviu_dokumen' => $uraian === [] ? null : implode("\n", $uraian),
                'hasil_survei_persepsi' => $hasilPersepsi,
                'simpulan' => HasilSimpulan::combine($hasilReviu, $hasilPersepsi),
                'has_reviu_dokumen' => $uraianKelemahan !== null,
                'has_survei_persepsi' => $ceeHasil !== null,
            ];
        }

        return $result;
    }

    private function find(PeriodePenilaian $periode, Opd $opd): ?SurveiSimpulan
    {
        return SurveiSimpulan::query()
            ->with('items')
            ->where('periode_penilaian_id', $periode->id)
            ->where('opd_id', $opd->id)
            ->first();
    }
}

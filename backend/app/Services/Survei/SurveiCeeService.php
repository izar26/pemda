<?php

declare(strict_types=1);

namespace App\Services\Survei;

use App\Enums\Survei\HasilCee;
use App\Enums\Survei\SubUnsurCee;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Survei\SurveiCee;
use App\Models\Survei\SurveiCeeJawaban;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\Survei\CeeHasilCalculator;
use App\Support\Survei\CeeKuesioner;
use App\Support\Survei\ModeCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SurveiCeeService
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

        Gate::authorize('view', [SurveiCee::class, $opd]);

        $cee = $this->find($periode, $opd);

        return $this->payload($cee, $periode, $opd, $user);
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
        Gate::authorize($existing instanceof SurveiCee ? 'update' : 'create', [SurveiCee::class, $opd]);

        $cee = DB::transaction(function () use ($data, $periode, $opd, $user, $existing): SurveiCee {
            $cee = $existing ?? new SurveiCee([
                'periode_penilaian_id' => $periode->id,
                'opd_id' => $opd->id,
                'created_by' => $user->id,
            ]);

            $cee->updated_by = $user->id;
            $cee->save();

            /** @var array<int, array<string, mixed>> $jawabans */
            $jawabans = $data['jawabans'] ?? [];

            foreach ($jawabans as $jawaban) {
                $scores = [];
                foreach (['r1', 'r2', 'r3', 'r4', 'r5', 'r6'] as $column) {
                    $scores[] = isset($jawaban[$column]) ? (int) $jawaban[$column] : null;
                }

                $modus = ModeCalculator::calculateComplete($scores);
                $hasil = $modus !== null ? HasilCee::fromModus($modus)->value : null;

                SurveiCeeJawaban::updateOrCreate(
                    [
                        'survei_cee_id' => $cee->id,
                        'nomor' => (int) $jawaban['nomor'],
                    ],
                    [
                        'r1' => $scores[0],
                        'r2' => $scores[1],
                        'r3' => $scores[2],
                        'r4' => $scores[3],
                        'r5' => $scores[4],
                        'r6' => $scores[5],
                        'modus' => $modus,
                        'hasil' => $hasil,
                    ]
                );
            }

            return $cee;
        });

        $payload = $this->payload($cee->fresh(), $periode, $opd, $user);

        $this->audit->log(
            action: 'SURVEI_1A_SAVED',
            module: 'Survei 1A',
            description: "Menyimpan penilaian CEE (Form 1A) OPD {$opd->nama} periode {$periode->nama_periode}.",
            user: $user,
            context: [
                'periode_penilaian_id' => (string) $periode->id,
                'opd_id' => (string) $opd->id,
                'total_jawaban' => count($payload['jawabans']),
                'summary' => $payload['summary'],
            ],
            auditableType: SurveiCee::class,
            auditableId: $cee->id,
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

        Gate::authorize('delete', [SurveiCee::class, $opd]);

        $cee = $this->find($periode, $opd);

        if ($cee instanceof SurveiCee) {
            $ceeId = (string) $cee->id;
            $cee->delete();

            $this->audit->log(
                action: 'SURVEI_1A_DELETED',
                module: 'Survei 1A',
                description: "Menghapus penilaian CEE (Form 1A) OPD {$opd->nama} periode {$periode->nama_periode}.",
                user: $user,
                context: [
                    'periode_penilaian_id' => (string) $periode->id,
                    'opd_id' => (string) $opd->id,
                ],
                auditableType: SurveiCee::class,
                auditableId: $ceeId,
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
    public function payload(?SurveiCee $cee, PeriodePenilaian $periode, Opd $opd, User $user): array
    {
        $jawabans = $cee?->jawabans->keyBy('nomor') ?? collect();
        $rows = [];
        $hasilByNomor = [];

        foreach (CeeKuesioner::items() as $item) {
            $jawaban = $jawabans->get($item['nomor']);
            $hasilByNomor[$item['nomor']] = $jawaban?->hasil;

            $rows[] = [
                'nomor' => $item['nomor'],
                'nomor_sub_unsur' => $item['nomor_sub_unsur'],
                'sub_unsur' => $item['sub_unsur'],
                'pertanyaan' => $item['pertanyaan'],
                'r1' => $jawaban?->r1,
                'r2' => $jawaban?->r2,
                'r3' => $jawaban?->r3,
                'r4' => $jawaban?->r4,
                'r5' => $jawaban?->r5,
                'r6' => $jawaban?->r6,
                'modus' => $jawaban?->modus,
                'hasil' => $jawaban?->hasil,
            ];
        }

        $editable = $this->context->isPeriodEditable($periode);
        $canEdit = $editable && Gate::allows('update', [SurveiCee::class, $opd]);
        $canCreate = $editable && Gate::allows('create', [SurveiCee::class, $opd]);

        return [
            'id' => $cee?->id,
            'periode' => $this->context->periodePayload($periode),
            'opd' => $this->context->opdPayload($opd),
            'instrumen' => CeeKuesioner::grouped(),
            'jawabans' => $rows,
            'summary' => CeeHasilCalculator::summary($hasilByNomor),
            'permissions' => [
                'can_create' => $canCreate,
                'can_edit' => $canEdit,
                'can_delete' => $editable && Gate::allows('delete', [SurveiCee::class, $opd]),
            ],
            'updated_at' => $cee?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Ringkasan hasil per sub-unsur untuk dipakai Form 1C.
     *
     * @return array<string, string|null>
     */
    public function summaryByOpd(PeriodePenilaian $periode, Opd $opd): array
    {
        $cee = $this->find($periode, $opd);

        if (! $cee instanceof SurveiCee) {
            return array_fill_keys(array_map(static fn ($case): string => $case->value, SubUnsurCee::cases()), null);
        }

        $hasilByNomor = $cee->jawabans->pluck('hasil', 'nomor')->all();
        $summary = [];

        foreach (CeeHasilCalculator::summary($hasilByNomor) as $row) {
            $summary[$row['kode']] = $row['hasil'];
        }

        return $summary;
    }

    private function find(PeriodePenilaian $periode, Opd $opd): ?SurveiCee
    {
        return SurveiCee::query()
            ->with('jawabans')
            ->where('periode_penilaian_id', $periode->id)
            ->where('opd_id', $opd->id)
            ->first();
    }
}

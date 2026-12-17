<?php

declare(strict_types=1);

namespace App\Services\Survei;

use App\Enums\Survei\SubUnsurCee;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Survei\SurveiCee;
use App\Support\Survei\CeeHasilCalculator;
use App\Support\Survei\CeeKuesioner;
use Illuminate\Support\Facades\Gate;

final class SurveiCeePresenter
{
    public function __construct(private readonly SurveiContextService $context) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(?SurveiCee $cee, PeriodePenilaian $periode, Opd $opd): array
    {
        $labels = SubUnsurCee::resolvedLabels();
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
            'instrumen' => CeeKuesioner::grouped($labels),
            'jawabans' => $rows,
            'summary' => CeeHasilCalculator::summary($hasilByNomor, $labels),
            'permissions' => [
                'can_create' => $canCreate,
                'can_edit' => $canEdit,
                'can_delete' => $editable && Gate::allows('delete', [SurveiCee::class, $opd]),
            ],
            'updated_at' => $cee?->updated_at?->toIso8601String(),
        ];
    }
}

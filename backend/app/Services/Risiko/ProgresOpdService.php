<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Contracts\Risiko\RiskFormHandlerInterface;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\FraudRiskAssessment;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\Risiko\StatusFraudRiskAssessmentOpd;
use App\Models\User;
use App\Services\Risiko\ProgresOpd\ProgresOpdExcelExporter;
use App\Services\Risiko\Registry\RiskFormRegistry;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProgresOpdService
{
    private const APPROVAL_STAGE_COUNT = 4;

    private const REVISION_STATUSES = [
        PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA,
        PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
        PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
        PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS,
        PengajuanPenilaianRisiko::STATUS_REVISION_REQUESTED,
    ];

    public function __construct(
        protected RiskFormRegistry $registry,
        protected ProgresOpdExcelExporter $excelExporter
    ) {}

    /**
     * Menghitung rekap persentase progres pengerjaan seluruh OPD menggunakan skema 15 langkah
     * (11 kelengkapan form RiskFormRegistry + 4 tahap approval 4-tier).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReport(array $filters, User $user): array
    {
        $tahun = isset($filters['tahun']) ? (int) $filters['tahun'] : null;
        $kategoriFilter = isset($filters['kategori']) ? trim((string) $filters['kategori']) : '';
        $stageFilter = isset($filters['progress_stage']) ? (string) $filters['progress_stage'] : 'all';
        $sortBy = isset($filters['sort_by']) ? (string) $filters['sort_by'] : 'opd_order';
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        $periode = $this->resolvePeriode($tahun);
        $periodeId = (string) $periode->id;
        $availablePeriodes = $this->getAvailablePeriodes();

        /** @var Collection<int, Opd> $allOpds */
        $allOpds = Opd::where('is_active', true)
            ->orderBy('urutan')
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama', 'kategori', 'urutan']);

        $kategoriOptions = $allOpds
            ->pluck('kategori')
            ->filter(fn ($val) => is_string($val) && trim($val) !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        /** @var Collection<string, PengajuanPenilaianRisiko> $submissionsByOpd */
        $submissionsByOpd = PengajuanPenilaianRisiko::where('periode_penilaian_id', $periodeId)
            ->with('items')
            ->get()
            ->keyBy(fn (PengajuanPenilaianRisiko $row) => (string) $row->opd_id);

        $evaluatorsByOpd = $this->getEvaluatorsByOpd($periodeId);
        $opdsWithAnyData = $this->getOpdsWithFormData($periodeId);
        $handlers = $this->registry->all();
        $totalForms = $handlers->count();
        $totalSteps = $totalForms + self::APPROVAL_STAGE_COUNT;

        $formDefinitions = $handlers->map(fn (RiskFormHandlerInterface $h, string $code) => [
            'code' => $code,
            'short_label' => strtoupper($code),
            'name' => $h->getName(),
        ])->values()->all();

        // Terapkan filter kategori & pencarian sebelum menghitung kelengkapan per OPD untuk efisiensi.
        $scopedOpds = $allOpds->filter(function (Opd $opd) use ($kategoriFilter, $search) {
            if ($kategoriFilter !== '' && (string) $opd->kategori !== $kategoriFilter) {
                return false;
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystackNama = mb_strtolower((string) $opd->nama);
                $haystackKode = mb_strtolower((string) $opd->kode);
                if (! str_contains($haystackNama, $needle) && ! str_contains($haystackKode, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $computedRows = [];
        $sumPercent = 0;
        $approvedCount = 0;
        $inProgressOrReviewCount = 0;
        $revisionCount = 0;
        $notStartedCount = 0;

        foreach ($scopedOpds as $opd) {
            $opdId = (string) $opd->id;
            /** @var PengajuanPenilaianRisiko|null $submission */
            $submission = $submissionsByOpd->get($opdId);

            $completenessMap = isset($opdsWithAnyData[$opdId])
                ? $this->evaluateOpdFormCompleteness($handlers, $opdId, $periodeId)
                : [];

            $completedFormsCount = 0;
            $submissionItemsByCode = $submission
                ? $submission->items->keyBy(fn (PengajuanPenilaianRisikoItem $item) => strtolower((string) $item->form_code))
                : collect();

            $auditStatus = $submission?->status ?? PengajuanPenilaianRisiko::STATUS_DRAFT;
            $approvalStage = $this->resolveApprovalStage($submission, $auditStatus);
            $isRevisionSubmission = in_array($auditStatus, self::REVISION_STATUSES, true);

            $formsDetail = [];
            foreach ($handlers as $code => $handler) {
                $stringCode = (string) $code;
                $isComplete = (bool) ($completenessMap[$stringCode] ?? false);
                if ($isComplete) {
                    $completedFormsCount++;
                }

                /** @var PengajuanPenilaianRisikoItem|null $subItem */
                $subItem = $submissionItemsByCode->get($stringCode);
                [$pillStatus, $statusLabel, $revisionNote] = $this->resolveFormPillState(
                    $isComplete,
                    $submission,
                    $subItem,
                    $auditStatus
                );

                $formsDetail[] = [
                    'code' => $stringCode,
                    'short_label' => strtoupper($stringCode),
                    'name' => $handler->getName(),
                    'is_complete' => $isComplete,
                    'pill_status' => $pillStatus,
                    'status_label' => $statusLabel,
                    'incomplete_message' => $isComplete ? null : $handler->getIncompleteMessage(),
                    'revision_note' => $revisionNote,
                ];
            }

            $completedSteps = $completedFormsCount + $approvalStage;
            $progressPercent = $totalSteps > 0 ? (int) round(($completedSteps / $totalSteps) * 100) : 0;
            $progressCategory = $this->resolveProgressCategory($completedFormsCount, $approvalStage, $isRevisionSubmission, $auditStatus);

            $sumPercent += $progressPercent;
            match ($progressCategory) {
                'approved' => $approvedCount++,
                'revision' => $revisionCount++,
                'not_started' => $notStartedCount++,
                default => $inProgressOrReviewCount++,
            };

            $computedRows[] = [
                'opd_id' => $opdId,
                'kode_opd' => (string) $opd->kode,
                'nama_opd' => (string) $opd->nama,
                'kategori_opd' => (string) ($opd->kategori ?: '-'),
                'opd_urutan' => (int) ($opd->urutan ?? 0),
                'evaluator_names' => $evaluatorsByOpd[$opdId] ?? [],
                'submission_id' => $submission ? (string) $submission->id : null,
                'audit_status' => $auditStatus,
                'audit_status_label' => $this->formatAuditStatusLabel($auditStatus),
                'progress_category' => $progressCategory,
                'approval_stage' => $approvalStage,
                'approval_stage_label' => $this->formatStageLabel($approvalStage),
                'completed_forms_count' => $completedFormsCount,
                'total_forms' => $totalForms,
                'completed_steps' => $completedSteps,
                'total_steps' => $totalSteps,
                'progress_percent' => $progressPercent,
                'updated_at' => $submission?->updated_at?->toIso8601String(),
                'forms' => $formsDetail,
            ];
        }

        $totalScoped = count($computedRows);
        $averageProgress = $totalScoped > 0 ? (int) round($sumPercent / $totalScoped) : 0;

        $filteredRows = array_values(array_filter($computedRows, function (array $row) use ($stageFilter) {
            if ($stageFilter === 'all' || $stageFilter === '') {
                return true;
            }

            return $row['progress_category'] === $stageFilter;
        }));

        usort($filteredRows, function (array $a, array $b) use ($sortBy) {
            return match ($sortBy) {
                'progress_desc' => [$b['progress_percent'], $b['completed_steps'], $a['opd_urutan'], $a['nama_opd']]
                    <=> [$a['progress_percent'], $a['completed_steps'], $b['opd_urutan'], $b['nama_opd']],
                'progress_asc' => [$a['progress_percent'], $a['completed_steps'], $a['opd_urutan'], $a['nama_opd']]
                    <=> [$b['progress_percent'], $b['completed_steps'], $b['opd_urutan'], $b['nama_opd']],
                'nama_asc' => strcmp($a['nama_opd'], $b['nama_opd']),
                default => [$a['opd_urutan'], $a['nama_opd']] <=> [$b['opd_urutan'], $b['nama_opd']],
            };
        });

        foreach ($filteredRows as $idx => &$row) {
            $row['no'] = $idx + 1;
            unset($row['opd_urutan']);
        }
        unset($row);

        return [
            'meta' => [
                'periode' => [
                    'id' => $periodeId,
                    'nama' => (string) $periode->nama_periode,
                    'tahun_penilaian' => (int) $periode->tahun_penilaian,
                    'rentang_tahun' => $periode->rentang_tahun !== '' ? $periode->rentang_tahun : (string) $periode->tahun_penilaian,
                    'status' => (string) $periode->status,
                ],
                'available_periodes' => $availablePeriodes,
                'kategori_options' => $kategoriOptions,
                'form_definitions' => $formDefinitions,
            ],
            'summary' => [
                'total_opd' => $totalScoped,
                'average_progress' => $averageProgress,
                'approved_count' => $approvedCount,
                'in_progress_or_review_count' => $inProgressOrReviewCount,
                'revision_count' => $revisionCount,
                'not_started_count' => $notStartedCount,
            ],
            'permissions' => [
                'can_export' => $user->hasRole('Superadmin') || $user->can('progres_opd.export'),
            ],
            'items' => $filteredRows,
        ];
    }

    /**
     * Mengekspor rekap progres pengerjaan seluruh OPD ke file Excel (.xlsx).
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportExcel(array $filters, User $user): StreamedResponse
    {
        $report = $this->getReport($filters, $user);

        return $this->excelExporter->export($report);
    }

    /**
     * Pre-scan OPD yang sudah mulai mengisi minimal salah satu form agar OPD kosong (0%) tidak memicu 11 query.
     *
     * @return array<string, bool>
     */
    private function getOpdsWithFormData(string $periodeId): array
    {
        $activeIds = collect()
            ->merge(KonteksPenilaian::where('periode_penilaian_id', $periodeId)->distinct()->pluck('opd_id'))
            ->merge(KonteksOperasional::where('periode_penilaian_id', $periodeId)->distinct()->pluck('opd_id'))
            ->merge(IdentifikasiRisikoOpd::where('periode_penilaian_id', $periodeId)->distinct()->pluck('opd_id'))
            ->merge(IdentifikasiRisikoOpdOperasional::where('periode_penilaian_id', $periodeId)->distinct()->pluck('opd_id'))
            ->merge(FraudRiskAssessment::where('periode_penilaian_id', $periodeId)->distinct()->pluck('opd_id'))
            ->merge(StatusFraudRiskAssessmentOpd::where('periode_penilaian_id', $periodeId)->distinct()->pluck('opd_id'));

        $map = [];
        foreach ($activeIds as $id) {
            $strId = (string) $id;
            if ($strId !== '') {
                $map[$strId] = true;
            }
        }

        return $map;
    }

    /**
     * Mengevaluasi kelengkapan 11 form memakai handler RiskFormRegistry dengan menghindari evaluasi ulang berantai (Form 4 -> 5, 6 -> 7, 8).
     *
     * @param  Collection<string, RiskFormHandlerInterface>  $handlers
     * @return array<string, bool>
     */
    private function evaluateOpdFormCompleteness(Collection $handlers, string $opdId, string $periodeId): array
    {
        $results = [];

        foreach ($handlers as $code => $handler) {
            $stringCode = (string) $code;

            if ($stringCode === '5' && array_key_exists('4', $results)) {
                $results['5'] = $results['4'];

                continue;
            }

            if ($stringCode === '6' && array_key_exists('4', $results) && ! $results['4']) {
                $results['6'] = false;

                continue;
            }

            if ($stringCode === '7' && array_key_exists('4', $results) && array_key_exists('6', $results)) {
                $results['7'] = $results['4'] && $results['6'];

                continue;
            }

            if ($stringCode === '8' && array_key_exists('6', $results) && ! $results['6']) {
                $results['8'] = false;

                continue;
            }

            $results[$stringCode] = $handler->isComplete($opdId, $periodeId);
        }

        return $results;
    }

    /**
     * @return array<string, list<string>>
     */
    private function getEvaluatorsByOpd(string $periodeId): array
    {
        $assignments = AuditorOpdAssignment::with('auditor:id,name')
            ->where('is_active', true)
            ->where(function ($q) use ($periodeId) {
                $q->where('periode_penilaian_id', $periodeId)
                    ->orWhereNull('periode_penilaian_id');
            })
            ->get();

        $map = [];
        foreach ($assignments as $assignment) {
            $opdId = (string) $assignment->opd_id;
            $name = $assignment->auditor?->name;
            if ($opdId !== '' && is_string($name) && trim($name) !== '') {
                $map[$opdId] ??= [];
                if (! in_array($name, $map[$opdId], true)) {
                    $map[$opdId][] = $name;
                }
            }
        }

        return $map;
    }

    private function resolveApprovalStage(?PengajuanPenilaianRisiko $submission, string $auditStatus): int
    {
        if (! $submission || $auditStatus === PengajuanPenilaianRisiko::STATUS_DRAFT) {
            return 0;
        }

        return match ($auditStatus) {
            PengajuanPenilaianRisiko::STATUS_APPROVED => 4,
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS => 3,
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_SUBMITTED,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW => 2,
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA => 1,
            default => match ($submission->current_tier) {
                PengajuanPenilaianRisiko::TIER_COMPLETED => 4,
                PengajuanPenilaianRisiko::TIER_PENGAWAS => 3,
                PengajuanPenilaianRisiko::TIER_AUDITOR => 2,
                PengajuanPenilaianRisiko::TIER_KEPALA_OPD => 1,
                default => 0,
            },
        };
    }

    /**
     * @return array{0: string, 1: string, 2: ?string}
     */
    private function resolveFormPillState(
        bool $isComplete,
        ?PengajuanPenilaianRisiko $submission,
        ?PengajuanPenilaianRisikoItem $item,
        string $auditStatus
    ): array {
        if ($auditStatus === PengajuanPenilaianRisiko::STATUS_APPROVED) {
            return ['disetujui', 'Disetujui', null];
        }

        if ($submission && ! $submission->isDraft() && $item) {
            $isItemRevision = $item->isEditableByOperator($submission->status)
                || $item->status === PengajuanPenilaianRisikoItem::STATUS_REJECTED;

            if ($isItemRevision) {
                $note = $item->catatan_pengawas
                    ?: ($item->catatan_auditor
                        ?: ($item->catatan_kepala_opd ?: $item->catatan_revisi));

                return ['revisi', 'Revisi', $note ?: null];
            }

            if ($item->status === PengajuanPenilaianRisikoItem::STATUS_APPROVED) {
                return ['disetujui', 'Disetujui', null];
            }

            return ['review', 'Dalam Review', null];
        }

        if ($isComplete) {
            return ['lengkap', 'Lengkap', null];
        }

        return ['belum', 'Belum', null];
    }

    private function resolveProgressCategory(
        int $completedFormsCount,
        int $approvalStage,
        bool $isRevisionSubmission,
        string $auditStatus
    ): string {
        if ($auditStatus === PengajuanPenilaianRisiko::STATUS_APPROVED) {
            return 'approved';
        }

        if ($isRevisionSubmission) {
            return 'revision';
        }

        if ($approvalStage >= 1) {
            return 'in_review';
        }

        if ($completedFormsCount > 0) {
            return 'in_progress';
        }

        return 'not_started';
    }

    private function formatAuditStatusLabel(string $status): string
    {
        return match ($status) {
            PengajuanPenilaianRisiko::STATUS_APPROVED => 'Approved Inspektorat',
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA => 'Menunggu Kepala OPD',
            PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA => 'Revisi Kepala OPD',
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_SUBMITTED,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW => 'Review Evaluator',
            PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
            PengajuanPenilaianRisiko::STATUS_REVISION_REQUESTED => 'Revisi Evaluator',
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS => 'Review Koordinator Pengawas',
            PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS => 'Revisi Koordinator Pengawas',
            default => 'Draft Operator',
        };
    }

    private function formatStageLabel(int $stage): string
    {
        return match ($stage) {
            4 => 'Approved Inspektorat',
            3 => 'Koordinator Pengawas',
            2 => 'Evaluator / Reviewer',
            1 => 'Kepala OPD',
            default => 'Operator OPD (Draft)',
        };
    }

    private function resolvePeriode(?int $tahun): PeriodePenilaian
    {
        if ($tahun !== null) {
            $byYear = PeriodePenilaian::where('tahun_penilaian', $tahun)->first();
            if ($byYear) {
                return $byYear;
            }
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();
        if ($active) {
            return $active;
        }

        $latest = PeriodePenilaian::orderByDesc('tahun_penilaian')->first();
        if (! $latest) {
            throw new NotFoundHttpException('Periode penilaian belum dikonfigurasi di sistem.');
        }

        return $latest;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getAvailablePeriodes(): array
    {
        return PeriodePenilaian::orderByDesc('tahun_penilaian')
            ->get()
            ->map(fn (PeriodePenilaian $periode) => [
                'id' => (string) $periode->id,
                'tahun_penilaian' => (int) $periode->tahun_penilaian,
                'nama' => (string) $periode->nama_periode,
                'rentang_tahun' => $periode->rentang_tahun !== '' ? $periode->rentang_tahun : (string) $periode->tahun_penilaian,
                'status' => (string) $periode->status,
            ])
            ->values()
            ->all();
    }
}

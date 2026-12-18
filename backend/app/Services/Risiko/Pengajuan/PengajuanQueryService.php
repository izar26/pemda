<?php

namespace App\Services\Risiko\Pengajuan;

use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoHistory;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use App\Policies\Risiko\PengajuanPenilaianRisikoPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class PengajuanQueryService
{
    private const SUBMISSION_RELATIONS = [
        'opd:id,kode,nama,kategori',
        'periodePenilaian:id,nama_periode,tahun_mulai,tahun_akhir,tahun_penilaian',
        'auditor:id,name,nip,email,jabatan',
        'kepalaOpd:id,name,nip,email,jabatan',
        'pengawas:id,name,nip,email,jabatan',
        'submittedBy:id,name',
        'approvedBy:id,name',
        'items.reviewedBy:id,name',
        'histories.user:id,name',
    ];

    public const REQUIRED_FORM_CODES = ['2b', '2c'];

    /**
     * Resolve active evaluation period ID if null.
     */
    public function resolvePeriodeId(?string $periodeId = null): string
    {
        if ($periodeId) {
            $exists = PeriodePenilaian::where('id', $periodeId)->exists();
            if (! $exists) {
                throw ValidationException::withMessages([
                    'periode_penilaian_id' => ['Periode penilaian tidak valid atau tidak ditemukan.'],
                ]);
            }

            return $periodeId;
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();
        if (! $active) {
            throw ValidationException::withMessages([
                'periode_penilaian_id' => ['Tidak ada periode penilaian aktif yang ditemukan.'],
            ]);
        }

        return (string) $active->id;
    }

    public function readSubmission(string $opdId, string $periodeId): PengajuanPenilaianRisiko
    {
        $submission = PengajuanPenilaianRisiko::firstOrNew(
            ['opd_id' => $opdId, 'periode_penilaian_id' => $periodeId],
            ['status' => PengajuanPenilaianRisiko::STATUS_DRAFT, 'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR]);
        $submission->load(self::SUBMISSION_RELATIONS);
        foreach (self::REQUIRED_FORM_CODES as $code) {
            if (! $submission->items->contains('form_code', $code)) {
                $submission->items->push(new PengajuanPenilaianRisikoItem(['form_code' => $code, 'current_tier' => $submission->current_tier, 'status' => PengajuanPenilaianRisikoItem::STATUS_DRAFT]));
            }
        }

        return $submission;
    }

    public function getOrCreateSubmission(string $opdId, ?string $periodeId = null): PengajuanPenilaianRisiko
    {
        $resolvedPeriodeId = $this->resolvePeriodeId($periodeId);

        // Find active assigned auditor for this OPD if any
        $assignment = AuditorOpdAssignment::forYear($resolvedPeriodeId)->where('opd_id', $opdId)
            ->where('is_active', true)
            ->whereHas('auditor')
            ->first();

        $submission = PengajuanPenilaianRisiko::firstOrCreate(
            [
                'opd_id' => $opdId,
                'periode_penilaian_id' => $resolvedPeriodeId,
            ],
            [
                'auditor_id' => $assignment?->auditor_id,
                'status' => PengajuanPenilaianRisiko::STATUS_DRAFT,
                'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
            ]
        );

        // If auditor assignment updated, sync it
        if ($assignment && $submission->auditor_id !== $assignment->auditor_id && ! $submission->isApproved()) {
            $submission->update(['auditor_id' => $assignment->auditor_id]);
        } elseif (! $assignment && $submission->auditor_id !== null && ! $submission->isApproved()) {
            $submission->update(['auditor_id' => null]);
        }

        // Ensure required items exist
        foreach (self::REQUIRED_FORM_CODES as $code) {
            PengajuanPenilaianRisikoItem::firstOrCreate(
                [
                    'pengajuan_id' => $submission->id,
                    'form_code' => $code,
                ],
                [
                    'current_tier' => $submission->current_tier ?? PengajuanPenilaianRisiko::TIER_OPERATOR,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_DRAFT,
                ]
            );
        }

        return $submission->load(self::SUBMISSION_RELATIONS);
    }

    /**
     * Get list of OPD risk submissions for an auditor or inspectorate.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getAuditorReviewList(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $resolvedPeriodeId = $this->resolvePeriodeId($filters['periode_penilaian_id'] ?? null);

        $query = Opd::query()->where('is_active', true);

        if ($user->isRegionalAdmin()) {
            // Global visibility across all active OPDs that have already been submitted by Operator OPD
            $query->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                    ->where(function ($q) {
                        $q->where('status', '!=', PengajuanPenilaianRisiko::STATUS_DRAFT)
                            ->orWhereNotNull('submitted_at');
                    });
            });
        } elseif ($user->isScopedPengawas()) {
            $query->whereIn('id', $user->pengawasAssignedOpdIds())
                ->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->where(function ($q) {
                            $q->whereNotNull('auditor_reviewed_at')
                                ->orWhereIn('status', [
                                    PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
                                    PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS,
                                    PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS,
                                    PengajuanPenilaianRisiko::STATUS_APPROVED,
                                ]);
                        });
                });
        } elseif ($user->isScopedAuditor()) {
            $query->whereIn('id', $user->activeAssignedOpdIds())
                ->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->where(function ($q) {
                            $q->whereNotNull('kepala_opd_approved_at')
                                ->orWhereIn('status', [
                                    PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
                                    PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
                                    PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
                                    PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
                                    PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
                                    PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS,
                                    PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS,
                                    PengajuanPenilaianRisiko::STATUS_APPROVED,
                                    PengajuanPenilaianRisiko::STATUS_SUBMITTED,
                                    PengajuanPenilaianRisiko::STATUS_IN_REVIEW,
                                    PengajuanPenilaianRisiko::STATUS_REVISION_REQUESTED,
                                ]);
                        });
                });
        } elseif ($user->isKepalaOpd()) {
            $query->where('id', $user->opd_id)
                ->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->where(function ($q) {
                            $q->where('status', '!=', PengajuanPenilaianRisiko::STATUS_DRAFT)
                                ->orWhereNotNull('submitted_at');
                        });
                });
        } else {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat daftar review risiko OPD.');
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $lower = strtolower($term);
            $query->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(nama) LIKE ?', ["%{$lower}%"])
                    ->orWhereRaw('LOWER(kode) LIKE ?', ["%{$lower}%"])
                    ->orWhereHas('auditorAssignments', function ($aq) use ($lower) {
                        $aq->where('is_active', true)
                            ->whereHas('auditor', function ($uq) use ($lower) {
                                $uq->whereRaw('LOWER(name) LIKE ?', ["%{$lower}%"])
                                    ->orWhereRaw('LOWER(nip) LIKE ?', ["%{$lower}%"]);
                            });
                    });
            });
        }

        if (! empty($filters['auditor_id'])) {
            $query->whereHas('auditorAssignments', function ($q) use ($filters) {
                $q->where('auditor_id', $filters['auditor_id'])->where('is_active', true);
            });
        }

        // Filter by current tier
        if (! empty($filters['tier']) && ! in_array($filters['tier'], ['semua', 'all'], true)) {
            $tier = (string) $filters['tier'];
            $query->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId, $tier) {
                $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                    ->where('current_tier', $tier);
            });
        }

        // Filter by submission status
        if (! empty($filters['status']) && ! in_array($filters['status'], ['semua', 'all'], true)) {
            $status = (string) $filters['status'];
            if (in_array($status, ['belum_mengirim', 'draft'], true)) {
                $query->where(function ($q) use ($resolvedPeriodeId) {
                    $q->whereDoesntHave('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                        $sq->where('periode_penilaian_id', $resolvedPeriodeId);
                    })->orWhereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                        $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                            ->where('status', PengajuanPenilaianRisiko::STATUS_DRAFT);
                    });
                });
            } elseif (in_array($status, ['submitted', 'in_review', 'menunggu_review'], true)) {
                $query->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->whereIn('status', [
                            PengajuanPenilaianRisiko::STATUS_SUBMITTED,
                            PengajuanPenilaianRisiko::STATUS_IN_REVIEW,
                            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA,
                            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
                            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
                            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
                            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS,
                        ])
                        ->whereDoesntHave('items', function ($iq) {
                            $iq->where('status', PengajuanPenilaianRisikoItem::STATUS_REJECTED);
                        });
                });
            } elseif (in_array($status, ['revision_requested', 'perlu_revisi'], true)) {
                $query->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->where(function ($rq) {
                            $rq->whereIn('status', [
                                PengajuanPenilaianRisiko::STATUS_REVISION_REQUESTED,
                                PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA,
                                PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
                                PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
                                PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS,
                            ])->orWhereHas('items', function ($iq) {
                                $iq->where('status', PengajuanPenilaianRisikoItem::STATUS_REJECTED);
                            });
                        });
                });
            } elseif (in_array($status, ['approved', 'disetujui'], true)) {
                $query->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->where('status', PengajuanPenilaianRisiko::STATUS_APPROVED);
                });
            } else {
                $query->whereHas('pengajuanRisiko', function ($sq) use ($resolvedPeriodeId, $status) {
                    $sq->where('periode_penilaian_id', $resolvedPeriodeId)
                        ->where('status', $status);
                });
            }
        }

        $query->with([
            'auditorAssignments' => fn ($q) => $q->where('is_active', true)->with('auditor:id,name,nip,email'),
            'pengajuanRisiko' => fn ($q) => $q->where('periode_penilaian_id', $resolvedPeriodeId)->with(['items', 'kepalaOpd:id,name', 'pengawas:id,name']),
        ]);

        return $query->orderBy('nama', 'asc')->paginate($perPage);
    }

    /**
     * Get review detail of an OPD submission.
     */
    public function getSubmissionDetail(string $submissionId, User $user, bool $startReview = false): PengajuanPenilaianRisiko
    {
        $submission = PengajuanPenilaianRisiko::with([
            'opd:id,kode,nama,kategori',
            'periodePenilaian:id,nama_periode,tahun_mulai,tahun_akhir,tahun_penilaian',
            'auditor:id,name,nip,email,jabatan',
            'kepalaOpd:id,name,nip,email,jabatan',
            'pengawas:id,name,nip,email,jabatan',
            'submittedBy:id,name',
            'approvedBy:id,name',
            'items.reviewedBy:id,name',
            'histories.user:id,name',
        ])->findOrFail($submissionId);

        if (! app(PengajuanPenilaianRisikoPolicy::class)->view($user, $submission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk memeriksa pengajuan ini.');
        }

        // Auto-transition to in_review status if appropriate
        if ($startReview && $submission->status === PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR
            && ($user->isRegionalAdmin() || $user->isScopedAuditor())) {
            $submission->update(['status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR]);
            PengajuanPenilaianRisikoHistory::create([
                'pengajuan_id' => $submission->id,
                'action' => 'in_review_auditor',
                'catatan' => 'Auditor mulai meninjau lembar kerja risiko OPD.',
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
        } elseif ($startReview && $submission->status === PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS
            && ($user->isRegionalAdmin() || $user->isScopedPengawas())) {
            $submission->update(['status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS]);
            PengajuanPenilaianRisikoHistory::create([
                'pengajuan_id' => $submission->id,
                'action' => 'in_review_pengawas',
                'catatan' => 'Pengawas APIP mulai meninjau berkas untuk pengesahan.',
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
        } elseif ($startReview && $submission->status === PengajuanPenilaianRisiko::STATUS_SUBMITTED
            && ($user->isRegionalAdmin() || $user->isScopedAuditor())) {
            $submission->update(['status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW]);
            PengajuanPenilaianRisikoHistory::create([
                'pengajuan_id' => $submission->id,
                'action' => 'in_review',
                'catatan' => 'Auditor mulai meninjau lembar kerja risiko.',
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
        }

        return $submission->fresh([
            'opd',
            'periodePenilaian',
            'auditor',
            'kepalaOpd',
            'pengawas',
            'items.reviewedBy',
            'histories.user',
        ]);
    }

    /**
     * Get real-time pending approval counts and actionable items for current user.
     *
     * @return array<string, mixed>
     */
    public function getPendingCounts(User $user, ?string $periodeId = null): array
    {
        $resolvedPeriodeId = $this->resolvePeriodeId($periodeId);

        $isSuperadmin = $user->isRegionalAdmin();
        $isKepalaOpd = $user->isKepalaOpd();
        $isRegionalLeader = $user->isRegionalLeader();
        $isAuditor = $user->isScopedAuditor();
        $isPengawas = $user->isScopedPengawas();
        $isOpd = $user->hasRole(['Operator OPD', 'OPD']) && ! empty($user->opd_id);

        $kepalaOpdPending = 0;
        $auditorPending = 0;
        $pengawasPending = 0;
        $operatorActionRequired = false;
        $myPendingTotal = 0;
        $pendingItems = [];

        // 1. Kepala OPD pending logic (submission at TIER_KEPALA_OPD OR any item returned to kepala_opd)
        if ($isSuperadmin || $isKepalaOpd) {
            $query = PengajuanPenilaianRisiko::where('periode_penilaian_id', $resolvedPeriodeId)
                ->whereNotIn('status', [PengajuanPenilaianRisiko::STATUS_DRAFT, PengajuanPenilaianRisiko::STATUS_APPROVED])
                ->where(function ($q) {
                    $q->where(function ($sq) {
                        $sq->where('current_tier', PengajuanPenilaianRisiko::TIER_KEPALA_OPD)
                            ->whereIn('status', [
                                PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA,
                                PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
                            ]);
                    })->orWhereHas('items', function ($iq) {
                        $iq->where('current_tier', PengajuanPenilaianRisiko::TIER_KEPALA_OPD)
                            ->where(function ($siq) {
                                $siq->whereNull('status_kepala_opd')
                                    ->orWhere('status_kepala_opd', '!=', PengajuanPenilaianRisikoItem::STATUS_APPROVED);
                            });
                    });
                });

            if ($isKepalaOpd) {
                $query->where('opd_id', $user->opd_id);
            }

            $kepalaOpdPending = $query->count();

            if ($isKepalaOpd || $isSuperadmin) {
                $items = (clone $query)->with('opd:id,nama,kode')->limit(5)->get();
                foreach ($items as $item) {
                    $hasAuditorReject = $item->items()
                        ->where('current_tier', PengajuanPenilaianRisiko::TIER_KEPALA_OPD)
                        ->where('status_auditor', PengajuanPenilaianRisikoItem::STATUS_REJECTED)
                        ->exists();
                    $isDelegate = $hasAuditorReject || $item->status === PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR;
                    $pendingItems[(string) $item->id] = $this->formatPendingItem(
                        $item,
                        $item->opd?->nama ?? 'Perangkat Daerah',
                        $item->opd?->kode ?? '',
                        $isDelegate ? 'delegate_revision' : 'review_internal',
                        $isDelegate ? 'Tindak Lanjut Revisi Evaluator' : 'Persetujuan Internal OPD',
                        '/pengawasan/review-risiko'
                    );
                }
            }
            if ($isKepalaOpd) {
                $myPendingTotal += $kepalaOpdPending;
            }
        } elseif ($isRegionalLeader) {
            $kepalaOpdPending = PengajuanPenilaianRisiko::where('periode_penilaian_id', $resolvedPeriodeId)
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_KEPALA_OPD)
                ->count();
        }

        // 2. Auditor pending logic (submission at TIER_AUDITOR OR any item returned to auditor)
        if ($isSuperadmin || $isAuditor || $isPengawas) {
            $auditorQuery = PengajuanPenilaianRisiko::where('periode_penilaian_id', $resolvedPeriodeId)
                ->whereNotIn('status', [PengajuanPenilaianRisiko::STATUS_DRAFT, PengajuanPenilaianRisiko::STATUS_APPROVED])
                ->where(function ($q) {
                    $q->where(function ($sq) {
                        $sq->where('current_tier', PengajuanPenilaianRisiko::TIER_AUDITOR)
                            ->whereIn('status', [
                                PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
                                PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
                                PengajuanPenilaianRisiko::STATUS_SUBMITTED,
                                PengajuanPenilaianRisiko::STATUS_IN_REVIEW,
                                PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS,
                            ]);
                    })->orWhereHas('items', function ($iq) {
                        $iq->where('current_tier', PengajuanPenilaianRisiko::TIER_AUDITOR)
                            ->where(function ($siq) {
                                $siq->whereNull('status_auditor')
                                    ->orWhere('status_auditor', '!=', PengajuanPenilaianRisikoItem::STATUS_APPROVED)
                                    ->orWhere('status_pengawas', PengajuanPenilaianRisikoItem::STATUS_REJECTED);
                            });
                    });
                });

            if ($isAuditor) {
                $auditorQuery->whereIn('opd_id', $user->activeAssignedOpdIds());
            } elseif ($isPengawas) {
                $auditorQuery->whereIn('opd_id', $user->pengawasAssignedOpdIds());
            }

            $auditorPending = $auditorQuery->count();

            if ($isAuditor || $isSuperadmin) {
                $items = (clone $auditorQuery)->with('opd:id,nama,kode')->limit(5)->get();
                foreach ($items as $item) {
                    $hasPengawasReject = $item->items()
                        ->where('current_tier', PengajuanPenilaianRisiko::TIER_AUDITOR)
                        ->where('status_pengawas', PengajuanPenilaianRisikoItem::STATUS_REJECTED)
                        ->exists();
                    $isPengawasRev = $hasPengawasReject || $item->status === PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS;
                    $pendingItems[(string) $item->id] = $pendingItems[(string) $item->id] ?? $this->formatPendingItem(
                        $item,
                        $item->opd?->nama ?? 'Perangkat Daerah',
                        $item->opd?->kode ?? '',
                        $isPengawasRev ? 'auditor_resolve_rejection' : 'auditor_review',
                        $isPengawasRev ? 'Tindak Lanjut Revisi Pengawas' : 'Pemeriksaan Risiko OPD',
                        '/pengawasan/review-risiko'
                    );
                }
            }
            if ($isAuditor) {
                $myPendingTotal += $auditorPending;
            }
        }

        // 3. Pengawas (Inspektorat) pending logic
        if ($isSuperadmin || $isPengawas) {
            $pengawasQuery = PengajuanPenilaianRisiko::where('periode_penilaian_id', $resolvedPeriodeId)
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_PENGAWAS)
                ->whereIn('status', [
                    PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
                    PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS,
                ]);

            if ($isPengawas) {
                $pengawasQuery->whereIn('opd_id', $user->pengawasAssignedOpdIds());
            }

            $pengawasPending = $pengawasQuery->count();

            if ($isPengawas || $isSuperadmin) {
                $items = (clone $pengawasQuery)->with('opd:id,nama,kode')->limit(5)->get();
                foreach ($items as $item) {
                    $pendingItems[(string) $item->id] = $pendingItems[(string) $item->id] ?? $this->formatPendingItem(
                        $item,
                        $item->opd?->nama ?? 'Perangkat Daerah',
                        $item->opd?->kode ?? '',
                        'pengawas_approval',
                        'Pengesahan Akhir Pengawas APIP',
                        '/pengawasan/review-risiko'
                    );
                }
            }
            if ($isPengawas) {
                $myPendingTotal += $pengawasPending;
            }
        }

        // 4. Operator (OPD) action required logic (legacy status OR any individual form at TIER_OPERATOR)
        if ($isOpd && $user->opd_id) {
            $opdSubmission = PengajuanPenilaianRisiko::where('periode_penilaian_id', $resolvedPeriodeId)
                ->where('opd_id', $user->opd_id)
                ->first();

            $hasReturnedItems = $opdSubmission
                && ! $opdSubmission->isDraft()
                && ! $opdSubmission->isApproved()
                && (
                    in_array($opdSubmission->status, [
                        PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
                        PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA,
                    ], true)
                    || $opdSubmission->items()->where('current_tier', PengajuanPenilaianRisiko::TIER_OPERATOR)->exists()
                );

            if ($hasReturnedItems) {
                $operatorActionRequired = true;
                $myPendingTotal = 1;
                $pendingItems[(string) $opdSubmission->id] = $this->formatPendingItem(
                    $opdSubmission,
                    $user->opd?->nama ?? 'Perangkat Daerah Saya',
                    $user->opd?->kode ?? '',
                    'operator_revision',
                    'Perbaikan Lembar Kerja Risiko',
                    '/risiko/konteks-strategis'
                );
            }
        }

        if ($isSuperadmin) {
            $myPendingTotal = $kepalaOpdPending + $auditorPending + $pengawasPending;
        }

        return [
            'kepala_opd_pending' => $kepalaOpdPending,
            'auditor_pending' => $auditorPending,
            'pengawas_pending' => $pengawasPending,
            'operator_action_required' => $operatorActionRequired,
            'my_pending_total' => $myPendingTotal,
            'pending_items' => array_slice(array_values($pendingItems), 0, 6),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPendingItem(
        PengajuanPenilaianRisiko $item,
        string $opdNama,
        string $opdKode,
        string $actionType,
        string $title,
        string $url,
    ): array {
        return [
            'id' => $item->id,
            'opd_id' => $item->opd_id,
            'opd_nama' => $opdNama,
            'opd_kode' => $opdKode,
            'status' => $item->status,
            'tier' => $item->current_tier,
            'submitted_at' => $item->submitted_at?->toISOString(),
            'action_type' => $actionType,
            'title' => $title,
            'url' => $url,
        ];
    }
}

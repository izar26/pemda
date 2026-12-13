<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\User;
use App\Services\Risiko\Pengajuan\PengajuanReadinessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RootCauseAnalysisService
{
    public function __construct(
        protected PengajuanReadinessService $readinessService,
        protected IdentifikasiRisikoOpdService $identifikasiService
    ) {}

    /**
     * Get all RCA records for an OPD in the active evaluation period,
     * optionally filtered by source type ('3b' or '3c').
     *
     * @return Collection<int, RootCauseAnalysis>
     */
    public function getRcaListByOpd(string $opdId, ?string $periodeId = null, ?string $sourceType = null): Collection
    {
        return $this->queryRcaByOpd($opdId, $periodeId, $sourceType)->get();
    }

    public function queryRcaByOpd(string $opdId, ?string $periodeId = null, ?string $sourceType = null): Builder
    {
        $resolvedPeriodeId = $this->identifikasiService->resolvePeriodeId($periodeId);

        $dokumen3b = IdentifikasiRisikoOpd::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $resolvedPeriodeId)
            ->first();

        $dokumen3c = IdentifikasiRisikoOpdOperasional::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $resolvedPeriodeId)
            ->first();

        $query = RootCauseAnalysis::query()
            ->where(function ($q) use ($dokumen3b, $dokumen3c, $sourceType) {
                if ($sourceType === '3b' && $dokumen3b) {
                    $q->whereHas('itemOpd', fn ($sub) => $sub->where('identifikasi_risiko_opd_id', $dokumen3b->id));
                } elseif ($sourceType === '3c' && $dokumen3c) {
                    $q->whereHas('itemOperasional', fn ($sub) => $sub->where('identifikasi_risiko_opd_operasional_id', $dokumen3c->id));
                } elseif ($sourceType === '3b' || $sourceType === '3c') {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->where(function ($subQ) use ($dokumen3b) {
                        if ($dokumen3b) {
                            $subQ->whereHas('itemOpd', fn ($inner) => $inner->where('identifikasi_risiko_opd_id', $dokumen3b->id));
                        } else {
                            $subQ->whereRaw('1 = 0');
                        }
                    })->orWhere(function ($subQ) use ($dokumen3c) {
                        if ($dokumen3c) {
                            $subQ->whereHas('itemOperasional', fn ($inner) => $inner->where('identifikasi_risiko_opd_operasional_id', $dokumen3c->id));
                        } else {
                            $subQ->whereRaw('1 = 0');
                        }
                    });
                }
            })
            ->with([
                'itemOpd.sasaran',
                'itemOpd.indikator',
                'itemOperasional.subKegiatan.parent.parent',
                'itemOperasional.subKegiatan.indikators',
                'itemOperasional.konteksIndikator',
                'creator',
                'updater',
            ]);

        return $query;
    }

    /**
     * Get or create RCA record for a specific risk item (3B or 3C).
     */
    public function getOrCreateRcaByItem(string $itemId, ?User $user = null): RootCauseAnalysis
    {
        $item3b = IdentifikasiRisikoOpdItem::with('dokumen')->find($itemId);
        if ($item3b) {
            $dokumen = $item3b->dokumen;
            if ($user && $user->isRestrictedToOpd() && $dokumen) {
                if ((string) $user->opd_id !== (string) $dokumen->opd_id) {
                    abort(403, 'Anda tidak memiliki hak akses untuk data RCA perangkat daerah lain.');
                }
            }

            return RootCauseAnalysis::firstOrCreate(
                ['identifikasi_risiko_opd_item_id' => $item3b->id],
                [
                    'source_type' => '3b',
                    'created_by' => $user?->id ?? auth()->id(),
                    'updated_by' => $user?->id ?? auth()->id(),
                ]
            )->load(['itemOpd.sasaran', 'itemOpd.indikator']);
        }

        $item3c = IdentifikasiRisikoOpdOperasionalItem::with('dokumen')->find($itemId);
        if ($item3c) {
            $dokumen = $item3c->dokumen;
            if ($user && $user->isRestrictedToOpd() && $dokumen) {
                if ((string) $user->opd_id !== (string) $dokumen->opd_id) {
                    abort(403, 'Anda tidak memiliki hak akses untuk data RCA perangkat daerah lain.');
                }
            }

            return RootCauseAnalysis::firstOrCreate(
                ['identifikasi_risiko_opd_operasional_item_id' => $item3c->id],
                [
                    'source_type' => '3c',
                    'created_by' => $user?->id ?? auth()->id(),
                    'updated_by' => $user?->id ?? auth()->id(),
                ]
            )->load(['itemOperasional.subKegiatan.parent.parent', 'itemOperasional.subKegiatan.indikators', 'itemOperasional.konteksIndikator']);
        }

        abort(404, 'Butir risiko tidak ditemukan.');
    }

    /**
     * Update 5-Whys analysis, auto-derive root cause, and set control activity.
     */
    public function updateRca(RootCauseAnalysis $rca, array $data, ?User $user = null): RootCauseAnalysis
    {
        $item = match ($rca->source_type) {
            '3c' => $rca->itemOperasional,
            '3b' => $rca->itemOpd,
            default => null,
        };
        if (! $item) {
            abort(404, 'Item risiko sumber RCA tidak tersedia.');
        }
        $dokumen = $item?->dokumen;

        if ($dokumen) {
            $this->readinessService->assertOpdCanEdit(
                (string) $dokumen->opd_id,
                (string) $dokumen->periode_penilaian_id,
                $user,
                'rca'
            );
        }

        return DB::transaction(function () use ($rca, $data, $user) {
            $rca->why_1 = array_key_exists('why_1', $data) ? $data['why_1'] : $rca->why_1;
            $rca->why_2 = array_key_exists('why_2', $data) ? $data['why_2'] : $rca->why_2;
            $rca->why_3 = array_key_exists('why_3', $data) ? $data['why_3'] : $rca->why_3;
            $rca->why_4 = array_key_exists('why_4', $data) ? $data['why_4'] : $rca->why_4;
            $rca->why_5 = array_key_exists('why_5', $data) ? $data['why_5'] : $rca->why_5;

            // Automatically derive root cause from deepest non-empty why (5 down to 1)
            $rca->akar_penyebab = $rca->computeAkarPenyebab();

            if (array_key_exists('jenis_penyebab', $data)) {
                $rca->jenis_penyebab = $data['jenis_penyebab'];
            }

            if (array_key_exists('kegiatan_pengendalian', $data)) {
                $rca->kegiatan_pengendalian = $data['kegiatan_pengendalian'];
            }

            $rca->updated_by = $user?->id;
            $rca->save();

            return $rca->load([
                'itemOpd.sasaran',
                'itemOpd.indikator',
                'itemOperasional.subKegiatan.parent.parent',
                'itemOperasional.subKegiatan.indikators',
                'itemOperasional.konteksIndikator',
            ]);
        });
    }
}

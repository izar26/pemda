<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Support;

use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoPemda;
use App\Services\Risiko\IdentifikasiRisikoOpdOperasionalService;
use App\Services\Risiko\IdentifikasiRisikoOpdService;
use App\Services\Risiko\IdentifikasiRisikoPemdaService;

class RiskDocResequencer
{
    public function __construct(
        protected IdentifikasiRisikoPemdaService $pemdaRiskService,
        protected IdentifikasiRisikoOpdService $opdRiskService,
        protected IdentifikasiRisikoOpdOperasionalService $operasionalRiskService,
    ) {}

    public function resequencePemda(IdentifikasiRisikoPemda $dokumen): void
    {
        $remaining = $dokumen->items()->orderBy('urutan', 'asc')->get();
        $tahun = (string) ($dokumen->periode->tahun_mulai ?? date('Y'));
        foreach ($remaining as $idx => $rem) {
            $newNo = $idx + 1;
            $rem->nomor_urut = $newNo;
            $rem->urutan = $newNo;
            $rem->kode_risiko = $this->pemdaRiskService->generateKodeRisiko($tahun, (string) $rem->kategori_risiko, $newNo);
            $rem->saveQuietly();
        }
    }

    public function resequenceOpd(IdentifikasiRisikoOpd $dokumen): void
    {
        $remaining = $dokumen->items()->orderBy('urutan', 'asc')->get();
        $tahun = (string) ($dokumen->periode->tahun_mulai ?? date('Y'));
        $singkatan = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');
        foreach ($remaining as $idx => $rem) {
            $newNo = $idx + 1;
            $rem->nomor_urut = $newNo;
            $rem->urutan = $newNo;
            $rem->kode_risiko = $this->opdRiskService->generateKodeRisiko($tahun, $singkatan, (string) $rem->kategori_risiko, $newNo);
            $rem->saveQuietly();
        }
    }

    public function resequenceOperasional(IdentifikasiRisikoOpdOperasional $dokumen): void
    {
        $remaining = $dokumen->items()->orderBy('urutan', 'asc')->get();
        $tahun = (string) ($dokumen->periode->tahun_mulai ?? date('Y'));
        $singkatan = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');
        foreach ($remaining as $idx => $rem) {
            $newNo = $idx + 1;
            $rem->nomor_urut = $newNo;
            $rem->urutan = $newNo;
            $rem->kode_risiko = $this->operasionalRiskService->generateKodeRisiko($tahun, $singkatan, (string) $rem->kategori_risiko, $newNo);
            $rem->saveQuietly();
        }
    }
}

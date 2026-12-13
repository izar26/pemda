<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;

class KepalaOpdResolver
{
    /**
     * Resolve Kepala OPD name, NIP, and jabatan with a complete fallback chain
     * across saved submission signatures, OPD pegawai/user records, and Risk forms.
     *
     * @return array{nama: ?string, nip: ?string, jabatan: string}
     */
    public function resolve(
        Opd $opd,
        ?PeriodePenilaian $periode = null,
        ?PengajuanPenilaianRisiko $submission = null
    ): array {
        $kepalaUser = $this->findKepalaUser((string) $opd->id);

        $konteks2b = $periode
            ? KonteksPenilaian::where('opd_id', $opd->id)
                ->where('periode_penilaian_id', $periode->id)
                ->first(['nama_kepala', 'nip_kepala', 'jabatan_kepala'])
            : null;

        $konteks2c = $periode
            ? KonteksOperasional::where('opd_id', $opd->id)
                ->where('periode_penilaian_id', $periode->id)
                ->first(['nama_kepala', 'nip_kepala', 'jabatan_kepala'])
            : null;

        $dokumen3b = $periode
            ? IdentifikasiRisikoOpd::where('opd_id', $opd->id)
                ->where('periode_penilaian_id', $periode->id)
                ->first(['nama_kepala_opd', 'nip_kepala_opd', 'jabatan_kepala_opd'])
            : null;

        $dokumen3c = $periode
            ? IdentifikasiRisikoOpdOperasional::where('opd_id', $opd->id)
                ->where('periode_penilaian_id', $periode->id)
                ->first(['nama_kepala_opd', 'nip_kepala_opd', 'jabatan_kepala_opd'])
            : null;

        $nama = $this->firstNonEmpty([
            $submission?->kepala_opd_ttd_nama,
            $submission?->kepalaOpd?->name,
            $kepalaUser?->name,
            $konteks2b?->nama_kepala,
            $konteks2c?->nama_kepala,
            $dokumen3b?->nama_kepala_opd,
            $dokumen3c?->nama_kepala_opd,
            $opd->kepala,
        ]);

        $nip = $this->firstNonEmpty([
            $submission?->kepala_opd_ttd_nip,
            $submission?->kepalaOpd?->nip,
            $kepalaUser?->nip,
            $konteks2b?->nip_kepala,
            $konteks2c?->nip_kepala,
            $dokumen3b?->nip_kepala_opd,
            $dokumen3c?->nip_kepala_opd,
        ]);

        $jabatan = $this->firstNonEmpty([
            $submission?->kepala_opd_ttd_jabatan,
            $konteks2b?->jabatan_kepala,
            $konteks2c?->jabatan_kepala,
        ]) ?? ('Kepala '.$opd->nama);

        return [
            'nama' => $nama,
            'nip' => $nip,
            'jabatan' => $jabatan,
        ];
    }

    public function findKepalaUser(string $opdId): ?User
    {
        $byJabatan = User::where('opd_id', $opdId)
            ->where('jabatan', 'Kepala OPD')
            ->orderByRaw("CASE WHEN nip IS NOT NULL AND TRIM(nip) != '' THEN 0 ELSE 1 END")
            ->first();

        if ($byJabatan) {
            return $byJabatan;
        }

        return User::where('opd_id', $opdId)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Executive', 'Kepala OPD']))
            ->orderByRaw("CASE WHEN nip IS NOT NULL AND TRIM(nip) != '' THEN 0 ELSE 1 END")
            ->first();
    }

    /**
     * @param  array<int, ?string>  $candidates
     */
    private function firstNonEmpty(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}

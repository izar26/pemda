<?php

declare(strict_types=1);

namespace App\Services\Survei;

use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class SurveiContextService
{
    public function resolvePeriode(?string $periodePenilaianId): PeriodePenilaian
    {
        if ($periodePenilaianId !== null && $periodePenilaianId !== '') {
            $periode = PeriodePenilaian::find($periodePenilaianId);

            if (! $periode instanceof PeriodePenilaian) {
                throw ValidationException::withMessages([
                    'periode_penilaian_id' => 'Periode penilaian yang dipilih tidak ditemukan.',
                ]);
            }

            return $periode;
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();

        if (! $active instanceof PeriodePenilaian) {
            throw ValidationException::withMessages([
                'periode_penilaian_id' => 'Belum ada periode penilaian aktif. Silakan aktifkan periode terlebih dahulu.',
            ]);
        }

        return $active;
    }

    public function resolveOpd(?string $opdId, User $user): Opd
    {
        $targetId = $opdId !== null && $opdId !== '' ? $opdId : $user->opd_id;

        if ($targetId === null || $targetId === '') {
            throw ValidationException::withMessages([
                'opd_id' => 'Perangkat daerah (OPD) wajib dipilih.',
            ]);
        }

        if ($user->isRestrictedToOpd() && $user->opd_id !== null && (string) $user->opd_id !== (string) $targetId) {
            throw new AuthorizationException('Anda hanya dapat mengakses data survei perangkat daerah sendiri.');
        }

        $opd = Opd::find($targetId);

        if (! $opd instanceof Opd) {
            throw ValidationException::withMessages([
                'opd_id' => 'Perangkat daerah (OPD) yang dipilih tidak ditemukan.',
            ]);
        }

        return $opd;
    }

    public function canAccessOpd(User $user, Opd $opd): bool
    {
        if ($user->hasRole('Superadmin')) {
            return true;
        }

        return $user->opd_id !== null && (string) $user->opd_id === (string) $opd->id;
    }

    /**
     * @return array{id: string, nama_periode: string, tahun_penilaian: int, status: string, is_expired: bool}
     */
    public function periodePayload(PeriodePenilaian $periode): array
    {
        return [
            'id' => (string) $periode->id,
            'nama_periode' => (string) $periode->nama_periode,
            'tahun_penilaian' => (int) $periode->tahun_penilaian,
            'status' => (string) $periode->status,
            'is_expired' => $periode->isExpired(),
        ];
    }

    /**
     * @return array{id: string, nama: string, kode: string|null}
     */
    public function opdPayload(Opd $opd): array
    {
        return [
            'id' => (string) $opd->id,
            'nama' => (string) $opd->nama,
            'kode' => $opd->kode,
        ];
    }

    public function isPeriodEditable(PeriodePenilaian $periode): bool
    {
        return $periode->status === 'aktif' && ! $periode->isExpired();
    }
}

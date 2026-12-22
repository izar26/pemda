<?php

declare(strict_types=1);

namespace App\Services\Risiko\Monitoring;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Services\Perencanaan\PeriodeActivationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MonitoringScheduleService
{
    public function save(string $id, array $data): PeriodePenilaian
    {
        return DB::transaction(function () use ($id, $data) {
            PeriodeActivationService::lock();
            $period = PeriodePenilaian::lockForUpdate()->findOrFail($id);
            abort_unless($period->status === 'aktif', 409, 'Tahun aktif telah berubah.');
            $year = (string) $period->tahun_penilaian;
            if (isset($data['extended_until'])) {
                if (! $period->monitoring_tanggal_akhir || $data['extended_until'] <= ($period->monitoring_tanggal_perpanjangan ?? $period->monitoring_tanggal_akhir) || substr($data['extended_until'], 0, 4) !== $year) {
                    throw ValidationException::withMessages(['extended_until' => 'Pilih tanggal setelah batas efektif dalam tahun aktif.']);
                }
                $period->monitoring_tanggal_perpanjangan = $data['extended_until'];
                $period->monitoring_alasan_perpanjangan = $data['reason'];
            } else {
                if (substr($data['start'], 0, 4) !== $year || substr($data['end'], 0, 4) !== $year) {
                    throw ValidationException::withMessages(['start' => 'Jadwal harus dalam tahun aktif.']);
                }
                if ($period->monitoring_tanggal_akhir && ($period->monitoring_tanggal_perpanjangan || today()->toDateString() > $period->monitoring_tanggal_akhir || $data['end'] > $period->monitoring_tanggal_akhir)) {
                    throw ValidationException::withMessages(['end' => 'Gunakan perpanjangan dengan alasan untuk menambah waktu.']);
                }
                $period->monitoring_tanggal_mulai = $data['start'];
                $period->monitoring_tanggal_akhir = $data['end'];
            }
            $period->save();

            return $period;
        });
    }
}

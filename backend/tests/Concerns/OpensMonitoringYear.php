<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Perencanaan\PeriodePenilaian;
use Carbon\CarbonInterface;

trait OpensMonitoringYear
{
    protected function openMonitoringYear(PeriodePenilaian $evaluation): PeriodePenilaian
    {
        $year = $evaluation->tahun_penilaian + 1;
        $this->beforeMonitoring = now();
        $this->travelTo(now()->setDate($year, 2, 10));
        $evaluation->update(['status' => 'arsip']);
        $active = PeriodePenilaian::updateOrCreate(['tahun_penilaian' => $year], ['tahun_penilaian' => $year, 'nama_periode' => (string) $year, 'tahun_mulai' => $evaluation->tahun_mulai, 'tahun_akhir' => $evaluation->tahun_akhir, 'tanggal_mulai' => $year.'-01-01', 'tanggal_akhir' => $year.'-01-31', 'status' => 'aktif']);
        $this->withHeader('X-Periode-Id', $active->id);

        return $active;
    }

    private CarbonInterface $beforeMonitoring;

    protected function restorePlanningYear(PeriodePenilaian $evaluation): void
    {
        PeriodePenilaian::where('status', 'aktif')->update(['status' => 'tidak_aktif']);
        $evaluation->update(['status' => 'aktif']);
        $this->travelTo($this->beforeMonitoring);
        $this->withHeader('X-Periode-Id', $evaluation->id);
    }
}

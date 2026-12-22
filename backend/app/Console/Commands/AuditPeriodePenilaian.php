<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Perencanaan\Support\LegacyAuditorMapping;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AuditPeriodePenilaian extends Command
{
    protected $signature = 'periode:audit {--json : Keluarkan laporan JSON}';

    protected $description = 'Periksa rentang RPJMD, identitas tahun dan relasi OPD tanpa mengubah data';

    public function handle(): int
    {
        $periods = DB::table('periode_penilaians')->orderBy('tahun_penilaian')->get();
        $issues = [];
        $cycles = [];
        $years = [];
        $active = $periods->where('status', 'aktif')->count();
        if ($active > 1) {
            $issues[] = 'Lebih dari satu tahun aktif';
        }
        foreach ($periods as $period) {
            $year = (int) $period->tahun_penilaian;
            $start = (int) $period->tahun_mulai;
            $end = (int) $period->tahun_akhir;
            if ($end - $start !== 4 || $year < $start || $year > $end || isset($years[$year])) {
                $issues[] = "Tahun duplikat atau rentang tidak valid: {$period->id}";

                continue;
            }
            $years[$year] = $period->id;
            foreach (range($start, $end) as $number) {
                if (isset($cycles[$number]) && $cycles[$number] !== $start) {
                    $issues[] = "Siklus bertumpuk pada {$number}";
                }
                $cycles[$number] = $start;
            }
        }
        $mapping = LegacyAuditorMapping::preview($periods);
        if ($mapping->issue !== null) {
            $issues[] = 'auditor_opd_assignments: '.$mapping->issue;
        }
        $counts = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $columns = Schema::getColumnListing($table);
            if (! in_array('periode_penilaian_id', $columns, true)) {
                continue;
            }
            $group = ['periode_penilaian_id'];
            if (in_array('opd_id', $columns, true)) {
                $group[] = 'opd_id';
            }
            if ($table === 'pengajuan_penilaian_risikos') {
                $group[] = 'status';
            }
            $counts[$table] = DB::table($table)->select($group)->selectRaw('count(*) as jumlah')->groupBy(...$group)->orderBy('periode_penilaian_id')->get();
            foreach ($counts[$table] as $row) {
                if ($table === 'auditor_opd_assignments' && $row->periode_penilaian_id === null) {
                    continue;
                }
                if (! in_array($row->periode_penilaian_id, $years, true)) {
                    $issues[] = "{$table}: referensi kosong atau tidak ditemukan. Periksa pemetaan sebelum migrasi.";
                }
            }
        }
        $report = [
            'years' => $years,
            'active_count' => $active,
            'missing_years' => array_keys(array_diff_key($cycles, $years)),
            'auditor_mapping' => [
                'unassigned' => $mapping->unassigned,
                'to_map' => $mapping->periodId !== null ? $mapping->unassigned : 0,
                'target_year' => $mapping->year,
                'target_id' => $mapping->periodId,
            ],
            'issues' => array_values(array_unique($issues)),
            'counts' => $counts,
        ];
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));
        } else {
            $this->info(count($years)." tahun, {$active} aktif. Tahun belum terbentuk: ".implode(', ', $report['missing_years']));
            if ($mapping->periodId !== null) {
                $this->info("Simulasi: {$mapping->unassigned} penugasan auditor tanpa tahun akan dipetakan ke {$mapping->year} saat migrasi.");
            } elseif ($mapping->unassigned > 0) {
                $this->warn("Pemetaan otomatis diblokir. Periksa {$mapping->unassigned} penugasan auditor tanpa tahun.");
            }
            foreach ($counts as $table => $rows) {
                $this->line($table.': '.$rows->sum('jumlah'));
            }
            foreach ($report['issues'] as $issue) {
                $this->error($issue);
            }
        }

        return $issues ? self::FAILURE : self::SUCCESS;
    }
}

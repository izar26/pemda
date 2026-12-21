<?php

declare(strict_types=1);

namespace App\Services\Perencanaan\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final readonly class LegacyAuditorMapping
{
    private function __construct(
        public int $unassigned,
        public ?string $periodId = null,
        public ?int $year = null,
        public ?string $issue = null,
    ) {}

    public static function preview(Collection $periods): self
    {
        $query = DB::table('auditor_opd_assignments')->whereNull('periode_penilaian_id');
        $count = $query->count();
        if ($count === 0) {
            return new self(0);
        }

        // The old schema allowed only one assignment per OPD, irrespective of year.
        if (! Schema::hasIndex('auditor_opd_assignments', 'auditor_opd_assignments_opd_id_unique')) {
            return new self($count, issue: 'Penugasan tanpa tahun pada skema tahunan harus diperiksa manual.');
        }

        $period = $periods->first();
        if ($periods->count() !== 1 || $period->status !== 'aktif') {
            return new self($count, issue: 'Penugasan tanpa tahun memerlukan tepat satu tahun tersimpan yang aktif.');
        }

        $year = (int) $period->tahun_penilaian;
        if ($period->tahun_akhir - $period->tahun_mulai !== 4 || $year < $period->tahun_mulai || $year > $period->tahun_akhir) {
            return new self($count, issue: 'Rentang RPJMD tidak valid untuk pemetaan penugasan tanpa tahun.');
        }

        $conflicts = $query->where(function ($dates) use ($year) {
            $dates->whereYear('tanggal_mulai', '!=', $year)
                ->orWhereYear('tanggal_selesai', '!=', $year)
                ->orWhereColumn('tanggal_selesai', '<', 'tanggal_mulai');
        })->count();
        if ($conflicts > 0) {
            return new self($count, issue: "$conflicts penugasan tanpa tahun memiliki tanggal terbalik atau di luar $year.");
        }

        return new self($count, $period->id, $year);
    }

    public function apply(): void
    {
        if ($this->issue !== null) {
            throw new RuntimeException($this->issue.' Jalankan php artisan periode:audit.');
        }
        if ($this->periodId === null) {
            return;
        }

        $updated = DB::table('auditor_opd_assignments')->whereNull('periode_penilaian_id')
            ->update(['periode_penilaian_id' => $this->periodId]);
        if ($updated !== $this->unassigned) {
            throw new RuntimeException('Jumlah penugasan berubah. Jalankan ulang periode:audit.');
        }
    }
}

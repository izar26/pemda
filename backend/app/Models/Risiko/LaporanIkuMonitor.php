<?php

declare(strict_types=1);

namespace App\Models\Risiko;

use App\Models\Concerns\HasUuid7;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaporanIkuMonitor extends Model
{
    use Auditable, HasFactory, HasUuid7;

    public string $auditModule = 'Laporan IKU';

    protected $table = 'laporan_iku_monitors';

    protected $fillable = [
        'periode_penilaian_id',
        'opd_id',
        'triwulan',
        'penanggung_jawab',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'triwulan' => 'integer',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenilaian::class, 'periode_penilaian_id');
    }

    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class, 'opd_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LaporanIkuItem::class, 'laporan_iku_monitor_id')->orderBy('urutan', 'asc');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

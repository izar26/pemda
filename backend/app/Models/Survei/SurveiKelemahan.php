<?php

declare(strict_types=1);

namespace App\Models\Survei;

use App\Models\Concerns\HasUuid7;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurveiKelemahan extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'survei_kelemahans';

    protected $fillable = [
        'periode_penilaian_id',
        'opd_id',
        'master_urusan_pemerintahan_id',
        'created_by',
        'updated_by',
    ];

    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenilaian::class, 'periode_penilaian_id');
    }

    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class, 'opd_id');
    }

    public function urusanPemerintahan(): BelongsTo
    {
        return $this->belongsTo(MasterUrusanPemerintahan::class, 'master_urusan_pemerintahan_id');
    }

    public function sumbers(): HasMany
    {
        return $this->hasMany(SurveiKelemahanSumber::class, 'survei_kelemahan_id')->orderBy('urutan');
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

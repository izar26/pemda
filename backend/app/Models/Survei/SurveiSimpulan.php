<?php

declare(strict_types=1);

namespace App\Models\Survei;

use App\Models\Concerns\HasUuid7;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurveiSimpulan extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'survei_simpulans';

    protected $fillable = [
        'periode_penilaian_id',
        'opd_id',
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

    public function items(): HasMany
    {
        return $this->hasMany(SurveiSimpulanItem::class, 'survei_simpulan_id')->orderBy('urutan');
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

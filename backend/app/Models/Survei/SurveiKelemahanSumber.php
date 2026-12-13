<?php

declare(strict_types=1);

namespace App\Models\Survei;

use App\Models\Concerns\HasUuid7;
use App\Models\Master\MasterSumberData;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurveiKelemahanSumber extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'survei_kelemahan_sumbers';

    protected $fillable = [
        'survei_kelemahan_id',
        'master_sumber_data_id',
        'nama_sumber',
        'urutan',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function kelemahan(): BelongsTo
    {
        return $this->belongsTo(SurveiKelemahan::class, 'survei_kelemahan_id');
    }

    public function sumberData(): BelongsTo
    {
        return $this->belongsTo(MasterSumberData::class, 'master_sumber_data_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SurveiKelemahanItem::class, 'survei_kelemahan_sumber_id')->orderBy('urutan');
    }
}

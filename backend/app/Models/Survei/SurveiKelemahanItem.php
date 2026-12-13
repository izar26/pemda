<?php

declare(strict_types=1);

namespace App\Models\Survei;

use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiKelemahanItem extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'survei_kelemahan_items';

    protected $fillable = [
        'survei_kelemahan_sumber_id',
        'uraian_kelemahan',
        'klasifikasi_sub_unsur',
        'urutan',
    ];

    protected $casts = [
        'klasifikasi_sub_unsur' => 'array',
        'urutan' => 'integer',
    ];

    public function sumber(): BelongsTo
    {
        return $this->belongsTo(SurveiKelemahanSumber::class, 'survei_kelemahan_sumber_id');
    }
}

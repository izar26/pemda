<?php

declare(strict_types=1);

namespace App\Models\Survei;

use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiSimpulanItem extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'survei_simpulan_items';

    protected $fillable = [
        'survei_simpulan_id',
        'sub_unsur',
        'urutan',
        'hasil_reviu_dokumen',
        'uraian_reviu_dokumen',
        'hasil_survei_persepsi',
        'uraian_survei_persepsi',
        'simpulan',
        'penjelasan',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function simpulan(): BelongsTo
    {
        return $this->belongsTo(SurveiSimpulan::class, 'survei_simpulan_id');
    }
}

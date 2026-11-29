<?php

declare(strict_types=1);

namespace App\Models\Risiko;

use App\Models\Perencanaan\TujuanIndikator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KonteksPenilaianTujuanIndikator extends Model
{
    protected $table = 'konteks_penilaian_tujuan_indikators';

    public $incrementing = false;

    protected $fillable = [
        'konteks_penilaian_id',
        'tujuan_indikator_id',
        'urutan',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function konteks(): BelongsTo
    {
        return $this->belongsTo(KonteksPenilaian::class, 'konteks_penilaian_id');
    }

    public function tujuanIndikator(): BelongsTo
    {
        return $this->belongsTo(TujuanIndikator::class, 'tujuan_indikator_id');
    }
}

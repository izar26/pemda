<?php

declare(strict_types=1);

namespace App\Models\Risiko;

use App\Models\Concerns\HasUuid7;
use App\Models\Perencanaan\IndikatorPenilaian;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaporanIkuItem extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'laporan_iku_items';

    protected $fillable = [
        'laporan_iku_monitor_id',
        'indikator_penilaian_id',
        'urutan',
        'realisasi',
        'capaian_persen',
        'status_capaian',
        'hambatan',
        'risk_source_type',
        'risiko_opd_item_id',
        'risiko_operasional_item_id',
        'risiko_teridentifikasi',
        'keterjadian_risiko',
        'uraian_keterjadian',
        'dampak_iku',
        'pengendalian_dilaksanakan',
        'rencana_tindak_lanjut',
        'pic_batas_waktu',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'capaian_persen' => 'float',
    ];

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(LaporanIkuMonitor::class, 'laporan_iku_monitor_id');
    }

    public function indikator(): BelongsTo
    {
        return $this->belongsTo(IndikatorPenilaian::class, 'indikator_penilaian_id');
    }

    public function risikoOpdItem(): BelongsTo
    {
        return $this->belongsTo(IdentifikasiRisikoOpdItem::class, 'risiko_opd_item_id');
    }

    public function risikoOperasionalItem(): BelongsTo
    {
        return $this->belongsTo(IdentifikasiRisikoOpdOperasionalItem::class, 'risiko_operasional_item_id');
    }
}

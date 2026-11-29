<?php

declare(strict_types=1);

namespace App\Models\Perencanaan;

use App\Models\Concerns\HasUuid7;
use App\Models\Opd;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\User;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TujuanIndikator extends Model
{
    use Auditable, HasFactory, HasUuid7;

    protected $table = 'tujuan_indikators';

    public string $auditModule = 'Perencanaan Kinerja';

    protected $fillable = [
        'periode_penilaian_id',
        'opd_id',
        'tujuan_penilaian_id',
        'indikator',
        'target',
        'satuan',
        'urutan',
        'created_by',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    /**
     * @return BelongsTo<PeriodePenilaian, self>
     */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(PeriodePenilaian::class, 'periode_penilaian_id');
    }

    /**
     * @return BelongsTo<Opd, self>
     */
    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class, 'opd_id');
    }

    /**
     * @return BelongsTo<TujuanPenilaian, self>
     */
    public function tujuan(): BelongsTo
    {
        return $this->belongsTo(TujuanPenilaian::class, 'tujuan_penilaian_id');
    }

    /**
     * @return BelongsTo<User, self>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<KonteksPenilaian, self>
     */
    public function konteksPenilaians(): BelongsToMany
    {
        return $this->belongsToMany(
            KonteksPenilaian::class,
            'konteks_penilaian_tujuan_indikators',
            'tujuan_indikator_id',
            'konteks_penilaian_id'
        )->withPivot(['urutan'])->withTimestamps();
    }
}

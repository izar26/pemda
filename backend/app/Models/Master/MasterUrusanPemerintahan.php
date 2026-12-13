<?php

declare(strict_types=1);

namespace App\Models\Master;

use App\Models\Concerns\HasUuid7;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Survei\SurveiKelemahan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterUrusanPemerintahan extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'master_urusan_pemerintahans';

    protected $fillable = [
        'kode',
        'nama',
        'is_active',
        'urutan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    /**
     * @return HasMany<IdentifikasiRisikoOpd, $this>
     */
    public function identifikasiRisikoOpds(): HasMany
    {
        return $this->hasMany(IdentifikasiRisikoOpd::class, 'master_urusan_pemerintahan_id');
    }

    /**
     * @return HasMany<IdentifikasiRisikoOpdOperasional, $this>
     */
    public function identifikasiRisikoOperasionals(): HasMany
    {
        return $this->hasMany(IdentifikasiRisikoOpdOperasional::class, 'master_urusan_pemerintahan_id');
    }

    /**
     * @return HasMany<SurveiKelemahan, $this>
     */
    public function surveiKelemahans(): HasMany
    {
        return $this->hasMany(SurveiKelemahan::class, 'master_urusan_pemerintahan_id');
    }
}

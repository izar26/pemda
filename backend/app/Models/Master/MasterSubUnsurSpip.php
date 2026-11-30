<?php

declare(strict_types=1);

namespace App\Models\Master;

use App\Models\Concerns\HasUuid7;
use App\Models\Risiko\AnalisisRisiko;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterSubUnsurSpip extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'master_sub_unsur_spips';

    protected $fillable = [
        'unsur_spip_id',
        'nama',
        'is_active',
        'urutan',
    ];

    protected $casts = [
        'unsur_spip_id' => 'string',
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    public function unsur(): BelongsTo
    {
        return $this->belongsTo(MasterUnsurSpip::class, 'unsur_spip_id');
    }

    public function analisisRisikos(): HasMany
    {
        return $this->hasMany(AnalisisRisiko::class, 'sub_unsur_spip_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Models\Survei;

use App\Models\Concerns\HasUuid7;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveiCeeJawaban extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'survei_cee_jawabans';

    protected $fillable = [
        'survei_cee_id',
        'nomor',
        'r1',
        'r2',
        'r3',
        'r4',
        'r5',
        'r6',
        'modus',
        'hasil',
    ];

    protected $casts = [
        'nomor' => 'integer',
        'r1' => 'integer',
        'r2' => 'integer',
        'r3' => 'integer',
        'r4' => 'integer',
        'r5' => 'integer',
        'r6' => 'integer',
        'modus' => 'integer',
    ];

    public function cee(): BelongsTo
    {
        return $this->belongsTo(SurveiCee::class, 'survei_cee_id');
    }

    /**
     * @return list<int|null>
     */
    public function scores(): array
    {
        return [$this->r1, $this->r2, $this->r3, $this->r4, $this->r5, $this->r6];
    }
}

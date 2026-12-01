<?php

declare(strict_types=1);

namespace App\Models\Master;

use App\Models\Concerns\HasUuid7;
use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MasterPenyebabRisiko extends Model
{
    use HasFactory, HasUuid7;

    protected $table = 'master_penyebab_risikos';

    protected $fillable = [
        'nama',
        'is_active',
        'urutan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    /**
     * @return list<string>
     */
    public static function activeNames(): array
    {
        return static::query()
            ->where('is_active', true)
            ->orderBy('urutan')
            ->orderBy('nama')
            ->pluck('nama')
            ->map(fn ($nama): string => (string) $nama)
            ->values()
            ->all();
    }

    /**
     * Validation rule allowing active master names or an unchanged historical value on edit.
     *
     * @return array<int, mixed>
     */
    public static function validationRule(?string $existingValue = null): array
    {
        return [
            'nullable',
            'string',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail) use ($existingValue): void {
                if (! is_string($value) || trim($value) === '') {
                    return;
                }

                if ($existingValue !== null && $value === $existingValue) {
                    return;
                }

                $exists = static::query()
                    ->where('nama', $value)
                    ->where('is_active', true)
                    ->exists();

                if (! $exists) {
                    $fail("Pilihan {$attribute} tidak ditemukan atau tidak aktif di Master Sumber / Penyebab Risiko.");
                }
            },
        ];
    }
}

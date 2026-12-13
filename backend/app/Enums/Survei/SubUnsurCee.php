<?php

declare(strict_types=1);

namespace App\Enums\Survei;

use App\Models\Master\MasterSubUnsurSpip;
use Illuminate\Database\Eloquent\Model;

enum SubUnsurCee: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';
    case E = 'E';
    case F = 'F';
    case G = 'G';
    case H = 'H';

    public function label(): string
    {
        return match ($this) {
            self::A => 'Penegakan Integritas dan Nilai Etika',
            self::B => 'Komitmen terhadap Kompetensi',
            self::C => 'Kepemimpinan yang Kondusif',
            self::D => 'Struktur Organisasi Sesuai Kebutuhan',
            self::E => 'Pendelegasian Wewenang dan Tanggung Jawab yang Tepat',
            self::F => 'Penyusunan dan Penerapan Kebijakan yang Sehat tentang Pembinaan SDM',
            self::G => 'Perwujudan Peran APIP yang Efektif',
            self::H => 'Hubungan Kerja yang Baik dengan Instansi Pemerintah Terkait',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function resolvedLabels(): array
    {
        $masterNames = [];
        if (Model::getConnectionResolver() !== null) {
            $masterNames = MasterSubUnsurSpip::query()
                ->where('is_active', true)
                ->whereHas('unsur', static fn ($q) => $q->where('nomor', '1'))
                ->orderBy('urutan')
                ->orderBy('id')
                ->pluck('nama')
                ->values()
                ->all();
        }

        $labels = [];
        foreach (self::cases() as $index => $case) {
            $masterName = $masterNames[$index] ?? null;
            $labels[$case->value] = is_string($masterName) && trim($masterName) !== ''
                ? trim($masterName)
                : $case->label();
        }

        return $labels;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        $labels = self::resolvedLabels();

        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $labels[$case->value] ?? $case->label(),
            ],
            self::cases()
        );
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}

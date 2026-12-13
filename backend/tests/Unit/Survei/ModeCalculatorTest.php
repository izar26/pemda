<?php

declare(strict_types=1);

namespace Tests\Unit\Survei;

use App\Support\Survei\ModeCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ModeCalculatorTest extends TestCase
{
    /**
     * @param  list<int|null>  $values
     */
    #[DataProvider('modeCases')]
    public function test_menghitung_modus_sesuai_perilaku_excel(array $values, ?int $expected): void
    {
        $this->assertSame($expected, ModeCalculator::calculate($values));
    }

    /**
     * @return array<string, array{list<int|null>, int|null}>
     */
    public static function modeCases(): array
    {
        return [
            'modus tunggal' => [[3, 4, 3, 3, 2, 3], 3],
            'seri memilih nilai pertama yang muncul' => [[3, 2, 2, 3, 3, 2], 3],
            'seri lain tetap nilai pertama' => [[2, 2, 3, 3, 3, 2], 2],
            'nilai dengan frekuensi tertinggi dipilih walau muncul belakangan' => [[4, 1, 2, 3, 2, 1], 1],
            'mengabaikan nilai kosong' => [[null, null, 2, 2, null, 3], 2],
            'tanpa nilai' => [[null, null, null, null, null, null], null],
        ];
    }

    public function test_modus_hanya_dihitung_saat_semua_kolom_terisi(): void
    {
        $this->assertNull(ModeCalculator::calculateComplete([3, 3, 3, null, 3, 3]));
        $this->assertSame(3, ModeCalculator::calculateComplete([3, 3, 3, 3, 3, 3]));
    }
}

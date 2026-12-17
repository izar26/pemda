<?php

declare(strict_types=1);

namespace Tests\Unit\Survei;

use App\Support\Survei\CeeHasilCalculator;
use App\Support\Survei\CeeKuesioner;
use PHPUnit\Framework\TestCase;

class CeeKuesionerTest extends TestCase
{
    public function test_instrumen_berisi_37_pertanyaan_dalam_8_sub_unsur(): void
    {
        $this->assertCount(37, CeeKuesioner::items());
        $this->assertCount(8, CeeKuesioner::grouped());
    }

    public function test_instrumen_dan_ringkasan_memakai_label_master_dan_cadangan_yang_sama(): void
    {
        $labels = ['A' => 'Label dari master'];
        $groups = CeeKuesioner::grouped($labels);
        $summary = CeeHasilCalculator::summary([], $labels);

        $this->assertSame($labels['A'], $groups[0]['label']);
        $this->assertSame(CeeKuesioner::grouped()[1]['label'], $groups[1]['label']);
        $this->assertSame(array_column($groups, 'label', 'kode'), array_column($summary, 'label', 'kode'));
    }

    public function test_jumlah_pertanyaan_per_sub_unsur_sesuai_instrumen(): void
    {
        $expected = [
            'A' => 4,
            'B' => 4,
            'C' => 8,
            'D' => 4,
            'E' => 3,
            'F' => 7,
            'G' => 5,
            'H' => 2,
        ];

        $actual = array_map(
            static fn (array $questions): int => count($questions),
            CeeKuesioner::subUnsurQuestionNumbers()
        );

        $this->assertSame($expected, $actual);
    }

    public function test_nomor_pertanyaan_berurutan_tanpa_duplikat(): void
    {
        $this->assertSame(range(1, 37), CeeKuesioner::nomorList());
    }
}

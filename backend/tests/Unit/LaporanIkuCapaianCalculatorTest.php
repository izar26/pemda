<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Risiko\LaporanIku\LaporanIkuCapaianCalculator;
use PHPUnit\Framework\TestCase;

class LaporanIkuCapaianCalculatorTest extends TestCase
{
    public function test_parses_indonesian_and_international_numeric_formats(): void
    {
        $calculator = new LaporanIkuCapaianCalculator;

        $this->assertSame(85.5, $calculator->parseNumeric('85,5%'));
        $this->assertSame(1250.75, $calculator->parseNumeric('1.250,75'));
        $this->assertSame(1250.75, $calculator->parseNumeric('1,250.75'));
        $this->assertSame(100.0, $calculator->parseNumeric(' 100 % '));
        $this->assertNull($calculator->parseNumeric(null));
        $this->assertNull($calculator->parseNumeric('tidak terukur'));
    }

    public function test_computes_capaian_and_status_from_target_and_realisasi(): void
    {
        $calculator = new LaporanIkuCapaianCalculator;

        [$capaianTercapai, $statusTercapai] = $calculator->computeCapaianAndStatus('80%', '84%', null, null);
        $this->assertSame(105.0, $capaianTercapai);
        $this->assertSame('Tercapai', $statusTercapai);

        [$capaianBelum, $statusBelum] = $calculator->computeCapaianAndStatus('100', '75', null, null);
        $this->assertSame(75.0, $capaianBelum);
        $this->assertSame('Belum Tercapai', $statusBelum);

        [$capaianManual, $statusManual] = $calculator->computeCapaianAndStatus('kualitatif', 'baik', 92.345, null);
        $this->assertSame(92.35, $capaianManual);
        $this->assertSame('Belum Tercapai', $statusManual);
    }
}

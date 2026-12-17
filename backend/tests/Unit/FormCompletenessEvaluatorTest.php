<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\Risiko\RiskFormCompleteness;
use App\Services\Risiko\ProgresOpd\FormCompletenessEvaluator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormCompletenessEvaluatorTest extends TestCase
{
    public static function scenarios(): iterable
    {
        yield '4 belum lengkap' => [[4 => false], [4 => false, 5 => false, 6 => false, 7 => false, 8 => false]];
        yield '6 belum lengkap' => [[4 => true, 6 => false], [4 => true, 5 => true, 6 => false, 7 => false, 8 => false]];
        yield '8 tetap diperiksa' => [[4 => true, 6 => true, 8 => false], [4 => true, 5 => true, 6 => true, 7 => true, 8 => false]];
        yield 'tanpa prasyarat dan form baru' => [['3c' => true, 5 => false, 7 => true, 'baru' => true], ['3c' => true, 5 => false, 7 => true, 'baru' => true]];
    }

    #[DataProvider('scenarios')]
    public function test_evaluates_only_required_handlers(array $calls, array $expected): void
    {
        $handlers = [];
        foreach (array_keys($expected) as $code) {
            $handler = $this->createMock(RiskFormCompleteness::class);
            if (array_key_exists($code, $calls)) {
                $handler->expects($this->once())->method('isComplete')
                    ->with('opd-a', 'periode-b')->willReturn($calls[$code]);
            } else {
                $handler->expects($this->never())->method('isComplete');
            }
            $handlers[$code] = $handler;
        }

        $evaluator = new FormCompletenessEvaluator;
        $this->assertSame($expected, $evaluator->evaluate($handlers, 'opd-a', 'periode-b'));
    }
}

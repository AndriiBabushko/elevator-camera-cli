<?php
declare(strict_types=1);

require __DIR__ . '/src/Domain.php';

use LiftCounter\Evaluator;
use LiftCounter\ExampleScenarios;
use LiftCounter\Scenario;
use LiftCounter\Rule;

function assertSame(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            $msg . " | expected=" . var_export($expected, true) . " actual=" . var_export($actual, true)
        );
    }
}

function assertThrows(callable $fn, string $msg): void
{
    try {
        $fn();
    } catch (Throwable $_e) {
        return;
    }

    throw new RuntimeException("Expected exception not thrown: {$msg}");
}

$evaluator = new Evaluator();

/** A–F scenario */
$scenario = ExampleScenarios::afScenario();

$result = $evaluator->evaluate($scenario, [
    'A' => 0,
    'B' => 10,
    'C' => 10,
    'D' => 10,
    'E' => 10,
    'F' => 2,
]);
assertSame(true,  $result->counted['A'], 'A counted');
assertSame(false, $result->counted['B'], 'B not counted');
assertSame(false, $result->counted['C'], 'C not counted');
assertSame(false, $result->counted['D'], 'D not counted');
assertSame(false, $result->counted['E'], 'E not counted');
assertSame(true,  $result->counted['F'], 'F counted');
assertSame(2, $result->total, 'Total is A+F');

$result = $evaluator->evaluate($scenario, [
    'A' => 3,
    'B' => 2,
    'C' => 7,
    'D' => 1,
    'E' => 9,
    'F' => 4,
]);
assertSame(true, $result->counted['B'], 'B counted');
assertSame(true, $result->counted['C'], 'C counted');
assertSame(true, $result->counted['D'], 'D counted');
assertSame(true, $result->counted['E'], 'E counted');
assertSame(3 + 2 + 7 + 1 + 9 + 4, $result->total, 'Total sums counted cameras');

/** Door/room */
$scenario2 = ExampleScenarios::simpleDoorRoom();

$result = $evaluator->evaluate($scenario2, ['DOOR' => 4, 'ROOM' => 100]);
assertSame(4, $result->total, 'ROOM ignored');

$result = $evaluator->evaluate($scenario2, ['DOOR' => 5, 'ROOM' => 7]);
assertSame(12, $result->total, 'ROOM included');

/** Cycle detection */
$cycle = new Scenario([
    'A' => Rule::isCounted('B'),
    'B' => Rule::isCounted('A'),
]);

assertThrows(
    fn (): \LiftCounter\Result => $evaluator->evaluate($cycle, ['A' => 1, 'B' => 1]),
    'Cycle must throw'
);

echo "All tests passed.\n";

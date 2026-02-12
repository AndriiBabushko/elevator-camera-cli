<?php
declare(strict_types=1);

require __DIR__ . '/src/Domain.php';

use LiftCounter\Evaluator;
use LiftCounter\ExampleScenarios;

function readInt(string $prompt): int
{
    while (true) {
        $line = readline($prompt);

        if ($line === false) {
            return 0;
        }

        $line = trim($line);
        if ($line === '') {
            return 0;
        }

        if (!preg_match('/^-?\d+$/', $line)) {
            echo "Please enter an integer.\n";
            continue;
        }

        $value = (int)$line;
        if ($value < 0) {
            echo "Please enter a non-negative integer.\n";
            continue;
        }

        return $value;
    }
}

$scenarios = ExampleScenarios::all();

$name = $argv[1] ?? 'af';
if (!array_key_exists($name, $scenarios)) {
    echo "Unknown scenario '{$name}'. Available:\n";

    foreach (array_keys($scenarios) as $key) {
        echo "  - {$key}\n";
    }

    exit(1);
}

$scenario = $scenarios[$name];

echo "Scenario: {$name}\n";
echo "Enter people count for each camera (blank = 0)\n\n";

$counts = [];
foreach ($scenario->cameraIds() as $cameraId) {
    $counts[$cameraId] = readInt("{$cameraId}: ");
}

$evaluator = new Evaluator();
$result = $evaluator->evaluate($scenario, $counts);

echo "\n--- Result ---\n";
echo "Total Waiting: {$result->total}\n\n";
echo "Per camera:\n";

foreach ($scenario->cameraIds() as $cameraId) {
    $c = $counts[$cameraId] ?? 0;
    $active = ($result->counted[$cameraId] ?? false) ? 'Counted' : 'Ignored';
    echo "  {$cameraId}: {$c} -> {$active}\n";
}

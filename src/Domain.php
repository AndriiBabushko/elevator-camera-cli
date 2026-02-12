<?php
declare(strict_types=1);

namespace LiftCounter;

final class Scenario
{
    /** @var array<string,RuleExpr> cameraId => rule that decides whether this camera is counted */
    private array $rulesByCamera;

    /** @param array<string,RuleExpr> $rulesByCamera */
    public function __construct(array $rulesByCamera)
    {
        if ($rulesByCamera === []) {
            throw new \InvalidArgumentException('Scenario must contain at least one camera.');
        }

        foreach ($rulesByCamera as $id => $_rule) {
            if ($id === '') {
                throw new \InvalidArgumentException('Camera id must be a non-empty string.');
            }
        }

        $this->rulesByCamera = $rulesByCamera;
    }

    /** @return list<string> */
    public function cameraIds(): array
    {
        $ids = array_keys($this->rulesByCamera);
        sort($ids);
        return $ids;
    }

    public function ruleFor(string $cameraId): RuleExpr
    {
        if (!array_key_exists($cameraId, $this->rulesByCamera)) {
            throw new \InvalidArgumentException("Unknown camera id: {$cameraId}");
        }

        return $this->rulesByCamera[$cameraId];
    }
}

final class Result
{
    /** @var array<string,bool> cameraId => counted */
    public array $counted;

    public int $total;

    /** @param array<string,bool> $counted */
    public function __construct(array $counted, int $total)
    {
        $this->counted = $counted;
        $this->total = $total;
    }
}

final class Evaluator
{
    /**
     * Evaluates is counted per camera using DFS with memoization
     * Detects invalid circular dependencies via a stack set
     *
     * @param array<string,int> $counts cameraId => people seen
     */
    public function evaluate(Scenario $scenario, array $counts): Result
    {
        /** @var array<string,bool> */
        $memo = [];

        /** @var array<string,true> */
        $visiting = [];

        $isCounted = function (string $cameraId) use (
            &$isCounted,
            &$memo,
            &$visiting,
            $scenario,
            $counts
        ): bool {
            if (array_key_exists($cameraId, $memo)) {
                return $memo[$cameraId];
            }

            if (array_key_exists($cameraId, $visiting)) {
                throw new \RuntimeException("Cycle detected while evaluating camera '{$cameraId}'.");
            }

            $visiting[$cameraId] = true;

            $ctx = new Context(
                $counts,
                fn (string $id): bool => $isCounted($id)
            );

            $value = $scenario->ruleFor($cameraId)->eval($ctx);

            unset($visiting[$cameraId]);
            $memo[$cameraId] = $value;

            return $value;
        };

        $counted = [];
        $total = 0;

        foreach ($scenario->cameraIds() as $cameraId) {
            $active = $isCounted($cameraId);
            $counted[$cameraId] = $active;

            if ($active) {
                $total += $this->getCount($counts, $cameraId);
            }
        }

        return new Result($counted, $total);
    }

    /** Missing counts are treated as 0 */
    private function getCount(array $counts, string $cameraId): int
    {
        return array_key_exists($cameraId, $counts) ? $counts[$cameraId] : 0;
    }
}

final class Context
{
    /** @var array<string,int> */
    private array $counts;

    /** @var callable(string):bool */
    private $isCountedFn;

    /** @param array<string,int> $counts */
    public function __construct(array $counts, callable $isCountedFn)
    {
        $this->counts = $counts;
        $this->isCountedFn = $isCountedFn;
    }

    /** Raw camera count */
    public function countOf(string $cameraId): int
    {
        return array_key_exists($cameraId, $this->counts) ? $this->counts[$cameraId] : 0;
    }

    /** Recursive access to other cameras counted state */
    public function isCounted(string $cameraId): bool
    {
        $fn = $this->isCountedFn;
        return $fn($cameraId);
    }
}

interface RuleExpr
{
    public function eval(Context $ctx): bool;

    /** @return list<string> referenced camera ids */
    public function deps(): array;
}

final class Rule
{
    public static function always(): RuleExpr
    {
        return new AlwaysRule();
    }

    public static function countAtLeast(string $cameraId, int $min): RuleExpr
    {
        if ($min < 0) {
            throw new \InvalidArgumentException('min must be >= 0');
        }
        return new CountAtLeastRule($cameraId, $min);
    }

    public static function isCounted(string $cameraId): RuleExpr
    {
        return new IsCountedRule($cameraId);
    }

    public static function allOf(RuleExpr ...$rules): RuleExpr
    {
        return new AllOfRule($rules);
    }

    public static function anyOf(RuleExpr ...$rules): RuleExpr
    {
        return new AnyOfRule($rules);
    }
}

final class AlwaysRule implements RuleExpr
{
    public function eval(Context $ctx): bool
    {
        return true;
    }

    public function deps(): array
    {
        return [];
    }
}

final class CountAtLeastRule implements RuleExpr
{
    private string $cameraId;
    private int $min;

    public function __construct(string $cameraId, int $min)
    {
        $this->cameraId = $cameraId;
        $this->min = $min;
    }

    public function eval(Context $ctx): bool
    {
        return $ctx->countOf($this->cameraId) >= $this->min;
    }

    public function deps(): array
    {
        return [$this->cameraId];
    }
}

final class IsCountedRule implements RuleExpr
{
    private string $cameraId;

    public function __construct(string $cameraId)
    {
        $this->cameraId = $cameraId;
    }

    public function eval(Context $ctx): bool
    {
        return $ctx->isCounted($this->cameraId);
    }

    public function deps(): array
    {
        return [$this->cameraId];
    }
}

final class AllOfRule implements RuleExpr
{
    /** @var list<RuleExpr> */
    private array $rules;

    /** @param list<RuleExpr> $rules */
    public function __construct(array $rules)
    {
        $this->rules = $rules;
    }

    public function eval(Context $ctx): bool
    {
        foreach ($this->rules as $rule) {
            if (!$rule->eval($ctx)) {
                return false; // AND
            }
        }
        return true;
    }

    public function deps(): array
    {
        $deps = [];
        foreach ($this->rules as $rule) {
            foreach ($rule->deps() as $d) {
                $deps[] = $d;
            }
        }
        return array_values(array_unique($deps));
    }
}

final class AnyOfRule implements RuleExpr
{
    /** @var list<RuleExpr> */
    private array $rules;

    /** @param list<RuleExpr> $rules */
    public function __construct(array $rules)
    {
        $this->rules = $rules;
    }

    public function eval(Context $ctx): bool
    {
        foreach ($this->rules as $rule) {
            if ($rule->eval($ctx)) {
                return true; // OR
            }
        }
        return false;
    }

    public function deps(): array
    {
        $deps = [];
        foreach ($this->rules as $rule) {
            foreach ($rule->deps() as $d) {
                $deps[] = $d;
            }
        }
        return array_values(array_unique($deps));
    }
}

final class ExampleScenarios
{
    public static function afScenario(): Scenario
    {
        return new Scenario([
            'A' => Rule::always(),
            'B' => Rule::countAtLeast('A', 1),
            'C' => Rule::countAtLeast('A', 3),
            'D' => Rule::countAtLeast('A', 3),
            'E' => Rule::allOf(
                Rule::isCounted('B'),
                Rule::countAtLeast('B', 2),
            ),
            'F' => Rule::always(),
        ]);
    }

    public static function simpleDoorRoom(): Scenario
    {
        return new Scenario([
            'DOOR' => Rule::always(),
            'ROOM' => Rule::countAtLeast('DOOR', 5),
        ]);
    }

    /** @return array<string,Scenario> */
    public static function all(): array
    {
        return [
            'af' => self::afScenario(),
            'simple' => self::simpleDoorRoom(),
        ];
    }
}

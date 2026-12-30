<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin;

use Closure;
use KrubiK\Filters\Base\Filter;

/**
 * ExpressionFilter — Compiled Boolean Expression Filter
 *
 * Holds a pre-compiled Closure produced by the LogicalExpression chip.
 * Extremely lightweight, readonly, and optimised for the hot path.
 *
 * Ultra-DX + Ultra-Performance:
 *  - Stores the original expression for debugging / __toString / logging
 *  - isPure() always true (compiled expressions are pure by construction)
 *  - Zero reflection or extra indirection at invocation time
 *  - Designed for long-running processes (Octane / Swoole / RoadRunner)
 *  - ⚡ Injects propagation: leaf filters inside the expression may surface
 *    named injects (via `Result::ok([...])` or plain assoc arrays); when they
 *    do, this filter returns the merged `array<string, mixed>` instead of
 *    plain `true`. Fully backward-compatible — legacy 2-arg evaluators are
 *    silently tolerated (PHP ignores the extra reference argument).
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class ExpressionFilter extends Filter
{
    private function __construct(
        private readonly Closure $evaluator,
        private readonly string $sourceExpr,
    ) {}

    public static function make(Closure $evaluator, string $sourceExpr): static
    {
        return new static($evaluator, $sourceExpr);
    }

    /**
     * @return bool|array<string, mixed>  `true`/`false` for pure gates,
     *                                    or an assoc array carrying injects.
    */
    public function __invoke(mixed $update, array $context = []): bool|array
    {
        // Collector for named injects surfaced by leaf filters inside the expression.
        // Backward-compatible: legacy 2-arg evaluators simply ignore the 3rd arg
        // (PHP silently drops extra args at call site unless the closure is variadic).
        $injects = [];

        // The compiled evaluator declares `array &$injects` (after LogicalExpressionChip patch).
        // On legacy closures, `$injects` remains `[]` and the call is functionally identical.
        $passed = ($this->evaluator)($update, $context, $injects);

        if (!$passed) {
            // Gate rejected → any collected injects are discarded (matches AND/OR short-circuit semantics).
            return false;
        }

        // Pass injects downstream when present; otherwise canonical `true` (zero-alloc fast path).
        return $injects !== [] ? $injects : true;
    }

    /**
     * Original source expression (useful for debugging, logging, and __toString).
    */
    public function expression(): string
    {
        return $this->sourceExpr;
    }

    public function __toString(): string
    {
        return $this->sourceExpr;
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin\Logic;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\{
    InvocationContext, Result
};

/**
 * Logical AND — short-circuits on first failure.
 *
 * ── Behavior matrix ──────────────────────────────────────────────
 *
 *   experimental flag OFF (default):
 *     Pure short-circuit. First `false` → return `false`. Zero important
 *     scan at construction. Identical to the pre-experimental behavior.
 *
 *   experimental flag ON:
 *     When no child is important → fast path (identical to flag OFF).
 *     When at least one child is important:
 *       • Non-important children are skipped after a rejection.
 *       • Important children STILL RUN (side effects + injects merge).
 *       • Overall result: `false` if any non-important child rejected,
 *         otherwise injects from passing children.
 *
 *     Non-important children AFTER a rejection are skipped because the
 *     outer result is already decided; running them would violate the
 *     short-circuit contract without providing any benefit.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class AndFilter extends Filter
{
    /** @var list<FilterAdaptor> */
    private array $filters;

    /** @var list<bool> Parallel to $filters — only populated if flag was ON. */
    private readonly array $importantFlags;

    /** True iff flag was ON at construction AND some child is important. */
    private readonly bool $hasImportant;

    private function __construct(FilterAdaptor ...$filters)
    {
        $this->filters = $filters;

        // ⚡ Zero-cost when flag is OFF: scan is completely skipped.
        if (static::alwaysRunImportants()) {
            $flags = [];
            $any   = false;

            foreach ($filters as $f) {
                $imp = ($f instanceof ImportantFilter)
                    || (\method_exists($f, 'important') && $f->important() === true);
                $flags[] = $imp;
                if ($imp) $any = true;
            }

            $this->importantFlags = $flags;
            $this->hasImportant   = $any;
        } else {
            $this->importantFlags = [];
            $this->hasImportant   = false;
        }
    }

    public static function make(FilterAdaptor ...$filters)
    {
        return new self(...$filters);
    }

    public function __invoke(mixed $update, array $extraInjects = []): bool|array|Result|FilterAdaptor
    {
        return $this->hasImportant
            ? $this->invokeFull($update, $extraInjects)
            : $this->invokeFast($update, $extraInjects);
    }

    // Classic pure short-circuit — flag OFF or no important children.
    public function invokeFast(mixed $update, array $extraInjects = []): bool|array|Result|FilterAdaptor
    {
        $currentInjects = $extraInjects;
        $hasInjects     = $currentInjects !== [];

        foreach ($this->filters as $filter) {

            // Invoke/Run Filter
            // Execute sub-filter with the LATEST accumulated ExtraInjects
            $raw = $filter($update, $currentInjects);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            // Fast-path for Result monad
            if ($raw instanceof Result) {
                if (!$raw->isOk) {
                    return false; // short-circuit
                }
                $raw = $raw->toFilterOutcome(null, $currentInjects, false);
            }

            if ($raw === false) {
                return false; // short-circuit
            }

            if (\is_array($raw)) {
                if ($raw !== []) {
                    $currentInjects = $hasInjects
                        ? \array_replace($currentInjects, $raw)
                        : $raw;
                    $hasInjects = true;
                }
            } elseif ($raw !== true) {
                // Handle InvocationContext / ExtraInjects / truthy objects
                $normalized = Result::normalizeFilterReturn($raw, $currentInjects);
                if ($normalized === false) {
                    return false;
                }
                if (\is_array($normalized)) {
                    $currentInjects = $normalized;
                    $hasInjects     = true;
                }
            }
        }

        // Update context for subsequent filters if needed
        return $hasInjects ? $currentInjects : true;
    }

    /**
     * Important-aware path — runs important siblings even after rejection.
     * Only reached when flag is ON AND at least one child is important.
    */
    private function invokeFull(mixed $update, array $extraInjects): bool|array|Result|FilterAdaptor
    {
        $currentInjects = $extraInjects;
        $hasInjects     = $currentInjects !== [];
        $rejected       = false;

        foreach ($this->filters as $i => $filter) {
            // Once the outer result is decided, skip non-important siblings.
            if ($rejected && !$this->importantFlags[$i]) {
                continue;
            }

            $raw = $filter($update, $currentInjects);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            if ($raw instanceof Result) {
                if (!$raw->isOk) {
                    $rejected = true;
                    continue;
                }
                $raw = $raw->toFilterOutcome(null, $currentInjects, false);
            }

            if ($raw === false) {
                $rejected = true;
                continue;
            }

            if (\is_array($raw)) {
                if ($raw !== []) {
                    $currentInjects = $hasInjects
                        ? \array_replace($currentInjects, $raw)
                        : $raw;
                    $hasInjects = true;
                }
            } elseif ($raw !== true) {
                $normalized = Result::normalizeFilterReturn($raw, $currentInjects);
                if ($normalized === false) {
                    $rejected = true;
                    continue;
                }
                if (\is_array($normalized)) {
                    $currentInjects = $normalized;
                    $hasInjects     = true;
                }
            }
        }

        return $rejected ? false : ($hasInjects ? $currentInjects : true);
    }

    public function isPure(): bool
    {
        foreach ($this->filters as $f) {
            if (!$f->isPure()) {
                return false;
            }
        }
        return true;
    }

    /**
     * Nested compounds containing important children propagate importance
     * upward — so an outer And/Or respects this filter the same way.
     * When flag is OFF, always returns false → no propagation, original behavior.
    */
    public function important(): bool
    {
        return $this->hasImportant;
    }
    
    /**
     * Expose child filters for AST route extraction and diagnostics.
     *
     * @return list<FilterAdaptor>
    */
    public function children(): array
    {
        /// return $this->filters;
        return array_values($this->filters);
    }
}

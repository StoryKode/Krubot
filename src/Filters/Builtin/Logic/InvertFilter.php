<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin\Logic;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Enums\Combinator;

use KrubiK\Invocation\Result;

use InvalidArgumentException;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  InvertFilter  —  TitanFilters Logical NOT                       ║
 * ╚══════════════════════════════════════════════════════════════════╝
 * All intelligence lives here. f_not() is a thin shell.
 *
 * ── Combinator semantics for inner children ──────────────────────
 *
 *   InvertFilter stores one Combinator that governs how its children
 *   are evaluated before the final inversion:
 *
 *   AND (default / "none may pass"):
 *     Iterates ALL children.  Fails (returns false) on the FIRST
 *     child that passes.  Succeeds (returns true) only when EVERY
 *     child returned false.
 *     "None of these conditions may be true."
 *
 *   OR ("at least one must be false"):
 *     Stops on the FIRST child that returns false (short-circuits).
 *     Succeeds (returns true) when any child fails.
 *     Fails (returns false) only when ALL children passed.
 *     "At least one of these conditions must be false."
 *
 * ── Factory methods ───────────────────────────────────────────────
 *
 *   InvertFilter::make($f)
 *     Classic single-filter NOT. Passes when $f returns false.
 *
 *   InvertFilter::of(Combinator|string $policy, FilterAdaptor ...$fs)
 *     Policy-aware factory — the main entry point for multi-filter NOT.
 *     Policy is Combinator|any resolvable string.
 *     Default policy when none given: AND (Combinator::All).
 *
 *   InvertFilter::every(FilterAdaptor ...$fs)   — explicit AND semantics
 *   InvertFilter::some(FilterAdaptor ...$fs)    — explicit OR  semantics
 *
 * ── Usage ─────────────────────────────────────────────────────────
 *
 *   // Single (classic):
 *   InvertFilter::make(F::IsBotSender())
 *
 *   // Multi-filter AND (none may pass — default):
 *   InvertFilter::of(Combinator::All, F::IsBotSender(), F::IsChannel())
 *   InvertFilter::every(F::IsBotSender(), F::IsChannel())
 *
 *   // Multi-filter OR (at least one must be false):
 *   InvertFilter::of(Combinator::Any, F::IsBotSender(), F::IsChannel())
 *   InvertFilter::some(F::IsBotSender(), F::IsChannel())
 * 
 * ── Behavior matrix ──────────────────────────────────────────────
 *
 *   experimental flag OFF (default):
 *     Pure short-circuit, no important scan at construction.
 *
 *   experimental flag ON:
 *     When no child is important → fast path.
 *     When at least one child is important:
 *       • After the outer decision is made, non-important children
 *         are skipped.
 *       • Important children STILL RUN for their side effects only —
 *         their return values do NOT change the outer decision
 *         (NOT is a gate; injects do not propagate by design).
 *
 * ── Relationship to SuperComboCombinator ────────────────────────────────
 *
 *   SuperComboCombinator reads the optional second combinator element inside
 *   a NOT-tagged array to set the inner policy:
 *
 *   ['~', 'or',          fA, fB]  → InvertFilter::some(fA, fB)
 *   ['~', Combinator::Some, fA]   → InvertFilter::some(fA)
 *   ['~',                fA, fB]  → InvertFilter::every(fA, fB)  [default]
 *   ['!', '|',           fA, fB]  → InvertFilter::some(fA, fB)
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class InvertFilter extends Filter
{
    /** @var list<FilterAdaptor> */
    private readonly array $filters;

    /** @var list<bool> Parallel to $filters — only populated if flag was ON. */
    private readonly array $importantFlags;

    /** True iff flag was ON at construction AND some child is important. */
    private readonly bool $hasImportant;

    /**
     * @param Combinator        $innerPolicy  How children are combined before inversion.
     * @param FilterAdaptor   ...$filters   One or more child filters.
    */
    private function __construct(
        private readonly Combinator $innerPolicy,
        FilterAdaptor ...$filters,
    ) {
        $this->filters = $filters;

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

    // ── Provisioners ─────────────────────────────────────────────────────

    /**
     * Classic single-filter NOT (always AND — only one child).
     * Policy is irrelevant for a single child but stored as AND for clarity.
    */
    public static function make(FilterAdaptor $filter): self
    {
        return new self(self::defaultPolicy(), $filter);
    }

    /**
     * Policy-aware multi-filter NOT factory.
     *
     * The FIRST argument is an optional Combinator|string policy.
     * When omitted, defaults to AND (Combinator::All) — "none may pass".
     *
     *   InvertFilter::of(F::fA(), F::fB())                 // AND (default)
     *   InvertFilter::of('or',  F::fA(), F::fB())          // OR
     *   InvertFilter::of(Combinator::Some, F::fA(), F::fB()) // OR
     *   InvertFilter::of('||',  F::fA(), F::fB())          // OR
     *
     * Accepts: Combinator enum, symbolic strings ('&','&&','|','||','~','!'…),
     *          and any name resolvable by Combinator::tryResolve().
    */
    public static function of(mixed ...$args): self
    {
        // Extract optional leading policy
        $policy  = self::defaultPolicy(); // default = AND
        $filters = $args;

        if (!empty($args)) {
            $first = $args[0];
            $resolved = null;

            if ($first instanceof Combinator) {
                $resolved = $first;
            } elseif (is_string($first)) {
                $resolved = Combinator::tryResolve($first);
            }

            if ($resolved !== null && !($resolved->isNegativitor())) {
                // A NOT combinator as inner-policy makes no sense — ignore it
                $policy  = $resolved;
                $filters = array_slice($args, 1);
            } elseif ($resolved !== null && $resolved->isNegativitor()) {
                // '~' as inner-policy is silently treated as AND (the outer
                // InvertFilter is already the NOT — nesting NOT inside NOT
                // would cancel out; AND is the safe default)
                $policy  = self::defaultPolicy();
                $filters = array_slice($args, 1);
            }
        }

        // Validate remaining args are FilterAdaptor
        $compiled = [];
        foreach ($filters as $f) {
            if (!$f instanceof FilterAdaptor) {
                throw new InvalidArgumentException(
                    'InvertFilter::of() expects FilterAdaptor instances after the optional policy; '
                    . get_debug_type($f) . ' given.'
                );
            }
            $compiled[] = $f;
        }

        if (empty($compiled)) {
            throw new InvalidArgumentException('InvertFilter::of() requires at least one FilterAdaptor.');
        }

        return new self($policy, ...$compiled);
    }

    /**
     * Explicit AND semantics — "none of these may pass".
     * Passes only when ALL children return false.
    */
    public static function every(FilterAdaptor ...$filters): self
    {
        return new self(Combinator::Every, ...$filters);
    }

    /**
     * Explicit OR semantics — "at least one must be false".
     * Passes on the FIRST child that returns false (short-circuit).
    */
    public static function some(FilterAdaptor ...$filters): self
    {
        return new self(Combinator::Some, ...$filters);
    }

    // ── Invocation / Run Filter ──────────────────────────────────────────

    public function __invoke(mixed $update, array $extraInjects = []): bool|array|Result|FilterAdaptor
    {
        if ($this->innerPolicy->isOr()) {
            return $this->hasImportant
                ? $this->invokeOrSafe($update, $extraInjects)
                : $this->invokeOrFast($update, $extraInjects);
        }

        return $this->hasImportant
            ? $this->invokeAndSafe($update, $extraInjects)
            : $this->invokeAndFast($update, $extraInjects);
    }

    /**
     * AND-mode fast: NOT passes iff every child rejects.
     * Short-circuits on first pass.
    */
    private function invokeAndFast(mixed $update, array $context): bool
    {
        foreach ($this->filters as $filter) {
            $raw = $filter($update, $context);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            if ($raw instanceof Result) {
                if (!$raw->isOk) continue;
                return false;
            }

            if ($raw === false) continue;

            return false;
        }

        return true;
    }

    /**
     * AND-mode safe: important children always run for side effects.
    */
    private function invokeAndSafe(mixed $update, array $context): bool
    {
        $anyPassed = false;

        foreach ($this->filters as $i => $filter) {
            if ($anyPassed && !$this->importantFlags[$i]) {
                continue;
            }

            $raw = $filter($update, $context);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            $passed = !($raw === false)
                && !($raw instanceof Result && !$raw->isOk);

            if ($passed) {
                $anyPassed = true;
            }
        }

        return !$anyPassed;
    }

    /**
     * OR-mode fast: NOT passes iff any child rejects.
     * Short-circuits on first rejection.
    */
    private function invokeOrFast(mixed $update, array $context): bool
    {
        foreach ($this->filters as $filter) {
            $raw = $filter($update, $context);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            if ($raw instanceof Result) {
                if (!$raw->isOk) return true;
                continue;
            }

            if ($raw === false) return true;
        }

        return false;
    }

    /**
     * OR-mode safe: important children always run for side effects.
    */
    private function invokeOrSafe(mixed $update, array $context): bool
    {
        $anyRejected = false;

        foreach ($this->filters as $i => $filter) {
            if ($anyRejected && !$this->importantFlags[$i]) {
                continue;
            }

            $raw = $filter($update, $context);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            $rejected = ($raw === false)
                || ($raw instanceof Result && !$raw->isOk);

            if ($rejected) {
                $anyRejected = true;
            }
        }

        return $anyRejected;
    }

    /**
     * AND-mode: every child must return false.
     * Short-circuits to false as soon as ONE passes.
    */
    private function invokeAnd(mixed $update, array $context): bool
    {
        foreach ($this->filters as $filter) {

            // Any truthy result (true or data-injection array) means the child
            // PASSED → the NOT FAILS → short-circuit to false immediately.
            if (($filter)($update, $context) !== false) {
                return false; // child passed → InvertFilter fails
            }

        }
        return true; // all children returned false → InvertFilter passes
    }

    /**
     * OR-mode: at least one child must return false.
     * Short-circuits to true as soon as ONE fails.
    */
    private function invokeOr(mixed $update, array $context): bool
    {
        foreach ($this->filters as $filter) {
            if (($filter)($update, $context) === false) {
                return true; // one child failed → InvertFilter passes
            }
        }
        return false; // all children passed → InvertFilter fails
    }

    // ── Metadata ──────────────────────────────────────────────────────

    public function important(): bool
    {
        return $this->hasImportant;
    }

    public function isPure(): bool
    {
        foreach ($this->filters as $f) {
            if (!$f->isPure()) return false;
        }
        return true;
    }

    public function policy(): Combinator
    {
        return $this->innerPolicy;
    }

    public static function defaultPolicy(): Combinator
    {
        return Combinator::All;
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

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin\Logic;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use KrubiK\Invocation\Result;

/**
 * Logical OR — short-circuits on first success.
 *
 * ── Behavior matrix ──────────────────────────────────────────────
 *
 *   experimental flag OFF (default):
 *     Pure short-circuit. First non-false result wins. Zero important
 *     scan at construction. Identical to the pre-experimental behavior.
 *
 *   experimental flag ON:
 *     When no child is important → fast path.
 *     When at least one child is important:
 *       • After the first passing child, non-important siblings are skipped.
 *       • Important siblings STILL RUN and their injects MERGE into the
 *         final passing result — enriching downstream handler DI.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class OrFilter extends Filter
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

    /**
     * Classic pure short-circuit — first non-false result wins.
    */
    private function invokeFast(mixed $update, array $extraInjects): bool|array|Result|FilterAdaptor
    {
        $currentInjects = $extraInjects;
        $hasInjects     = $currentInjects !== [];

        foreach ($this->filters as $filter) {
            $raw = $filter($update, $currentInjects);

            // ⚡ Cascade: if the child returns another Filter (not bool|Result|array),
            //    invoke it immediately. 100% support for lazy filter factories.
            if ($raw instanceof FilterAdaptor) {
                $raw = Result::resolveToFilterOutcome($raw, $update, $currentInjects);
            }

            if ($raw instanceof Result) {
                if (!$raw->isOk) {
                    continue;
                }
                $raw = $raw->toFilterOutcome(null, $currentInjects, false);
            }

            if ($raw === false) {
                continue;
            }

            // "Fast-mode" short-circuit on first success
            if (\is_array($raw)) {
                if ($raw === []) {
                    return $hasInjects ? $currentInjects : true;
                }
                return $hasInjects
                    ? \array_replace($currentInjects, $raw)
                    : $raw;
            }

            return $hasInjects ? $currentInjects : true;
        }

        return false;
    }

    /**
     * Important-aware path — important siblings enrich the passing result.
     */
    private function invokeFull(mixed $update, array $extraInjects): bool|array|Result|FilterAdaptor
    {
        $currentInjects = $extraInjects;
        $hasInjects     = $currentInjects !== [];
        $passed         = false;

        foreach ($this->filters as $i => $filter) {
            // Once a sibling has passed, skip non-important siblings.
            if ($passed && !$this->importantFlags[$i]) {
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
                    continue;
                }
                $raw = $raw->toFilterOutcome(null, $currentInjects, false);
            }

            if ($raw === false) {
                continue;
            }

            $passed = true;

            if (\is_array($raw) && $raw !== []) {
                $currentInjects = $hasInjects
                    ? \array_replace($currentInjects, $raw)
                    : $raw;
                $hasInjects = true;
            }
        }

        return $passed ? ($hasInjects ? $currentInjects : true) : false;
    }

    public function important(): bool
    {
        return $this->hasImportant;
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
     * Expose child filters for AST route extraction and diagnostics.
     *
     * @return list<FilterAdaptor>
    */
    public function children(): array
    {
        return \array_values($this->filters);
    }
}

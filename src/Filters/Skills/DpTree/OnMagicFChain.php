<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree;

use Closure;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor, FilterSignature
};

use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Invocation\Result;

use KrubiK\Filters\Builtin\Logic\{
    InvertFilter, AndFilter, OrFilter, BranchFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\{
    MapFilter, FilterMapFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\{
    TryFilter, TryFilterMapFilter
};
use KrubiK\Filters\Core\Enums\FalliblePolicy;

use KrubiK\Filters\Skills\DpTree\PowerKit\DpChainerFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;
use KrubiK\Introspection\HandlerDescriptionPort;

use function KrubiK\Filters\{
    f_gen, f_and, f_or, f_not, f_branch,
    f_map, f_fMap, f_try, f_tryMap, f_tryFMap
};
use KrubiK\Filters\Core\Context\ExtraInjects;

/**
 * DpTree Filters, ported as MagicFilter Powers ! (fChain)
 *
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/
trait OnMagicFChain
{
    /**
     * Unconditional projection (`dptree::map`).
     * Resolves the chain's value; runs mapper; projects result — never rejects.
    */
    public function map(
        callable|\Closure|string $mapper,
        string|array|null $injectAs = null,
        bool $pure = true,
        string|HandlerDescriptionPort|null $description = null,
    ): MapFilter {
        $self = $this;
        $mapperClosure = $mapper instanceof Closure ? $mapper : Closure::fromCallable($mapper);

        return MapFilter::make(
            mapper: static function (mixed $update, array $context) use ($self, $mapperClosure): mixed {
                $resolved = $self->resolve($update, $context);
                return $mapperClosure($resolved, $update, $context);
            },
            injectAs: $injectAs,
            description: $description,
        );
    }

    /**
     * Conditional projection (`dptree::filter_map`).
     * Resolves the chain's value; if null/false → reject; else runs mapper.
     * Mapper returning null/false → reject.
    */
    public function filterMap(
        callable $mapper,
        string|array|null $injectAs = null,
        bool $pure = true,
        string|HandlerDescriptionPort|null $description = null,
    ): FilterMapFilter {
        $self = $this;
        $mapperClosure = $mapper instanceof Closure ? $mapper : Closure::fromCallable($mapper);

        return FilterMapFilter::make(
            mapper: static function (mixed $update, array $context) use ($self, $mapperClosure): mixed {
                // Resolve chain value
                $resolved = $self->resolve($update, $context);
                if ($resolved === null || $resolved === false) {
                    return null; // dptree::filter_map: null/false → reject
                }
                return $mapperClosure(
                    $resolved,
                    $update,
                    $context[ExtraInjects::CONTEXT_KEY] ?? [],
                    $context
                );
            },
            injectAs: $injectAs,
            guard: null,
            pure: $pure && $self->isPure(),
            description: $description,
        );
    }

    public function tryFilter(
        callable|string|array $guard,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): FilterAdaptor {
        return $this->chainWithSelf(TryFilter::make(
            guard: $guard,
            policy: $policy,
            onError: $onError,
            errorInjectKey: $errorInjectKey,
            catchOnly: $catchOnly,
            important: $important,
        ));
    }

    public function tryMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        ?string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        ?string $retriedResultKey = null, // FalliblePolicy::DEFAULT_RETRIED_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): FilterAdaptor {
        return $this->chainWithSelf(TryFilterMapFilter::forMap(
            mapper: $mapper,
            injectAs: $injectAs,
            policy: $policy,
            onError: $onError,
            errorInjectKey: $errorInjectKey,
            retriedResultKey: $retriedResultKey,
            catchOnly: $catchOnly,
            important: $important,
        ));
    }

    public function tryFilterMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        string $retriedResultKey = FalliblePolicy::DEFAULT_RETRIED_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): FilterAdaptor {
        return $this->chainWithSelf(TryFilterMapFilter::forFilterMap(
            mapper: $mapper,
            injectAs: $injectAs,
            policy: $policy,
            onError: $onError,
            errorInjectKey: $errorInjectKey,
            retriedResultKey: $retriedResultKey,
            catchOnly: $catchOnly,
            important: $important,
        ));
    }

    // F->....->typeCheck($initialTypes)
    public function typeCheck(
        array|ExtraInjects $initialTypes = [],
        bool $throwOnMismatch = true
    ): FilterAdaptor {
        FilterTypeChecker::check($this, $initialTypes, throwOnMismatch: $throwOnMismatch);
        return $this;
    }

    /**
     * Ultra-DX chain composition — prepends the current chain to `$next`.
     *
     * ═══ Semantics (DpTree-aligned data flow) ═══════════════════════
     *
     *   1. **Chain evaluates first** — must pass (short-circuit on reject
     *      unless `$next` is `important()`, e.g. `CaptureIntoContext`).
     *
     *   2. **Resolved value flows as the primary subject** for `$next` —
     *      mirrors `filterMap`'s Ultra-DX contract:
     *        `F->user->tryFilter(fn($user) => $user->isAdmin())`
     *        `F->age->tryMap(fn($age) => $age * 2, 'doubled')`
     *        `F->text->tryFilterMap(fn($t) => $t !== '' ? strtoupper($t) : null, 'up')`
     *
     *   3. **Chain's injects merge** into `context[ExtraInjects::CONTEXT_KEY]`
     *      so downstream TryFilter/TryFilterMapFilter capture them.
     *
     *   4. **Raw `$update` stays reachable** via `$context[DpChainerFilter::RAW_UPDATE_CONTEXT_KEY]`
     *      for guards needing the original payload alongside the resolved value.
     *
     *   5. **`important()` and `isPure()` propagate** correctly.
     *
     * ═══ Performance (PHP 8.2+) ═══════════════════════════════════
     *
     *   • Construction: 1x boot-time only.
     *   • Dispatch: 1× resolve (non-terminated) or 2× (terminated —
     *     unavoidable given MagicFilter's __invoke/resolve split).
     *   • Zero Reflection, zero config reads, zero closures-at-runtime.
     *
     * ═══ DpTree lineage ═══════════════════════════════════════════
     *
     *   Teloxide's `Handler::chain()` + `dptree::filter_map` DI-flow:
     *   the resolved value flows into downstream filters exactly like
     *   `filter_map` inserts a derived dependency into the DependencyMap.
    */
    private function chainWithSelf(FilterAdaptor $next): FilterAdaptor
    {
        // Root MagicFilter — nothing to chain against
        if ($this->isRoot()) {
            return $next;
        }

        // Instantiate the exclusive DpChainerFilter class.
        return DpChainerFilter::make($this, $next);
    }
}

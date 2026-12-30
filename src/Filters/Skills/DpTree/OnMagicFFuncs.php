<?php

declare(strict_types=1);

namespace KrubiK\Filters;

use Closure;
use Illuminate\Pipeline\Pipeline;
use KrubiK\Enums\Combinator;
use KrubiK\Introspection\HandlerDescriptionPort;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Invocation\{
    ActionArmory, PrimedAction, Result
};
use KrubiK\Filters\Core\{
    FBrain, FThrough,
    TitanFilter, MagicFilter
};
use KrubiK\Filters\Core\Expressions\SuperComboCombinator;

use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter, BranchFilter
};
use KrubiK\Filters\Builtin\{
    MagicDataFilter, CallableFilter
};

use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\{
    MapFilter, FilterMapFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\{
    TryFilter, TryFilterMapFilter
};

use InvalidArgumentException;

/**
// ═══════════════════════════════════════════════════════════════════
//  MAP / FILTER_MAP / TRY* HELPERS — thin wrappers around RC.9 API
// ═══════════════════════════════════════════════════════════════════
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/

if (!function_exists('KrubiK\\Filters\\resolveDescParam')) {

    /**
     * Resolves whether the candidate argument represents a description metadata.
     * Evaluates space presence first (acting as DescriptionFlag, even on leading/trailing edges),
     * trims the result, and falls back to callable validity inspection.
     *
     * Resolves metadata and aligns polymorphic arguments without reference mutations.
     * Evaluates description presence (space heuristic or contract marker) and shifts parameters accordingly.
     *
     * @internal Logic: SSGF (Strict-Space-Guard Flag)
     * Handles Description extraction with full Type Safety.
     *
     * @param HandlerDescriptionPort|Closure|callable|array|string|null $candidate
     * @param mixed $target
     * @param mixed $extraParam
     * @return array{0: HandlerDescriptionPort|string|null, 1: mixed, 2: mixed} Tuple: [resolvedDesc, targetHandler, resolvedExtra]
    */
    function resolveDescParam(
        HandlerDescriptionPort|Closure|callable|array|string|null $candidate,
        mixed $target = null,
        mixed $extraParam = null,
    ): array {

        if ($candidate instanceof HandlerDescriptionPort) {
            return [$candidate, $target, $extraParam];
        }

        // Logic: Space presence string marks it as Description
        if (is_string($candidate) && str_contains($candidate, ' ')) {
            // Space Guard: Any whitespace presence flags this string strictly as a description
            return [trim($candidate), $target, $extraParam];
        }

        $resolvedExtra = is_string($target) ? $target : (is_bool($target) ? $target : $extraParam);

        return [null, $candidate, $resolvedExtra];
    }
}

if (!function_exists('KrubiK\\Filters\\f_map')) {
    /**
     * Unconditional Projection (`dptree::map`).
     *
     * Never rejects — runs mapper, projects result into ExtraInjects.
     * Auto-keys by FQCN + camelCase for objects, `mp_val` for scalars,
     * `mapped` for lists, associative keys directly for arrays.
     *
     * @param  callable|\Closure|string                          $mapper
     * @param  string|array<int|string,string|null>|null         $injectAs
     *         'orders' | ['orders', OrderList::class]
     *       | ['name'=>'orders','type'=>OrderList::class] | ['type'=>OrderList::class]
     * @param  string|HandlerDescriptionPort|null                $description
    */
    function f_map(
        HandlerDescriptionPort|Closure|callable|array|string $descOrMapper,
        Closure|callable|array|string|null $proj_Or_InjectKey = null,
        string|array|null $injectAs = null,
    ): MapFilter {

        [$desc, $mapper, $resolvedInjectKey] = resolveDescParam(
            $descOrMapper,
            $proj_Or_InjectKey,
            $injectAs,
        );

        return MapFilter::make($mapper, $resolvedInjectKey, $desc);
        /// return MapFilter::make($mapper, $injectAs, $description);
    }
}

if (!function_exists('KrubiK\\Filters\\f_fMap')) {
    /**
     * Conditional Projection (`dptree::filter_map`).
     * Mapper returning `null`/`false` rejects; otherwise projects.
     * Optional `$guard` runs first; if it rejects, mapper never runs.
     *
     * Usage:
     *   f_map(fn (UniversalInboundUpdate $u) => OrderId::tryFrom($u->text), 'orderId')
     *   f_map(fn ($u) => ['role' => 'moderator', 'level' => 5], guard: F::user()->isVerified())
    */
    function f_fMap(
        callable|FilterAdaptor $mapper,
        string|array|null $injectAs = null,
        ?FilterAdaptor $guard = null,
        bool $pure = true,
        string|HandlerDescriptionPort|null $desc = null,
    ): FilterMapFilter {
        return FilterMapFilter::make($mapper, $injectAs, $guard, $pure, $desc);
    }
}

if (!function_exists('KrubiK\\Filters\\f_try')) {
    /**
     * Fallible boolean guard (`dptree::try_filter`).
     * `true`/`Result::ok(true)` passes; `false`/`null`/`[]` rejects;
     * `Throwable`/`Result::err` handled per `FalliblePolicy`.
    */
    function f_try(
        callable|string|array $guard,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): TryFilter {
        return TryFilter::make($guard, $policy, $onError, $errorInjectKey, $catchOnly, $important);
    }
}

if (!function_exists('KrubiK\\Filters\\f_tryMap')) {
    /**
     * Fallible unconditional mapper (`dptree::try_map`).
     * Always projects on Ok; `Err`/Throwable handled per `FalliblePolicy`.
    */
    function f_tryMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
        ?string $retriedResultKey = null, // FalliblePolicy::DEFAULT_RETRIED_KEY,
    ): TryFilterMapFilter {
        return TryFilterMapFilter::forMap(
            $mapper, $injectAs, $policy, $onError, $errorInjectKey, $catchOnly, $important, $retriedResultKey
        );
    }
}

if (!function_exists('KrubiK\\Filters\\f_tryFMap')) {
    /**
     * Fallible filter-mapper (`dptree::try_filter_map`).
     * `null`/`false` = `Option::None` → silent reject; `Ok(Some)` → project;
     * `Err`/Throwable handled per `FalliblePolicy`.
    */
    function f_tryFMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
        ?string $retriedResultKey = null, // FalliblePolicy::DEFAULT_RETRIED_KEY,
    ): TryFilterMapFilter {
        return TryFilterMapFilter::forFilterMap(
            $mapper, $injectAs, $policy, $onError, $errorInjectKey, $catchOnly, $important, $retriedResultKey
        );
    }
}

if (!function_exists('KrubiK\\Filters\\f_inspect')) {
    /**
     * Side-effect Inspector (`dptree::inspect`) +++ with custom|explicit description (`dptree::inspect_with_description`).
     *
     * Executes a closure (e.g., logging, telemetry, metrics) without altering the flow or dependencies.
     *
     * Available Signatures:
     * - Inspect(SuperCallable $inspector, bool $runWhenRejected = false)
     * - Inspect(HandlerDescriptionPort|string $description, SuperCallable $f, bool $runWhenRejected = false)
    */
    function f_inspect (
        HandlerDescriptionPort|Closure|callable|array|string $descOrInspector,
        Closure|callable|array|string|bool $handlerOrRunWhenRejected = false,
        bool $runWhenRejected = false,
    ): InspectFilter {

        [$desc, $inspector, $shouldRun] = resolveDescParam(
            $descOrInspector,
            $handlerOrRunWhenRejected,
            $runWhenRejected
        );

        return InspectFilter::make($inspector, $desc, (bool) $shouldRun);

    }
}

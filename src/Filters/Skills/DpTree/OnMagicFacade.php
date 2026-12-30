<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree;

use Closure;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor, FilterSignature
};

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

use KrubiK\Introspection\EntityDescription;
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;

use function KrubiK\Filters\{
    f_gen, resolveDescParam,
    f_and, f_or, f_not, f_branch,
    f_map, f_fMap, f_try, f_tryMap, f_tryFMap, f_inspect,
};

/**
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/
trait OnMagicFacade
{
    /**
     * Static facade for `dptree::map` — unconditional projection.
     * Unconditional Projection (`dptree::map`) +++ with explicit description (`dptree::map_with_description`).
     *
     * @param  callable|\Closure|string                          $mapper
     * @param  string|array<int|string,string|null>|null         $injectAs
     *         'orders' | ['orders', OrderList::class] | ['type' => OrderList::class]
     * @param  string|HandlerDescriptionPort|null                $description
    */
    public static function map(
        callable|\Closure|string $mapper,
        string|array|null $injectAs = null,
        string|\KrubiK\Introspection\HandlerDescriptionPort|null $description = null,
    ): MapFilter {
        return f_map($mapper, $injectAs, $description);
    }

    /**
     * Static facade entry point for `dptree::filter_map` — conditional projection with optional guard.
    */
    public static function filterMap(
        callable|FilterAdaptor $mapper,
        string|array|null $injectAs = null,
        ?FilterAdaptor $guard = null,
        bool $pure = true,
        ?string $description = null,
    ): FilterMapFilter {
        return f_fMap($mapper, $injectAs, $guard, $pure, $description);
    }

    /**
     * Static facade for `dptree::try_filter` — fallible boolean guard.
    */
    public static function tryFilter(
        callable|string|array $guard,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): TryFilter {
        return f_try($guard, $policy, $onError, $errorInjectKey, $catchOnly, $important);
    }

    /**
     * Static facade for `dptree::try_map` — fallible unconditional mapper.
    */
    public static function tryMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): TryFilterMapFilter {
        return f_tryMap($mapper, $injectAs, $policy, $onError, $errorInjectKey, $catchOnly, $important);
    }

    /**
     * Static facade for `dptree::try_filter_map` — fallible conditional mapper.
    */
    public static function tryFilterMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): TryFilterMapFilter {
        return f_tryFMap($mapper, $injectAs, $policy, $onError, $errorInjectKey, $catchOnly, $important);
    }

    // F::inspect(...)
    //
    // Side-effect Inspector (`dptree::inspect`) +++ with custom description (`dptree::inspect_with_description`).
    // Executes a closure (e.g., logging, telemetry, metrics) without altering the flow or dependencies.
    //
    // Signatures:
    // - Inspect(SuperCallable $inspector, bool $runWhenRejected = false)
    // - Inspect(HandlerDescriptionPort|string $description, SuperCallable $inspector, bool $runWhenRejected = false)
    public static function inspect(
        Closure|callable|array|string|HandlerDescriptionPort $descOrInspector, 
        Closure|callable|array|string|bool $handlerOrRunWhenRejected = false, 
        bool $runWhenRejected = false
    ): InspectFilter {
        return f_inspect($descOrInspector, $handlerOrRunWhenRejected, $runWhenRejected);
    }

    // =========================================================================
    // 4. DPTREE STATIC PROVISIONERS (`from_fn` & `from_fn_with_description`) equ
    // =========================================================================

    /**
     * Construct a Filter directly from a Closure (`dptree::from_fn`) +&+ optional custom description (`1:1 port of dptree::from_fn_with_description`).
    */
    public static function FromFn(
        string|HandlerDescriptionPort|null $desc,
        mixed $handler,
        bool $addSignature = true
    ): FilterAdaptor {

        $filter = f_gen($handler);          // ← همان f_gen بهینه

        // Defensive: اگر filter واقعاً از Filter ارث نبرد، metadata قابل ضمیمه نیست.
        if (!$filter instanceof Filter) {
            return $filter;   // بی‌سر‌و‌صدا metadata را skip کن (نادر — فقط custom FilterAdaptor)
        }

        if($addSignature)
            $filter->signature(
                FilterSignature::forgeStamp($handler, 'from_fn')
            );

        if($desc)
            $filter->desc(
                EntityDescription::carnate($desc, 'from_fn', 'from_fn')
            );

        return $filter;
    }

    /**
     * Construct a Filter node directly from a Closure (`port of dptree::from_fn`).
    */
    public static function generate(
        Closure|callable|array|string|HandlerDescriptionPort $descOrFn, 
        Closure|callable|array|string|null $fn = null
    ): FilterAdaptor {
        $handler = null;
        [$desc, $handler] = resolveDescParam($descOrFn, $fn);
        return self::FromFn($desc, $handler);
    }

    // 3. F::filterVia(...)
    // Predicate Filter (`dptree::filter`).
    // Chains a predicate closure that must return truthy/array for the pipeline to continue.
    // +
    // Predicate Filter with custom description (`dptree::filter_with_description`).
    // Signatures:
    // - FilterVia(SuperCallable $pred)
    // - FilterVia(HandlerDescriptionPort|string $description, SuperCallable $pred)
    public static function filterVia(
        Closure|callable|array|string|HandlerDescriptionPort $descOrPred, 
        Closure|callable|array|string|null $pred = null
    ): Filter {
        [$desc, $predicate] = resolveDescParam($descOrPred, $pred);
        return static::FromFn($desc, $predicate, false)->signature(
            FilterSignature::forgeStamp($predicate, 'filter_via')
        );
    }

    // Compile-time Warner :: `F::TypeCheck($magicfilter, $initialTypes)`
    public static function TypeCheck(
        FilterAdaptor $filter,
        array|ExtraInjects $initialTypes = [],
        bool $throwOnMismatch = true
    ): FilterAdaptor {
        FilterTypeChecker::check($filter, $initialTypes, throwOnMismatch: $throwOnMismatch);
        return $filter;
    }

}

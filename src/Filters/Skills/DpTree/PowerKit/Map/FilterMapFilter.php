<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\PowerKit\Map;

use Closure;
use ReflectionFunction;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor, FilterSignature,
    ImportantFilter    
};
use KrubiK\Introspection\{
    EntityDescription, HandlerDescriptionPort
};
use KrubiK\Invocation\{
    ActionArmory, PrimedAction,
    Result
};
use KrubiK\Filters\Core\Context\ExtraInjects;

/**
 * Krubot TitanFilters High-Performance FilterMap Engine.
 *
 * Combines predicate evaluation and data transformation/extraction into a single
 * atomic operation on the hot path, inspired by Rust's `dptree::filter_map`.
 *
 * Architectural Guarantees:
 *  - Zero reflection at dispatch-time (compiled via PrimedAction at boot).
 *  - Extends ImportantFilter so injections survive even when earlier filters fail.
 *  - Supports dual-channel projection specs: name, FQCN, or both.
 *  - `then()` chain steps run only after the primary mapper succeeds.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class FilterMapFilter extends ImportantFilter
{
    /**
     * Compiled callable wrapper for zero-overhead invocation on the hot path.
    */
    private readonly PrimedAction|Closure $compiledMapper;
    /**
     * Indicates whether the mapper relies exclusively on deterministic inputs.
    */
    private readonly bool $pure;
    /**
     * Optional pre-filter (guard) executed before invoking the mapper.
    */
    private readonly ?FilterAdaptor $guardFilter;

    /**
     * Post-processing pipeline applied only when the primary mapper succeeds.
     *
     * @var list<Closure>
    */
    private array $thenPipeline = [];

    /**
     * Precomputed dual-channel spec passed to Result helpers.
     * null when no projection is requested (fast-path).
     *
     * @var array{name: ?string, type: ?string}|null
    */
    private readonly ?array $injectSpec;

    /** Explicit dual-channel parameter name (null when not requested). */
    private readonly ?string $injectName;

    /** Explicit dual-channel FQCN (null when not requested). */
    private readonly ?string $injectType;

    /**
     * Lazily-read config cache. Read once per process; false = reflection fast path.
     * Read at then()-time only, never on dispatch hot path.
    */
    private static ?bool $thenUseActionArmory = null;

    /**
     * @param callable|FilterAdaptor   $mapper      The extraction/transformation callback or filter.
     * @param string|array|null        $injectAs    Optional named-argument key for ExtraInjects.
     * @param FilterAdaptor|null       $guardFilter Optional fast-fail guard filter executed prior to mapping.
     * @param bool                     $pure        Whether this filter_map is side-effect free.
     * @param string|null              $description Optional human-readable metadata for debugging/inspection.
     *
     * @param string|null|array<int|string, string|null>    $injectAs examples
     *      | 'orders'
     *      | ['orders', OrderList::class]
     *      | ['name'=>' orders', 'type'=>OrderList::class]
     *      | ['type' => OrderList::class]
    */
    private function __construct(
        callable|FilterAdaptor $mapper,
        string|array|null $injectAs = null,
        ?FilterAdaptor $guardFilter = null,
        bool $pure = true,
        private readonly string|HandlerDescriptionPort|null $description = null,
    ) {
        $spec = ExtraInjects::decodeInjectionCommand($injectAs);

        $this->injectName = $spec['name'];
        $this->injectType = $spec['type'];
        $this->injectSpec = ($spec['name'] !== null || $spec['type'] !== null)
            ? $spec
            : null;

        $this->guardFilter    = $guardFilter;
        $this->pure           = $pure && ($guardFilter === null || $guardFilter->isPure()) && (!$mapper instanceof FilterAdaptor || $mapper->isPure());
        $this->compiledMapper = ActionArmory::mobilize($mapper); /// $this->compileMapper($mapper);

        $label = $this->injectName !== null
            ? sprintf('filter_map -> $%s (%s)', $this->injectName, $this->compiledMapper->label)
            : sprintf('filter_map (%s)', $this->compiledMapper->label);

        $this->desc(
            /// $description instanceof EntityDescription ? $description : 
            EntityDescription::carnate($description, $label, 'filter_map', [
                'alias'    => $this->injectName,
                'type'     => $this->injectType,
                'callable' => $this->compiledMapper->label,
            ])
        )->signature(
            FilterSignature::forgeStamp(
                callable: $this->compiledMapper,
                nodeKind: 'filter_map',
                explicitAlias: $injectAs,   // forgeStamp now accepts string|array|null
            )
        );
    }

    /**
     * Boot-time factory: Creates a FilterMap instance from any callable, MagicFilter, or closure.
    */
    public static function make(
        callable|FilterAdaptor $mapper,
        string|array|null $injectAs = null,
        ?FilterAdaptor $guard = null,
        bool $pure = true,
        string|HandlerDescriptionPort|null $description = null,
    ): self {
        return new self($mapper, $injectAs, $guard, $pure, $description);
    }

    /**
     * Append a secondary transformation step run ONLY if the primary mapper succeeds.
     * Returning null or false inside any `then` step will abort and reject the entire FilterMap.
    */
    public function then(callable $transformer, ?bool $useActionArmory = null): self
    {
        $clone = clone $this;

        $useActionArmory ??= self::shouldUseActionArmoryInThen();

        // Wrap to accept 3 args (value, update, context) but invoke with correct arity.
        // Reflection runs ONCE at then()-time, not on the hot path.
        $closure = $transformer instanceof Closure
            ? $transformer
            : Closure::fromCallable($transformer);

        // ── Opt-in: ActionArmory path (config=true) ────────────────────
        if ($useActionArmory) {
            $primed = ActionArmory::mobilize($closure);
            $clone->thenPipeline[] = static fn (mixed $v, mixed $u, array $c): mixed
                => $primed($v, $c + ['update' => $u]);
            return $clone;
        }

        // ── Default: reflection ONCE at then()-time, zero cost at dispatch ─
        $params     = (new ReflectionFunction($closure))->getParameters();
        $isVariadic = $params !== [] && \end($params)->isVariadic();
        $arity      = \count($params);

        $clone->thenPipeline[] = match (true) {
            $isVariadic  => $closure,  // variadic consumes all 3 args
            $arity === 0 => static fn (mixed $v, mixed $u, array $c): mixed => $closure(),
            $arity === 1 => static fn (mixed $v, mixed $u, array $c): mixed => $closure($v),
            $arity === 2 => static fn (mixed $v, mixed $u, array $c): mixed => $closure($v, $u),
            default      => $closure,
        };

       return $clone;
    }

    /**
     * Compiles the user-supplied mapper at boot-time to eliminate reflection on the hot path.
    */
    private function compileMapper(callable|FilterAdaptor $mapper): PrimedAction|Closure
    {
        // If another FilterInterface (e.g., MagicFilter) is passed directly as a mapper
        if ($mapper instanceof FilterAdaptor) {
            return static fn (mixed $update, array $context): mixed
                => $mapper($update, $context);
        }
        
        // otherwise Leverage KrubiK's native CallableDominancer
        return ActionArmory::mobilize($mapper);
    }

    /**
     * Hot-path execution: Evaluates the guard, executes the mapper, and formats ExtraInjects output.
     *
     * @param mixed                $update  Inbound update or current pipeline payload.
     * @param array<string, mixed> $context Runtime dispatch context containing ExtraInjects & ContextData.
     * @return bool|array<string, mixed>    False on rejection, true on pass without data, array on data injection.
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $mergedInjects = [];

        // ── 1. Guard evaluation ────────────────────────────────────────
        // Fast-fail Guard Evaluation (if attached at compile-time)
        if ($this->guardFilter !== null) {
            $guardResult = ($this->guardFilter)($update, $context);

            if ($guardResult instanceof Result) {
                if ($guardResult->negative(checkValue: true)) {
                    return false;
                }
                $guardResult = $guardResult->isOk ? $guardResult->value : null;

                // In dptree semantics: None (null) or explicit false signifies rejection
                if ($guardResult === null || $guardResult === false) {
                    return false;
                }
            }

            if ($guardResult === false) {
                return false;
            }

            if (is_array($guardResult) && $guardResult !== []) {
                $mergedInjects = $guardResult;
                $context[ExtraInjects::CONTEXT_KEY] = array_replace(
                    $context[ExtraInjects::CONTEXT_KEY] ?? [],
                    $guardResult,
                );
            }
        }

        // ── 2. Primary mapper ──────────────────────────────────────────
        // Execute the Pre-Compiled Mapper on the Hot Path
        $raw = ($this->compiledMapper)($update, $context);

        // ── 3. Result monad branch ─────────────────────────────────────
        // First-Class Result handling:
        // - Result::err() -> rejects the filter chain (returns false)
        // - Result::ok($val) -> unwraps $val and projects it into $this->alias (plus merges $raw->injects!)
        if ($raw instanceof Result) {

            // Merge sideband injects carried by the Result
           if ($raw->injects !== []) {
               $mergedInjects = $mergedInjects === []
                   ? $raw->injects
                   : array_replace($mergedInjects, $raw->injects);
           }

           $value = $raw->value; /// $raw->unwrapOr(null);

           // Fast path: no pipeline OR Result::ok(null|false) → use toFilterOutcome
           // (preserves exact Result semantics: null=pass-no-value, false=reject,
           //  scalar→'_result' key, list=unwrapped, assoc=passed-through)
           if ($this->thenPipeline === [] || $value === null || $value === false) {
               return $raw->toFilterOutcome(
                   $this->injectSpec,
                   $mergedInjects,
                   allowFalseVal: false,
               );
           }

           // Pipeline exists + meaningful scalar/array/object value → unwrap for pipeline
           $raw = $value;
        }

        // ── 4. dptree rejection ────────────────────────────────────────
        // In dptree semantics: None (null) or explicit false signifies rejection
        if ($raw === false || $raw === null) {
            return false;
        }

        // ── 5. Run Optional Chained Transformations (`then` pipeline) ─────
        if ($this->thenPipeline !== []) {
            foreach ($this->thenPipeline as $step) {
                $raw = $step($raw, $update, $context);

                if ($raw === null || $raw === false) {
                    return false;
                }

                if ($raw instanceof Result) {
                    if ($raw->isErr()) {
                        return false;
                    }
                    $raw = $raw->value;
                    if ($raw === null || $raw === false)
                        return false;
                }
            }
        }

        // ── 6. Output normalization (legacy-compatible) ────────────────
        // Normalize Output into KrubiK-ExtraInjects InjectionPayload Contract
        return $this->normalizeOutput($raw, $mergedInjects);
    }

    /**
     * Indicates if the filter_map is deterministic and side-effect free.
    */
    public function isPure(): bool
    {
        return $this->pure;
    }

    /**
     * Returns introspection metadata for debugging and routing turbine diagnostics.
    */
    public function getDescription(): string|HandlerDescriptionPort
    {
        if ($this->description !== null) {
            return $this->description;
        }

        $target = $this->injectName !== null ? " -> \${$this->injectName}" : '';

        return "FilterMap{$target}";
    }

    /**
     * Lazily reads & caches the config entry. Read once per process.
     * Default false = reflection fast path (no ActionArmory dispatch).
    */
    private static function shouldUseActionArmoryInThen(): bool
    {
        return self::$thenUseActionArmory ??= self::readThenActionArmoryConfig();
    }

    private static function readThenActionArmoryConfig(): bool
    {
        if (!\function_exists('config')) {
            return false;
        }
        try {
            return (bool) \config('krubot.filters.experimental.then_use_action_armory', false);
        } catch (\Throwable) {
            return false;
        }
    }

    /** For tests: force re-read on next then() call. */
    public static function flushThenActionArmoryCache(): void
    {
        self::$thenUseActionArmory = null;
    }

    /**
     * Legacy-compatible output normalizer preserved from the legacy path.
     *
     * @param array<string, mixed> $mergedInjects
     * @return bool|array<string, mixed>
    */
    private function normalizeOutput(mixed $value, array $mergedInjects): bool|array
    {
        // Case 1: Explicit dual-channel-key requested via `$injectAs` projector
        if ($this->injectSpec !== null) {
            return \array_replace(
                $mergedInjects,
                ExtraInjects::buildInjectionPayload($value, $this->injectName, $this->injectType),
            );
        }

        // Case 2: Mapper returned a boolean directly
        if (\is_bool($value)) {
            if ($value === false) {
                return false;
            }
            return $mergedInjects !== [] ? $mergedInjects : true;
        }

        // Case 3: Mapper returned an array
        if (\is_array($value)) {
            if ($value === []) {
                // Empty array without an injectAs key is treated as a pure pass (no extra injects)
                return $mergedInjects !== [] ? $mergedInjects : true;
            }

            // Ensure keys are associative (ExtraInjects rejects numeric keys)
            if (!\array_is_list($value)) {
                return $mergedInjects === []
                    ? $value
                    : \array_replace($mergedInjects, $value);
            }

            // List array without injectAs → wrap under 'mpdv' (legacy behavior)
            // If it's a list array and no injectAs was specified, bind under default `mpdv`(mapped value) key
            $bag = ['mpdv' => $value];

            return $mergedInjects === [] ? $bag : \array_replace($mergedInjects, $bag);
        }

        // Case 4: Mapper returned a Domain Object / DTO -> Auto-infer FQCN + camelCase key from short class name
        if (\is_object($value)) {
            $bag = ExtraInjects::buildInjectionPayload($value);

            return $mergedInjects === [] ? $bag : array_replace($mergedInjects, $bag);
        }

        // 5. Scalar / null (null already rejected above)
        // for scalar value without explicit `$injectAs`
        $bag = ['value' => $value];

        return $mergedInjects === [] ? $bag : array_replace($mergedInjects, $bag);
    }
}

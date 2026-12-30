<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

use KrubiK\Invocation\InvocationContext;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\Context\ExtraInjects;

use KrubiK\Filters\Core\TitanFilter;

use Closure;
use ReflectionFunction;
use ReflectionType;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * PrimedAction — Zero-Overhead O(1) Ultra-DX Dependency-Injecting Invoker
 *
 * The spiritual and performance successor of PrimedAction.
 * Pre-compiles parameter reflection ONCE at hardwire-time into flat,
 * cache-friendly instruction slots. At runtime it resolves with
 * absolute minimum overhead.
 *
 * Modes (ordered by speed):
 *   MODE_ZERO_ARGS        → () 
 *   MODE_SINGLE_UPDATE    → ($update)
 *   MODE_UPDATE_AND_ARRAY → ($update, array $ctx)
 *   MODE_FILTER_CONTRACT  → FilterAdaptor style
 *   MODE_SMART_RESOLVE    → full slot-based DI
 *
 * Ultra-DX + Ultra-Performance for PHP 8.2+ / 8.5+ FutureProof / Laravel 12+
 * Designed for Octane / Swoole / RoadRunner long-running workers.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class PrimedAction
{
    private const MODE_ZERO_ARGS        = 0;
    private const MODE_SINGLE_UPDATE    = 1;
    private const MODE_UPDATE_AND_ARRAY = 2;
    private const MODE_FILTER_CONTRACT  = 3;
    private const MODE_SMART_RESOLVE    = 4;

    private const SLOT_UPDATE            = 1;
    private const SLOT_EXTRA_ARRAY       = 2;
    private const SLOT_EXTRA_INJECTS_OBJ = 3;
    private const SLOT_CONTEXT_DATA_OBJ  = 4;
    private const SLOT_INVOCATION_CTX    = 5;
    private const SLOT_RESULT_OBJ        = 6;
    private const SLOT_NAMED_OR_TYPED    = 7;

    private const UPDATE_PARAM_NAMES = [
        // canonical
        'update', 'message', 'msg', 'event', 'payload',
        // letter aliases
        'u', 'm', 'v',
        // data aliases
        'data', 'input',

        /// filter idioms (matched to ActionArmory::RESERVED_PARAM_NAMES)
        /// 'item', 'actual', 'value', 'val', 'current', 'current_value', 'currentValue',
    ];

    private const INJECTS_PARAM_NAMES = [
        'extraInjects', 'context', 'ctx', 'injects', 'extra', 'bag'
    ];

    private readonly Closure $closure;
    private readonly int $mode;

    /**
     * Pre-compiled parameter descriptors for MODE_SMART_RESOLVE.
     * Zero Reflection objects retained at runtime.
     *
     * @var list<array{
     *   name: string,
     *   kind: int,
     *   typeName: ?string,
     *   hasDefault: bool,
     *   defaultValue: mixed,
     *   allowsNull: bool,
     *   isVariadic: bool
     * }>
    */
    private readonly array $paramSlots;

    /** Human label for debugging / error messages */
    public readonly string $label;

    /** True when the callable needs only $update (or nothing) — fastest path */
    public readonly bool $isSimple;

    /** @var array<string, self> Process-wide compilation cache */
    private static array $compilationCache = [];

    /** @var list<ArgumentMeta>|null */
    private ?array $argumentMetas = null;

    private ?\ReflectionFunction $reflectionFn = null;

    private function __construct(
        Closure $closure,
        int $mode,
        array $paramSlots,
        string $label,
    ) {
        $this->closure    = $closure;
        $this->mode       = $mode;
        $this->paramSlots = $paramSlots;
        $this->label      = $label;
        $this->isSimple   = $mode === self::MODE_ZERO_ARGS || $mode === self::MODE_SINGLE_UPDATE;
    }

    // =========================================================================
    // ::Hardwire(...) — Factory
    // =========================================================================

    /**
     * Forge a PrimedAction from any supported callable representation.
     *
     * Accepts: Closure, invokable object, [Class|object, method], 
     *          "Class@method", "Class::method", "Class:method",
     *          FilterAdaptor, or another PrimedAction.
     *
     * Automatic deduplication for identical static callables.
    */
    public static function hardwire(
        mixed $callable,
        ?string $label = null,
        ?string $contextClass = null,
        ?object $contextObject = null
    ): self {
        if ($callable instanceof self) {
            return $callable;
        }

        // ── FilterAdaptor fast-path ─────────────────────────────────────
        if ($callable instanceof FilterAdaptor) {
            $fn = $callable(...); // first-class callable
            return new self(
                $fn,
                self::MODE_FILTER_CONTRACT,
                [],
                $label ?? $callable::class,
            );
        }

        $closure = $callable instanceof Closure ?
                $callable
        : (
        \is_callable($callable) ?
                Closure::fromCallable($callable)
        :
                null
        );

        if($closure !== null && $label === null)
            $label = ArgumentMeta::closureLabel(new ReflectionFunction($closure)); /// ... $label ??= ...

        // ⚡ THE FIX — Closures are already "normalized", wrap directly
        // اینجا هیچ‌گاه mobilize را صدا نزن؛ وگرنه حلقه بی‌نهایت mobilize→normalize→hardwire(Closure)→mobilize→... رُخ می‌دهد... occures the recursive-loop
        if ($callable instanceof Closure) {
            [$mode, $slots] = self::compileSignature($callable);
            return new self(
                $callable,
                $mode,
                $slots,
                $label ?? '@Closure',
            );
        }

        // ── Static / string cache key ─────────────────────────────────────
        $cacheKey = null;
        if (\is_string($callable)) {
            $cacheKey = ($contextClass ?? '') . "\0" . $callable;
            if (isset(self::$compilationCache[$cacheKey])) {
                return self::$compilationCache[$cacheKey];
            }
        } elseif (\is_array($callable) && isset($callable[0], $callable[1])
            && \is_string($callable[0]) && \is_string($callable[1])
        ) {
            $cacheKey = $callable[0] . '::' . $callable[1];
            if (isset(self::$compilationCache[$cacheKey])) {
                return self::$compilationCache[$cacheKey];
            }
        }

        // ── Resolve via TitanFilter (handles %, ^, /, :, ::, @, .method) ─
        // $reflection فقط برای محاسبه‌ی label استفاده می‌شود؛ hardwire نیازی به آن ندارد.
        [$normalized, , $resolvedLabel] = TitanFilter::normalizeFilterSign($callable, $label, $contextClass, $contextObject);

        $closure = $normalized instanceof Closure ? $normalized : Closure::fromCallable($normalized);
        [$mode, $slots] = self::compileSignature($closure);

        $instance = new self($closure, $mode, $slots, $resolvedLabel);

        // $instance = ActionArmory::mobilize(
        //     $callable,
        //     $label,
        //     $contextClass,
        //     $contextObject,
        // );

        if ($cacheKey !== null) {
            // Bound cache growth for long-running workers
            if (\count(self::$compilationCache) > 4096) {
                self::$compilationCache = \array_slice(
                    self::$compilationCache,
                    2048,
                    null,
                    true
                );
            }
            self::$compilationCache[$cacheKey] = $instance;
        }

        return $instance;
    }

    /**
     * Alias for hardwire() — keeps DX familiar for those migrating from PrimedAction::from()
    */
    public static function from(
        mixed $callable,
        ?string $label = null,
        ?string $contextClass = null,
        ?object $contextObject = null,
    ): self {
        return self::hardwire($callable, $label, $contextClass, $contextObject);
    }

    // =========================================================================
    // Invocation
    // =========================================================================

    /**
     * Execute with full ExtraInjects / context propagation.
     *
     * @param mixed                $update
     * @param array<string, mixed> $extraInjects
    */
    public function __invoke(mixed $update, array $extraInjects = []): mixed
    {
        return match ($this->mode) {
            self::MODE_ZERO_ARGS        => ($this->closure)(),
            self::MODE_SINGLE_UPDATE    => ($this->closure)($update),
            self::MODE_UPDATE_AND_ARRAY,
            self::MODE_FILTER_CONTRACT  => ($this->closure)($update, $extraInjects),
            self::MODE_SMART_RESOLVE    => $this->invokeSmart($update, $extraInjects),
        };
    }

    public function invoke(mixed $update, array $extraInjects = []): mixed
    {
        return $this->__invoke($update, $extraInjects);
    }

    /** @return array{0: Closure, 1: int, 2: array} */
    public function internals(): array
    {
        return [$this->closure, $this->mode, $this->paramSlots];
    }

    /** @return list<array{name: string, kind: int, typeName: ?string, hasDefault: bool, defaultValue: mixed, allowsNull: bool, isVariadic: bool}> */
    public function paramSlots(): array
    {
        return $this->paramSlots;
    }

    public function closure(): Closure
    {
        return $this->closure;
    }

    public function usesSmartResolution(): bool
    {
        return $this->mode === self::MODE_SMART_RESOLVE;
    }

    /**
     * Execute and immediately normalize output into the strict Filter contract
     * `bool|array` while preserving ExtraInjects (official KrubiK fast-path).
     *
     * @param mixed                $update
     * @param array<string, mixed> $extraInjects
     * @return bool|array<string, mixed>
    */
    public function invokeAsFilter(
        mixed $update,
        array $extraInjects = [],
        ?string $alias = null,
        bool $isMapContext = false,
    ): bool|array {

        $raw = $this->__invoke($update, $extraInjects);

        // ⚡ Cascading-filter unwrap (dot-methods may RETURN a FilterAdaptor)
        // @Todo: All methods nut just dot methods
        $depth = 0;
        while ($raw instanceof FilterAdaptor && $depth < 8) {
            $raw = $raw($update, $extraInjects);
            $depth++;
        }

        if (\class_exists(Result::class)) {
            return Result::normalizeFilterReturn($raw, $extraInjects, $alias, $isMapContext);
        }

        // Fallback if Result is not loaded
        if ($raw instanceof FilterAdaptor) {
            $raw = $raw($update, $extraInjects);
        }
        if ($raw === false || $raw === null) {
            return false;
        }
        if (\is_bool($raw) || \is_array($raw)) {
            return $raw;
        }
        return true;
    }

    /**
     * Smart parameter resolution using pre-compiled slots (Zero runtime Reflection).
     *
     * @param array<string, mixed> $ctx
    */
    private function invokeSmart(mixed $update, array $ctx): mixed
    {
        $args = [];

        // <- Numeric ExtraInjects are explicit positional arguments.
        // Example: ['world'] binds to the next unresolved parameter
        // after the primary $update value.
        $positionalArgs = [];
        foreach ($ctx as $key => $value) {
            if (\is_int($key)) {
                $positionalArgs[] = $value; // هر نوع mixed، از جمله null، array و object
            }
        }



////////////

///////////

        $positionalIndex = 0;
        $primaryUpdateConsumed = false;
        /// Numeric ExtraInjects ->

        foreach ($this->paramSlots as $slot) {
            $name = $slot['name'];

            // Highest priority: exact name match in ExtraInjects
            if ($slot['kind'] === self::SLOT_NAMED_OR_TYPED) {
                if(\array_key_exists($name, $ctx)) {
                    $val = $ctx[$name];
                    // Transparent Result unwrap when parameter does not ask for Result
                    if ($val instanceof Result && $slot['typeName'] !== Result::class) {
                        $val = $val->isOk ? $val->value : $val->error;
                    }
                    $args[] = $val;
                    continue;
                }

                // ★ NEW — canonical DI channel: extra_injects bag lookup
                // Every filter return value that reaches the dispatcher is merged here
                // (see runTitanFiltersOn / ExtraInjects::withContext). Downstream
                // filters must be able to receive them by name.
                $bag = $ctx[ExtraInjects::CONTEXT_KEY] ?? null;
                if (\is_array($bag) && \array_key_exists($name, $bag)) {
                    $val = $bag[$name];
                    if ($val instanceof Result && $slot['typeName'] !== Result::class) {
                        $val = $val->isOk ? $val->value : $val->error;
                    }
                    $args[] = $val;
                    continue;
                }
            }

            switch ($slot['kind']) {
                case self::SLOT_UPDATE:
                    $args[] = $update;
                    $primaryUpdateConsumed = true;
                    break;

                case self::SLOT_EXTRA_ARRAY:
                    if ($slot['isVariadic']) {
                        foreach ($ctx as $v) {
                            $args[] = $v;
                        }
                    } else {
                        $args[] = $ctx;
                    }
                    break;

                case self::SLOT_EXTRA_INJECTS_OBJ:

                    /// $args[] = ExtraInjects::fromArray($ctx); // too simple, but a-bit faster

                    // اولویت ۱: نمونه‌ی موجود در $ctx (اگر caller پاس داده)
                    $existing = $ctx[$name] ?? $ctx[ExtraInjects::class] ?? null;
                    if ($existing instanceof ExtraInjects) {
                        $args[] = $existing;
                        break;
                    }
            
                    // اولویت ۲: ساخت از روی runtime context
                    $args[] = ExtraInjects::resolveByContext(
                        InvocationContext::gen(
                            value:         $update,
                            update:        $update,
                            runtimeContext: $ctx,
                            primaryValue:  true,
                        ),
                        $ctx,
                    );
                    break;

                case self::SLOT_CONTEXT_DATA_OBJ:
                    $args[] = InvocationContext::make($ctx);
                    break;

                case self::SLOT_INVOCATION_CTX:
                    $args[] = InvocationContext::gen(
                        value: $update,
                        update: $update,
                        runtimeContext: $ctx,
                        primaryValue: true,
                    );
                    break;

                case self::SLOT_RESULT_OBJ:
                    if (isset($ctx[$name]) && $ctx[$name] instanceof Result) {
                        $args[] = $ctx[$name];
                    } elseif (isset($ctx['_lastResult']) && $ctx['_lastResult'] instanceof Result) {
                        $args[] = $ctx['_lastResult'];
                    } elseif (\array_key_exists('_result', $ctx)) {
                        $args[] = Result::ok($ctx['_result'], $ctx);
                    } else {
                        $args[] = Result::ok($update, $ctx);
                    }
                    break;

                case self::SLOT_NAMED_OR_TYPED:
                default:
                    $typeName = $slot['typeName'];
                
                    // Explicit typed injection takes precedence.
                    if ($typeName !== null) {

                        // O(1) dual-channel: explicit FQCN key, then nested extra_injects.
                        $typed = ExtraInjects::lookupTyped($ctx, $typeName);
                
                        if ($typed !== null) {
                            $args[] = $typed;
                            continue 2;
                        }
                
                        // The primary update may satisfy this typed parameter,
                        // but it must only be consumed once.
                        if (
                            !$primaryUpdateConsumed
                            && \is_object($update)
                            && \is_a($update, $typeName)
                        ) {
                            $args[] = $update;
                            $primaryUpdateConsumed = true;
                            continue 2;
                        }
                
                        // Compatibility fallback: linear is_a() scan (no early typed hit).
                        // Search runtime injects by type.
                        foreach ($ctx as $value) {
                            if (\is_object($value) && \is_a($value, $typeName)) {
                                $args[] = $value;
                                continue 3;
                            }
                        }
                    }
                
                    // A named field in the primary update takes precedence over
                    // subsequent positional arguments.
                    if (\is_array($update) && \array_key_exists($name, $update)) {

                        $addingParam = $update[$name];
                        $isFnArgs = $slot['isVariadic'] && $name === 'fnArgs' && \is_array($addingParam);

                        if($isFnArgs) {
                            foreach ($addingParam as $key => $value) {
                                if (\is_int($key)) {
                                    $args[] = $value; // Supports هر نوع mixed، از جمله null، array و object
                                }
                            }

                            break; // isVariadic is the last param
                        }
                        else {
                            $args[] = $addingParam;
                        }

                        $primaryUpdateConsumed = true;

                        continue 2;
                    }
                
                    if (\is_object($update) && isset($update->{$name})) {
                        $args[] = $update->{$name};
                        $primaryUpdateConsumed = true;
                        continue 2;
                    }
                
                    // Bind every explicit extra argument, in order, to a subsequent
                    // unresolved parameter. The values are unrestricted mixed values.
                    if (
                        $primaryUpdateConsumed
                        && \array_key_exists($positionalIndex, $positionalArgs)
                    ) {
                        $args[] = $positionalArgs[$positionalIndex];
                        ++$positionalIndex;
                        continue 2;
                    }
                
                    // If no SLOT_UPDATE or named field consumed the primary value yet,
                    // let this parameter consume it once when its type is compatible.
                    if (!$primaryUpdateConsumed) {
                        if (
                            ($typeName === null || $typeName === 'mixed')
                            && $update !== null
                            && !\is_array($update)
                            && !\is_object($update)
                        ) {
                            $args[] = $update; // ← مقدار scalar $update به پارامتر اول untyped می‌چسبد
                            $primaryUpdateConsumed = true;
                            continue 2;
                        }
                
                        if (
                            $typeName !== null
                            && \is_scalar($update)
                            && self::scalarMatchesType($update, $typeName)
                        ) {
                            // ★ NEW — پارامتر typed + update اسکالر با type سازگار → خود update را پاس بده.
                            $args[] = $update;
                            $primaryUpdateConsumed = true;
                            continue 2;
                        }
                    }

/*
//////////////////
                    if($slot['isVariadic']) {
                        if($positionalArgs !== []) {
                            $args = $args + $positionalArgs;
                            continue 2;
                        }
                    }
//////////////////
*/
                
                    if ($slot['hasDefault']) {
                        $args[] = $slot['defaultValue'];
                    } else {

                        if ($update !== null && \count($args) === 0 && self::scalarMatchesType($update, $typeName)) {
                            // ★ NEW — update اسکالر → خود update را پاس بده.
                            //   این همان چیزی است که FP::named/examine/transmute('X')('value') را زنده می‌کند.
                            $args[] = $update;
                        }
                        else { /// if ($slot['allowsNull'])

                            if (!$slot['isVariadic'])
                                $args[] = null;
                        }
                    }
                
                    break;
            }
        }

        return ($this->closure)(...$args);
    }

    // =========================================================================
    // Signature Compilation (runs only once at hardwire-time)
    // =========================================================================

    /**
     * @return array{0: int, 1: list<array<string, mixed>>}
    */
    private static function compileSignature(Closure $closure): array
    {
        $ref    = new ReflectionFunction($closure);
        $params = $ref->getParameters();
        $count  = \count($params);

        if ($count === 0) {
            return [self::MODE_ZERO_ARGS, []];
        }

        // Ultra-common 1-arg signature → fastest path
        if ($count === 1 && !$params[0]->isVariadic()) {
            $p0Name = $params[0]->getName();
            $p0Type = self::extractPrimaryTypeName($params[0]->getType());

            if ($p0Type === null && \in_array($p0Name, self::UPDATE_PARAM_NAMES, true)) {
                return [self::MODE_SINGLE_UPDATE, []];
            }
        }

        // Ultra-common 2-arg (update + array context)
        if ($count === 2 && !$params[0]->isVariadic() && !$params[1]->isVariadic()) {
            $p0Name = $params[0]->getName();
            $p0Type = self::extractPrimaryTypeName($params[0]->getType());
            $p1Name = $params[1]->getName();
            $p1Type = self::extractPrimaryTypeName($params[1]->getType());

            if (
                $p0Type === null
                && \in_array($p0Name, self::UPDATE_PARAM_NAMES, true)
                && ($p1Type === 'array' || \in_array($p1Name, self::INJECTS_PARAM_NAMES, true))
            ) {
                return [self::MODE_UPDATE_AND_ARRAY, []];
            }
        }

        // Full smart slots
        $slots = [];
        foreach ($params as $index => $param) {
            $name       = $param->getName();
            $typeName   = self::extractPrimaryTypeName($param->getType());
            $isVariadic = $param->isVariadic();

            $kind = match (true) {

                // Fixed Arm 1: Specific Context Snapshot parameter name or explicit annotation
                $typeName === InvocationContext::class && $name === 'contextData'
                    => self::SLOT_CONTEXT_DATA_OBJ,

                // Fixed Arm 2: Direct InvocationContext instance parameter
                $typeName === InvocationContext::class
                    => self::SLOT_INVOCATION_CTX,

                $typeName === ExtraInjects::class
                    => self::SLOT_EXTRA_INJECTS_OBJ,

                $typeName === Result::class
                    => self::SLOT_RESULT_OBJ,

                ($typeName === null || $typeName === 'array') && \in_array($name, self::INJECTS_PARAM_NAMES, true)
                    => self::SLOT_EXTRA_ARRAY,

                $index === 0 && \in_array($name, self::UPDATE_PARAM_NAMES, true)
                    => self::SLOT_UPDATE,

                default
                    => self::SLOT_NAMED_OR_TYPED,
            };

            $slots[] = [
                'name'         => $name,
                'kind'         => $kind,
                'typeName'     => $typeName,
                'hasDefault'   => $param->isDefaultValueAvailable(),
                'defaultValue' => $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null,
                'allowsNull'   => $param->allowsNull(),
                'isVariadic'   => $isVariadic,
            ];
        }

        return [self::MODE_SMART_RESOLVE, $slots];
    }

    private static function extractPrimaryTypeName(?ReflectionType $type): ?string
    {
        if ($type instanceof ReflectionNamedType) {
            return $type->getName();
        }
        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $sub) {
                if ($sub instanceof ReflectionNamedType && !$sub->isBuiltin()) {
                    return $sub->getName();
                }
            }
        }
        return null;
    }

    // =========================================================================
    // Cache & Debug
    // =========================================================================

    public static function flushCache(): void
    {
        self::$compilationCache = [];
    }

    public function mode(): int
    {
        return $this->mode;
    }

    public function __toString(): string
    {
        return $this->label;
    }

    /**
     * @return list<ArgumentMeta>
    */
    public function parameters(): array
    {
        return $this->argumentMetas ??= array_map(
            ArgumentMeta::fromReflection(...),
            $this->reflection()->getParameters(),
        );
    }

    public function reflection(): ReflectionFunction
    {
        return $this->reflectionFn ??= new ReflectionFunction($this->closure);
    }

    private static function scalarMatchesType(mixed $value, ?string $typeName = null): bool
    {

        if ($typeName === null) {

            // استخراج نوع دقیق با یک فراخوانی (بدون allocation برای انواع استاندارد)
            // get_debug_type: یک C-call، رشته‌ی interned، بدون allocation
            // int   → 'int'     (شامل PHP_INT_MIN .. PHP_INT_MAX)
            // float → 'float'   (شامل 1.0، -0.0، INF، -INF، NAN)
            // '123' → 'string'  (numeric-string هرگز به عدد تبدیل نمی‌شود)
            // PHP_INT_MAX + 1 → PHP خودش float می‌سازد → 'float'
            $detected = \get_debug_type($value);
    
            $typeName = match ($detected) {
                'string', 'array', 'int', 'float', 'bool' => $detected,
                default => (
                    \is_callable($value)
                    ?
                        'callable'
                    :(
                        \is_iterable($value)
                        ?
                            'iterable'
                        :
                            'mixed'
                    )
                )
            };
        }

        return match ($typeName) {
            'string'   => \is_string($value),
            'int'      => \is_int($value),
            'float'    => \is_float($value) || \is_int($value),
            'bool'     => \is_bool($value),
            'mixed'    => true,
            'array'    => \is_array($value),
            'iterable' => \is_iterable($value),
            'callable' => \is_callable($value),
            default    => false,
        };
    }
}

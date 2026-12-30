<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

use Closure;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;
use RuntimeException;
use Throwable;

use KrubiK\Filters\F;
use KrubiK\Filters\Core\{
    FBrain, TitanFilter
};
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Builtin\CallableFilter;

/* ActionArmory
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/
final class ActionArmory
{
    /**
     * Configurable root namespace for the `^` prefix syntax.
    */
    private static string $caretRootNamespace = '';

    /** @var array<string, ReflectionMethod> */
    private static array $methodReflectionCache = [];

    /** @var array<string, list<ArgumentMeta>> */
    private static array $methodParameterCache = [];

    // ── NEW: Context resolver caches ─────────────────────────────────────
    /**
     * GC-safe per-object resolver cache. Entries vanish when the object
     * is garbage-collected — no leaks in Octane / Swoole / long workers.
     *
     * @var \WeakMap<object, \Closure>|null
    */
    private static ?\WeakMap $dotResolverObjectCache = null;
    
    /**
     * FQCN-string resolver cache (class-string contexts).
     *
     * @var array<string, \Closure>
    */
    private static array $dotResolverClassCache = [];
    
    /** Bound for class-string cache to prevent unbounded growth. */
    private static int $dotResolverClassCacheLimit = 512;

    /**
     * Bitmask flags for zero-argument-copy stack inspection.
     * Combines object provision with strict argument exclusion for maximum Zend Engine performance.
    */
    private const TRACE_FLAGS = DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS;

    /**
     * Strict PHP method identifier regex pattern.
     * Prevents "%", "^", "::", "@", or any non-identifier characters in dot-prefixed methods.
    */
    public const PHP_IDENTIFIER_REGEX = '/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/';

    /**
     * Lazy-initialized flag controlling automatic stack-walking for `.method` context detection.
     * Reads from Laravel config: `krubot.filters.experimental.auto_detect_dot_context` (default: false).
    */
    private static ?bool $autoDetectDotContext = null;

    /**
     * Maximum stack frame depth inspected by `inferClosestContext()`.
     * Minimum enforced depth is 3; default is 8.
    */
    private static int $contextBacktraceDepth = 8;

    /**
     * Runtime reflection metadata cache keyed by stable callable signature (from Latest performance path).
     *
     * @var array<string, array<int, array{name: string, types: list<string>, allowsNull: bool, isVariadic: bool, hasDefault: bool, default: mixed}>>
    */
    private static array $reflectionCache = [];

    /** @var list<string> */
    private const RESERVED_PARAM_NAMES = [
        'value',
        'actual',
        'current',
        'currentValue',
        'current_value',
        'item',
        'initial',
        'initialvalue',
        'initial_value',
        'subject',
        'rootvalue',
        'root_value',
        'update',
        'event',
        'inboundupdate',
        'filtercontext',
        'filter_context',
        'ctx',
        'context',
        'bot',
        'warlord',
        'krubot',
        'message',
        'msg',
        'args',
        'arguments',
        'params',
        'request',
    ];

    private function __construct() {}

    // =========================================================================
    // NEW ULTRA-DX API: UNIVERSAL CALLABLE_ARRAY & DESCRIPTOR RESOLUTION
    // =========================================================================

    /**
     * Configure a base namespace for the `^` prefix (e.g., 'App\\Bots\\Handlers').
    */
    public static function configureCaretRoot(string $rootNamespace): void
    {
        self::$caretRootNamespace = trim(str_replace('/', '\\', $rootNamespace), '\\');
        TitanFilter::flushResolutionCache();
    }

    public static function caretRoot(): string
    {
        return self::$caretRootNamespace;
    }

    /**
     * Flush internal hot-path caches (useful in Octane / long-running daemons / tests).
    */
    public static function flushCache(): void
    {
        self::$methodReflectionCache = [];
        self::$methodParameterCache = [];
        self::$reflectionCache = [];

        self::$dotResolverObjectCache = null;   // WeakMap release
        self::$dotResolverClassCache  = [];

        TitanFilter::flushResolutionCache();
    }

    // =========================================================================
    // Configuration & Experimental Backtrace Controls (from Latest VER)
    // =========================================================================

    /**
     * Enable or disable experimental backtrace-based `$this` auto-detection for `.method` specs.
    */
    public static function setAutoDetectDotContext(?bool $enabled, int $depth = 8): void
    {
        self::$autoDetectDotContext = $enabled;
        self::$contextBacktraceDepth = max(3, $depth);
    }

    /**
     * Check whether experimental backtrace context auto-detection is enabled.
     * Lazily resolves from Laravel's `config()` helper once per lifecycle if not explicitly set.
    */
    public static function isAutoDetectDotContextEnabled(): bool
    {
        if (self::$autoDetectDotContext !== null) {
            return self::$autoDetectDotContext;
        }

        if (\function_exists('config')) {
            try {
                self::$autoDetectDotContext = (bool) config(
                    'krubot.filters.experimental.auto_detect_dot_context',
                    false
                );

                $configuredDepth = (int) config(
                    'krubot.filters.experimental.dot_context_backtrace_depth',
                    8
                );
                if ($configuredDepth >= 3) {
                    self::$contextBacktraceDepth = $configuredDepth;
                }

                return self::$autoDetectDotContext;
            } catch (\Throwable) {
                // Fallback safely when container/config is not booted yet.
            }
        }

        return self::$autoDetectDotContext = false;
    }

    /**
     * Walk up the PHP call stack like `jQuery.closest()` to locate the nearest valid `$this` object.
     *
     * Skips internal KrubiK Invocation/Filter infrastructure frames and optionally checks whether
     * the candidate object defines `$requiredMethod` (or `__call`).
     *
     * @param  string|null  $requiredMethod  Optional method name the target object should respond to.
     * @return object|null
    */
    public static function inferClosestContext(?string $requiredMethod = null): ?object
    {
        $frames = \debug_backtrace(self::TRACE_FLAGS, self::$contextBacktraceDepth);

        foreach ($frames as $frame) {
            if (!isset($frame['object']) || !\is_object($frame['object'])) {
                continue;
            }

            $candidate = $frame['object'];
            $class = $candidate::class;

            // Skip internal ActionArmory / InvocationContext / TitanFilter plumbing frames.
            if (
                $class === self::class
                || str_starts_with($class, 'KrubiK\\Invocation\\')
                || str_starts_with($class, 'KrubiK\\Filters\\Core\\Context\\')
                /////// || str_starts_with($class, 'KrubiK\\Filters\\Core\\Routing\\')
            ) {
                continue;
            }

            // If a specific method is requested, prefer the closest object that actually implements it.
            if (
                $requiredMethod !== null
                && !method_exists($candidate, $requiredMethod)
                && !method_exists($candidate, '__call')
            ) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    /**
     * Ultra-DX Helper: Creates a high-performance `$dotResolver` callable
     * that can be passed directly to `TitanFilter::entangle()`.
     *
     * Resolution strategy (fast → slow):
     *   1. `Closure::fromCallable` — ~50ns, covers public + `__call`
     *   2. `ReflectionMethod::getClosure` — ~1000ns, covers private/protected
     *
     * Both paths bypass `TitanFilter::normalizeFilterSign()` (which hard-rejects
     * non-public via `assertMethod`). Result is memoized per `.method` name
     * so repeated lookups cost ~5ns.
    */
    public static function makeDotResolver(object $contextObject): \Closure
    {
        /** @var array<string, \KrubiK\Filters\Base\FilterAdaptor> $cache */
        $cache = [];

        return static function (string $dotMethod) use ($contextObject, &$cache): FilterAdaptor {
            $method = str_starts_with($dotMethod, '.') ? substr($dotMethod, 1) : $dotMethod;

            if (isset($cache[$method])) {
                return $cache[$method];
            }

            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $method)) {
                throw new InvalidArgumentException("Invalid dot-method token [{$dotMethod}].");
            }

            $contextClass = $contextObject::class;

            if (!\method_exists($contextObject, $method) && !\method_exists($contextObject, '__call')) {
                throw new InvalidArgumentException(
                    "Method [{$contextClass}::{$method}] not found."
                );
            }

            // ── FAST PATH: public + __call ────────────────────────────────
            try {
                return $cache[$method] = CallableFilter::make(
                    \Closure::fromCallable([$contextObject, $method])
                );
            } catch (\TypeError) {
                // Not externally callable → private/protected. Fall through.
            }

            // ── FALLBACK: Reflection (PHP 8.1+; no setAccessible needed) ─
            try {
                return $cache[$method] = CallableFilter::make(
                    (new \ReflectionMethod($contextObject, $method))->getClosure($contextObject)
                );
            } catch (\ReflectionException $e) {
                throw new InvalidArgumentException(
                    "Method [{$contextClass}::{$method}] cannot be resolved: {$e->getMessage()}",
                    previous: $e,
                );
            }
        };
    }

    /**
     * Cached facade of buildContextResolver() — transparent cache for
     * the two common combos (object-or-its-own-class, class-only).
     *
     * Exotic combos (object + mismatched class-string) are NOT cached
     * because the resolver depends on both inputs and reuse is unlikely.
    */
    public static function makeContextResolver(
        ?object $contextObject = null,
        ?string $contextClass = null,
    ): \Closure {
        if ($contextObject !== null) {
            // Common case: class omitted or equal to object's own class → cache by object
            if ($contextClass === null || $contextClass === $contextObject::class) {
                self::$dotResolverObjectCache ??= new \WeakMap();

                return self::$dotResolverObjectCache[$contextObject]
                    ??= self::buildContextResolver($contextObject, null);
            }
        } elseif ($contextClass !== null) {
            $cached = self::$dotResolverClassCache[$contextClass] ?? null;
            if ($cached !== null) {
                return $cached;
            }

            if (\count(self::$dotResolverClassCache) >= self::$dotResolverClassCacheLimit) {
                self::$dotResolverClassCache = [];
            }

            return self::$dotResolverClassCache[$contextClass]
                = self::buildContextResolver(null, $contextClass);
        }

        // Uncached fallback (object + different class-string)
        return self::buildContextResolver($contextObject, $contextClass);
    }

    /**
     * Raw builder — no caching. Called only once per unique context.
    */
    private static function buildContextResolver(
        ?object $contextObject,
        ?string $class,
    ): \Closure {

        /** @var array<string, \KrubiK\Filters\Base\FilterAdaptor> $cache */
        $cache = [];

        return static function (string $token) use ($contextObject, $class, &$cache): FilterAdaptor {

            if (isset($cache[$token])) {
                return $cache[$token];
            }

            /***if (str_starts_with($token, '.')) {
                $resolved = TitanFilter::tryResolveDotMethod($token, $contextObject);
                return CallableFilter::make($resolved);
            }***/

            // ── Dot-method: .methodName ──────────────────────────────────
            if (str_starts_with($token, '.')) {
                $method = substr($token, 1);

                if (false && false && $contextObject === null) {
                    throw new InvalidArgumentException(
                        "Dot-method [{$token}] requires a context object; none provided."
                    );
                }

                // Resolve dot-method on class context when context object is null
                if ($contextObject === null) {
                    return $cache[$token] = self::resolveDotMethodOnClass($class, $token, $method);
                }

                if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $method)) {
                    throw new InvalidArgumentException("Invalid dot-method token [{$token}].");
                }

                if (!\method_exists($contextObject, $method) && !\method_exists($contextObject, '__call')) {

                    $contextClass = $contextObject::class;
                    throw new InvalidArgumentException(
                        "Method [{$contextClass}::{$method}] not found."
                    );

                }

                // FAST PATH — public + __call (~50ns)
                try {
                    return CallableFilter::make(
                        \Closure::fromCallable([$contextObject, $method])
                    );
                } catch (\TypeError) {
                    // private/protected → fall through
                }

                // FALLBACK — private/protected (~1000ns, once)
                return CallableFilter::make(
                    (new \ReflectionMethod($contextObject, $method))->getClosure($contextObject)
                );
            }

            // ── Static-method: :staticMethod ─────────────────────────────
            if (str_starts_with($token, ':')) {
                $resolved = TitanFilter::tryResolveColonStatic($token, $class, $contextObject);
                return CallableFilter::make($resolved);
            }
            throw new InvalidArgumentException("Unsupported context token [{$token}]");
        };
    }

    /**
     * Resolves a dot-prefixed method specification directly on a given class FQCN
     * when no context object is present during compile time.
     *
     * ".method" on a Nexus class is either
     *   - a FACTORY   : returns a FilterAdaptor, called once here (may be private/static)
     *   - a PREDICATE : declared `: bool`/`: Result`, or untyped with required params
     * The resolver memoizes per token, so all handlers share one node (and its pure memo).
     *
     * Optimizations applied:
     * - Leverages reflection caching via method assertions.
     * - Handles static methods, filter factory methods returning Filter/FilterAdaptor,
     *   and live instance instantiations with container dependency injection.
     *
     * @throws InvalidArgumentException
    */
    private static function resolveDotMethodOnClass(
        ?string $class,
        string $token,
        string $method,
    ): FilterAdaptor {
        if ($class === null || $class === '') {
            throw new InvalidArgumentException(
                "Dot-method [{$token}] requires a context class or object; none provided."
            );
        }

        $cleanClass = ltrim($class, '\\');

        if (!preg_match(self::PHP_IDENTIFIER_REGEX, $method) || !method_exists($cleanClass, $method)) {
            throw new InvalidArgumentException("Dot-method [{$token}] does not exist on [{$cleanClass}].");
        }

        $reflection = new ReflectionMethod($cleanClass, $method);

        // 2. Handle factory methods returning Result or FilterAdaptor instances
        $returnType = $reflection->getReturnType();
        $typeName   = $returnType instanceof ReflectionNamedType ? $returnType->getName() : null;

        $isPredicate = $typeName === 'bool'
            || $typeName === Result::class
            || ($reflection->getNumberOfRequiredParameters() > 0
                && !($typeName !== null && (is_a($typeName, FilterAdaptor::class, true) || is_a($typeName, Filter::class, true))));

        if (!$isPredicate) {

            // Invoke the factory method once to obtain the actual Filter instance
            $result = $reflection->invoke(
                $reflection->isStatic() ?
                        null
                    :
                    // Instantiate the class via container or factory, injecting constructor dependencies
                        self::makeContextInstance($cleanClass)
            );

            if (!$result instanceof FilterAdaptor) {
                throw new InvalidArgumentException(sprintf(
                    'Filter factory [%s::%s()] must return FilterAdaptor, got %s. Declare `: bool` if it is a predicate.',
                    $cleanClass,
                    $method,
                    get_debug_type($result),
                ));
            }

            return $result;
        }

        self::assertMethod($cleanClass, $method); // predicates must be public

        // Wrap standard instance methods as a live CallableFilter
        return CallableFilter::make(

            $reflection->isStatic() ?
                    [$cleanClass, $method]
                :
                // Instantiate the class via container or factory, injecting constructor dependencies
                    $reflection->getClosure(self::makeContextInstance($cleanClass))

        );
    }

    /** Container first (real constructor DI), bare instance as the fallback. */
    private static function makeContextInstance(string $class): object
    {
        try {
            return self::makeInstance($class);
        } catch (Throwable) {
            return (new ReflectionClass($class))->newInstanceWithoutConstructor();
        }
    }

    /**
     * Ultra-fast cached resolver for an object|string context.
     * This is the canonical fast-path entry used by F::dotResolver().
     *
     *  ─ object context  → WeakMap hit (~20ns after first call, GC-safe)
     *  ─ string FQCN     → array hit  (~5ns after first call)
    */
    public static function resolverFor(object|string $context): \Closure
    {
        if (\is_object($context)) {
            self::$dotResolverObjectCache ??= new \WeakMap();

            return self::$dotResolverObjectCache[$context]
                ??= self::buildContextResolver($context, null);
        }

        $cached = self::$dotResolverClassCache[$context] ?? null;
        if ($cached !== null) {
            return $cached;
        }

        if (\count(self::$dotResolverClassCache) >= self::$dotResolverClassCacheLimit) {
            self::$dotResolverClassCache = [];
        }

        return self::$dotResolverClassCache[$context]
            = self::buildContextResolver(null, $context);
    }

    /**
     * Prepares any callable or extended string descriptor (`%`, `^`, `/`, `:`, `::`, `@`,
     * `[Class, method]`, Closure, invokable) into an immutable `PrimedAction`.
     *
     * Backward-compatible signature: `$contextClass` & `$contextObject` are optional at the end.
     *
     * @param mixed       $callable       Spec (Closure, Class@method, .method, array, invokable…)
     * @param string|null $label          Optional human label
     * @param string|null $contextClass   For `%` relative resolution
     * @param object|null $contextObject  For immediate `.methodName` resolution
    */
    public static function mobilize(
        mixed $callable,
        ?string $label = null,
        ?string $contextClass = null,
        ?object $contextObject = null,
    ): PrimedAction {
        if ($callable instanceof PrimedAction) {
            return $callable;
        }

        //// $reflection فقط برای محاسبه‌ی label استفاده می‌شود؛ hardwire نیازی به آن ندارد.
        /// [$normalized, , $resolvedLabel] = TitanFilter::normalizeFilterSign($callable, $label, $contextClass, $contextObject);

        return PrimedAction::hardwire(
            $callable, /// $normalizedinstanceof Closure ? $normalized : Closure::fromCallable($normalized),
            $label,
            $contextClass,
            $contextObject,
        );

    }

    /// BC Compability
    public static function prepare(
        mixed $callable,
        ?string $label = null,
        ?string $contextClass = null,
        ?object $contextObject = null,
    ): PrimedAction {
        return static::mobilize($callable, $label, $contextClass, $contextObject);
    }

    /**
     * Executes a primed callable using the canonical argument-binding pipeline.
     *
     * Simple signatures retain the O(1) slot-based fast path.
     * Smart signatures always use the canonical binder.
     *
     * @param array<int|string, mixed> $explicitArguments
    */
    public static function launch(
        PrimedAction|Closure|array|string $callable,
        InvocationContext $context,
        array $explicitArguments = [],
    ): mixed {

        //!// $callable = self::mobilize($callable); // already primed => returned as is

        $callable = PrimedAction::hardwire(
            $callable /// $normalizedinstanceof Closure ? $normalized : Closure::fromCallable($normalized),
        );

        // Preserve O(1) execution for simple callable contracts.
        if (
            $explicitArguments === []
            && !$callable->usesSmartResolution()
        ) {

            // explicitArguments اگر خالی است، مسیر O(1) slot-based خود PrimedAction را طی کن
            $primary = $context->hasPrimaryValue
                ? $context->value
                : ($context->value ?? $context->update ?? $context->rawUpdate);

            return $callable(
                $primary,
                $context->parameterBag(),
            );
        }

        // Canonical resolution for Smart signatures and explicit arguments.
        $resolved = static::bindArguments(
            $callable->parameters(),
            $context,
            $explicitArguments,
            $callable->label,
            $callable->reflection(),   // ← جدید
        );

        return ($callable->closure())(...$resolved);
    }

    /**
     * @param array<int|string, mixed> $explicitArguments
    */
    public static function invoke(
        PrimedAction|Closure|array|string $callable,
        InvocationContext $context,
        array $explicitArguments = [],
    ): mixed {
        return static::launch($callable, $context, $explicitArguments);
    }

    /**
     * @param array<int|string, mixed> $explicitArguments
    */
    public static function discharge(
        PrimedAction|Closure|array|string $callable,
        InvocationContext $context,
        array $explicitArguments = [],
    ): mixed {
        return static::launch($callable, $context, $explicitArguments);
    }

    /**
     * @param array<int|string, mixed> $explicitArguments
    */
    public static function laser(
        object $target,
        string $methodName,
        InvocationContext $context,
        array $explicitArguments = [],
    ): mixed {
        $key = $target::class . '::' . $methodName;

        $reflection = self::$methodReflectionCache[$key] ??= new ReflectionMethod($target, $methodName);
        if (!$reflection->isPublic()) {
            throw new InvalidArgumentException("Method [{$key}] must be public to be invoked by Krubot TitanFilters.");
        }

        $parameters = self::$methodParameterCache[$key]
            ??= array_map(
                static fn (ReflectionParameter $parameter): ArgumentMeta => ArgumentMeta::fromReflection($parameter),
                $reflection->getParameters(),
            );

        $resolved = self::bindArguments($parameters, $context, $explicitArguments, $key, $reflection);

        return $reflection->invokeArgs($target, $resolved);
    }

    /**
     * @param array<int|string, mixed> $explicitArguments
    */
    public static function invokeMethod(
        object $target,
        string $methodName,
        InvocationContext $context,
        array $explicitArguments = [],
    ): mixed {
        return static::laser($target, $methodName, $context, $explicitArguments);
    }

    /**
     * Resolves callable arguments using explicit values, primary input,
     * typed extras, context sources, custom resolvers and container bindings.
     *
     * Resolution priority:
     * 1. Explicit named arguments.
     * 2. Named fields from the associative payload.
     * 3. Implicit primary value (first parameter only).
     * 4. Compatible explicit positional arguments.
     * 5. Typed ExtraInjects.
     * 6. Named/context extras.
     * 7. Context parameter resolution.
     * 8. Custom parameter resolution.
     * 9. Container resolution.
     * 10. Default / Nullable fallback.
     *
     * @param list<ArgumentMeta> $parameters
     * @param array<int|string, mixed> $explicitArguments
     * @return list<mixed>
     * @throws \RuntimeException if failed to bind a param
    */
    public static function bindArguments(
        array $parameters,
        InvocationContext $context,
        array $explicitArguments = [],
        string $callableLabel = 'callable',
        ?\ReflectionFunctionAbstract $methodReflection = null,   // ← جدید
    ): array {
        if ($parameters === []) {
            return [];
        }

        $named = [];
        $positional = [];

        foreach ($explicitArguments as $key => $value) {
            if (is_string($key)) {
                $named[ ArgumentMeta::normalizeName($key) ] = $value;
            } else {
                $positional[] = $value;
            }
        }

        /*
         * An associative primary value is NOT automatically a named payload.
         *
         * It is treated as one only when:
         *  - the primary value is an array;
         *  - it explicitly contains the 'currentValue' key;
         *  - the callable's first parameter is exactly named 'currentValue'.
         *
         * Otherwise, the complete array remains as ordinary argument to match.
       */
        $primaryPayload = null;
    
        if (
            $context->hasPrimaryValue
            && is_array($context->value)
            && array_key_exists('currentValue', $context->value)
            && isset($parameters[0])
            && $parameters[0]->position === 0
            && $parameters[0]->name === 'currentValue'
        ) {
            $primaryPayload = $context->value;
        }

        $posIndex = 0;
        $primaryValueAssigned = false;
        $resolved = [];

        foreach ($parameters as $parameter) {
            // Variadic parameters consume remaining explicit arguments.
            if ($parameter->isVariadic) {
                if ($named !== []) {
                    foreach ($named as $value) {
                        $resolved[] = $value;
                    }
                    $named = [];
                }

                while (array_key_exists($posIndex, $positional)) {
                    $resolved[] = $positional[$posIndex];
                    $posIndex++;
                }

                break;
            }

            // 1. Explicit named argument always wins.
            // ⚡ NEW: O(1) typed-channel lookup (dual-channel compatible)
                    // 1. آرگومان named صریح، بالاترین اولویت را دارد.
            if (array_key_exists($parameter->normalizedName, $named)) {
                $resolved[] = $named[$parameter->normalizedName];
                unset($named[$parameter->normalizedName]);
                continue;
            }

            // 2. Named fields from associative primary payload.

            // Named fields from a strictly recognized primary payload.
            //   This never decomposes an ordinary assoc-array primary value.
            if ($primaryPayload !== null) {
                $payloadKey = $parameter->name;

                // Support both declared and normalized parameter names.
                if (
                    !array_key_exists($payloadKey, $primaryPayload)
                    && $parameter->normalizedName !== $payloadKey
                    && array_key_exists($parameter->normalizedName, $primaryPayload)
                ) {
                    $payloadKey = $parameter->normalizedName;
                }

                if (array_key_exists($payloadKey, $primaryPayload)) {
                    $candidate = $primaryPayload[$payloadKey];
    
                    if ($parameter->acceptsValue($candidate)) {
                        $resolved[] = $candidate;
                        $primaryValueAssigned = true;
                        continue;
                    }
                }
            }

            // 3. Primary value belongs exclusively to parameter zero.
            // 3. primary را فقط برای پارامتر اول و فقط یک بار bind کن.
            if (
                !$primaryValueAssigned
                && $context->hasPrimaryValue
                && $parameter->position === 0
                && self::canUseImplicitPrimary($parameter, $context)
            ) {
                $resolved[] = $context->value;
                $primaryValueAssigned = true;
                continue;
            }

            // 4. Compatible explicit positional argument.
            // 4. آرگومان positional صریح را پیش از تزریق خودکار bind کن،
            //    اما فقط اگر با نوع پارامتر سازگار باشد.
            if (\array_key_exists($posIndex, $positional)) {
                $candidate = $positional[$posIndex];

                if ($parameter->acceptsValue($candidate)) {
                    $resolved[] = $candidate;
                    $posIndex++;
                    continue;
                }
            }

            // 5. Typed ExtraInjects lookup.
            $primaryFqcn = $parameter->primaryClassType();

            if ($primaryFqcn !== null) {
                $typed = \KrubiK\Filters\Core\Context\ExtraInjects::lookupTyped(
                    $context->extras,   // flat array از InvocationContext
                    $primaryFqcn,
                );
                if ($typed !== null) {
                    $resolved[] = $typed;
                    continue;
                }
            }

            // 6. Named extra lookup.
            [$matchedExtra, $extraValue] = self::findExtra($parameter, $context);
            if ($matchedExtra) {
                $resolved[] = $extraValue;
                continue;
            }

            // 7. Invocation context parameter resolution.
            [$matchedContext, $contextValue, $consumesPrimary] = self::resolveContextParameter($parameter, $context);
            if ($matchedContext) {
                if ($consumesPrimary) {
                    $primaryValueAssigned = true;
                }

                $resolved[] = $contextValue;
                continue;
            }

            // 8. Custom resolver.
            [$matchedCustom, $customValue] = self::resolveCustomParameter($parameter, $context, $methodReflection);
            if ($matchedCustom) {
                $resolved[] = $customValue;
                continue;
            }

            // 9. Container resolution.
            [$matchedContainer, $containerValue] = self::resolveFromContainer($parameter);
            if ($matchedContainer) {
                $resolved[] = $containerValue;
                continue;
            }

            // 10. Default / Nullable fallback.
            if ($parameter->hasDefault) {
                $resolved[] = $parameter->default;
                continue;
            }
            if ($parameter->allowsNull) {
                $resolved[] = null;
                continue;
            }

            // A positional argument that failed type compatibility
            // must not silently bypass the binder.
            throw new RuntimeException(sprintf(
                'Cannot resolve parameter [$%s] for callable [%s] during [%s] invocation.',
                $parameter->name,
                $callableLabel,
                $context->era,
            ));
        }

        return $resolved;
    }

    // ─────────────────────────────────────────────────────────────────────────

    public static function assertMethod(string $class, string $method): ReflectionMethod
    {
        $key = ltrim($class, '\\') . '::' . $method;

        if (isset(self::$methodReflectionCache[$key])) {
            return self::$methodReflectionCache[$key];
        }

        if (!class_exists($class)) {
            throw new InvalidArgumentException("Callable class [{$class}] does not exist.");
        }

        if (!method_exists($class, $method)) {
            throw new InvalidArgumentException("Method [{$class}::{$method}] does not exist.");
        }

        $reflection = new ReflectionMethod($class, $method);
        if (!$reflection->isPublic()) {
            throw new InvalidArgumentException("Method [{$class}::{$method}] must be public.");
        }

        return self::$methodReflectionCache[$key] = $reflection;
    }

    private static function canUseImplicitPrimary(ArgumentMeta $parameter, InvocationContext $context): bool
    {
        if (in_array($parameter->normalizedName, self::RESERVED_PARAM_NAMES, true)) {
            return in_array($parameter->normalizedName, ['value', 'actual', 'current', 'currentValue', 'item'], true);
        }

        return $parameter->acceptsValue($context->value);
    }

    public static function makeInstance(string $class): object
    {
        if (function_exists('app')) {
            try {
                $resolved = app($class);
                if (is_object($resolved)) {
                    return $resolved;
                }
            } catch (Throwable) {
                // Fall back to direct reflection instantiation below.
            }
        }

        try {
            $reflection = new ReflectionClass($class);
            if (!$reflection->isInstantiable()) {
                throw new InvalidArgumentException("Callable class [{$class}] is not instantiable.");
            }

            $constructor = $reflection->getConstructor();
            if ($constructor === null || $constructor->getNumberOfRequiredParameters() === 0) {
                return $reflection->newInstance();
            }
        } catch (ReflectionException $e) {
            throw new InvalidArgumentException("Failed reflecting callable class [{$class}]: {$e->getMessage()}", previous: $e);
        }

        throw new InvalidArgumentException("Callable class [{$class}] requires constructor arguments and could not be resolved from the container.");
    }

    /**
     * @return array{0: bool, 1: mixed, 2: bool}
    */
    private static function resolveContextParameter(ArgumentMeta $parameter, InvocationContext $context): array
    {
        $found = match (strtolower($parameter->normalizedName)) {
            'value', 'actual', 'current', 'currentValue', 'item' => $context->hasPrimaryValue
                ? [true, $context->value, true]
                : [false, null, false],

            'initial', 'initialvalue', 'subject', 'rootvalue' => $context->hasInitialValue
                ? [true, $context->initialValue, false]
                : ($context->hasPrimaryValue ? [true, $context->value, false] : [false, null, false]),

            'update', 'event', 'inboundupdate' => $context->update !== null
                ? [true, $context->update, false]
                : ( $context->filterContext !== null && $context->filterContext->update !== null ?
                    [true, $context->filterContext->update, false]
                : ( $context->injected !== null && ($context->injected['message'] ?? $context->injected?->message ?? null) instanceof \KrubiK\DTOs\Message ?
                    [true, $context->injected, false]
                : (
                    [false, null, false]
                ))
            ),

            'filtercontext', 'filter_context', 'ctx' => $context->filterContext !== null
                ? [true, $context->filterContext, false]
                : [false, null, false],

            'context' => self::resolveAmbiguousContextParameter($parameter, $context),

            'icx'     => [true, $context, false],

            'bot', 'warlord', 'krubot' => self::resolveBotParameter($context),

            'message', 'msg' => self::resolveMessageParameter($context),

            'args', 'arguments', 'params' => [true, $context->runtimeContext, false],

            default => null,
        };

        $emptyFound = null;
        if($found !== null && \is_array($found) && isset($found[0]) && $found[0] === true) {
            if($found[1] === [])
                $emptyFound = $found;
            else
                return $found;
        }

        if ($context->update !== null && $parameter->acceptsObject($context->update)) {
            return [true, $context->update, false];
        }

        if ($context->filterContext !== null && $parameter->acceptsObject($context->filterContext)) {
            return [true, $context->filterContext, false];
        }

        // A typed InvocationContext parameter requests the current invocation
        // snapshot: for an examiner, this is the context whose value is the
        // resolved stage (95 in the example).
        if ($context->filterContext !== null && $parameter->isNamedType(InvocationContext::class)) {
            return [true, $context->filterContext, false];
        }

        return $emptyFound ?? [false, null, false];
    }

    /**
     * @return array{0: bool, 1: mixed}
    */
    private static function resolveFromContainer(ArgumentMeta $parameter): array
    {
        if (!function_exists('app')) {
            return [false, null];
        }

        foreach ($parameter->classCandidateTypes() as $className) {
            try {
                $instance = app($className);
                if (is_object($instance)) {
                    return [true, $instance];
                }
            } catch (Throwable) {
                continue;
            }
        }

        return [false, null];
    }

    /**
     * InvocationContext را از آرگومان‌های callable بیرون می‌کشد.
     * ترتیب: پارامتر تزریقی → $context['filter_context'|'fc'] → ساخت از $update.
    */
    private static function fetchIcx(
        mixed $update,
        array $context,
        ?InvocationContext $icx,
    ): ?InvocationContext {

        if ($icx instanceof InvocationContext) {
            return $icx;
        }

        $fromCtx = $context['filter_context'] ?? $context['fc'] ?? null;
        if ($fromCtx instanceof InvocationContext) {
            return $fromCtx;
        }

        if ($update instanceof UniversalInboundUpdate) {
            return InvocationContext::make(update: $update);
        }

        return null;
    }

    /**
     * @return array{0: bool, 1: mixed, 2: bool}
    */
    private static function resolveAmbiguousContextParameter(ArgumentMeta $parameter, InvocationContext $context): array
    {
        if ($parameter->acceptsBuiltin('array')) {
            return [true, $context->runtimeContext, false];
        }

        if ($context->filterContext !== null && ($parameter->hasNoType() || $parameter->acceptsObject($context->filterContext))) {
            return [true, $context->filterContext, false];
        }

        if ($parameter->hasNoType() || $parameter->allowsMixed) {
            return [true, $context->runtimeContext, false];
        }

        return [false, null, false];
    }

    /**
     * @return array{0: bool, 1: mixed, 2: bool}
    */
    private static function resolveBotParameter(InvocationContext $context): array
    {
        if (array_key_exists('bot', $context->extras)) {
            return [true, $context->extras['bot'], false];
        }

        if ($context->filterContext !== null && isset($context->filterContext->bot)) {
            return [true, $context->filterContext->bot, false];
        }

        if ($context->update !== null && isset($context->update->bot)) {
            return [true, $context->update->bot, false];
        }

        return [false, null, false];
    }

    /**
     * @return array{0: bool, 1: mixed, 2: bool}
    */
    private static function resolveMessageParameter(InvocationContext $context): array
    {
        if (array_key_exists('message', $context->extras)) {
            return [true, $context->extras['message'], false];
        }

        if ($context->filterContext !== null && method_exists($context->filterContext, 'message')) {
            return [true, $context->filterContext->message(), false];
        }

        if ($context->update !== null) {
            if (method_exists($context->update, 'message')) {
                return [true, $context->update->message(), false];
            }

            if (isset($context->update->message)) {
                return [true, $context->update->message, false];
            }
        }

        return [false, null, false];
    }

    /**
     * @return array{0: bool, 1: mixed}
    */
    private static function findExtra(ArgumentMeta $parameter, InvocationContext $context): array
    {
        if ($context->extras === []) {
            return [false, null];
        }

        if (array_key_exists($parameter->name, $context->extras)) {
            return [true, $context->extras[$parameter->name]];
        }

        foreach ($context->extras as $key => $value) {
            if (ArgumentMeta::normalizeName((string) $key) === $parameter->normalizedName) {
                return [true, $value];
            }

            if (is_object($value) && $parameter->acceptsObject($value)) {
                return [true, $value];
            }
        }

        return [false, null];
    }

    /**
     * @return array{0: bool, 1: mixed}
    */
    private static function resolveCustomParameter(ArgumentMeta $parameter, InvocationContext $context, ?\ReflectionFunctionAbstract $methodReflection = null): array
    {
        $bag = $context->parameterBag();
        if (array_key_exists($parameter->name, $bag)) {
            return [true, self::unwrapParameterValue($bag[$parameter->name], $parameter, $context)];
        }

        if (array_key_exists($parameter->normalizedName, $bag)) {
            return [true, self::unwrapParameterValue($bag[$parameter->normalizedName], $parameter, $context)];
        }

        foreach ($parameter->classCandidateTypes() as $classType) {
            if (array_key_exists($classType, $bag)) {
                return [true, self::unwrapParameterValue($bag[$classType], $parameter, $context)];
            }
        }

        $resolver = FBrain::parameterResolver();
        if ($resolver === null) {
            return [false, null];
        }

        // Legacy resolver signature:
        //   (ReflectionParameter, array $payload, Krubot $warlord, ReflectionMethod|ReflectionFunction $method)
        // Only call when all four prerequisites exist.
        $reflectionParam = $parameter->reflection;
        $bot             = $context->bot;
    
        if ($reflectionParam === null || $methodReflection === null || $bot === null) {
            return [false, null];
        }

        // PrimedAction قرارداد filter-style دارد؛ legacy resolver قرارداد ۴-آرگومانی.
        // پس wrapper را دور بزن و closure خام را صدا بزن تا همان امضای قبلی حفظ شود.
        $fn = $resolver instanceof PrimedAction
            ? $resolver->closure()
            : $resolver;

            try {
                $sentinel = new \stdClass();
                $result = $fn($parameter, $context, $sentinel);
                if ($result !== $sentinel) {
                    return [true, $result];
                }
            } catch (\TypeError) {
                // Resolver is not legacy-compatible; skip silently.
                return [false, null];
            }

        // JackPoint::injectParam contract: null = "no resolver claimed this parameter".
        return $result !== null ? [true, $result] : [false, null];
    }

    private static function unwrapParameterValue(mixed $entry, ArgumentMeta $parameter, InvocationContext $context): mixed
    {
        if ($entry instanceof Closure) {
            return $entry($parameter, $context);
        }

        return $entry;
    }
}

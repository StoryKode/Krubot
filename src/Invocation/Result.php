<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

use Closure;
use JsonSerializable;
use Stringable;

use Throwable;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Filters\Core\Exceptions\FalliblePanicException;

/**
 * Rust-inspired, Ultra-DX Result<T, E> Monad tailored for Krubot TitanFilters RC.9+.
 *
 * Allows callbacks inside tryFilter / tryMap / tryFilterMap and Nexus handlers to engage in
 * Railway-Oriented Programming (ROP), pattern matching (`matchVia`), surgical error recovery,
 * and zero-exception domain validation with maximum performance on PHP 8.2+ through PHP 8.5+.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
 *
 * @template-covariant TValue 
 * @template-covariant TError
*/
final readonly class Result implements JsonSerializable, Stringable
{

    // =========================================================================
    // 1. CORE & SMART FACTORIES
    // =========================================================================

    /**
     * @param bool                 $isOk    True if the operation succeeded (Ok branch).
     * @param T                    $value   Unwrapped success payload (null when Err).
     * @param E                    $error   Unwrapped failure payload (null when Ok).
     * @param array<string, mixed> $injects Zero-overhead downstream ExtraInjects carrier.
    */
    private function __construct(
        public bool $isOk,
        public mixed $value = null,
        public mixed $error = null,
        public array $injects = [],
    ) {}

    /**
     * Construct a successful Result carrying an optional ExtraInjects bag.
     *
     * @template U
     * @param U                    $value
     * @param array<string, mixed> $injects Optional downstream dependency injects.
     * @return self<U, never>
    */
    public static function ok(mixed $value = true, array $injects = []): self
    {
        // Flatten nested Result seamlessly while preserving accumulated injects
        if ($value instanceof self) {
            return $injects === []
                ? $value
                : new self(
                    $value->isOk,
                    $value->value,
                    $value->error,
                    $value->injects === [] ? $injects : \array_replace($value->injects, $injects)
                );
        }

        return new self(true, $value, null, $injects);
    }

    /**
     * Construct a failed Result carrying an error payload and optional context injects.
     *
     * @template F
     * @param F                    $error
     * @param array<string, mixed> $injects Optional telemetry/error context injects.
     * @return self<never, F>
    */
    public static function err(mixed $error = false, array $injects = []): self
    {
        if ($error instanceof self && !$error->isOk) {
            return $injects === []
                ? $error
                : new self(
                    false,
                    null,
                    $error->error,
                    $error->injects === [] ? $injects : \array_replace($error->injects, $injects)
                );
        }

        return new self(false, null, $error, $injects);
    }
    
    /**
     * Create a clean, semantic 'false' rejection (silent gate-closer) 
     * without an error payload or value.
    */
    public static function reject(): self
    {
        return new self(false, null, null);
    }

    /**
     * Normalize legacy boolean or mixed filter returns into a proper Result monad.
    */
    public static function make(mixed $returnVal): Result
    {
        if ($returnVal instanceof self) {
            return $returnVal;
        }

        if ($returnVal === true) {
            return self::ok();
        }

        if($returnVal instanceof Throwable) {
            return self::err($returnVal);
        }

        if ($returnVal === false || $returnVal === null) {
            return self::reject();
        }

        return self::ok($returnVal);
    }

    /**
     * Execute a callback safely and wrap its output or caught Throwable into a Result.
     *
     * Preserves KrubiK's uncatchable `FalliblePanicException` control-flow signal and
     * prevents double-wrapping if the callback already returns a `Result` instance.
     *
     * @param  callable(): mixed $callback
     * @return self<mixed, Throwable|mixed>
     * @throws FalliblePanicException
    */
    public static function tryRun(callable $callback, bool $catchPanicExceptions = false): self
    {
        try {
            $out = $callback();
            return $out instanceof self ? $out : self::ok($out);
        } catch (FalliblePanicException $panic) {

            if($catchPanicExceptions)
                return self::err($panic);

            // Never auto-swallow an explicit KrubiK panic abort signal
            throw $panic;

        } catch (Throwable $e) {
            return self::err($e);
        }
    }

    /**
     * Attach or merge additional downstream ExtraInjects into this Result instance
     * without mutating the current readonly object.
     *
     * @param array<string, mixed>|ExtraInjects|InvocationContext $extra
     * @return self<T, E>
    */
    public function withInjects(array|ExtraInjects|InvocationContext $extra): self
    {
        $normalized = match (true) {
            \is_array($extra)                 => $extra,
            $extra instanceof ExtraInjects    => $extra->all(),
            $extra instanceof InvocationContext     => $extra->toArray(),
        };

        if ($normalized === []) {
            return $this;
        }

        return new self(
            $this->isOk,
            $this->value,
            $this->error,
            $this->injects === [] ? $normalized : \array_replace($this->injects, $normalized)
        );
    }

    /**
     * ⚡ ENGINE FAST-PATH #1: Normalize any filter/callable return value (bool|array|Result|mixed)
     * into the canonical Filter contract `(bool|array)` while preserving all ExtraInjects!` while preserving all ExtraInjects!
     *
     * Used at the boundary of CallableFilter, MapFilter, FilterMapFilter, AndFilter,
     * OrFilter, SuperComboCombinator, and FilterAdaptersTurbine.
     *
     * Accepts both legacy string aliases and dual-channel inject specs:
     *   'orders'                       → named channel only
     *    OrderList::class              → FQCN channel only
     *   ['orders', OrderList::class]   → named + typed FQCN
     *   ['name' => 'orders', 'type' => OrderList::class]
     *
     * @param string|array|null    $alias         Optional target key for scalar/array projection.
     * @param array<string, mixed> $baseInjects   Existing accumulated ExtraInjects in the pipeline.
     * @param bool                 $allowFalseVal Whether a successful `Result::ok(false)` is a valid
     *                                            projected value (true in MapFilter, false in Gate filters).
     * @return bool|array<string, mixed>
    */
    public function toFilterOutcome(
        string|array|null $alias = null,
        array $baseInjects = [],
        bool $allowFalseVal = false,
    ): bool|array {
        // 1. Err branch always rejects standard filter gates
        if (!$this->isOk) {
            return false;
        }

        $spec = ExtraInjects::decodeInjectionCommand($alias);
        $name = $spec['name'];
        $type = $spec['type'];
        $val  = $this->value;

        // 2. Gate context + strictly-false payload without explicit projection -> reject
        if ($val === false && !$allowFalseVal && $name === null && $type === null) {
            return false;
        }

        // 3. Sideband injects + accumulated pipeline injects
        $merged = $baseInjects;
        if ($this->injects !== []) {
            $merged = $merged === [] ? $this->injects : \array_replace($merged, $this->injects);
        }

        // 4. Explicit alias/type projection via dual-channel payload
        if ($name !== null || $type !== null) {
            foreach (ExtraInjects::buildInjectionPayload($val, $name, $type) as $key => $item) {
                $merged[$key] = $item;
            }

            return $merged;
        }

        // 5. Unaliased payload normalization (unchanged behavior)
        if (\is_array($val)) {
            if ($val === []) {
                return $merged !== [] ? $merged : true;
            }

            return $merged === [] ? $val : \array_replace($merged, $val);
        }

        if ($val instanceof ExtraInjects) {
            $bag = $val->toArray();
            return $merged === [] ? ($bag !== [] ? $bag : true) : \array_replace($merged, $bag);
        }

        if ($val instanceof InvocationContext) {
            $bag = $val->toArray();
            return $merged === [] ? ($bag !== [] ? $bag : true) : \array_replace($merged, $bag);
        }

        if ($val === true || $val === null) {
            return $merged !== [] ? $merged : true;
        }

        // Non-array domain object or scalar without explicit alias:
        // Store under `_result` (and keep any sideband injects).
        $merged['_result'] = $val;
        return $merged;
    }

    /**
     * ⚡ ENGINE FAST-PATH #2: Static universal normalizer for ANY raw return value
     * produced by user closures, Invokable objects, or FilterAdaptor instances.
     *
     * Zero allocation on the common `bool` or `array` fast path!
     *
     * @param mixed                $raw           Raw return value from a filter or callable.
     * @param array<string, mixed> $currentCtx    Current accumulated ExtraInjects in the chain.
     * @param string|array|null    $alias         Optional projection key.
     * @param bool                 $isMapContext  True if inside an unconditional Map projection.
     * @return bool|array<string, mixed>
    */
    public static function normalizeFilterReturn(
        mixed $raw,
        array $currentCtx = [],
        string|array|null $alias = null,
        bool $isMapContext = false,
    ): bool|array {
        // Fast-path 1: Native Result monad
        if ($raw instanceof self) {
            return $raw->toFilterOutcome($alias, $currentCtx, $isMapContext);
        }

        // Fast-path 2: Explicit Alias/Type projection mode
        if ($alias !== null && $alias !== '' && $alias !== []) {
            if (!$isMapContext && ($raw === false || $raw === null)) {
                return false;
            }

            $spec = ExtraInjects::decodeInjectionCommand($alias);

            foreach (ExtraInjects::buildInjectionPayload($raw, $spec['name'], $spec['type']) as $key => $item) {
                $currentCtx[$key] = $item;
            }

            return $currentCtx;
        }

        // Fast-path 3: Native boolean
        if (\is_bool($raw)) {
            if ($raw === false) {
                return false;
            }

            return $currentCtx !== [] ? $currentCtx : true;
        }

        // Fast-path 4: Native associative array (ExtraInjects delta)
        if (\is_array($raw)) {
            if ($raw === []) {
                return $currentCtx !== [] ? $currentCtx : true;
            }

            return $currentCtx === [] ? $raw : \array_replace($currentCtx, $raw);
        }

        // Fast-path 5: ExtraInjects / InvocationContext wrappers
        if ($raw instanceof ExtraInjects) {
            $arr = $raw->toArray();
            return $currentCtx === [] ? ($arr !== [] ? $arr : true) : \array_replace($currentCtx, $arr);
        }

        if ($raw instanceof InvocationContext) {
            $arr = $raw->toArray();
            return $currentCtx === [] ? ($arr !== [] ? $arr : true) : \array_replace($currentCtx, $arr);
        }

        // Null in gate context -> false; truthy scalar/object -> pass + preserve context
        if ($raw === null) {
            return false;
        }

        return $currentCtx !== [] ? $currentCtx : true;
    }

    /**
     * Universal cascade resolver: FilterAdaptor → Result → bool|array.
     *
     * Supports the "lazy filter reference" pattern where any filter may
     * return a FilterAdaptor (not just bool|array|Result); the engine
     * will invoke that child filter and cascade until a terminal outcome
     * is produced.
     *
     * Also unwraps Result whose value is a FilterAdaptor (cascade).
     *
     * @param  mixed                $raw       The raw return of any filter
     * @param  mixed                $update    The running update
     * @param  array<string, mixed> $context   Invocation context for nested filters
     * @param  array<string, mixed> $currentCtx Accumulated injects from caller
     * @param  int                  $maxDepth  Hard safety limit (default 16)
     * @return bool|array<string, mixed>
    */
    public static function resolveToFilterOutcome(
        mixed $raw,
        mixed $update,
        array $context,
        array $currentCtx = [],
        int $maxDepth = 16,
    ): bool|array {
        $depth = 0;

        while ($depth < $maxDepth) {
            // ── 1. FilterAdaptor → invoke and continue cascade ──
            if ($raw instanceof FilterAdaptor) {
                $raw = $raw($update, $context);
                $depth++;
                continue;
            }

            // ── 2. Result whose value wraps a FilterAdaptor → cascade ──
            if ($raw instanceof self) {
                if (!$raw->isOk()) {
                    return false;
                }
                $inner = $raw->value();
                if ($inner instanceof FilterAdaptor) {
                    if ($raw->injects !== []) {
                        $currentCtx = $currentCtx === []
                            ? $raw->injects
                            : \array_replace($currentCtx, $raw->injects);
                    }
                    $raw = $inner;
                    $depth++;
                    continue;
                }
            }

            // ── 3. Terminal: existing normalizer (Result → bool|array too) ──
            return self::normalizeFilterReturn($raw, $currentCtx);
        }

        return false; // cascade depth exceeded → safe reject
    }

    /**
     * Lift a nullable value into a Result: `Ok($value)` if non-null, else `Err($error)`.
     *
     * Ideal for database lookups (`User::find(...)`) or cache reads inside filters and handlers.
     * If `$error` is a Closure, it is lazily evaluated only when `$value === null`.
     *
     * @template UValue
     * @template UError
     * @param  UValue|null                 $value
     * @param  UError|Closure(): UError    $error
     * @return self<UValue, UError>
    */
    public static function fromNullable(mixed $value, mixed $error = 'NULL_VALUE'): self
    {
        if ($value !== null) {
            return self::ok($value);
        }

        return self::err($error instanceof Closure ? $error() : $error);
    }

    /**
     * Conditionally construct an `Ok` or `Err` Result without verbose `if/else` blocks.
     *
     * Both `$value` and `$error` may be passed as lazy `Closure`s so only the winning branch runs.
     *
     * @param  bool|Closure(): bool $condition
     * @param  mixed                $value
     * @param  mixed                $error
     * @return self<mixed, mixed>
    */
    public static function when(bool|Closure $condition, mixed $value = true, mixed $error = false): self
    {
        $passed = $condition instanceof Closure ? (bool) $condition() : $condition;

        if ($passed) {
            return self::ok($value instanceof Closure ? $value() : $value);
        }

        return self::err($error instanceof Closure ? $error() : $error);
    }

    /**
     * Combine an array of `Result` instances into a single `Result<array, E>`.
     *
     * Preserves array keys. Short-circuits and returns the very first `Err` encountered!
     *
     * @param  array<int|string, self<mixed, mixed>> $results
     * @return self<array<int|string, mixed>, mixed>
    */
    public static function all(array $results): self
    {
        $collected = [];

        foreach ($results as $key => $item) {
            if (!$item instanceof self) {
                $collected[$key] = $item;
                continue;
            }

            if (!$item->isOk) {
                return $item;
            }

            $collected[$key] = $item->value;
        }

        return self::ok($collected);
    }

    // =========================================================================
    // 2. STATE INSPECTION & ZERO-CLOSURE PREDICATES
    // =========================================================================

    /**
     * Check whether the Result represents a successful computation.
    */
    public function positive(bool $checkValue = false): bool
    {

        if($checkValue) {
            if($this->value === null || $this->value === false)
                return false;
        }

        return $this->isOk && $this->error === null;

    }

    public function isOk(bool $checkValue = false): bool
    {
        return $this->positive($checkValue);
    }

    /**
     * Check whether the Result represents a negative computation.
    */
    public function negative(bool $checkValue = false): bool
    {
        if($checkValue) {
            if($this->value === null || $this->value === false)
                return true;
        }

        return $this->isOk === false || $this->error !== null;
    }

    /**
     * Determine whether the result represents a silent logical rejection 
     * (success = false, error = null, value = null).
    */
    public function rejected(): bool
    {
        return $this->isOk === false && $this->error === null && $this->value === null;
    }

    public function isRejected(): bool
    {
        return $this->rejected();
    }

    /**
     * Check whether the Result represents a failed computation.
    */
    public function isErr(): bool
    {
        return !$this->isOk;
    }

    /**
     * Return true if the Result is `Ok` AND the encapsulated value satisfies the predicate.
     *
     * @param  callable(TValue): bool $predicate
     * @return bool
    */
    public function isOkAnd(callable $predicate): bool
    {
        return $this->isOk && (bool) $predicate($this->value);
    }

    /**
     * Check if this is `Ok` and its value strictly equals `$expected` (zero-closure check).
     * 
     * @Todo: Must be Get VeryVery Smarter
    */
    public function contains(mixed $expected): bool
    {
        return $this->isOk && $this->value === $expected;
    }

    /**
     * Return true if the Result is `Err` AND the encapsulated error satisfies the predicate.
     *
     * @param  callable(TError): bool $predicate
     * @return bool
    */
    public function isErrAnd(callable $predicate): bool
    {
        return !$this->isOk && (bool) $predicate($this->error);
    }

    /**
     * Check if this result `Err` matches `$expectedError` (supports exact value or Throwable class-string).
    */
    public function hasErr(mixed $matchingRule = false): bool // oldname was :: expectedError_Or_checkValue_Or_Null
    {

        if ($this->isOk) {
            return false;
        }

        if ($this->error === $matchingRule) {
            return true;
        }

        if($matchingRule === true) {
            if($this->value === null || $this->value === false)
                return true;
        }

        // Support checking exception class hierarchy directly: $res->hasErr(RuntimeException::class)
        if (\is_string($matchingRule) && \is_object($this->error) && \is_a($this->error, $matchingRule)) {
            return true;
        }

        return $this->error !== null;

    }

    /**
     * Check whether the Result represents a failed computation.
     *
     * Example: `$res->containsErr('EMPTY_PROMPT_DETECTED')` or `$res->containsErr(PDOException::class)`.
    */
    public function containsErr(mixed $matchingRule = false): bool
    {
        return $this->hasErr($matchingRule);
    }

    // =========================================================================
    // 3. PATTERN MATCHING (`matchVia`) & SAFE UNWRAPPING
    // =========================================================================

    /**
     * [THE CROWN JEWEL] Exhaustive Pattern Matching over `Ok` and `Err` branches (`matchVia`).
     *
     * Ultra-DX Superpower:
     *  - Both `$onOk` and `$onErr` accept a standard `callable(mixed): mixed`.
     *  - `$onErr` ALSO accepts an associative lookup `array` (e.g. `['EMPTY' => '...', 'default' => '...']`)
     *    or a direct scalar value for ultra-concise inline error-to-message mapping!
     *  - `$onOk` ALSO accepts a direct scalar/value if you want a constant response on success.
     *
     * @template UOut
     * @param  (callable(TValue): UOut)|UOut                          $onOk
     * @param  (callable(TError): UOut)|array<int|string, UOut>|UOut  $onErr
     * @return UOut
    */
    public function matchVia(mixed $onOk, mixed $onErr): mixed
    {
        if ($this->isOk) {
            return \is_callable($onOk) ? $onOk($this->value) : $onOk;
        }

        if (\is_callable($onErr)) {
            return $onErr($this->error);
        }

        // Ultra-DX: Allow passing an associative map directly to $onErr!
        if (\is_array($onErr)) {
            if ((\is_string($this->error) || \is_int($this->error)) && \array_key_exists($this->error, $onErr)) {
                $matched = $onErr[$this->error];
                return $matched instanceof Closure ? $matched($this->error) : $matched;
            }

            if (\is_object($this->error)) {
                foreach ($onErr as $key => $handler) {
                    if (\is_string($key) && \is_a($this->error, $key)) {
                        return $handler instanceof Closure ? $handler($this->error) : $handler;
                    }
                }
            }

            if (\array_key_exists('default', $onErr)) {
                $fallback = $onErr['default'];
                return $fallback instanceof Closure ? $fallback($this->error) : $fallback;
            }

            if (\array_key_exists('_', $onErr)) {
                $fallback = $onErr['_'];
                return $fallback instanceof Closure ? $fallback($this->error) : $fallback;
            }
        }

        return $onErr;
    }

    /**
     * Safe, exception-free accessor for the success payload (`null` if `Err`).
     *
     * @return TValue|null
    */
    public function value(): mixed
    {
        return $this->isOk ? $this->value : null;
    }

    /**
     * Return the raw error payload (`null` if `Ok`).
     *
     * @return TError|null
    */
    public function error(): mixed
    {
        return $this->error;
    }

    /**
     * Unwrap the inner `Ok` value, or throw the underlying Throwable / `FalliblePanicException`.
     *
     * @return TValue
     * @throws Throwable|FalliblePanicException
    */
    public function unwrap(): mixed
    {
        if ($this->isOk) {
            return $this->value;
        }

        if ($this->error instanceof Throwable) {
            throw $this->error;
        }

        throw new FalliblePanicException(
            'Called Result::unwrap() on an Err value.',
            errorPayload: $this->error,
        );
    }

    /**
     * Unwrap the `Ok` value or throw a `FalliblePanicException` with a custom semantic message.
     *
     * @param  string $message Custom panic context message.
     * @return TValue
     * @throws FalliblePanicException
    */
    public function expect(string $message): mixed
    {
        if ($this->isOk) {
            return $this->value;
        }

        throw new FalliblePanicException(
            $message,
            errorPayload: $this->error,
            previous: $this->error instanceof Throwable ? $this->error : null,
        );
    }

    /**
     * Unwrap the `Ok` value or return a static default fallback value.
     *
     * @template UDefault
     * @param  UDefault $default
     * @return TValue|UDefault
    */
    public function unwrapOr(mixed $default = null): mixed
    {
        return $this->isOk ? $this->value : $default;
    }

    /**
     * Unwrap the `Ok` value or lazily compute a fallback from the error payload.
     *
     * @template UDefault
     * @param  callable(TError): UDefault $fallback
     * @return TValue|UDefault
    */
    public function unwrapOrElse(callable $fallback): mixed
    {
        return $this->isOk ? $this->value : $fallback($this->error);
    }

    /**
     * Unwrap the `Err` payload, or panic if the Result is actually `Ok`.
     *
     * @return TError
     * @throws FalliblePanicException
    */
    public function unwrapErr(): mixed
    {
        if (!$this->isOk) {
            return $this->error;
        }

        throw new FalliblePanicException(
            'Called Result::unwrapErr() on an Ok value.',
            errorPayload: $this->value,
        );
    }

    // =========================================================================
    // 4. FUNCTOR & MONADIC TRANSFORMATIONS (RAILWAY-ORIENTED PIPELINES)
    // =========================================================================

    /**
     * Transform the `Ok` value using `$mapper`, leaving an `Err` untouched.
     *
     * @template UValue
     * @param  callable(TValue): UValue $mapper
     * @return self<UValue, TError>
    */
    public function map(callable $mapper): self
    {
        if (!$this->isOk) {
            return $this;
        }

        return self::ok($mapper($this->value));
    }

    /**
     * Apply `$mapper` to the `Ok` value and return it directly, or return `$default` on `Err`.
     *
     * @template UOut
     * @param  UOut                     $default
     * @param  callable(TValue): UOut   $mapper
     * @return UOut
    */
    public function mapOr(mixed $default, callable $mapper): mixed
    {
        return $this->isOk ? $mapper($this->value) : $default;
    }

    /**
     * Apply `$mapper` to the `Ok` value, or lazily compute `$defaultFn($error)` on `Err`.
     *
     * @template UOut
     * @param  callable(TError): UOut $defaultFn
     * @param  callable(TValue): UOut $mapper
     * @return UOut
    */
    public function mapOrElse(callable $defaultFn, callable $mapper): mixed
    {
        return $this->isOk ? $mapper($this->value) : $defaultFn($this->error);
    }

    /**
     * Transform the `Err` payload using `$errorMapper`, leaving an `Ok` untouched.
     *
     * Perfect for translating low-level exceptions into clean domain error codes.
     *
     * @template UError
     * @param  callable(TError): UError $errorMapper
     * @return self<TValue, UError>
    */
    public function mapErr(callable $errorMapper): self
    {
        if ($this->isOk) {
            return $this;
        }

        return self::err($errorMapper($this->error));
    }

    /**
     * Monadic bind (`flatMap`): chain another fallible operation if this Result is `Ok`.
     *
     * If `$next` returns a raw value instead of a `Result`, it is automatically lifted into `Result::ok()`.
     * If `$next` throws an exception, it is safely captured as `Result::err($e)` (unless it's a Panic!).
     *
     * @template UValue
     * @param  callable(TValue): (self<UValue, mixed>|UValue) $next
     * @return self<UValue, mixed>
    */
    public function andThen(callable $next): self
    {
        if (!$this->isOk) {
            return $this;
        }

        return self::tryRun(fn(): mixed => $next($this->value));
    }

    /**
     * Error recovery (`orElse`): if `Err`, invoke `$recovery($error)` to heal or remap the failure.
     *
     * If `$recovery` returns a `Result`, that Result becomes the new state; otherwise its return
     * value is wrapped in `Result::ok($recoveredValue)`.
     *
     * @param  callable(TError): mixed $recovery
     * @return self<mixed, mixed>
    */
    public function orElse(callable $recovery): self
    {
        if ($this->isOk) {
            return $this;
        }

        return self::tryRun(fn(): mixed => $recovery($this->error));
    }

    /**
     * Validate the `Ok` value with `$predicate`; if it returns false, downgrade to `Err($error)`.
     *
     * `$error` can be a static reason/code or a `Closure(TValue): mixed` that builds a dynamic error.
     *
     * @param  callable(TValue): bool $predicate
     * @param  mixed                  $error
     * @return self<TValue, mixed>
    */
    public function filterVia(callable $predicate, mixed $error = 'FILTER_REJECTED'): self
    {
        if (!$this->isOk) {
            return $this;
        }

        if ($predicate($this->value)) {
            return $this;
        }

        return self::err($error instanceof Closure ? $error($this->value) : $error);
    }

    /**
     * Inverse of `filterVia()`: downgrade `Ok` to `Err($error)` if `$predicate($value)` returns TRUE.
     *
     * Example: `$result->reject(fn(string $s) => str_contains($s, 'badword'), 'PROFANITY_DETECTED')`
     *
     * @param  callable(TValue): bool $predicate
     * @param  mixed                  $error
     * @return self<TValue, mixed>
    */
    public function rejectIf(callable $predicate, mixed $error = 'REJECTED'): self
    {
        if (!$this->isOk) {
            return $this;
        }

        if ($predicate($this->value)) {
            return self::err($error instanceof Closure ? $error($this->value) : $error);
        }

        return $this;
    }

    /**
     * Surgically heal a specific error code or Throwable class into `Ok($fallbackValue)`.
     *
     * Leaves any non-matching `Err` or existing `Ok` untouched!
     *
     * @param  mixed $expectedError Exact error code (e.g. `'EMPTY_PROMPT'`) or Throwable class-string.
     * @param  mixed $fallbackValue Static replacement value or `Closure(TError): mixed`.
     * @return self<mixed, TError>
    */
    public function recover(mixed $expectedError, mixed $fallbackValue): self
    {
        if (!$this->containsErr($expectedError)) {
            return $this;
        }

        $healed = $fallbackValue instanceof Closure
            ? $fallbackValue($this->error)
            : $fallbackValue;

        return $healed instanceof self ? $healed : self::ok($healed);
    }

    // =========================================================================
    // 5. SIDE-EFFECT TAPS & KRUBIK ECOSYSTEM BRIDGES
    // =========================================================================

    /**
     * Execute a side-effect callback with the `Ok` value (logging, metrics) and return `$this`.
     *
     * @param  callable(TValue): void $callback
     * @return self<TValue, TError>
    */
    public function inspect(callable $callback): self
    {
        if ($this->isOk) {
            $callback($this->value);
        }

        return $this;
    }

    /**
     * Execute a side-effect callback with the `Err` payload and return `$this`.
     *
     * @param  callable(TError): void $callback
     * @return self<TValue, TError>
    */
    public function inspectErr(callable $callback): self
    {
        if (!$this->isOk) {
            $callback($this->error);
        }

        return $this;
    }

    /**
     * Pass the entire `Result` instance to `$callback` regardless of state and return `$this`.
     *
     * @param  callable(self<TValue, TError>): void $callback
     * @return self<TValue, TError>
    */
    public function tap(callable $callback): self
    {
        $callback($this);

        return $this;
    }

    /**
     * Convert the Result directly into a KrubiK `ExtraInjects`-compatible payload array.
     *
     * Allows any custom filter or middleware to project a `Result` straight into handler DI parameters!
     *
     * @param  string|null $valueKey  Parameter name for the unwrapped value (e.g. `'cleanPrompt'`).
     * @param  string      $errorKey  Parameter name for the error payload (default `'fallible_error'`).
     * @param  string      $resultKey Parameter name for the Result object itself (default `'fallible_result'`).
     * @return array<string, mixed>
    */
    public function toExtraInjects(
        ?string $valueKey = null,
        string $errorKey = 'fallible_error',
        string $resultKey = 'fallible_result',
    ): array {
        $injects = [$resultKey => $this];

        if ($this->isOk) {
            if ($valueKey !== null && $valueKey !== '') {
                $injects[$valueKey] = $this->value;
            }
            $injects[$errorKey] = null;
        } else {
            if ($valueKey !== null && $valueKey !== '') {
                $injects[$valueKey] = null;
            }
            $injects[$errorKey] = $this->error;
        }

        return $injects;
    }

    /**
     * Serialize the Result cleanly for JSON responses, debug dumps, or telemetry logs.
     *
     * @return array{ok: bool, value: mixed, error: mixed}
    */
    public function jsonSerialize(): array
    {
        return [
            'ok'    => $this->isOk,
            'value' => $this->value,
            'error' => $this->error instanceof Throwable
                ? [
                    'exception' => $this->error::class,
                    'message'   => $this->error->getMessage(),
                    'code'      => $this->error->getCode(),
                ]
                : $this->error,
        ];
    }

    /**
     * Render a human-readable diagnostic representation (`Ok(...)` or `Err(...)`).
    */
    public function __toString(): string
    {
        if ($this->isOk) {

            $val = ( \is_scalar($this->value) || $this->value === null )
                ?
                    \var_export($this->value, true) // use HyperFast PHP Native
                :
                (
                    ($this->value instanceof \Stringable)
                    ?
                    ((string) $this->value)
                    :
                    \get_debug_type($this->value) // @Todo: Connect to KrubiK HyperInspctro
                );
                
            return "Ok({$val})";
        }

        $err = $this->error instanceof Throwable
            ? $this->error::class . ': ' . $this->error->getMessage()
            :
            (
                ( \is_scalar($this->error) || $this->error === null )
                ?
                    \var_export($this->error, true) // use HyperFast PHP Native
                :
                (
                    ($this->error instanceof \Stringable) // Really Far Edge Case is to pass a RichMan instance as an error !!!
                    ?
                    ((string) $this->error)
                    :
                    \get_debug_type($this->error) // @Todo: Connect to KrubiK HyperInspctro
                )

            );

        return "Err({$err})";
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\PowerKit\Fallible;

use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Filters\Core\Exceptions\FalliblePanicException;
use KrubiK\Filters\Core\Enums\FalliblePolicy;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\{
    ActionArmory, PrimedAction, Result
};

use Throwable;

/**
 * Unified high-performance implementation for both `try_map` and `try_filter_map`.
 * matching KrubiK TitanFilters RC.9+ `ExtraInjects` and `MagicDataFilter` semantics.
 *
 *  - `forFilterMap()` → Result<Option<T>, E> semantics: null/false means None → reject.
 *  - `forMap()`       → Result<T, E> semantics: always projects on Ok.
 *
 * Supports dual-channel injection specs:
 *   'orders' | ['orders', OrderList::class] | ['type' => OrderList::class]
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class TryFilterMapFilter extends Filter
{
    private readonly PrimedAction $compiledMapper;
    private readonly ?PrimedAction $compiledCatcher;

    private readonly ?string $injectName;
    private readonly ?string $injectType;

    /**
     * @param callable|string|array $mapper The fallible transformation/filtering callback
     * @param string|array<int|string, string|null>|null $injectAs Explicit parameter name &/ FQCN for handler DI (if null, auto-inferred from array keys or object class)
     * @param bool $rejectOnNullOrFalse True = `try_filter_map` (Result<Option<T>, E>), False = `try_map` (Result<T, E>)
     * @param FalliblePolicy $policy Error handling strategy on Throwable or Result::err()
     * @param callable|string|array|null $onError Optional error hook / fallback mapper
     * @param string $errorInjectKey Context key if policy is CaptureIntoContext
     * @param list<class-string<Throwable>> $catchOnly Whitelist of Throwable classes to intercept
     * @param bool $isImportant Whether to run even if an earlier filter in the AND chain failed
     */
    private function __construct(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        private readonly bool $rejectOnNullOrFalse = true,
        private readonly FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        private readonly string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        private readonly ?string $retriedResultKey = null, // FalliblePolicy::DEFAULT_RETRIED_KEY,
        private readonly array $catchOnly = [],
        private readonly bool $isImportant = false,
    ) {
        $spec = ExtraInjects::decodeInjectionCommand($injectAs);

        $this->injectName = $spec['name'];
        $this->injectType = $spec['type'];

        $this->compiledMapper  = ActionArmory::mobilize($mapper);
        $this->compiledCatcher = $onError !== null ? ActionArmory::mobilize($onError) : null;
    }

    /**
     * Factory for `try_filter_map`
     *
     * Rejects silently on null/false; triggers FalliblePolicy on Err/Throwable.
     */
    public static function forFilterMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
        ?string $retriedResultKey = null, // FalliblePolicy::DEFAULT_RETRIED_KEY,
    ): self {
        return new self(
            mapper: $mapper,
            injectAs: $injectAs,
            rejectOnNullOrFalse: true,
            policy: $policy,
            onError: $onError,
            errorInjectKey: $errorInjectKey,
            retriedResultKey: $retriedResultKey,
            catchOnly: $catchOnly,
            isImportant: $important,
        );
    }

    /**
     * Factory for `try_map`
     * 
     * Always projects value on Ok; triggers FalliblePolicy on Err/Throwable.
     */
    public static function forMap(
        callable|string|array $mapper,
        string|array|null $injectAs = null,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
        ?string $retriedResultKey = null, // FalliblePolicy::DEFAULT_RETRIED_KEY,
    ): self {
        return new self(
            mapper: $mapper,
            injectAs: $injectAs,
            rejectOnNullOrFalse: false,
            policy: $policy,
            onError: $onError,
            errorInjectKey: $errorInjectKey,
            retriedResultKey: $retriedResultKey,
            catchOnly: $catchOnly,
            isImportant: $important,
        );
    }

    public function isPure(): bool
    {
        return false;
    }

    public function important(): bool
    {
        return $this->isImportant || $this->policy === FalliblePolicy::CaptureIntoContext;
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        try {
            $output = ($this->compiledMapper)($update, $context);

            // ── Result monad — preserve sideband injects ───────────
            $resultInjects = null;
            if ($output instanceof Result) {
                if ($output->isErr()) {
                    return $this->handleFailure($output->error(), $update, $context);
                }

                // Unwrap explicit Result monad if returned by user callback
                if ($output->injects !== []) {
                    $resultInjects = $output->injects;
                }
                $output = $output->unwrap();
            }

            $normalized = $this->normalizeSuccessOutput($output);

            if ($resultInjects !== null && is_array($normalized)) {
                return array_replace($resultInjects, $normalized);
            }

            return $normalized;
        } catch (FalliblePanicException $panic) {
            throw $panic;
        } catch (Throwable $e) {
            if (!$this->shouldCatch($e)) {
                throw $e;
            }
            return $this->handleFailure($e, $update, $context);
        }
    }

    /**
     * Normalize the success payload into `bool|array<string, mixed>` SSoT per TitanFilter contract.
     *
     * @return bool|array<string, mixed>|Result|FilterAdaptor
    */
    private function normalizeSuccessOutput(mixed $output): bool|array|Result|FilterAdaptor
    {
        // 0> for FilterMap/`try_filter_map`: null/false → None → reject (dptree semantics)
        if ($this->rejectOnNullOrFalse && ($output === null || $output === false)) {
            return false;
        }

        $retryKey = $this->retriedResultKey ?? FalliblePolicy::DEFAULT_RETRIED_KEY;

        // 1. Dual-channel projection (name and/or FQCN injection)
        if ($this->injectName !== null || $this->injectType !== null) {
            return [
                $retryKey                          => $output,
                ...ExtraInjects::buildInjectionPayload($output, $this->injectName, $this->injectType),
                FalliblePolicy::DEFAULT_RESULT_KEY => Result::ok($output),
            ];
        }

        // 2. Associative array passthrough
        // 2-> Array — fast-path list wrapping + numeric-key filter
        if (is_array($output)) {
            if ($output === []) {
                return !$this->rejectOnNullOrFalse;
            }

            // Fast path (C-level): pure list → wrap under 'mpdv' (preserve data)
            if (\array_is_list($output)) {
                return ['mpdv' => $output];
            }

            $named = [];
            foreach ($output as $k => $v) {
                if (is_string($k) && $k !== '' && !is_numeric($k)) {
                    $named[$k] = $v;
                }
            }

            return $named !== [] ? $named : ['mpdv' => $output];
        }

        // 3. Object without explicit projection →  FQCN + camelCase short name
        if (is_object($output)) {
            return ExtraInjects::buildInjectionPayload($output);
        }

        // 4. Scalar / null / false (forMap-only; forFilterMap null/false rejected above, in section Zer0)
        //    — project under 'mp_val' (matches MapFilter behavior).
        return ['mp_val' => $output];
    }

    private function handleFailure(mixed $error, mixed $update, array $context): bool|array|Result|FilterAdaptor
    {
        if ($this->compiledCatcher !== null) {
            $errCtx = ExtraInjects::withContext($context, [
                $this->errorInjectKey => $error,
                'error'               => $error,        // ★ NEW — short alias for fn($error)
                'exception'           => $error instanceof Throwable ? $error : null,
            ]);

            $fallback = ($this->compiledCatcher)($update, $errCtx);

            // Fallback may act as `unwrapOrElse` value mapper
            if ($fallback instanceof Result) {
                if ($fallback->isOk()) {
                    return $this->normalizeSuccessOutput($fallback->unwrap());
                }
                $error = $fallback->error();
            } elseif ($fallback !== null && $fallback !== false) {
                // Allow $onError to act as a fallback value mapper if it returns a non-null/non-false value
                return $this->normalizeSuccessOutput($fallback);
            }
        }

        return match ($this->policy) {
            FalliblePolicy::RejectSilently,
            FalliblePolicy::RejectAndReport => false,

            FalliblePolicy::CaptureIntoContext => [
                $this->errorInjectKey         => $error,
                FalliblePolicy::DEFAULT_RESULT_KEY => Result::err($error),
                ...(($this->injectName !== null || $this->injectType !== null)
                    ? ExtraInjects::buildInjectionPayload(null, $this->injectName, $this->injectType)
                    : []),
            ],

            FalliblePolicy::PanicAbort => throw new FalliblePanicException(
                message: $error instanceof Throwable
                    ? sprintf('[KrubiK TryFilterMap Panic] %s', $error->getMessage())
                    : '[KrubiK TryFilterMap Panic] Explicit Result::err() triggered PanicAbort.',
                errorPayload: $error,
                filterName: self::class,
                previous: $error instanceof Throwable ? $error : null,
            ),
        };
    }

    private function shouldCatch(Throwable $e): bool
    {
        if ($this->catchOnly === []) {
            return true;
        }
        foreach ($this->catchOnly as $allowedClass) {
            if ($e instanceof $allowedClass) {
                return true;
            }
        }
        return false;
    }
}

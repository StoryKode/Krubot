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
 * Fallible boolean guard filter (`try_filter`).
 *
 * Evaluates a callback via zero-reflection PrimedAction.
 * - If the callback returns `true` or `Result::ok(true)` -> passes (`true`).
 * - If the callback returns `false` or `Result::ok(false)` -> rejects (`false`).
 * - If the callback throws a `Throwable` or returns `Result::err($e)` -> handles
 *   according to the configured `FalliblePolicy` (RejectSilently, RejectAndReport,
 *   CaptureIntoContext, or PanicAbort).
 * 
 *  - `true` / `Result::ok(true)` → passes.
 *  - `false` / `null` / `[]`     → rejects.
 *  - `Throwable` / `Result::err` → handled per `FalliblePolicy`.
 *
 * Note: `PrimedAction` exposes `__invoke()` but NOT `invoke()`;
 * all call sites here use `($callable)(...)` consistently.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class TryFilter extends Filter
{
    private readonly PrimedAction $compiledGuard;
    private readonly ?PrimedAction $compiledCatcher;

    /**
     * @param callable|string|array $guard The fallible predicate callback
     * @param FalliblePolicy $policy Reaction strategy when an error/exception occurs
     * @param (callable( mixed $error, mixed $update, array $context ): (bool|array|void))|null $onError Optional custom error handler
     * @param string $errorInjectKey Key name in ExtraInjects when policy is CaptureIntoContext
     * @param list<class-string<Throwable>> $catchOnly Specific exception classes to catch (empty = catch all Throwable)
     * @param bool $isImportant Whether this filter must run even if prior chain failed
    */
    private function __construct(
        callable|string|array $guard,
        private readonly FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        private readonly string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        private readonly array $catchOnly = [],
        private readonly bool $isImportant = false,
    ) {
        // Compile callable once at boot/registration time
        $this->compiledGuard   = ActionArmory::mobilize($guard);
        $this->compiledCatcher = $onError !== null ? ActionArmory::mobilize($onError) : null;
    }

    public static function make(
        callable|string|array $guard,
        FalliblePolicy $policy = FalliblePolicy::RejectSilently,
        callable|string|array|null $onError = null,
        string $errorInjectKey = FalliblePolicy::DEFAULT_ERROR_KEY,
        array $catchOnly = [],
        bool $important = false,
    ): self {
        return new self($guard, $policy, $onError, $errorInjectKey, $catchOnly, $important);
    }

    public function isPure(): bool
    {
        // Fallible filters may execute I/O or trigger error hooks, so mark impure by default
        return false;
    }

    public function important(): bool
    {
        return $this->isImportant || $this->policy === FalliblePolicy::CaptureIntoContext;
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        try {
            $raw = ($this->compiledGuard)($update, $context);

            // ── Result monad — preserve sideband injects ───────────
            $resultInjects = null;
            if ($raw instanceof Result) {
                if ($raw->isErr()) {
                    return $this->handleFailure($raw->error(), $update, $context);
                }
                if ($raw->injects !== []) {
                    $resultInjects = $raw->injects;
                }
                $raw = $raw->unwrap();
            }

            // ── Reject on explicit falsy values ────────────────────
            if ($raw === false || $raw === null || $raw === []) {
                return false;
            }

            // ── Pass array — merge sideband injects ────────────────
            if (is_array($raw)) {
                if ($resultInjects === null) {
                    return $raw;
                }
                return array_replace($resultInjects, $raw);
            }

            // ── Truthy scalar → pass ───────────────────────────────
            if ((bool) $raw) {
                return $resultInjects !== null ? $resultInjects : true;
            }

            return false;
        } catch (FalliblePanicException $panic) {

            // Never swallow an explicit Panic signal
            throw $panic;               // Re-throw the fire-ball !!!

        } catch (Throwable $e) {
            if (!$this->shouldCatch($e)) {
                throw $e;
            }
            return $this->handleFailure($e, $update, $context);
        }
    }

    /**
     * Checks if the thrown exception matches the allowed whitelist.
    */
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

    /**
     * Executes the configured FalliblePolicy when an exception or Result::err() is encountered.
     */
    private function handleFailure(mixed $error, mixed $update, array $context): bool|array|Result|FilterAdaptor
    {
        // 1. If a custom recovery/reporting callback is provided, invoke it with error in context
        if ($this->compiledCatcher !== null) {
            $errCtx = ExtraInjects::withContext($context, [
                $this->errorInjectKey => $error,
                'error'               => $error,        // ★ NEW — short alias for fn($error)
                'exception'           => $error instanceof Throwable ? $error : null,
            ]);

            $recoveryResult = ($this->compiledCatcher)($update, $errCtx);

            // If custom handler returns explicit bool or associative inject array, respect it in RejectAndReport mode
            if (
                $this->policy === FalliblePolicy::RejectAndReport
                && ($recoveryResult === true || (is_array($recoveryResult) && $recoveryResult !== []))
            ) {
                return $recoveryResult;
            }
        }

        // 2. Apply policy
        return match ($this->policy) {
            FalliblePolicy::RejectSilently,
            FalliblePolicy::RejectAndReport => false,

            FalliblePolicy::CaptureIntoContext => [
                $this->errorInjectKey    => $error,
                FalliblePolicy::DEFAULT_RESULT_KEY => Result::err($error),
            ],

            FalliblePolicy::PanicAbort => throw new FalliblePanicException(
                message: $error instanceof Throwable
                    ? sprintf('[KrubiK TryFilter Panic] %s', $error->getMessage())
                    : '[KrubiK TryFilter Panic] Explicit Result::err() triggered PanicAbort.',
                errorPayload: $error,
                filterName: self::class,
                previous: $error instanceof Throwable ? $error : null,
            ),
        };
    }
}

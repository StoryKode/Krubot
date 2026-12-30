<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\TitanFilter;
use KrubiK\Filters\Core\Enums\MagicDNA;

use KrubiK\Invocation\{
    ActionArmory, PrimedAction,
    Result, InvocationContext
};

/** Converts native or string/array callable descriptors into KrubiK TitanFilters.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class CallableFilter extends Filter
{
    private readonly PrimedAction $action;

    // private readonly PrimedAction $callable;

    private function __construct(mixed $callable, private readonly bool $pure, private readonly bool $preserveResult = false)
    {
        $this->action = PrimedAction::hardwire($callable);
        // $this->callable = ActionArmory::mobilize($callable);
    }
    
    /**
     * Wrap a callable into a TitanFilter.
     *
     * Default (preserveResult: false):
     *   Result monads are normalized → bool|array via Result::resolveToFilterOutcome.
     *   This matches the behaviour of TryFilter, TryFilterMapFilter, and
     *   DynamicFilter. Required by CallableFilterTest.
     *
     * Opt-in (preserveResult: true):
     *   Raw Result instances flow through to downstream monadic consumers.
     *   Useful when the caller explicitly wants the Result (injects, error,
     *   metadata intact) for further monadic composition.
     *
     * @param  callable|string|array  $action
     * @param  bool                   $pure
     * @param  bool                   $preserveResult  Opt-in raw Result passthrough.
    */
    public static function make(mixed $action, bool $pure = false, bool $preserveResult = false)
    {
        return new self($action, $pure, $preserveResult);
    }

    /**
     * DX factory: shorthand for `make(..., preserveResult: true)`.
     *
     *   $f = CallableFilter::makeMonadic(fn() => Result::ok(['user' => 'Alice']));
     *   $result = $f('update');   // → Result::ok(['user' => 'Alice']) — raw monad
    */
    public static function makeMonadic(mixed $action, bool $pure = false): self
    {
        return new self($action, $pure, preserveResult: true);
    }

    // یک متد استاتیک جدید (کاملاً backward-compatible)
    public static function fromExpression(string $expression, ?string $contextClass = null, ?callable $dotResolver = null): FilterAdaptor
    {
        return TitanFilter::entangle($expression, $contextClass, $dotResolver);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        // ── 1. Invoke the underlying callable ─────────────────────────────
        if ($this->action->isSimple) {
            $result = ($this->action)($update, []);
        } else {
            $filterContext = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$filterContext instanceof InvocationContext) {
                $filterContext = null;
            }
            $result = ActionArmory::launch(
                $this->action,
                InvocationContext::gen(
                    dna: MagicDNA::Filter,
                    value: $update,
                    initialValue: $update,
                    update: $update,
                    filterContext: $filterContext,
                    runtimeContext: $context,
                    primaryValue: true,
                ),
            );
        }

        // ── 2. Preserve Result monad for downstream monadic consumers ─────
        // If the Result carries a FilterAdaptor, cascade it (unchanged).
        // Otherwise, let the Result flow through — its injects and error
        // metadata must reach the caller intact.
        //
        // ── 2. Opt-in Result preservation (raw monadic passthrough) ───────
        // When $preserveResult === true (via makeMonadic() / make(..., true, true)),
        // the Result flows through to downstream monadic consumers with injects
        // and error metadata intact. If the Result carries a FilterAdaptor,
        // cascade it — same as before.
        //
        // When $preserveResult === false (default), we fall through to
        // resolveToFilterOutcome — matching TryFilter, TryFilterMapFilter,
        // and DynamicFilter. Result::err → false, Result::ok([...]) → injects.
        if ($this->preserveResult === false && $result instanceof Result) {
            /// if ($result->isOk && $result->value instanceof FilterAdaptor) {
                return Result::resolveToFilterOutcome($result, $update, $context);
            /// }
        }
        if($result instanceof Result)
            return $result;

        // ── 3. Cascade FilterAdaptor / normalize scalars → bool|array ───
        // ── 3. Universal cascade: FilterAdaptor → Result → bool|array ───
        // Handles:
        //   • callable returned bool|array           → terminal
        //   • callable returned Result::ok([...])    → injects preserved ✓
        //   • callable returned Result::err()        → false
        //   • callable returned another Filter       → invoked + cascaded
        //   • callable returned Result::ok($filter)  → cascaded
        return Result::resolveToFilterOutcome($result, $update, $context);
    }

    public function isPure(): bool
    {
        return $this->pure;
    }

    public function getAction(): PrimedAction
    {
        return $this->action;
    }
}

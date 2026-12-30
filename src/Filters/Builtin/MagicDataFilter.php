<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin;

use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use KrubiK\Invocation\{
    InvocationContext, Result
};
use KrubiK\Filters\Core\Context\ExtraInjects;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  MagicDataFilter  —  RC.9+  KrubiK port of aiogram MagicData   ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Resolves a MagicFilter expression against the FULL dispatcher
 * context bag (event + all ExtraInjects + bot + config + state),
 * rather than the event alone.
 *
 * ── aiogram analogy ───────────────────────────────────────────────
 *
 *   aiogram:
 *     MagicData(F.event.from_user.id == F.config.admin_id)
 *     → resolves F-chain against AttrDict({'event': event, **kwargs}) (`ExtraInjects` in Krubot TitanFilters)
 *
 *   KrubiK:
 *     MagicDataFilter::make(F::event->senderId->equals('42'))
 *     → resolves F-chain against ExtraInjects(event, injected, bot, …)
 *
 * ── MagicDataFilter vs MagicFilter ─────────────────────────
 *
 *   Normal MagicFilter:  F-chain resolved against the EVENT directly.
 *   MagicDataFilter:      F-chain resolved against the FULL BAG.
 *
 *   Use MagicDataFilter when your filter needs to reach:
 *     - bot properties: F::bag()->bot->platform
 *     - FSM state: F::bag()->state->equals(OrderState::Pending)
 *     - config values: F::bag()->config->adminId
 *     - cross-inject values: F::bag()->user->role
 *     - both event AND context fields in one expression
 *
 * ── Entry points (all equivalent) ──────────────────────────────────
 *
 *   MagicDataFilter::make($magicFilter)
 *   F::MagicData($magicFilter)         // via registered Cortex route
 *   #[EmFilter(static fn() => MagicData(F::event->senderId->equals('42')))] // via registered helper function
 *
 * ── Result semantics (identical to MagicFilter) ──────────
 *
 *   • null / false         → false (reject)
 *   • array with string keys → returned as-is (ExtraInjects merge)
 *   • empty array          → false
 *   • any other truthy     → true
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class MagicDataFilter extends Filter
{
    private function __construct(
        private readonly MagicFilter $magic,
    ) {}

    /**
     * Wrap a MagicFilter expression to run against the full context bag.
    */
    public static function make(MagicFilter $magic): self
    {
        return new self($magic);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $filterContext = $context['filter_context'] ?? $context['fc'] ?? null;
        if (!$filterContext instanceof InvocationContext) {
            return false;
        }

        // Build the ExtraInjects — mirrors aiogram's AttrDict({'event': event, **kwargs})
        // bag کامل — همان API موجود
        $fullContextData = ExtraInjects::resolveByContext($filterContext, $context)->toArray();

        // Resolve the F-chain against the bag as the subject.
        // We pass $bag as both the update and the initial value so that
        // top-level attribute access (F->event, F->state) works naturally.
        $result = $this->magic->resolve(
            context: $filterContext,
            initialValue: $fullContextData,     // subject = bag (aiogram-style)
            update: $fullContextData,
            runtimeContext: $fullContextData,
        );

        return self::normalizeResult($result);
    }

    public function isPure(): bool
    {
        return $this->magic->isPure();
    }

    // ── Static result coercion (shared with MagicFilter) ─────
    // @Todo: Merge Logics

    public static function normalizeResult(mixed $result): bool|array|Result|FilterAdaptor
    {
        if ($result === null || $result === false) {
            return false;
        }

        if($result instanceof Result) {

            if($result->negative())
                return false;

            $result = $result->unwrapOr(false);

        }

        if (is_array($result)) {
            if ($result === []) { return false; }
            $stringKeyed = array_filter(
                $result,
                static fn ($k) => is_string($k),
                ARRAY_FILTER_USE_KEY,
            );
            return $stringKeyed !== [] ? $stringKeyed : true;
        }

        return (bool) $result;
    }
}

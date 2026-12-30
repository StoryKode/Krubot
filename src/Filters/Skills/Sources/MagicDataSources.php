<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Sources;

use KrubiK\Krubot;
use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Filters\Builtin\MagicDataFilter;
use KrubiK\Helpers\JackPoint;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  MagicDataSources  —  RC.9+  MagicData + Cross-Field DSL     ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Registers the sources and route required for the MagicData system
 * and cross-field comparison support.
 *
 * ── New sources (camelCase) ─────────────────────────────────────
 *
 *   event       → the full UniversalInboundUpdate DTO
 *   state       → userStorage.state (FSM current state)
 *   config      → app config bag (via Laravel config())
 *   bag         → the full ExtraInjects (event + injected + bot + …)
 *
 * ── New route ──────────────────────────────────────────────────
 *
 *   MagicData($magicFilter)
 *     → MagicDataFilter::make($magicFilter)
 *     → resolves the chain against the full ExtraInjects
 *
 * ── Boot ───────────────────────────────────────────────────────
 *
 *   TitanFilter::deploySkill(MagicDataSources::class);   // once, at application boot
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class MagicDataSources
{
    public static function deploySkill(): int|bool|null
    {
        $cortex = JackPoint::F();
        $needsPersist = false;

        // ── SOURCE: event ─────────────────────────────────────────────

        /**
         * event  →  UniversalInboundUpdate
         *
         * The raw DTO. Use for direct property access identical to
         * aiogram's `F.event.from_user.id`.
         *
         *   F::event()->senderId->equals('42')
         *   F::event()->platform->equals('telegram')
         *   F::event()->type->equals('NewMessage')
         *   F::event()->text->StartsWith('/')
         *
         * aiogram equivalent: F.event.text, F.event.from_user.id …
         */
        $cortex->source('event', static fn (InvocationContext $icx): ?UniversalInboundUpdate =>
            ($icx->update ?? $icx->rawUpdate),
        pure: true, persist: $needsPersist);

        // ── SOURCE: state ─────────────────────────────────────────────

        /**
         * state  →  mixed (the current FSM state value)
         *
         * Equivalent to aiogram's `F.state` — reads userStorage.state.
         *
         *   F::state()->equals('order:pending')
         *   F::state()->equals(OrderState::Pending)
         *   F::state()->IsNotEmpty()
         *
         * Resolution precedence:
         *   1. `$context['context']['state']` — runtimeContext nested key
         *      (from `InvocationContext::ignite(['state' => ...])`)
         *   2. `$filterContext->bot->userStorage()->get('state')`
         *   3. `$filterContext->injected['state']`
         *
         * IMPORTANT: `pure: true` — the source derives from context, not I/O.
         *   `pure: false` causes the value to be memoized across resolves,
         *   which leaks prior test state into subsequent resolves.
         * state  →  mixed (the current FSM state value)
         *
         * aiogram equivalent: F.state == SomeState.waiting
        */
        $cortex->source('state', static function (mixed $update, array $context = [], InvocationContext $icx): mixed {
            // 1. Runtime-context nested key
            $runtimeCtx = $context['context'] ?? null;
            if (is_array($runtimeCtx) && array_key_exists('state', $runtimeCtx)) {
                return $runtimeCtx['state'];
            }

            // 2. Filter-context storage lookup
            $bot = $icx->bot ?? ($context['bot'] ?? null);
            if ($bot instanceof Krubot) {
                // Try userStorage['state']
                return $bot->userStorage()?->get('state');
            }
            // Fallback: injected['state'] or null
            return $icx->injected['state'] ?? null;
        }, pure: true, persist: $needsPersist);

        // ── SOURCE: config ────────────────────────────────────────────

        /**
         * config  →  array|mixed
         *
         * Access Laravel's config() values.  With no argument returns
         * a plain array of the entire config.  Navigate sub-keys via
         * the fluent chain: F::config()->krubot->adminId
         *
         *   F::config()->krubot->adminId->equals('42')
         *   F::config()->app->debug->equals(true)
         *
         * aiogram equivalent: F.config.admin_id
        */
        $cortex->source('config', static fn (): array|\Illuminate\Contracts\Support\Arrayable|\Illuminate\Config\Repository =>
            (function_exists('config') ? config() : []),
        pure: false, persist: $needsPersist);  // config() can change at runtime

        // ── SOURCE: bag ───────────────────────────────────────────────

        /**
         * bag  →  ExtraInjects
         *
         * The FULL dispatcher context bag — the KrubiK equivalent of
         * aiogram's AttrDict({'event': event, **kwargs}).
         *
         *   F::bag()->event->senderId->equals('42')
         *   F::bag()->state->equals('menu:main')
         *   F::bag()->user->role->equals('admin')   // from ExtraInjects
         *   F::bag()->bot->platform->equals('telegram')
         *
         * Use F::MagicData() for a cleaner API; this source is for
         * direct chain navigation of the full bag.
         *
         * Uses ExtraInjects::resolveByContext (same primitive that
         * MagicDataFilter uses internally). Returns null when no
         * filter-context is present, so the caller can gracefully degrade.
         *
         * aiogram equivalent: the entire MagicData bag
        */
        $cortex->source('bag', static function (mixed $update, array $context = [], InvocationContext $icx): ?ExtraInjects {
            try {
                return ExtraInjects::resolveByContext($icx, $context); /// resolveByContext($icx, $icx->parameterBag());
            } catch (\Throwable) {
                return null;
            }
        }, pure: false, persist: $needsPersist); // config() can change at runtime


        /**
         * aiogram MagicData(...) equivalent for Krubot TitanFilters.
         * ── as FilterProvisioner ─────────────────────────────────────
         * Usage::
         * F::MagicData($magicFilterChain) <|> F->MagicData($magicFilterChain)
         *
         * KrubiK's direct 1:1 port of aiogram's MagicData filter.
         * Resolves a MagicFilter expression against the full ExtraInjects.
         *
         *   #[EmFilter(static function(){return
         *
         *          F::MagicData(F::event()->senderId->equals('42'))
         *   ;})]
         *
         *   // Via F:: static facade:
         *   F::MagicData(F::state()->equals(OrderState::Pending))
         *
         *   #[EmFilter(static function(){return
         *
         *          F::MagicData(
         *              F->event->senderId->equals(
         *                  F->config->krubot->adminId->value()
         *              )
         *          )
         *   ;})]
         *
         *   use function KrubiK\Filters\MagicData;
         *      ....
         *   #[EmFilter(static function(){return
         *
         *          MagicData(
         *              F->event->senderId->equals(
         *                  F->config->krubot->adminId
         *              )
         *          )
         *
         *   ;})]
         *   // passes when event.senderId == config.krubot.admin_id  (resolved from runtime!)
         *   // runs against the full bag!
         *
         * aiogram equivalent:
         *   MagicData(F.event.from_user.id == F.config.krubot.admin_id)
        */
        $cortex->def('MagicData', static function (MagicFilter $magic): FilterAdaptor {
            return MagicDataFilter::make($magic);
        });

        return true; // ... ;)
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Context;

use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Invocation\InvocationContext;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  DynamicRef  —  RC.9+  Deferred MagicFilter Runtime Value          ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * A thin wrapper that tells `MagicFilter::resolveArguments()` to
 * resolve THIS expression at dispatch-time against the SAME context
 * as the outer chain — effectively enabling cross-field comparisons.
 *
 * ── The problem ───────────────────────────────────────────────────
 *
 *   When you write:
 *     F::text()->contains(F::user()->firstName)
 *
 *   …the inner `F::user()->firstName` is a MagicFilter instance.
 *   MagicFilter already resolves nested-MagicFilter arguments lazily
 *   (via resolveArguments), but only against the same InvocationContext.
 *
 *   DynamicRef wraps a MagicFilter chain to signal "evaluate me at
 *   runtime, against the full ExtraInjects" rather than immediately fetching.
 *
 * ── Usage ────────────────────────────────────────────────────────
 *
 *   // Cross-field comparison (SQL-style: WHERE text CONTAINS first_name)
 *   F::text()->Contains(DynamicRef::of(F::user()->firstName))
 *
 *   // Shorthand via fetch() (registered as a no-arg source-like resolver)
 *   F::user()->firstName->fetch()
 *   // → wraps $this in DynamicRef, returned as a value-shaped object
 *   // so the OUTER chain's operator receives the runtime string
 *
 *   // The DX-canonical form (MagicFilter resolveArguments already handles this):
 *   F::text()->contains(F::user()->firstName)
 *   // → works directly because resolveArguments() resolves nested MagicFilter args
 *
 * ── When DynamicRef is needed vs not ───────────────────────────────
 *
 *   NOT needed: passing a MagicFilter as an argument to an op/calc.
 *     resolveArguments() already handles that case.
 *
 *   NEEDED: when you want a MagicFilter to be evaluated against the
 *     InvocationContext::ExtraInjects() (full bag) rather than just the InvocationContext.
 *     Use DynamicRef::hyd() for that variant.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class DynamicRef
{
    private function __construct(
        public readonly MagicFilter $magic,
        public readonly bool $bIsInterConnected = false,  // true = resolve against InvocationContext::ExtraInjects()
    ) {}

    public function resolve(
        InvocationContext $filterContext,
        mixed $update,
        array $runtimeContext = [],
    ): mixed {
        // ── neuroVault: resolve against the full bag ─────────────────
        if ($this->bIsInterConnected) {
            $fullContextData = ExtraInjects::resolveByContext($filterContext, $runtimeContext)->toArray();
    
            // Build a temporary InvocationContext whose `injected` IS the bag,
            // so `attr('filter_context')`, `attr('user')`, `attr('state')`
            // all resolve via $context->hunt() without MagicFilter changes.
            $bagContext = InvocationContext::ignite($fullContextData);
    
            return $this->magic->resolve(
                context: $bagContext,
                initialValue: $fullContextData,
                update: $fullContextData,
                runtimeContext: $runtimeContext,
            );
        }
    
        // ── make: resolve against $update ────────────────────────────
        // This is the part that was broken. attr/path segments consume
        // $context->hunt(), so we must feed them a context built FROM
        // $update — not from $filterContext (which carries injected bag
        // values that would shadow the update argument).
        $updateContext = is_array($update)
            ? InvocationContext::ignite($update)
            : $filterContext;
    
        return $this->magic->resolve(
            context: $updateContext,
            initialValue: $update,
            update: $update,
            runtimeContext: $runtimeContext,
        );
    }

    /**
     * Resolve the inner chain against the given InvocationContext.
     * When $bIsInterConnected is true, wraps the context in a InvocationContext::ExtraInjects() first.
    */
    public function xresolve(
        InvocationContext $filterContext,
        mixed $update,
        array $runtimeContext = [],
    ): mixed {

        if ($this->bIsInterConnected) {

            // Build the ExtraInjects — mirrors aiogram's AttrDict({'event': event, **kwargs})
            // موجود در ExtraInjects: bag کامل (event + bot + injected + runtime)
            $fullContextData = ExtraInjects::resolveByContext($filterContext, $runtimeContext)->toArray();
            /// $extra_injects_data = ExtraInjects::fromContextAsArray($filterContext, $runtimeContext);
    
            // Resolve the F-chain against the bag as the subject.
            // We pass $extra_injects_data as both the update and the initial value so that
            // top-level attribute access (F->event, F->state) works naturally.
            return $this->magic->resolve(
                context: $filterContext,
                initialValue: $fullContextData,
                update: $fullContextData,
                runtimeContext: $runtimeContext,
            );
        }

        return $this->magic->resolve(
            context: $filterContext,
            initialValue: $update,
            update: $update,
            runtimeContext: $runtimeContext,
        );

    }

    /**
     * Create a DynamicRef evaluated against the standard InvocationContext.
    */
    public static function make(MagicFilter $magic): self
    {
        return new self($magic, false);
    }

    /**
     * Create a DynamicRef evaluated against the standard InvocationContext.
    */
    public static function link(MagicFilter $magic): self
    {
        return self::make($magic);
    }

    /**
     * ⚡ [NEURO_VAULT :: QUANTUM INJECTION MATRIX] ───────────────────────────┐
     * ░▒▓ SUB-SPACE FACTORY : HOLISTIC CONTEXT BREACH                        │
     * └──────────────────────────────────────────────────────────────────────┘
     *
     * ░▒▓ CYBERPUNK NARRATIVE ─────────────────────────────────────────────
     * Fractures localized event-horizon confinement. Slams a persistent neural
     * probe straight into the subterranean NeuroVault—slurping the living
     * cognitive plasma of the ExtraInjects/ContextBag (FSM chronos-vectors, bot authority,
     * encrypted secrets, and DI singletons) directly into the filter spine.
     * What was once an isolated signal becomes an omniscient synthetic synapse.
     *
     * ░▒▓ ULTRA-DX ────────────────────────────────────────────────────────
     * • Factory Inception : Spawns an immutable `DynamicRef` locked to `bIsInterConnected: true`.
     * • Zero-Cost Boot    : Pure deferred execution. Zero runtime penalty, zero reflection,
     *                       and zero allocation overhead until the assertion pipeline fires.
     * • Dual-Mode Harmony : Operates as the subterranean factory engine empowering
     *                       the fluent, high-velocity `$magic->hyd()` terminal verb.
     * • Strict Contract   : Guaranteed Type-Safety under PHP 8.2+ readonly primitives.
     *
     * ░▒▓ QUANTUM TOPOLOGY ─────────────────────────────────────────────────
     *   [MagicFilter AST] ───> DynamicRef::neuroVault() ──────────────> [Bag-Aware Target]
     *                                                                              │
     *   [Update Signal] ⊗ [ExtraInjects/ContextBag :: Ambient Grid] ◄─────────────┘
     *
     * @param  MagicFilter  $magic  The dormant AST chain to be vaulted and bag-linked.
     * @return self                 Weaponized dynamic reference primed for ambient resolution.
     *
     * @example
     *   // Direct structural factory invocation:
     *   DynamicRef::neuroVault(F::state()->sessionSecret)
     *
     *   // Prefer the fluent 3-keystroke twin in real pipelines:
     *   F::state()->sessionSecret->hyd()  // hydrate from full-context
     *
     * @see \KrubiK\Filters\Core\MagicFilter::hyd()
     * @api
    */
    public static function neuroVault(MagicFilter $magic): self
    {
        return new self($magic, bIsInterConnected: true);
    }

    /**
     * ── [ HYPER-DRIVE HYDRATION ALIAS // CYBER-LINK ] ────────────────────────
     *
     * Overclock the dynamic evaluation pipeline: hydrates the inner chain
     * against the macro runtime environment (InvocationContext::ExtraInjects())
     * instead of the isolated, barren payload update.
     *
     * Taps straight into:
     *   ├── Bot core configurations & telemetry
     *   ├── Global conversation state machine
     *   └── Runtime dependency matrix (InvocationContext::ExtraInjects())
     *
     * Create a DynamicRef evaluated against the full InvocationContext::ExtraInjects().
     * Use when the inner chain needs to access bot/state/config.
     *
     * @param  MagicFilter $magic The deferred target to be fully hydrated at dispatch.
     * @return self Fully-wired, state-aware DynamicRef instance.
    */
    public static function hyd(MagicFilter $magic): self
    {
        return static::neuroVault($magic);
    }
}

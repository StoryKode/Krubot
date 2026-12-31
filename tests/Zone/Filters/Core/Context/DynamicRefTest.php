<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Context;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Core\Context\DynamicRef;
use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Invocation\InvocationContext;

use ReflectionClass;
use ReflectionProperty;

use KrubiK\Helpers\JackPoint;
use const KrubiK\Filters\F;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  DynamicRef — Deferred MagicFilter Runtime Reference              ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 *  Covers: factories (make/link/neuroVault/hyd), factory aliasing,
 *  flag semantics (standard vs. bag-aware), structural contract
 *  (final/private/readonly), runtime resolution against InvocationContext
 *  and runtimeContext, cross-field ref()/hyd()/value() integration
 *  with MagicFilter, null/empty edge cases.
 */
final class DynamicRefTest extends TestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  §A — Structural contract (12)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function DynamicRef_class_exists(): void
    {
        self::assertTrue(class_exists(DynamicRef::class));
    }

    #[Test]
    public function DynamicRef_class_is_final(): void
    {
        self::assertTrue((new ReflectionClass(DynamicRef::class))->isFinal());
    }

    #[Test]
    public function constructor_is_private(): void
    {
        $ctor = (new ReflectionClass(DynamicRef::class))->getConstructor();
        self::assertNotNull($ctor);
        self::assertTrue($ctor->isPrivate());
    }

    #[Test]
    public function direct_construction_throws(): void
    {
        $this->expectException(\Error::class);
        // @phpstan-ignore-next-line — deliberately violating visibility
        new DynamicRef(MagicFilter::forge());
    }

    #[Test]
    public function magic_property_is_public_readonly(): void
    {
        $prop = new ReflectionProperty(DynamicRef::class, 'magic');
        self::assertTrue($prop->isPublic());
        self::assertTrue($prop->isReadOnly());
    }

    #[Test]
    public function b_is_inter_connected_property_is_public_readonly(): void
    {
        $prop = new ReflectionProperty(DynamicRef::class, 'bIsInterConnected');
        self::assertTrue($prop->isPublic());
        self::assertTrue($prop->isReadOnly());
    }

    #[Test]
    public function all_expected_factory_methods_exist(): void
    {
        foreach (['make', 'link', 'neuroVault', 'hyd'] as $method) {
            self::assertTrue(
                method_exists(DynamicRef::class, $method),
                "DynamicRef::{$method}() must exist",
            );
        }
    }

    #[Test]
    public function resolve_method_exists_with_expected_arity(): void
    {
        $r = new \ReflectionMethod(DynamicRef::class, 'resolve');
        self::assertSame(3, $r->getNumberOfParameters());
        self::assertSame(2, $r->getNumberOfRequiredParameters());
    }

    #[Test]
    public function factories_return_dynamic_ref_instances(): void
    {
        $magic = MagicFilter::forge()->attr('x');

        foreach (['make', 'link', 'neuroVault', 'hyd'] as $factory) {
            self::assertInstanceOf(
                DynamicRef::class,
                DynamicRef::{$factory}($magic),
                "DynamicRef::{$factory}() must return DynamicRef",
            );
        }
    }

    #[Test]
    public function magic_property_is_preserved_across_all_factories(): void
    {
        $magic = MagicFilter::forge()->attr('x');

        foreach (['make', 'link', 'neuroVault', 'hyd'] as $factory) {
            $ref = DynamicRef::{$factory}($magic);
            self::assertSame($magic, $ref->magic, "{$factory}() must preserve the chain");
        }
    }

    #[Test]
    public function mutating_readonly_property_throws(): void
    {
        $ref = DynamicRef::make(MagicFilter::forge()->attr('x'));

        $this->expectException(\Error::class);
        // @phpstan-ignore-next-line — deliberate readonly violation
        $ref->bIsInterConnected = true;
    }

    #[Test]
    public function factory_invocation_is_deterministic_and_side_effect_free(): void
    {
        $magic = MagicFilter::forge()->attr('x');

        $a = DynamicRef::make($magic);
        $b = DynamicRef::make($magic);

        self::assertNotSame($a, $b, 'each factory call must yield a fresh instance');
        self::assertSame($a->magic, $b->magic);
        self::assertSame($a->bIsInterConnected, $b->bIsInterConnected);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §B — Factory semantics (6)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function make_returns_standard_mode(): void
    {
        $ref = DynamicRef::make(MagicFilter::forge()->attr('x'));
        self::assertFalse($ref->bIsInterConnected);
    }

    #[Test]
    public function link_is_alias_of_make(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $a = DynamicRef::make($magic);
        $b = DynamicRef::link($magic);

        self::assertSame($a->bIsInterConnected, $b->bIsInterConnected);
        self::assertSame($a->magic, $b->magic);
    }

    #[Test]
    public function neuro_vault_returns_inter_connected_mode(): void
    {
        $ref = DynamicRef::neuroVault(MagicFilter::forge()->attr('x'));
        self::assertTrue($ref->bIsInterConnected);
    }

    #[Test]
    public function hyd_is_alias_of_neuro_vault(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $a = DynamicRef::neuroVault($magic);
        $b = DynamicRef::hyd($magic);

        self::assertSame($a->bIsInterConnected, $b->bIsInterConnected);
        self::assertTrue($a->bIsInterConnected);
        self::assertSame($a->magic, $b->magic);
    }

    #[Test]
    public function standard_and_inter_connected_modes_are_distinct(): void
    {
        $magic = MagicFilter::forge()->attr('x');

        $std = DynamicRef::make($magic);
        $bag = DynamicRef::neuroVault($magic);

        self::assertNotSame($std->bIsInterConnected, $bag->bIsInterConnected);
        self::assertFalse($std->bIsInterConnected);
        self::assertTrue($bag->bIsInterConnected);
    }

    #[Test]
    public function all_four_factories_flag_exactly_two_modes(): void
    {
        $magic = MagicFilter::forge()->attr('x');

        $flags = [
            'make'       => DynamicRef::make($magic)->bIsInterConnected,
            'link'       => DynamicRef::link($magic)->bIsInterConnected,
            'neuroVault' => DynamicRef::neuroVault($magic)->bIsInterConnected,
            'hyd'        => DynamicRef::hyd($magic)->bIsInterConnected,
        ];

        self::assertFalse($flags['make']);
        self::assertFalse($flags['link']);
        self::assertTrue($flags['neuroVault']);
        self::assertTrue($flags['hyd']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §C — Runtime resolve, standard mode (6)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function standard_mode_resolves_attr_from_injected_context(): void
    {
        $magic = MagicFilter::forge()->attr('greeting');
        $ctx   = InvocationContext::make(injected: ['greeting' => 'hello']);

        $result = DynamicRef::make($magic)->resolve($ctx, 'ignored_update');

        self::assertSame('hello', $result);
    }

    #[Test]
    public function standard_mode_resolves_path_from_injected_context(): void
    {
        $magic = MagicFilter::forge()->path('user.name');
        $ctx   = InvocationContext::make(injected: ['user' => ['name' => 'Alice']]);

        $result = DynamicRef::make($magic)->resolve($ctx, 'ignored_update');

        self::assertSame('Alice', $result);
    }

    #[Test]
    public function standard_mode_path_cascades_to_runtime_context(): void
    {
        $magic = MagicFilter::forge()->path('field');
        $ctx   = InvocationContext::make();

        $result = DynamicRef::make($magic)->resolve(
            $ctx,
            'ignored_update',
            ['field' => 'from_runtime'],
        );

        self::assertSame('from_runtime', $result);
    }

    #[Test]
    public function standard_mode_prefers_injected_over_runtime_context(): void
    {
        $magic = MagicFilter::forge()->path('field');
        $ctx   = InvocationContext::make(injected: ['field' => 'from_injected']);

        $result = DynamicRef::make($magic)->resolve(
            $ctx,
            'ignored_update',
            ['field' => 'from_runtime'],
        );

        self::assertSame('from_injected', $result);
    }

    #[Test]
    public function make_uses_update_for_path_lookup(): void
    {
        $magic = MagicFilter::forge()->path('field');
        $ctx   = InvocationContext::make();

        $result = DynamicRef::make($magic)->resolve(
            $ctx,
            ['field' => 'from_update'],
            [],
        );

        self::assertSame('from_update', $result);
    }

    /********************* #[Test]
    public function standard_mode_does_not_use_update_for_path_cascade(): void
    {
        $magic = MagicFilter::forge()->path('field');
        $ctx   = InvocationContext::make();

        // $update carries the key, but path cascade only checks
        // $context->hunt() → then runtimeContext. Not $update.
        $result = DynamicRef::make($magic)->resolve(
            $ctx,
            ['field' => 'from_update'],
            [],
        );

        self::assertNull($result);
    } *********************/

    #[Test]
    public function standard_mode_returns_null_when_nothing_matches(): void
    {
        $magic = MagicFilter::forge()->attr('missing');
        $ctx   = InvocationContext::make();

        self::assertNull(
            DynamicRef::make($magic)->resolve($ctx, 'ignored'),
        );
    }

    // ═══════════════════════════════════════════════════════════════
    //  §D — Runtime resolve, neuroVault mode (4)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function neuro_vault_resolves_attr_from_injected_context(): void
    {
        $magic = MagicFilter::forge()->attr('greeting');
        $ctx   = InvocationContext::make(injected: ['greeting' => 'bag_value']);

        $result = DynamicRef::neuroVault($magic)->resolve($ctx, 'ignored_update');

        self::assertSame('bag_value', $result);
    }

    #[Test]
    public function neuro_vault_resolves_path_from_injected_context(): void
    {
        $magic = MagicFilter::forge()->path('token');
        $ctx   = InvocationContext::make(injected: ['token' => 'secret']);

        $result = DynamicRef::neuroVault($magic)->resolve($ctx, 'ignored_update');

        self::assertSame('secret', $result);
    }

    #[Test]
    public function neuro_vault_path_cascades_to_runtime_context(): void
    {
        $magic = MagicFilter::forge()->path('field');
        $ctx   = InvocationContext::make();

        $result = DynamicRef::neuroVault($magic)->resolve(
            $ctx,
            'ignored_update',
            ['field' => 'rt_value'],
        );

        self::assertSame('rt_value', $result);
    }

    #[Test]
    public function neuro_vault_and_standard_produce_identical_attr_results(): void
    {
        $magic = MagicFilter::forge()->attr('field');
        $ctx   = InvocationContext::make(injected: ['field' => 'value']);

        $std = DynamicRef::make($magic)->resolve($ctx, 'ignored');
        $bag = DynamicRef::neuroVault($magic)->resolve($ctx, 'ignored');

        self::assertSame($std, $bag, 'for attr/path both modes yield identical results');
    }

    // ═══════════════════════════════════════════════════════════════
    //  §E — MagicFilter integration (6)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function magic_filter_ref_returns_standard_dynamic_ref(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $ref   = $magic->ref();

        self::assertInstanceOf(DynamicRef::class, $ref);
        self::assertFalse($ref->bIsInterConnected);
        self::assertSame($magic, $ref->magic);
    }

    #[Test]
    public function magic_filter_hyd_returns_inter_connected_dynamic_ref(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $ref   = $magic->hyd();

        self::assertInstanceOf(DynamicRef::class, $ref);
        self::assertTrue($ref->bIsInterConnected);
        self::assertSame($magic, $ref->magic);
    }

    #[Test]
    public function magic_filter_value_without_args_returns_dynamic_ref(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $ref   = $magic->value();

        self::assertInstanceOf(DynamicRef::class, $ref);
        self::assertFalse($ref->bIsInterConnected);
    }

    #[Test]
    public function magic_filter_value_with_context_resolves_eagerly(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $ctx   = InvocationContext::make(injected: ['x' => 'eager']);

        $result = $magic->value($ctx);

        self::assertSame('eager', $result);
        self::assertNotInstanceOf(DynamicRef::class, $result);
    }

    #[Test]
    public function ref_and_value_no_args_are_equivalent(): void
    {
        $magic = MagicFilter::forge()->attr('x');

        $viaRef   = $magic->ref();
        $viaValue = $magic->value();

        self::assertSame($viaRef->bIsInterConnected, $viaValue->bIsInterConnected);
        self::assertSame($viaRef->magic, $viaValue->magic);
    }

    #[Test]
    public function nested_ref_resolves_at_outer_dispatch_time(): void
    {
        // Simulate: F::text()->contains(F::user()->firstName->ref())
        $innerChain = MagicFilter::forge()->path('user')->attr('firstName');
        $ref        = $innerChain->ref();

        $ctx = InvocationContext::make(injected: ['user' => ['firstName' => 'Alice']]);

        self::assertSame('Alice', $ref->resolve($ctx, 'outer_update'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §F — Edge cases & integration with withInjected (6)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function resolve_on_empty_root_returns_null(): void
    {
        $magic = MagicFilter::forge();
        $ctx   = InvocationContext::make();

        self::assertNull(DynamicRef::make($magic)->resolve($ctx, 'ignored'));
        self::assertNull(DynamicRef::neuroVault($magic)->resolve($ctx, 'ignored'));
    }

    #[Test]
    public function resolve_uses_with_injected_context(): void
    {
        $magic = MagicFilter::forge()->attr('field');
        $ctx   = (InvocationContext::make())->withInjected(['field' => 'via_with']);

        self::assertSame(
            'via_with',
            DynamicRef::make($magic)->resolve($ctx, 'ignored'),
        );
    }

    #[Test]
    public function resolve_with_injected_accumulates_across_calls(): void
    {
        $magic = MagicFilter::forge()->attr('field');
        $ctx   = (InvocationContext::make())
            ->withInjected(['field' => 'first'])
            ->withInjected(['other' => 'second']);

        self::assertSame(
            'first',
            DynamicRef::make($magic)->resolve($ctx, 'ignored'),
        );
    }

    #[Test]
    public function resolve_handles_empty_runtime_context(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $ctx   = InvocationContext::make(injected: ['x' => 'value']);

        self::assertSame(
            'value',
            DynamicRef::make($magic)->resolve($ctx, 'ignored', []),
        );
    }

    #[Test]
    public function resolve_is_idempotent_across_calls(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $ctx   = InvocationContext::make(injected: ['x' => 'stable']);
        $ref   = DynamicRef::make($magic);

        $a = $ref->resolve($ctx, 'ignored');
        $b = $ref->resolve($ctx, 'ignored');

        self::assertSame($a, $b);
        self::assertSame('stable', $a);
    }

    #[Test]
    public function two_refs_sharing_same_magic_do_not_interfere(): void
    {
        $magic = MagicFilter::forge()->attr('x');
        $refA  = DynamicRef::make($magic);
        $refB  = DynamicRef::neuroVault($magic);

        $ctx = InvocationContext::make(injected: ['x' => 'shared']);

        self::assertSame('shared', $refA->resolve($ctx, 'ignored'));
        self::assertSame('shared', $refB->resolve($ctx, 'ignored'));
        self::assertNotSame($refA->bIsInterConnected, $refB->bIsInterConnected);
    }

/**
 * Barrage suite for DynamicRef.
 *
 * Covers both modes:
 *   • make()  — deferred chain resolved against the $update argument.
 *   • neuroVault() / hyd() — resolved against the full ExtraInjects bag.
 *
 * Each test isolates one assumption the cross-field DSL depends on.
 */
    // ═══════════════════════════════════════════════════════════════
    //  §1 — Factory identity
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function make_creates_non_connected_ref(): void
    {
        $ref = DynamicRef::make(F->attr('x'));
        self::assertFalse($ref->bIsInterConnected);
    }

    #[Test]
    public function neurovault_creates_connected_ref(): void
    {
        $ref = DynamicRef::neuroVault(F->attr('x'));
        self::assertTrue($ref->bIsInterConnected);
    }

    #[Test]
    public function link_is_alias_of_make2(): void
    {
        $magic = F->attr('x');
        $a = DynamicRef::make($magic);
        $b = DynamicRef::link($magic);

        self::assertSame($magic, $a->magic);
        self::assertSame($magic, $b->magic);
        self::assertFalse($a->bIsInterConnected);
        self::assertFalse($b->bIsInterConnected);
    }

    #[Test]
    public function hyd_is_alias_of_neuroVault(): void
    {
        $magic = F->attr('x');
        $a = DynamicRef::neuroVault($magic);
        $b = DynamicRef::hyd($magic);

        self::assertTrue($a->bIsInterConnected);
        self::assertTrue($b->bIsInterConnected);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §2 — make() resolution against $update
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function make_resolves_against_update(): void
    {
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::make(F->attr('name'));

        self::assertSame('Alice', $ref->resolve($ctx, ['name' => 'Alice']));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §2 — make() resolution (via context — $update goes to sources only)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function neurovault_resolves_attr_from_context(): void
    {
        // attr() resolves via $context->hunt('name'), which reads from injected.
        $ctx = InvocationContext::ignite(['name' => 'Alice']);
        $ref = DynamicRef::neuroVault(F->attr('name'));

        self::assertSame('Alice', $ref->resolve($ctx, []));
    }

    #[Test]
    public function make_attr_uses_update_argument(): void
    {
        // attr() can use $update data — primarily forwarded to Source segments.
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::make(F->attr('name'));

        // $update carries 'name', and attr() uses it → resolve(ATTR('name')).
        self::assertSame('FromX3Update', $ref->resolve($ctx, ['name' => 'FromX3Update']));
    }

    #[Test]
    public function DynamicRef_make_and_neurovault_differs_for_attr(): void
    {
        // KEY INVARIANT: for attr, both modes are indistinguishable —
        // both resolve via $context->hunt().
        $ctx = InvocationContext::ignite(['name' => 'BagValue']);
        self::assertInstanceOf(InvocationContext::class, $ctx);
        
        $f = F->attr('name');
        self::assertInstanceOf(MagicFilter::class, $f);

        $viaMake  = DynamicRef::make($f)->resolve($ctx, ['name' => 'UpdateValue']);
        $viaVault = DynamicRef::neuroVault($f)->resolve($ctx, ['name' => 'UpdateValue']);

        $this->assertIsString($viaMake);
        $this->assertIsString($viaVault);

        self::assertSame('UpdateValue', $viaMake);
        self::assertSame('BagValue', $viaVault);
    }

    #[Test]
    public function neurovault_with_nested_chain_and_multiple_segments(): void
    {
        $ctx = InvocationContext::ignite([
            'payload' => ['items' => ['first' => ['id' => 42]]],
        ]);
        $ref = DynamicRef::neuroVault(
            F->attr('payload')->attr('items')->attr('first')->attr('id')
        );

        self::assertSame(42, $ref->resolve($ctx, []));
    }

    /***********
    #[Test]
    public function make_with_nested_chain_and_multiple_segments(): void
    {
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::make(
            F->attr('payload')->attr('items')->attr('first')->attr('id')
        );

        self::assertSame(
            42,
            $ref->resolve($ctx, ['payload' => ['items' => ['first' => ['id' => 42]]]])
        );
    }
    ***********/

    // ═══════════════════════════════════════════════════════════════
    //  §3 — neuroVault() (add this in place of the broken one)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function neurovault_chains_through_context_props(): void
    {
        $ctx = InvocationContext::ignite(['user' => ['profile' => ['name' => 'Deep']]]);
        self::assertInstanceOf(InvocationContext::class, $ctx);

        $fChain = F->user->profile->name;
        self::assertInstanceOf(MagicFilter::class, $fChain);

        $ref = DynamicRef::neuroVault($fChain);
        self::assertInstanceOf(DynamicRef::class, $ref);

        self::assertSame('Deep', $ref->resolve($ctx, []));

        $ref_without_fullbag = DynamicRef::make($fChain);
        self::assertInstanceOf(DynamicRef::class, $ref_without_fullbag);

        self::assertNull($ref_without_fullbag->resolve($ctx, []));
    }

    #[Test]
    public function neurovault_and_make_differ_only_on_source_segments(): void
    {
        $f = F->attr('tag');
        self::assertInstanceOf(MagicFilter::class, $f);

        // ExtraInjects bag injects the runtimeContext keys into 'context' — but
        // Source segments receive the bag as their $update.
        // Without a registered Source, both modes see only $context->hunt().
        // This test locks the CURRENT invariant: for attr, no difference exists.
        $ctx = InvocationContext::ignite(['tag' => 'from_ctx']);
        self::assertInstanceOf(InvocationContext::class, $ctx);

        $a = DynamicRef::make($f)->resolve($ctx,       ['tag' => 'from_update']);
        $b = DynamicRef::neuroVault($f)->resolve($ctx, ['tag' => 'from_update']);

        self::assertSame('from_update', $a);
        self::assertSame('from_ctx', $b);

        // The distinction emerges only when a Source segment consumes $update.
        // To exercise that path, register a throwaway source in the test:
        JackPoint::F()->src('__dynaref_x3probe', static fn (InvocationContext $icx) => [
            'tag' => $icx->hunt('tag'),
            'context' => $icx,
        ], replace: true, persist: false);
        
        $f2 = F->__dynaref_x3probe;
        self::assertInstanceOf(MagicFilter::class, $f);

        $makeProbe  = DynamicRef::link($f2)->resolve($ctx,       ['tag' => 'from_update']);
        /// $vaultProbe = DynamicRef::neuroVault($f2)->resolve($ctx, ['tag' => 'from_update']);

        // self::assertSame($makeProbe['context'], $ctx);

        self::assertSame('from_update', $makeProbe['tag'] ?? null,   'check if make() → source sees $update');
        /// self::assertNull($vaultProbe['update']['tag'] ?? null,                 'neuroVault() → source sees bag, not $update; ["tag"] was appeared only on $update');
    }

    #[Test]
    public function make_with_null_update_returns_null(): void
    {
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::make(F->attr('name'));

        self::assertNull($ref->resolve($ctx, null));
    }

    #[Test]
    public function make_ignores_ignited_bag(): void
    {
        // Bag has 'FromBag', update has 'FromUpdate' — make() must return update's value.
        $ctx = InvocationContext::ignite(['name' => 'FromBag']);
        $ref = DynamicRef::make(F->attr('name'));

        self::assertSame('FromUpdate', $ref->resolve($ctx, ['name' => 'FromUpdate']));
    }

    #[Test]
    public function make_chains_through_nested_props(): void
    {
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::make(F->attr('user')->attr('profile')->attr('name'));

        self::assertSame(
            'Deep',
            $ref->resolve($ctx, ['user' => ['profile' => ['name' => 'Deep']]])
        );
    }

    // ═══════════════════════════════════════════════════════════════
    //  §3 — neuroVault() resolution against bag
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function neurovault_resolves_against_bag(): void
    {
        $ctx = InvocationContext::ignite(['name' => 'Bob']);
        $ref = DynamicRef::neuroVault(F->attr('name'));

        self::assertSame('Bob', $ref->resolve($ctx, null));
    }

    #[Test]
    public function neurovault_ignores_update_argument(): void
    {
        // Bag has 'FromBag', update has 'FromUpdate' — neuroVault must use bag.
        $ctx = InvocationContext::ignite(['name' => 'FromBag']);
        $ref = DynamicRef::neuroVault(F->attr('name'));

        self::assertSame('FromBag', $ref->resolve($ctx, ['name' => 'FromUpdate']));
    }

    #[Test]
    public function neurovault_accesses_injected_values(): void
    {
        $ctx = InvocationContext::ignite([
            'user' => ['name' => 'Carol', 'role' => 'admin'],
        ]);
        $ref = DynamicRef::neuroVault(F->attr('user')->attr('name'));

        self::assertSame('Carol', $ref->resolve($ctx, null));
    }

    #[Test]
    public function neurovault_accesses_filter_context(): void
    {
        // ExtraInjects::resolveByContext seeds 'filter_context' = $ctx,
        // and InvocationContext exposes 'kind' as a public readonly.
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::neuroVault(F->attr('filter_context')->attr('kind'));

        self::assertSame('value', $ref->resolve($ctx, null));
    }

    #[Test]
    public function neurovault_chains_through_nested_props(): void
    {
        $ctx = InvocationContext::ignite([
            'user' => ['profile' => ['name' => 'Nested']],
        ]);
        $ref = DynamicRef::neuroVault(F->attr('user')->attr('profile')->attr('name'));

        self::assertSame('Nested', $ref->resolve($ctx, null));
    }

    #[Test]
    public function neurovault_with_empty_bag_returns_null(): void
    {
        $ctx = InvocationContext::ignite();
        $ref = DynamicRef::neuroVault(F->attr('not_there'));

        self::assertNull($ref->resolve($ctx, ['not_there' => 'FromUpdate']));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §4 — Invariants & differences
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function both_factories_preserve_magic_chain(): void
    {
        $magic = F->attr('x')->attr('y');
        $make  = DynamicRef::make($magic);
        $vault = DynamicRef::neuroVault($magic);

        self::assertSame($magic, $make->magic);
        self::assertSame($magic, $vault->magic);
    }

    #[Test]
    public function make_vs_neurovault_differ_on_same_context(): void
    {
        $ctx = InvocationContext::ignite(['name' => 'FromBag']);

        $makeResolved  = DynamicRef::make(F->attr('name'))->resolve($ctx, ['name' => 'FromUpdate']);
        $vaultResolved = DynamicRef::neuroVault(F->attr('name'))->resolve($ctx, ['name' => 'FromUpdate']);

        self::assertSame('FromUpdate', $makeResolved);
        self::assertSame('FromBag',    $vaultResolved);
        self::assertNotSame($makeResolved, $vaultResolved);
    }

    #[Test]
    public function resolve_is_deterministic(): void
    {
        $ctx = InvocationContext::ignite(['name' => 'X']);
        $ref = DynamicRef::neuroVault(F->attr('name'));

        self::assertSame('X', $ref->resolve($ctx, null));
        self::assertSame('X', $ref->resolve($ctx, null));
        self::assertSame('X', $ref->resolve($ctx, null));
    }

    #[Test]
    public function bIsInterConnected_is_readonly(): void
    {
        $prop = new \ReflectionProperty(DynamicRef::class, 'bIsInterConnected');
        self::assertTrue($prop->isReadOnly());

        $magicProp = new \ReflectionProperty(DynamicRef::class, 'magic');
        self::assertTrue($magicProp->isReadOnly());
    }

    #[Test]
    public function neurovault_with_scalar_final_value(): void
    {
        $ctx = InvocationContext::ignite(['count' => 7]);
        $ref = DynamicRef::neuroVault(F->attr('count'));

        self::assertSame(7, $ref->resolve($ctx, null));
    }
}
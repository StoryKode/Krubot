<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use RuntimeException;
use LogicException;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Invocation\Result;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Base\{Filter, FilterAdaptor};
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\{MapFilter, FilterMapFilter};
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\{TryFilter, TryFilterMapFilter};
use KrubiK\Filters\Core\Enums\FalliblePolicy;

/**
 * ══════════════════════════════════════════════════════════════════
 *  DpTreeBattlesTest — نبردهای خشن با هدایای DpTree
 *
 *  تمام تست‌ها فقط از DX رؤیایی `F->...->map()` / `F::map()` استفاده می‌کنند.
 *  سختگیری روی:
 *    • شکل دقیقِ خروجی (mp_val / mapped / value / keys)
 *    • رفتارهای مرزی (null، false، empty، غیرقابل‌تکرار)
 *    • تضمین‌های قراردادی (never-reject در map، reject در filterMap)
 *    • جدایی Map از FilterMap (ناسازگاریِ کلید scalar)
 *    • isPure / important propagation
 *    • DpChainer wrapping vs direct facade call
 * ══════════════════════════════════════════════════════════════════
 */
final class DpTreeBattlesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $cortex = JackPoint::F();
        $cortex->source('DpUser', fn() => [
            'name'   => 'Alice',
            'age'    => 30,
            'scores' => [10, 15, 20, 25],
            'tags'   => ['admin', 'editor'],
            'meta'   => ['level' => 5, 'joined' => '2020-01-01'],
        ], replace: true);
    }

    private function userCtx(): InvocationContext
    {
        return InvocationContext::ignite([
            'x998xuser' => ['name' => 'Alice', 'age' => 30],
        ]);
    }

    private function nestedCtx(): InvocationContext
    {
        return InvocationContext::ignite([
            'x998xuser' => [
                'name'   => 'Alice',
                'scores' => [10, 15, 20, 25],
                'meta'   => ['level' => 5, 'joined' => '2020-01-01'],
            ],
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 1 — F->chain->map() : Unconditional Projection
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_map_returns_map_filter_directly_not_wrapped(): void
    {
        $f = F->x998xuser->name->map(fn($v) => $v);
        self::assertInstanceOf(MapFilter::class, $f, 'chain->map returns MapFilter directly');
    }

    #[Test]
    public function chain_map_scalar_uses_mapped_value_key(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->map(fn(string $v) => strtoupper($v));

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['mp_val' => 'ALICE'], $result, 'exact shape: mp_val');
    }

    #[Test]
    public function chain_map_list_array_wraps_under_mapped(): void
    {
        $ctx = $this->nestedCtx();
        $f   = F->x998xuser->scores->map(fn(array $s) => array_map(fn($x) => $x * 2, $s));

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['mpdv' => [20, 30, 40, 50]], $result, 'list → mapped key');
    }

    #[Test]
    public function chain_map_assoc_array_preserves_keys_directly(): void
    {
        $ctx = $this->nestedCtx();
        $f   = F->x998xuser->meta->map(fn(array $m) => ['level' => $m['level'] + 1, 'joined' => $m['joined']]);

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['level' => 6, 'joined' => '2020-01-01'], $result);
    }

    #[Test]
    public function chain_map_object_uses_fqcn_and_camelcase(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->map(fn(string $v) => new \stdClass());

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertIsArray($result);
        self::assertArrayHasKey(\stdClass::class, $result, 'FQCN key present');
        self::assertArrayHasKey('stdClass', $result, 'camelCase short name present');
    }

    #[Test]
    public function chain_map_never_rejects_even_on_null_chain_resolve(): void
    {
        $ctx = InvocationContext::ignite(['x998xuser' => ['missing' => 'x']]);
        $f   = F->x998xuser->name->map(fn($v) => $v);

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['mp_val' => null], $result, 'null resolved → mp_val:null, never false');
    }

    #[Test]
    public function chain_map_with_explicit_alias_overrides_mapped_value(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->map(fn(string $v) => strtoupper($v), 'shout');

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['shout' => 'ALICE'], $result);
    }

    #[Test]
    public function chain_map_with_dual_channel_alias_and_type(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->map(fn(string $v) => strtoupper($v), ['shout', \stdClass::class]);

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertIsArray($result);
        self::assertArrayHasKey('shout', $result);
        self::assertArrayHasKey(\stdClass::class, $result);
    }

    #[Test]
    public function chain_map_callback_receives_resolved_value_first(): void
    {
        $ctx      = $this->userCtx();
        $received = null;
        $f        = F->x998xuser->name->map(function ($v) use (&$received) {
            $received = $v;
            return $v;
        });

        ($f)($ctx, ['fc' => $ctx]);

        self::assertSame('Alice', $received, 'resolved chain value passed to mapper');
    }

    #[Test]
    public function chain_map_callback_receives_original_update_and_context(): void
    {
        $ctx      = $this->userCtx();
        $captured = ['update' => null, 'context' => null];
        $f        = F->x998xuser->name->map(function ($v, $update, $context) use (&$captured) {
            $captured['update']  = $update;
            $captured['context'] = $context;
            return $v;
        });

        ($f)($ctx, ['fc' => $ctx]);

        self::assertSame($ctx, $captured['update'], 'outer $update = InvocationContext');
        self::assertSame(['fc' => $ctx], $captured['context'], 'outer $context array');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 2 — F->chain->filterMap() : Conditional Projection
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_filterMap_returns_filter_map_filter_directly(): void
    {
        $f = F->x998xuser->name->filterMap(fn($v) => $v);
        self::assertInstanceOf(FilterMapFilter::class, $f);
    }

    #[Test]
    public function chain_filterMap_scalar_uses_value_key_unlike_map(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->filterMap(fn(string $v) => strtoupper($v));

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(
            ['value' => 'ALICE'],
            $result,
            'STRIKING: filterMap scalar uses "value", NOT "mp_val"',
        );
    }

    #[Test]
    public function chain_filterMap_rejects_on_null_chain_resolve(): void
    {
        $ctx = InvocationContext::ignite(['x998xuser' => ['missing' => 'x']]);
        $f   = F->x998xuser->name->filterMap(fn($v) => $v);

        self::assertFalse(($f)($ctx, ['fc' => $ctx]), 'null chain → reject');
    }

    #[Test]
    public function chain_filterMap_rejects_on_null_mapper_output(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->filterMap(fn($v) => null);

        self::assertFalse(($f)($ctx, ['fc' => $ctx]), 'null mapper output → reject');
    }

    #[Test]
    public function chain_filterMap_rejects_on_false_mapper_output(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->filterMap(fn($v) => false);

        self::assertFalse(($f)($ctx, ['fc' => $ctx]), 'false mapper output → reject');
    }

    #[Test]
    public function chain_filterMap_passes_on_true_output(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->name->filterMap(fn($v) => true);

        self::assertTrue(($f)($ctx, ['fc' => $ctx]), 'true → pass');
    }

    #[Test]
    public function chain_filterMap_assoc_array_passes_keys_directly(): void
    {
        $ctx = $this->nestedCtx();
        $f   = F->x998xuser->meta->filterMap(fn(array $m) => $m);

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['level' => 5, 'joined' => '2020-01-01'], $result);
    }

    #[Test]
    public function chain_filterMap_empty_array_returns_true(): void
    {
        $ctx = $this->nestedCtx();
        $f   = F->x998xuser->meta->filterMap(fn($m) => []);

        self::assertTrue(($f)($ctx, ['fc' => $ctx]), 'empty array → true (not reject)');
    }

    #[Test]
    public function chain_filterMap_isPure_reflects_chain_purity(): void
    {
        $f = F->x998xuser->name->filterMap(fn($v) => $v);
        // Chain `x998xuser->name` = Path segments only → pure
        self::assertTrue($f->isPure(), 'pure chain + pure filter → pure');
    }

    #[Test]
    public function chain_filterMap_important_is_always_true(): void
    {
        $f = F->x998xuser->name->filterMap(fn($v) => $v);
        self::assertTrue($f->important(), 'FilterMapFilter extends ImportantFilter');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 3 — F->chain->tryFilter() : DpChainer wrapping
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_tryFilter_wraps_in_dpchainer_not_raw_try_filter(): void
    {
        $f = F->x998xuser->age->tryFilter(fn($age) => $age >= 18);

        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertNotInstanceOf(TryFilter::class, $f, 'wrapped in DpChainerFilter, not raw TryFilter');
    }

    #[Test]
    public function chain_tryFilter_passes_when_chain_and_filter_pass(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->tryFilter(fn($age) => $age >= 18);

        self::assertNotFalse(($f)($ctx, ['fc' => $ctx]));
    }

    #[Test]
    public function chain_tryFilter_short_circuits_on_null_chain_and_skips_filter(): void
    {
        $ctx    = InvocationContext::ignite(['x998xuser' => ['age' => null]]);
        $called = false;
        $f      = F->x998xuser->age->tryFilter(function ($age) use (&$called) {
            $called = true;
            return true;
        });

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertFalse($result, 'null chain → short-circuit');
        self::assertFalse($called, 'filter must NOT run after short-circuit');
    }

    #[Test]
    public function chain_tryFilter_terminated_chain_flows_resolved_value(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->func(fn($a) => $a >= 18)->tryFilter(fn($v) => true);

        self::assertNotFalse(($f)($ctx, ['fc' => $ctx]), 'terminated chain + filter pass');
    }

    #[Test]
    public function chain_tryFilter_important_propagates_from_capture_policy(): void
    {
        $f = F->x998xuser->age->tryFilter(
            fn($age) => $age >= 18,
            policy: FalliblePolicy::CaptureIntoContext,
        );

        self::assertTrue($f->important(), 'CaptureIntoContext → important propagates');
    }

    #[Test]
    public function chain_tryFilter_important_propagates_from_impure_chain(): void
    {
        $f = F->x998xuser->age->func(fn($a) => $a >= 18)->tryFilter(fn($v) => true);

        self::assertTrue($f->important(), 'func() impure → important propagates');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 4 — F->chain->tryMap() : Fallible unconditional map
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_tryMap_wraps_in_dpchainer(): void
    {
        $f = F->x998xuser->age->tryMap(fn($age) => $age * 2);

        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertNotInstanceOf(TryFilterMapFilter::class, $f, 'wrapped in DpChainer');
    }

    #[Test]
    public function chain_tryMap_resolved_value_flows_and_aliases(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->tryMap(fn($age) => $age * 2, 'doubled');

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertIsArray($result);
        self::assertSame(60, $result['doubled'] ?? null, 'doubled = 30*2');
        self::assertArrayHasKey('fallible_result', $result, 'TryFilterMapFilter always adds fallible_result');
    }

    #[Test]
    public function chain_tryMap_without_alias_uses_mapped_value(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->tryMap(fn($age) => $age * 2);

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['mp_val' => 60], $result);
    }

    #[Test]
    public function chain_tryMap_capture_policy_records_error(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->tryMap(
            fn($age) => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::CaptureIntoContext,
        );

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertIsArray($result);
        self::assertArrayHasKey('fallible_error', $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 5 — F->chain->tryFilterMap() : Fallible conditional map
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_tryFilterMap_wraps_in_dpchainer(): void
    {
        $f = F->x998xuser->age->tryFilterMap(fn($age) => $age * 2);

        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertNotInstanceOf(TryFilterMapFilter::class, $f);
    }

    #[Test]
    public function chain_tryFilterMap_rejects_on_null_from_mapper(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->tryFilterMap(fn($age) => null, 'doubled');

        self::assertFalse(($f)($ctx, ['fc' => $ctx]), 'null from mapper → reject');
    }

    #[Test]
    public function chain_tryFilterMap_passes_on_valid_output(): void
    {
        $ctx = $this->userCtx();
        $f   = F->x998xuser->age->tryFilterMap(fn($age) => $age * 2, 'doubled');

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertIsArray($result);
        self::assertSame(60, $result['doubled'] ?? null);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 6 — F::map() static facade
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_map_returns_map_filter(): void
    {
        self::assertInstanceOf(MapFilter::class, F::map(fn($v) => $v));
    }

    #[Test]
    public function facade_map_scalar_exact_shape(): void
    {
        self::assertSame(['mp_val' => 42], F::map(fn($v) => 42)('u', []));
    }

    #[Test]
    public function facade_map_list_exact_shape(): void
    {
        self::assertSame(['mpdv' => [1, 2, 3]], F::map(fn($v) => [1, 2, 3])('u', []));
    }

    #[Test]
    public function facade_map_assoc_direct_keys(): void
    {
        self::assertSame(['a' => 1, 'b' => 2], F::map(fn($v) => ['a' => 1, 'b' => 2])('u', []));
    }

    #[Test]
    public function facade_map_never_rejects(): void
    {
        $nullResult  = F::map(fn($v) => null)('u', []);
        $falseResult = F::map(fn($v) => false)('u', []);

        self::assertNotFalse($nullResult, 'null → mp_val, not reject');
        self::assertSame(['mp_val' => null], $nullResult);
        self::assertSame(['mp_val' => false], $falseResult, 'false wrapped, not reject');
    }

    #[Test]
    public function facade_map_with_alias(): void
    {
        self::assertSame(['answer' => 42], F::map(fn($v) => 42, 'answer')('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 7 — F::filterMap() static facade
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_filterMap_returns_filter_map_filter(): void
    {
        self::assertInstanceOf(FilterMapFilter::class, F::filterMap(fn($v) => $v));
    }

    #[Test]
    public function facade_filterMap_scalar_uses_value_key(): void
    {
        self::assertSame(['value' => 42], F::filterMap(fn($v) => 42)('u', []));
    }

    #[Test]
    public function facade_filterMap_rejects_on_null_and_false(): void
    {
        self::assertFalse(F::filterMap(fn($v) => null)('u', []));
        self::assertFalse(F::filterMap(fn($v) => false)('u', []));
    }

    #[Test]
    public function facade_filterMap_guard_prevents_mapper_run(): void
    {
        $called = false;
        $f = F::filterMap(
            mapper: function ($v) use (&$called) {
                $called = true;
                return $v;
            },
            guard: F->func(fn($v) => false),
        );

        self::assertFalse(($f)('u', []), 'guard rejects');
        self::assertFalse($called, 'mapper must NOT run when guard rejects');
    }

    #[Test]
    public function facade_filterMap_with_alias_wraps_result(): void
    {
        $result = F::filterMap(fn($v) => 42, 'answer')('u', []);

        self::assertIsArray($result);
        self::assertSame(42, $result['answer'] ?? null);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 8 — F::inspect() static facade
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_inspect_returns_inspect_filter(): void
    {
        self::assertInstanceOf(InspectFilter::class, F::inspect(fn($v) => null));
    }

    #[Test]
    public function facade_inspect_always_returns_true(): void
    {
        self::assertTrue((F::inspect(fn($v) => null))('anything', []));
    }

    #[Test]
    public function facade_inspect_runs_side_effect_callback(): void
    {
        $called = false;
        $f      = F::inspect(function ($v) use (&$called) { $called = true; });

        ($f)('anything', []);

        self::assertTrue($called, 'inspector callback must run');
    }

    #[Test]
    public function facade_inspect_isPure_always_false(): void
    {
        self::assertFalse(F::inspect(fn($v) => null)->isPure());
    }

    #[Test]
    public function facade_inspect_important_default_false_but_bool_arg_sets_it(): void
    {
        self::assertFalse(F::inspect(fn($v) => null)->important(), 'default: runWhenRejected=false');
        self::assertTrue(F::inspect(fn($v) => null, true)->important(), 'positional true → important');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 9 — F::FromFn() / F::generate()
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_FromFn_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::FromFn('adult check', fn($u) => true));
    }

    #[Test]
    public function facade_FromFn_null_description_works(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::FromFn(null, fn($u) => true));
    }

    #[Test]
    public function facade_FromFn_signature_can_be_disabled(): void
    {
        self::assertInstanceOf(
            FilterAdaptor::class,
            F::FromFn('my filter', fn($u) => true, addSignature: false),
        );
    }

    #[Test]
    public function facade_generate_accepts_bare_closure(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::generate(fn($u) => true));
    }

    #[Test]
    public function facade_generate_heuristic_treats_space_string_as_description(): void
    {
        // Description heuristic: string with space → description; closure → handler
        self::assertInstanceOf(FilterAdaptor::class, F::generate('my description', fn($u) => true));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 10 — F::filterVia() static facade
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_filterVia_returns_filter(): void
    {
        self::assertInstanceOf(Filter::class, F::filterVia(fn($v) => true));
    }

    #[Test]
    public function facade_filterVia_passes_and_rejects_by_predicate(): void
    {
        self::assertNotFalse((F::filterVia(fn($u) => true))(['x' => 1], []));
        self::assertFalse((F::filterVia(fn($u) => false))(['x' => 1], []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 11 — F::tryFilter / tryMap / tryFilterMap facades
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_tryFilter_returns_raw_try_filter(): void
    {
        self::assertInstanceOf(TryFilter::class, F::tryFilter(fn($v) => true));
    }

    #[Test]
    public function facade_tryMap_returns_raw_try_filter_map_filter(): void
    {
        self::assertInstanceOf(
            TryFilterMapFilter::class,
            F::tryMap(fn($v) => $v),
            'facade F::tryMap returns RAW TryFilterMapFilter (no DpChainer wrapper)',
        );
    }

    #[Test]
    public function facade_tryFilterMap_returns_raw_try_filter_map_filter(): void
    {
        self::assertInstanceOf(
            TryFilterMapFilter::class,
            F::tryFilterMap(fn($v) => $v),
        );
    }

    #[Test]
    public function facade_tryFilter_capture_policy_records_error(): void
    {
        $f = F::tryFilter(
            fn($v) => throw new \RuntimeException('fail'),
            policy: FalliblePolicy::CaptureIntoContext,
        );

        $result = ($f)('u', []);

        self::assertIsArray($result);
        self::assertArrayHasKey('fallible_error', $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 12 — F::roleGate()
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function facade_roleGate_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::roleGate(['admin']));
    }

    #[Test]
    public function facade_roleGate_single_role_string_works(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::roleGate('admin'));
    }

    #[Test]
    public function facade_roleGate_rejects_when_no_user_in_context(): void
    {
        self::assertFalse((F::roleGate(['admin']))(['any' => 'data'], []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION 13 — STRICT edge cases & documented quirks
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function strict_map_and_filterMap_scalar_key_inconsistency(): void
    {
        $mapScalar       = F::map(fn($v) => 'hello')('u', []);
        $filterMapScalar = F::filterMap(fn($v) => 'hello')('u', []);

        self::assertSame(['mp_val' => 'hello'], $mapScalar);
        self::assertSame(['value' => 'hello'], $filterMapScalar);

        // Documented inconsistency — scalar keys intentionally differ
        self::assertNotSame(
            array_keys($mapScalar),
            array_keys($filterMapScalar),
            'STRIKING: MapFilter uses mp_val, FilterMapFilter uses value',
        );
    }

    #[Test]
    public function strict_list_array_is_consistent_between_map_and_filterMap(): void
    {
        $list = [1, 2, 3];

        self::assertSame(['mpdv' => $list], F::map(fn($v) => $list)('u', []));
        self::assertSame(['mpdv' => $list], F::filterMap(fn($v) => $list)('u', []));
    }

    #[Test]
    public function strict_empty_array_returns_true_for_both(): void
    {
        self::assertTrue(F::map(fn($v) => [])('u', []));
        self::assertTrue(F::filterMap(fn($v) => [])('u', []));
    }

    #[Test]
    public function strict_chain_map_vs_filterMap_are_distinct_types(): void
    {
        $mapFilter       = F->x998xuser->name->map(fn($v) => $v);
        $filterMapFilter = F->x998xuser->name->filterMap(fn($v) => $v);

        self::assertNotSame($mapFilter::class, $filterMapFilter::class);
    }

    #[Test]
    public function strict_chain_tryMap_wraps_but_facade_tryMap_does_not(): void
    {
        $chainTryMap  = F->x998xuser->age->tryMap(fn($age) => $age * 2);
        $facadeTryMap = F::tryMap(fn($age) => $age * 2);

        // chain → DpChainer wrapper
        self::assertNotInstanceOf(TryFilterMapFilter::class, $chainTryMap);
        // facade → raw TryFilterMapFilter
        self::assertInstanceOf(TryFilterMapFilter::class, $facadeTryMap);
    }

    #[Test]
    public function strict_map_injectAs_overrides_array_passthrough(): void
    {
        $result = F::map(fn($v) => ['a' => 1, 'b' => 2], 'mydata')('u', []);

        self::assertIsArray($result);
        self::assertArrayHasKey('mydata', $result, 'injectAs overrides array passthrough');
    }

    #[Test]
    public function dx_deep_nested_path_chain_map_resolves(): void
    {
        $ctx = InvocationContext::ignite([
            'x998xuser' => ['profile' => ['name' => 'Alice']],
        ]);

        $f      = F->x998xuser->profile->name->map(fn(string $n) => strtoupper($n));
        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['mp_val' => 'ALICE'], $result);
    }

    #[Test]
    public function dx_deep_nested_path_chain_filterMap_resolves(): void
    {
        $ctx = InvocationContext::ignite([
            'x998xuser' => ['profile' => ['name' => 'Alice']],
        ]);

        $f      = F->x998xuser->profile->name->filterMap(fn(string $n) => strtoupper($n));
        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['value' => 'ALICE'], $result);
    }

    #[Test]
    public function strict_tryMap_capture_records_both_error_and_result_keys(): void
    {
        $f = F::tryMap(
            fn($v) => throw new RuntimeException('fail'),
            policy: FalliblePolicy::CaptureIntoContext,
        );

        $result = ($f)('u', []);

        self::assertIsArray($result);
        self::assertArrayHasKey('fallible_error', $result);
        self::assertArrayHasKey('fallible_result', $result);
        self::assertInstanceOf(RuntimeException::class, $result['fallible_error']);
    }
}

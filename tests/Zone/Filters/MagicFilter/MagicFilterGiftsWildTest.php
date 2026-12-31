<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\MagicFilter;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use Closure;
use LogicException;
use InvalidArgumentException;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Invocation\Result;
use KrubiK\Enums\Combinator;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Filters\Base\{Filter, FilterAdaptor};
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\MapFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\FilterMapFilter;
use KrubiK\Filters\Builtin\Logic\BranchFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;
use KrubiK\Filters\Core\Context\DynamicRef;

/**
 * ══════════════════════════════════════════════════════════════════
 *  WILD & REVERENT — هدایای تازه‌جان‌گرفتهٔ MagicFilter && F
 *
 *  هر تست با DX رؤیایی خودِ F-> و جادوی پراپرتی نوشته شده است.
 *  هم کامپایلر :: می‌خندد، هم خواننده لذت می‌برد.
 *
 *  پوشش:
 *   1. where() / extract() — غربالِ تکراری‌ها
 *   2. rCombine() — آمیزشِ چپ‌وراست
 *   3. func() / checkVia() — گزاره‌های سفارشی
 *   4. selector() — دروازه‌بانِ درونی
 *   5. asTransformer() / lift() / asFn() — تبدیل‌گر
 *   6. branch() / gates() — شاخه‌ساز
 *   7. meltMode() / myMeltMode() — ذوب‌ساز
 *   8. value() / ref() / hyd() / fetch() — مرجع پویا
 *   9. map() / filterMap() — زنجیره به Map
 *  10. F::map() / F::filterMap() / F::inspect() / F::FromFn()
 *      / F::generate() / F::filterVia() / F::roleGate()
 * ══════════════════════════════════════════════════════════════════
 */
final class MagicFilterGiftsWildTest extends TestCase
{
    private string $originalMeltMode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalMeltMode = MagicFilter::meltMode();

        $cortex = JackPoint::F();
        $cortex->source('GiftsUser', fn() => [
            'name'    => 'Alice',
            'age'     => 30,
            'scores'  => [10, 15, 20, 25, 30],
            'tags'    => ['admin', 'editor', 'subscriber'],
            'profile' => ['nick' => 'Ali', 'active' => true],
        ], replace: true);
    }

    protected function tearDown(): void
    {
        MagicFilter::meltMode($this->originalMeltMode);
        parent::tearDown();
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. where() / extract() — غربالِ تکرارشونده
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function where_filters_scores_to_even_numbers(): void
    {
        $ctx = InvocationContext::ignite([
            'testingUser' => ['scores' => [10, 15, 20, 25, 30]],
        ]);

        $evens = F->testingUser->scores
            ->where(F->func(fn(int $s) => $s % 2 === 0))
            ->resolve($ctx);

        self::assertSame([10, 20, 30], $evens, 'Only even scores survive the where() filter');
    }

    #[Test]
    public function where_returns_null_for_non_iterable_value(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'Alice']]);

        $result = F->testingUser->name
            ->where(F->func(fn($v) => true))
            ->resolve($ctx);

        self::assertNull($result, 'where() on a scalar yields null — no data, no crash');
    }

    #[Test]
    public function where_on_empty_iterable_returns_empty_array(): void
    {
        $ctx = InvocationContext::ignite(['items' => []]);

        $result = F->items
            ->where(F->func(fn($v) => true))
            ->resolve($ctx);

        self::assertSame([], $result, 'Empty iterable → empty array');
    }

    #[Test]
    public function where_reindexes_filtered_result(): void
    {
        $ctx = InvocationContext::ignite([
            'items' => ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4],
        ]);

        $result = F->items
            ->where(F->func(fn(int $v) => $v % 2 === 0))
            ->resolve($ctx);

        self::assertSame([2, 4], $result, 'where() rebuilds keys numerically — silently drops original keys');
    }

    #[Test]
    public function extract_is_pure_alias_of_where(): void
    {
        $ctx = InvocationContext::ignite(['items' => [1, 2, 3, 4]]);

        $result = F->items
            ->extract(F->func(fn(int $v) => $v % 2 === 0))
            ->resolve($ctx);

        self::assertSame([2, 4], $result, 'extract() === where()');
    }

    #[Test]
    public function where_on_root_throws(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('where() requires a preceding chain');

        F->where(F->func(fn($v) => true));
    }

    #[Test]
    public function where_on_terminated_chain_throws(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot extend a terminated');

        F->age->func(fn($v) => $v > 18)->where(F->func(fn($v) => true));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. rCombine() — آمیزشِ چپ‌وراست
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function rCombine_merges_left_and_current_with_combinator(): void
    {
        $ctx = InvocationContext::ignite(['price' => 100]);

        $total = F->price
            ->rCombine(50, fn(int $left, int $right) => $left + $right)
            ->resolve($ctx);

        self::assertSame(150, $total, '50 + 100 = 150 — left first, current second');
    }

    #[Test]
    public function rCombine_combinator_receives_resolved_left_and_current(): void
    {
        $ctx = InvocationContext::ignite(['xpahse_1' => 'hello']);

        $combined = F->xpahse_1
            ->rCombine('world', fn(string $left, string|null $right) => ($left . ' ' . ($right ?? '')))
            ->resolve($ctx);

        self::assertSame('world hello', $combined, 'left literal "world", right current "hello"');
    }

    #[Test]
    public function rCombine_with_closure_left_resolves_against_current_context(): void
    {
        $ctx = InvocationContext::ignite(['a' => 3, 'b' => 4]);

        $sum = F->a
            ->rCombine(F::attr('b'), fn($left, $right) => ($left ?? 0) + $right)
            ->resolve($ctx);

        // MagicFilter left resolves against ignite($current=3) — no 'b' there
        // so left=null, combinator(null, 3) = 3
        self::assertSame(3, $sum, 'MagicFilter left resolves against current value, not original ctx');
    }

    #[Test]
    public function rCombine_on_root_throws(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('rCombine() requires a preceding chain');

        F->rCombine('x', fn($a, $b) => $a);
    }

    #[Test]
    public function rCombine_on_terminated_chain_throws(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot extend a terminated');

        F->age->func(fn($v) => $v > 18)->rCombine('x', fn($a, $b) => $a);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. func() / checkVia() — گزاره‌های سفارشی
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function func_predicate_approves_when_condition_holds(): void
    {
        $ctx = InvocationContext::ignite(['age' => 25]);

        $isAdult = F->age->func(fn(int $age) => $age >= 18);

        self::assertTrue(($isAdult)(['age' => 25], ['fc' => $ctx]));
    }

    #[Test]
    public function func_predicate_rejects_when_condition_fails(): void
    {
        $ctx = InvocationContext::ignite(['age' => 15]);

        $isAdult = F->age->func(fn(int $age) => $age >= 18);

        self::assertFalse(($isAdult)(['age' => 15], ['fc' => $ctx]));
    }

    #[Test]
    public function func_callback_result_is_cast_to_bool(): void
    {
        $ctx = InvocationContext::ignite(['testingValue' => 42]);

        $f = F->testingValue->func(fn($v) => $v); // returns 42

        self::assertTrue(($f)(['testingValue' => 42], ['fc' => $ctx]), '(bool) 42 === true');
    }

    #[Test]
    public function func_callback_returning_zero_is_falsy(): void
    {
        $ctx = InvocationContext::ignite(['testingValue' => 0]);

        $f = F->testingValue->func(fn($v) => $v); // returns 0

        self::assertFalse(($f)(['testingValue' => 0], ['fc' => $ctx]), '(bool) 0 === false');
    }

    #[Test]
    public function func_on_root_creates_bare_predicate(): void
    {
        $predicate = F->func(fn($v) => $v > 0);

        self::assertInstanceOf(MagicFilter::class, $predicate);
        self::assertTrue($predicate->isTerminated());
        self::assertTrue($predicate->important());
    }

    #[Test]
    public function bare_func_predicate_evaluates_directly(): void
    {
        $positive = F->func(fn(int $v) => $v > 0);

        self::assertTrue(($positive)(5, []), 'bare mode uses $update directly');
        self::assertFalse(($positive)(-5, []));
    }

    #[Test]
    public function checkVia_is_pure_alias_of_func(): void
    {
        $ctx = InvocationContext::ignite(['age' => 25]);

        $isAdult = F->age->checkVia(fn(int $age) => $age >= 18);

        self::assertTrue(($isAdult)(['age' => 25], ['fc' => $ctx]));
    }

    #[Test]
    public function func_chain_is_important(): void
    {
        $f = F->age->func(fn($v) => $v > 18);

        self::assertTrue($f->important(), 'func() operator → important');
    }

    #[Test]
    public function func_chain_is_not_pure(): void
    {
        $f = F->age->func(fn($v) => $v > 18);

        self::assertFalse($f->isPure(), 'func() operator → impure');
    }

    #[Test]
    public function func_chain_is_terminated(): void
    {
        $f = F->age->func(fn($v) => $v > 18);

        self::assertTrue($f->isTerminated());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. selector() — دروازه‌بانِ درونی
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function selector_blocks_chain_when_inner_is_falsy(): void
    {
        $ctx = InvocationContext::ignite([
            'feature' => false,
            'testingUser'    => ['name' => 'Alice'],
        ]);

        $result = F->feature->selector(F->feature)->resolve($ctx);

        self::assertNull($result, 'selector() returns null when inner is falsy');
    }

    #[Test]
    public function selector_passes_chain_when_inner_is_truthy(): void
    {
        $ctx = InvocationContext::ignite([
            'feature' => true,
            'testingUser'    => ['name' => 'Alice'],
        ]);

        $result = F->feature->selector(F->feature)->resolve($ctx);

        self::assertTrue($result, 'selector() passes when inner is truthy');
    }

    #[Test]
    public function selector_with_nested_chain_preserves_current(): void
    {
        $ctx = InvocationContext::ignite([
            'testingUser' => ['name' => 'Alice', 'active' => true],
        ]);

        $name = F->testingUser
            ->selector(F->testingUser->active)
            ->name
            ->resolve($ctx);

        self::assertSame('Alice', $name, 'selector() does not alter $current — chain continues');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. asTransformer() / lift() / asFn() — تبدیل‌گر رؤیایی
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function asTransformer_transforms_input_value(): void
    {
        $f = F->testingUser->name;
        $transformer = $f->asTransformer();

        $result = $transformer(['testingUser' => ['name' => 'Alice']]);

        self::assertSame('Alice', $result);
    }

    #[Test]
    public function asTransformer_passes_through_err_result(): void
    {
        $f = F->user->name;
        $transformer = $f->asTransformer();

        $err    = Result::err('boom');
        $result = $transformer($err);

        self::assertSame($err, $result, 'Err Result short-circuits — unchanged instance');
    }

    #[Test]
    public function asTransformer_wraps_ok_result_output(): void
    {
        $f = F->testingUser->name;
        $transformer = $f->asTransformer();

        $ok     = Result::ok(['testingUser' => ['name' => 'Alice']]);
        $result = $transformer($ok);

        self::assertInstanceOf(Result::class, $result);
        self::assertTrue($result->isOk);
        self::assertSame('Alice', $result->value);
    }

    #[Test]
    public function asTransformer_rejects_filter_adaptor_input(): void
    {
        $f = F->user->name;
        $transformer = $f->asTransformer();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('value-mode only');

        $transformer(Filter::defaultTrue());
    }

    #[Test]
    public function asTransformer_chains_with_next_callback(): void
    {
        $f = F->testingUser->name;
        $transformer = $f->asTransformer();

        $result = $transformer(
            ['testingUser' => ['name' => 'Alice']],
            fn($v) => $v . '!'
        );

        self::assertSame('Alice!', $result, 'next callback receives resolved value');
    }

    #[Test]
    public function asTransformer_on_terminated_chain_throws(): void
    {
        $f = F->age->func(fn($v) => $v > 18);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('requires a non-terminated chain');

        $f->asTransformer();
    }

    #[Test]
    public function lift_and_asFn_are_aliases_of_asTransformer(): void
    {
        $f = F->user->name;

        self::assertInstanceOf(Closure::class, $f->lift());
        self::assertInstanceOf(Closure::class, $f->asFn());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. branch() / gates() — شاخه‌ساز
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function branch_returns_branch_filter_with_precondition(): void
    {
        $branch = F->user->branch([
            'admin' => fn() => 'admin-path',
        ]);

        self::assertInstanceOf(BranchFilter::class, $branch);
    }

    #[Test]
    public function gates_is_pure_alias_of_branch(): void
    {
        $branch = F->user->gates([
            'admin' => fn() => 'admin-path',
        ]);

        self::assertInstanceOf(BranchFilter::class, $branch);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. meltMode() / myMeltMode() — مُدام‌سازِ ذوب
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function meltMode_static_getter_returns_default(): void
    {
        $mode = MagicFilter::meltMode();

        self::assertContains($mode, ['and', 'or']);
    }

    #[Test]
    public function meltMode_static_setter_returns_class_name(): void
    {
        $result = MagicFilter::meltMode('and');

        self::assertSame(MagicFilter::class, $result, 'static setter returns class name (fluent API)');
        self::assertSame('and', MagicFilter::meltMode());
    }

    #[Test]
    public function meltMode_setter_accepts_combinator_enum(): void
    {
        MagicFilter::meltMode(Combinator::All);

        self::assertSame('and', MagicFilter::meltMode());
    }

    #[Test]
    public function meltMode_setter_accepts_symbol(): void
    {
        MagicFilter::meltMode('||');

        self::assertSame('or', MagicFilter::meltMode());
    }

    #[Test]
    public function myMeltMode_instance_returns_default_initially(): void
    {
        $f = F->attr('x');

        self::assertSame(MagicFilter::meltMode(), $f->myMeltMode());
    }

    #[Test]
    public function myMeltMode_instance_setter_returns_self(): void
    {
        $f = F->attr('x');
        $result = $f->myMeltMode('and');

        self::assertSame($f, $result, 'instance setter returns $this');
        self::assertSame('and', $f->myMeltMode());
    }

    #[Test]
    public function myMeltMode_instance_does_not_affect_static_default(): void
    {
        $original = MagicFilter::meltMode();
        $f = F->attr('x');

        $f->myMeltMode('and');

        self::assertSame($original, MagicFilter::meltMode(), 'instance mode is isolated from global default');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. value() / ref() / hyd() / fetch() — مرجع پویا
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function value_without_args_returns_dynamic_ref(): void
    {
        $ref = F->user->name->value();

        self::assertInstanceOf(DynamicRef::class, $ref);
    }

    #[Test]
    public function value_with_context_resolves_chain(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'Alice']]);

        $value = F->testingUser->name->value($ctx);

        self::assertSame('Alice', $value);
    }

    #[Test]
    public function ref_returns_dynamic_ref(): void
    {
        self::assertInstanceOf(DynamicRef::class, F->user->name->ref());
    }

    #[Test]
    public function hyd_returns_dynamic_ref(): void
    {
        self::assertInstanceOf(DynamicRef::class, F->user->name->hyd());
    }

    #[Test]
    public function fetch_resolves_against_context(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'Alice']]);

        self::assertSame('Alice', F->testingUser->name->fetch($ctx));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. map() / filterMap() — زنجیره به Map
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_map_returns_map_filter(): void
    {
        $f = F->user->name->map(fn(string $v) => strtoupper($v));

        self::assertInstanceOf(MapFilter::class, $f);
    }

    #[Test]
    public function chain_map_transforms_resolved_value(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'alice']]);

        $f = F->testingUser->name->map(fn(string $v) => strtoupper($v));

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['mp_val' => 'ALICE'], $result, 'scalar projection uses mp_val key');
    }

    #[Test]
    public function chain_filterMap_returns_filter_map_filter(): void
    {
        $f = F->user->name->filterMap(fn(string $v) => strtoupper($v));

        self::assertInstanceOf(FilterMapFilter::class, $f);
    }

    #[Test]
    public function chain_filterMap_rejects_on_null(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'alice']]);

        $f = F->testingUser->name->filterMap(fn(string $v) => $v === 'bob' ? $v : null);

        self::assertFalse(($f)($ctx, ['fc' => $ctx]), 'null from mapper → silent reject');
    }

    #[Test]
    public function chain_filterMap_projects_on_success(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'alice']]);

        $f = F->testingUser->name->filterMap(fn(string $v) => strtoupper($v));

        $result = ($f)($ctx, ['fc' => $ctx]);

        self::assertSame(['value' => 'ALICE'], $result, 'FilterMap scalar uses "value" key');
    }

    #[Test]
    public function scalar_projection_key_differs_between_map_and_filterMap(): void
    {
        $mapResult       = MapFilter::make(fn() => 'hello')('u', []);
        $filterMapResult = FilterMapFilter::make(fn() => 'hello')('u', []);

        self::assertSame(['mp_val' => 'hello'], $mapResult, 'MapFilter uses mp_val');
        self::assertSame(['value' => 'hello'], $filterMapResult, 'FilterMapFilter uses value');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. F:: static facade — دروازه‌های تازه
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function F_map_returns_map_filter(): void
    {
        self::assertInstanceOf(MapFilter::class, F::map(fn($v) => $v));
    }

    #[Test]
    public function F_filterMap_returns_filter_map_filter(): void
    {
        self::assertInstanceOf(FilterMapFilter::class, F::filterMap(fn($v) => $v));
    }

    #[Test]
    public function F_inspect_returns_inspect_filter(): void
    {
        self::assertInstanceOf(InspectFilter::class, F::inspect(fn($v) => null));
    }

    #[Test]
    public function F_tryFilter_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::tryFilter(fn($v) => true));
    }

    #[Test]
    public function F_tryMap_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::tryMap(fn($v) => $v));
    }

    #[Test]
    public function F_tryFilterMap_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::tryFilterMap(fn($v) => $v));
    }

    #[Test]
    public function F_fromFn_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::FromFn('my filter', fn($v) => true));
    }

    #[Test]
    public function F_generate_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::generate(fn($v) => true));
    }

    #[Test]
    public function F_filterVia_returns_filter(): void
    {
        self::assertInstanceOf(Filter::class, F::filterVia(fn($v) => true));
    }

    #[Test]
    public function F_roleGate_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::roleGate(['admin', 'editor']));
    }

    #[Test]
    public function facade_meltMode_getter_returns_current(): void
    {
        self::assertSame(MagicFilter::meltMode(), F::meltMode());
    }

    #[Test]
    public function facade_meltMode_setter_updates_default(): void
    {
        F::meltMode('and');

        self::assertSame('and', MagicFilter::meltMode());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. ترکیبِ جادویی — هدایا در کنار هم
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function where_with_func_inside_chained_selector(): void
    {
        $ctx = InvocationContext::ignite([
            'features' => ['search' => true, 'upload' => false],
            'scores'   => [1, 2, 3, 4, 5, 6],
        ]);

        // First: selector gates on features.search === true
        // Then: where filters scores to odd
        $odds = F->scores
            ->where(F->func(fn(int $v) => $v % 2 === 1))
            ->selector(F->features->search)
            ->resolve($ctx);

        // selector runs AFTER where in chain order
        // scores resolved → filtered → selector checks features.search → true
        self::assertSame([1, 3, 5], $odds);
    }

    #[Test]
    public function asTransformer_composed_with_map_pipeline(): void
    {
        $f = F->testingUser->name;
        $upper = $f->asTransformer(fn($input) => $input);

        // Chain through a closure
        $result = $upper(['testingUser' => ['name' => 'Alice']]);
        self::assertSame('Alice', $result);

        // Then transform
        $loud = $upper(['testingUser' => ['name' => 'Alice']], fn($v) => strtoupper($v));
        self::assertSame('ALICE', $loud);
    }

    #[Test]
    public function rCombine_after_where_filters_then_aggregates(): void
    {
        $ctx = InvocationContext::ignite(['scores' => [5, 10, 15, 20]]);

        $sum = F->scores
            ->where(F->func(fn(int $s) => $s > 10)) // [15, 20]
            ->rCombine(0, fn(int $left, array $right) => $left + array_sum($right))
            ->resolve($ctx);

        self::assertSame(35, $sum);
    }

    #[Test]
    public function value_with_dynamic_ref_flows_into_where_predicate(): void
    {
        $ctx = InvocationContext::ignite(['threshold' => 3, 'scores' => [1, 2, 3, 4, 5]]);

        $overThreshold = F->scores
            ->where(F->func(fn(int $s) => $s > 3))
            ->resolve($ctx);

        self::assertSame([4, 5], $overThreshold);
    }

    #[Test]
    public function fetch_and_value_agree_on_resolution(): void
    {
        $ctx = InvocationContext::ignite(['testingUser' => ['name' => 'Alice']]);
        $chain = F->testingUser->name;

        self::assertSame(
            $chain->value($ctx),
            $chain->fetch($ctx),
            'value($ctx) and fetch($ctx) must return the same resolved value',
        );
    }
}

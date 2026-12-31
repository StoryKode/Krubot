<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Logic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
// use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Enums\Combinator;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Invocation\Result;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 06 — Logic Combinators: AndFilter, OrFilter, InvertFilter
 *  Covers: basic AND/OR/NOT behaviour, short-circuit, inject merging,
 *          Result monad propagation, purity chain, children(),
 *          InvertFilter inner policies (AND/OR), nested composition.
 * ══════════════════════════════════════════════════════════════════
*/
final class LogicCombinatorsTest extends TitanFilterTestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  AND FILTER
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function and_filter_passes_when_all_pass(): void
    {
        $f = AndFilter::make(Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function and_filter_rejects_on_first_failure(): void
    {
        $f = AndFilter::make(Filter::defaultTrue(), Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function and_filter_short_circuits_on_failure(): void
    {
        $counter = 0;
        $counter_filter = CallableFilter::make(function() use (&$counter) {
            $counter++;
            return true;
        });
        $fail_filter = Filter::alwaysFail();

        $f = AndFilter::make($counter_filter, $fail_filter, $counter_filter);
        $f('update');

        // Second counter_filter should not have been called
        self::assertSame(1, $counter, 'Short-circuit: third filter should not run after failure');
    }

    #[Test]
    public function and_filter_merges_injects(): void
    {
        $f = AndFilter::make(
            $this->injectingFilter('a', 1),
            $this->injectingFilter('b', 2),
        );
        $result = $f('update');
        self::assertIsArray($result);
        self::assertSame(1, $result['a']);
        self::assertSame(2, $result['b']);
    }

    #[Test]
    public function and_filter_passes_inject_to_subsequent_filters(): void
    {
        // Second filter can see injects from first
        $first = $this->injectingFilter('flag', true);
        $second = CallableFilter::make(function($update, array $ctx) {
            return isset($ctx['flag']) && $ctx['flag'] === true;
        });

        $f = AndFilter::make($first, $second);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function and_filter_propagates_result_monad_ok(): void
    {
        $f = AndFilter::make($this->resultOkFilter('value'), Filter::defaultTrue());
        $result = $f('update');
        self::assertNotFalse($result);
    }

    #[Test]
    public function and_filter_stops_on_result_err(): void
    {
        $f = AndFilter::make($this->resultErrFilter('error'), Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function and_filter_is_pure_when_all_children_pure(): void
    {
        $f = AndFilter::make(Filter::defaultTrue(), Filter::defaultTrue());
        self::assertTrue($f->isPure());
    }

    #[Test]
    public function and_filter_is_impure_when_any_child_impure(): void
    {
        $impure = /*__ ICF __*/ CallableFilter::make(fn() => true);
        $f = AndFilter::make(Filter::defaultTrue(), $impure);
        self::assertFalse($f->isPure());
    }

    #[Test]
    public function and_filter_children_returns_all_child_filters(): void
    {
        $a = Filter::defaultTrue();
        $b = Filter::alwaysFail();
        $f = AndFilter::make($a, $b);
        $children = $f->children();
        self::assertCount(2, $children);
        self::assertContains($a, $children);
        self::assertContains($b, $children);
    }

    // ═══════════════════════════════════════════════════════════════
    //  OR FILTER
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function or_filter_passes_on_first_success(): void
    {
        $f = OrFilter::make(Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function or_filter_rejects_when_all_fail(): void
    {
        $f = OrFilter::make(Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function or_filter_short_circuits_on_success(): void
    {
        $counter = 0;
        $counter_filter = CallableFilter::make(function() use (&$counter) {
            $counter++;
            return true;
        });

        $f = OrFilter::make($counter_filter, $counter_filter);
        $f('update');

        self::assertSame(1, $counter, 'Short-circuit: second filter should not run after first success');
    }

    #[Test]
    public function or_filter_returns_first_inject_bag_on_success(): void
    {
        $f = OrFilter::make(
            Filter::alwaysFail(),
            $this->injectingFilter('fromOr', 'yes'),
        );
        $result = $f('update');
        self::assertIsArray($result);
        self::assertArrayHasKey('fromOr', $result);
    }

    #[Test]
    public function or_filter_is_pure_when_all_children_pure(): void
    {
        $f = OrFilter::make(Filter::defaultTrue(), Filter::alwaysFail());
        self::assertTrue($f->isPure());
    }

    #[Test]
    public function or_filter_children_returns_all(): void
    {
        $a = Filter::defaultTrue();
        $b = Filter::defaultTrue();
        $c = Filter::alwaysFail();
        $f = OrFilter::make($a, $b, $c);
        self::assertCount(3, $f->children());
    }

    // ═══════════════════════════════════════════════════════════════
    //  INVERT FILTER (NOT)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function invert_filter_make_inverts_true_to_false(): void
    {
        $f = InvertFilter::make(Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function invert_filter_make_inverts_false_to_true(): void
    {
        $f = InvertFilter::make(Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function invert_filter_of_and_policy_requires_all_to_fail(): void
    {
        // AND policy: ALL children must fail for NOT to pass
        $f = InvertFilter::of(Combinator::All, Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function invert_filter_of_and_policy_fails_if_any_passes(): void
    {
        $f = InvertFilter::of(Combinator::All, Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function invert_filter_of_or_policy_passes_if_any_fails(): void
    {
        // OR policy: at least one child must fail
        $f = InvertFilter::of(Combinator::Any, Filter::defaultTrue(), Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function invert_filter_of_or_policy_fails_if_all_pass(): void
    {
        $f = InvertFilter::of(Combinator::Any, Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function invert_filter_explicit_and_factory(): void
    {
        $f = InvertFilter::every(Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function invert_filter_explicit_or_factory(): void
    {
        $f = InvertFilter::some(Filter::defaultTrue(), Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function invert_filter_children_returns_wrapped_filters(): void
    {
        $a = Filter::defaultTrue();
        $f = InvertFilter::make($a);
        // children() should expose the wrapped filter
        $children = $f->children();
        self::assertCount(1, $children);
        self::assertContains($a, $children);
    }

    // ═══════════════════════════════════════════════════════════════
    //  NESTED COMPOSITION
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function and_inside_or(): void
    {
        // OR( AND(pass, fail),  AND(pass, pass) )  → true (second AND passes)
        $f = OrFilter::make(
            AndFilter::make(Filter::defaultTrue(), Filter::alwaysFail()),
            AndFilter::make(Filter::defaultTrue(), Filter::defaultTrue()),
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function or_inside_and(): void
    {
        // AND( OR(fail, pass),  OR(fail, fail) )  → false (second OR fails)
        $f = AndFilter::make(
            OrFilter::make(Filter::alwaysFail(), Filter::defaultTrue()),
            OrFilter::make(Filter::alwaysFail(), Filter::alwaysFail()),
        );
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function not_inside_and(): void
    {
        // AND( NOT(fail) → pass,  pass )  → true
        $f = AndFilter::make(
            InvertFilter::make(Filter::alwaysFail()),
            Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function triple_nesting(): void
    {
        // NOT( AND( NOT(fail), pass ) ) → NOT(pass) → false
        $inner = AndFilter::make(
            InvertFilter::make(Filter::alwaysFail()),
            Filter::defaultTrue(),
        );
        $f = InvertFilter::make($inner);
        $this->assertFilterRejects($f, 'update');
    }
}

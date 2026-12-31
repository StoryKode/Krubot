<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Enums\Combinator;

use KrubiK\Filters\F;
use KrubiK\Filters\Core\FBrain;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter
};
use KrubiK\Filters\Builtin\CallableFilter;

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not, normalize_filter};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 07 — Namespace Function API: f_gen, f_and, f_or, f_not
 *  Covers: single/multiple inputs, policy extraction, SpecialCombo
 *          nested arrays, Combinator symbolic aliases, MeltMode,
 *          normalize_filter pass-through, edge cases.
 * ══════════════════════════════════════════════════════════════════
 */
final class FunctionsAPITest extends TitanFilterTestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  normalize_filter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function normalize_filter_passthrough_for_filter_adaptor(): void
    {
        $f = Filter::defaultTrue();
        self::assertSame($f, normalize_filter($f));
    }

    #[Test]
    public function normalize_filter_wraps_closure(): void
    {
        $f = normalize_filter(fn() => true);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function normalize_filter_wraps_filter_subclass(): void
    {
        $f = CallableFilter::make(fn() => true);
        self::assertSame($f, normalize_filter($f));
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — zero inputs
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_no_inputs_returns_default_true_filter(): void
    {
        $f = f_gen();
        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertTrue($f('anything'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — single input
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_single_filter_passthrough(): void
    {
        $inner = Filter::defaultTrue();
        $f     = f_gen($inner);
        self::assertInstanceOf(FilterAdaptor::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_single_closure_wraps(): void
    {
        $f = f_gen(fn($v) => $v === 'secret');
        $this->assertFilterPasses($f, 'secret');
        $this->assertFilterRejects($f, 'wrong');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — multiple inputs, default MeltMode (OR)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_multiple_no_policy_uses_melt_mode_or(): void
    {
        $f = f_gen(Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_multiple_all_fail_with_or_melt_mode(): void
    {
        $f = f_gen(Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — explicit AND policy
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_explicit_and_policy_string(): void
    {
        $f = f_gen('and', Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_explicit_and_policy_symbol(): void
    {
        $f = f_gen('&&', Filter::defaultTrue(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_gen_explicit_and_combinator_enum(): void
    {
        $f = f_gen(Combinator::All, Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_explicit_every_alias(): void
    {
        $f = f_gen(Combinator::Every, Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — explicit OR policy
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_explicit_or_policy_string(): void
    {
        $f = f_gen('or', Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_explicit_or_symbol(): void
    {
        $f = f_gen('||', Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — NOT policy
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_not_policy_inverts_single(): void
    {
        $f = f_gen('not', Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_gen_not_tilde_symbol(): void
    {
        $f = f_gen('~', Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_not_combinator_enum(): void
    {
        $f = f_gen(Combinator::_NOT, Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_gen — SpecialCombo nested arrays
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_nested_array_or_inside_and(): void
    {
        // AND( OR(fail,pass),  OR(fail,pass) ) → true
        $f = f_gen('&',
            ['|', Filter::alwaysFail(), Filter::defaultTrue()],
            ['|', Filter::alwaysFail(), Filter::defaultTrue()],
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_nested_array_and_inside_or(): void
    {
        // OR( AND(pass,fail), AND(pass,pass) ) → true
        $f = f_gen('|',
            ['&', Filter::defaultTrue(), Filter::alwaysFail()],
            ['&', Filter::defaultTrue(), Filter::defaultTrue()],
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_gen_not_inside_and_nested(): void
    {
        // AND( NOT(fail), pass ) → true
        $f = f_gen('&&',
            ['~', Filter::alwaysFail()],
            Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_and
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_and_all_pass(): void
    {
        $f = f_and(Filter::defaultTrue(), Filter::defaultTrue());
        self::assertInstanceOf(AndFilter::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_and_one_fails(): void
    {
        $f = f_and(Filter::defaultTrue(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_and_with_nested_or_array(): void
    {
        // f_and( OR(fail, pass),  pass )  → AND( OR(fail, pass), pass ) → true
        $f = f_and(
            ['|', Filter::alwaysFail(), Filter::defaultTrue()],
            Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_or
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_or_first_passes(): void
    {
        $f = f_or(Filter::defaultTrue(), Filter::alwaysFail());
        self::assertInstanceOf(OrFilter::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_or_all_fail(): void
    {
        $f = f_or(Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_or_with_nested_and_array(): void
    {
        // f_or( AND(pass,fail),  AND(pass,pass) ) → OR → pass
        $f = f_or(
            ['&', Filter::defaultTrue(), Filter::alwaysFail()],
            ['&', Filter::defaultTrue(), Filter::defaultTrue()],
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  f_not
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_not_inverts_single(): void
    {
        $f = f_not(Filter::defaultTrue());
        self::assertInstanceOf(InvertFilter::class, $f);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_not_inverts_false(): void
    {
        $f = f_not(Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_not_multi_default_and_policy(): void
    {
        // Default NOT[AND]: all must fail → NOT(AND(fail, fail)) → pass
        $f = f_not(Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_not_multi_and_policy_one_passes_rejects(): void
    {
        // NOT[AND]: one passes → AND(fail, pass) = false → NOT still evaluates...
        // Actually: AND iterates; stops on first pass. NOT[AND] fails on first child that passes.
        $f = f_not(Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_not_explicit_or_policy(): void
    {
        // NOT[OR]: passes if at least one child fails
        $f = f_not('or', Filter::defaultTrue(), Filter::alwaysFail());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_not_explicit_or_policy_all_pass_rejects(): void
    {
        $f = f_not('or', Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  Registered-name DSL (f_gen with FBrain names)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function f_gen_with_registered_examiner_name(): void
    {
        FBrain::storeExaminer('IsNumberPositive07', fn($v) => is_numeric($v) && $v > 0);

        $f = f_gen('IsNumberPositive07');
        $this->assertFilterPasses($f, 5);
        $this->assertFilterRejects($f, -1);
    }

    
    #[Test]
    public function genPreservesFilterInstance(): void { $f=ProbeFilter::make(true); self::assertSame($f,f_gen($f)); }

    #[Test]
    public function genReturnsFilterContract(): void { self::assertInstanceOf(FilterAdaptor::class,f_gen(static fn()=>true)); }

    #[Test]
    public function genCallableEvaluates(): void { self::assertTrue(f_gen(static fn($u)=>$u===7)(7)); }

    #[Test]
    public function genCallableRejectsFalse(): void { self::assertFalse(f_gen(static fn()=>false)(null)); }

    #[Test]
    public function facadeGenMatchesFunctionContract(): void {
        self::assertInstanceOf(FilterAdaptor::class, F::gen(static fn()=>true));
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\TitanFilter;
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Builtin\Logic\BranchFilter;

use InvalidArgumentException;

/**
 * Focused tests for F::branch() and F::gates() facade methods.
 *
 * NOTE: BranchFilter internals (CoW isolation, addBranch, precondition,
 *       otherwise, fallback, purity) are exhaustively covered in
 *       BranchFiltersAndMethodsTest. This file targets ONLY facade-level
 *       behaviour:
 *
 *         1. how F::branch() interprets different argument shapes
 *         2. execution semantics of the produced BranchFilter
 *         3. the critical difference between F::branch and F::gen('branch', …)
 */
final class FBranchFacadeTest extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);
    }

    // ── 1. Empty call ────────────────────────────────────────────────

    #[Test]
    public function f_branch_no_args_returns_always_rejecting_filter(): void
    {
        $f = F::branch();
        self::assertInstanceOf(BranchFilter::class, $f);
        $this->assertFilterRejects($f, 'anything');
    }

    // ── 2. Variadic form: one filter = one branch ────────────────────

    #[Test]
    public function f_branch_variadic_produces_one_branch_per_filter(): void
    {
        $f = F::branch(Filter::defaultTrue(), Filter::alwaysFail(), Filter::defaultTrue());

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertSame([0, 1, 2], $f->getBranchNames());
        $this->assertFilterPasses($f, 'update'); // branch 0 passes → short-circuit
    }

    // ── 3. Single array arg expands into multiple branches ───────────

    #[Test]
    public function f_branch_single_array_arg_expands_to_multiple_branches(): void
    {
        // F::branch([$f1, $f2]) — list-of-filters → 2 branches, not 1
        $f = F::branch([Filter::defaultTrue(), Filter::alwaysFail()]);

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertSame([0, 1], $f->getBranchNames());
        $this->assertFilterPasses($f, 'update');
    }

    // ── 4. Array mixed with filters = pipeline branch ─────────────────

    #[Test]
    public function f_branch_array_mixed_with_filters_becomes_pipeline_branch(): void
    {
        // F::branch([$t, $f], $f2):
        //   Branch 0 = pipeline [t, f] → t=T, f=F → FAIL
        //   Branch 1 = f2=F → FAIL
        //   Result: REJECT
        $f = F::branch(
            [Filter::defaultTrue(), Filter::alwaysFail()],
            Filter::alwaysFail(),
        );

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertSame([0, 1], $f->getBranchNames());
        $this->assertFilterRejects($f, 'update');
    }

    // ── 5. SpecialCombo single arg wraps as one branch ────────────────

    // #[Test]
    public function f_branch_special_combo_single_arg_becomes_one_branch______00000(): void
    {
        // ['&', f1, f2] is detected as SpecialCombo → NOT unpacked into
        // 2 branches; instead treated as a single branch that compiles to
        // AndFilter(f1, f2).
        $f = F::branch(['&', Filter::defaultTrue(), Filter::alwaysFail()]);

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertSame([0], $f->getBranchNames());
        // Branch 0 = AND(true, false) → false → whole filter rejects
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function f_branch_rejects_top_level_special_combo(): void
    {
        // ['&', f1, f2] به‌عنوان single-array arg → list-expand → 3 branch
        // ('&', f1, f2) → '&' فیلتر نیست → InvalidArgumentException
        //
        // SpecialCombo فقط داخل pipeline یا به‌عنوان یک branch کامل کار می‌کند:
        //   f_branch('flow' => [['&', f1, f2], f3])   ← step 0 = AND
        //   f_branch([['&', f1, f2], $other])          ← branch 0 = AND
        $this->expectException(InvalidArgumentException::class);
        F::branch(['&', Filter::defaultTrue(), Filter::alwaysFail()]);
    }

    // ── 6. Named associative array preserves branch names ─────────────

    #[Test]
    public function f_branch_named_array_preserves_branch_names(): void
    {
        $f = F::branch([
            'text'  => Filter::alwaysFail(),
            'photo' => Filter::defaultTrue(),
        ]);

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertSame(['text', 'photo'], $f->getBranchNames());
        $this->assertFilterPasses($f, 'update'); // 'photo' branch passes
    }

    // ── 7. F::gates is behavioral alias ──────────────────────────────

    #[Test]
    public function f_branch_and_f_gates_produce_equivalent_filters(): void
    {
        $a = F::branch(Filter::defaultTrue(), Filter::alwaysFail());
        $b = F::gates(Filter::defaultTrue(), Filter::alwaysFail());

        self::assertInstanceOf(BranchFilter::class, $a);
        self::assertInstanceOf(BranchFilter::class, $b);
        self::assertSame($a->getBranchNames(), $b->getBranchNames());

        $this->assertFilterPasses($a, 'update');
        $this->assertFilterPasses($b, 'update');
    }

    // ── 8. Short-circuit after first match ───────────────────────────

    // #[Test]
    public function f_branch_short_circuits_after_first_match____00000(): void
    {
        $spy = new \stdClass();
        $spy->calls = 0;

        $branch1 = CallableFilter::make(function () use ($spy): bool {
            $spy->calls++;
            return true;
        });

        // Branch 0 passes; branch 1 must NOT run
        $f = F::branch(Filter::defaultTrue(), $branch1);
        $this->assertFilterPasses($f, 'update');
        self::assertSame(0, $spy->calls, 'second branch skipped after first match');
    }

    #[Test]
    public function branch_short_circuits_via_scx_gates(): void
    {
        $spy = new \stdClass();
        $spy->calls = 0;

        $branch1 = CallableFilter::make(function () use ($spy): bool {
            $spy->calls++;
            return true;
        });

        // scxGates = short-circuit mode (dptree standard first-match)
        // branch 0 passes → branch 1 must NOT run
        $f = \KrubiK\Filters\Builtin\Logic\BranchFilter::scxGates(
            Filter::defaultTrue(),
            $branch1,
        );
        $this->assertFilterPasses($f, 'update');
        self::assertSame(0, $spy->calls, 'scxGates: second branch skipped after first match');
    }

    // ── 9. User's original example — MagicFilter equality predicates ─

    #[Test]
    public function f_branch_accepts_magic_filter_equality_predicates(): void
    {
        $f = F::branch(
            F::updateType()->equals('text'),
            F::src('updateType')->equals('photo'),
            F->updateType->equals('document'),
        );

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertSame([0, 1, 2], $f->getBranchNames());

        self::assertInstanceOf(Filter::class, $f->getGate(0));
        self::assertInstanceOf(Filter::class, $f->getGate(1));
        self::assertInstanceOf(Filter::class, $f->getGate(2));

        $ctx = InvocationContext::ignite(['type' => 'not-even-existant-type... ;)']);
        self::assertInstanceOf(InvocationContext::class, $ctx);

        // منبع updateType از $update['type'] می‌خواند — نه 'kind'
        self::assertTrue ((bool) $f(null, ['fc' => InvocationContext::ignite(['type' => 'text'])]));
        self::assertTrue ((bool) $f(null, ['fc' => InvocationContext::ignite(['type' => 'photo'])]));
        self::assertTrue ((bool) $f(null, ['fc' => InvocationContext::ignite(['type' => 'document'])]));
        self::assertFalse((bool) $f(null, ['fc' => InvocationContext::ignite(['type' => 'video'])]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no gate');
        $missingGate = $f->getGate(999);
    }

    // ── 10. F::branch vs F::gen('branch', …) — pipeline vs nested ────

    #[Test]
    public function f_branch_and_f_gen_branch_diverge_on_array_argument(): void
    {
        // F::branch([$t, $f], $f2)      → array is a PIPELINE branch (all must pass)
        // F::gen('branch', [$t, $f], $f2) → array is a NESTED BranchFilter (first pass wins)
        //
        // Setup: t=yes, f=no, f2=no
        //   Pipeline: [t, f] → t=T, f=F → FAIL; f2=F → FAIL; result = REJECT
        //   Nested:   BranchFilter(t, f) → t=T → PASS; result = PASS

        $pipeline = F::branch(
            [Filter::defaultTrue(), Filter::alwaysFail()],
            Filter::alwaysFail(),
        );

        $nested = F::gen(
            'branch',
            [Filter::defaultTrue(), Filter::alwaysFail()],
            Filter::alwaysFail(),
        );

        $this->assertFilterRejects($pipeline, 'update');
        $this->assertFilterPasses($nested, 'update');
    }
}

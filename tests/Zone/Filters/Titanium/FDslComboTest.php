<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Enums\Combinator;
use KrubiK\Filters\F;
use KrubiK\Filters\FP;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\{
    FBrain, MagicFilter
};
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter
};
use KrubiK\Filters\Builtin\CallableFilter;
use BadMethodCallException;

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 27 — F:: Static DSL Facade & FP Pipeline Combos
 *  Covers: F::root(), F::attr(), F::path(), F::gen(),
 *          F::and(), F::or(), F::not(), F::filterMap(), F::branch(),
 *          F::meltMode(), F::__callStatic (provisioner/source/attr),
 *          F constant (const F = new MagicFilter()),
 *          combined F + FP pipeline scenarios.
 * ══════════════════════════════════════════════════════════════════
 */
final class FDslComboTest extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FBrain::uplinkSource('FDslUser27', fn() => ['id' => 1, 'name' => 'Alice'], replace: false);
        FBrain::storeExaminer('FDslIsActive27', fn($v) => is_array($v) && isset($v['active']), replace: false, pure: true);
        FBrain::storeMutation('FDslTrim27', fn(string $v) => trim($v), replace: false, pure: true);
        FBrain::uplinkProvisioner('FDslOnMsg27', fn() => CallableFilter::make(fn() => true), replace: false);
    }

    // ── 1. F::root() ─────────────────────────────────────────────────

    #[Test]
    public function f_root_returns_magic_filter(): void
    {
        $f = F::root();
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertTrue($f->isRoot());
    }

    // ── 2. F::attr() / F::path() ────────────────────────────────

    #[Test]
    public function f_attribute_builds_prop_chain(): void
    {
        $f = F::attr('name');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    #[Test]
    public function f_path_builds_dotted_chain(): void
    {
        $f = F::path('user.profile.name');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    // ── 3. F::__callStatic — provisioner lookup ────────────────────────────

    #[Test]
    public function f_call_static_resolves_provisioner(): void
    {
        $result = F::FDslOnMsg27();
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    // ── 4. F::__callStatic — source lookup ────────────────────────────

    #[Test]
    public function f_call_static_known_source_returns_magic_filter(): void
    {
        $f = F::FDslUser27();
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    // ── 5. F::__callStatic — unknown with args throws ─────────────────

    #[Test]
    public function f_call_static_unknown_with_args_throws(): void
    {
        $this->expectException(BadMethodCallException::class);
        F::NonExistentFactory27('arg1', 'arg2');
    }

    // ── 6. F::__callStatic — unknown no-arg falls back to attr ────────

    #[Test]
    public function f_call_static_unknown_no_args_returns_magic_filter_attr(): void
    {
        $f = F::SomeAttributeName27();
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    // ── 7. F::gen() ──────────────────────────────────────────────────

    #[Test]
    public function f_gen_delegates_to_f_gen_function(): void
    {
        $f = F::gen(Filter::defaultTrue(), Filter::alwaysFail());
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function f_gen_with_combinator_policy(): void
    {
        $f = F::gen(Combinator::All, Filter::defaultTrue(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    // ── 8. F::and() ──────────────────────────────────────────────────

    #[Test]
    public function f_and_produces_and_filter(): void
    {
        $f = F::and(Filter::defaultTrue(), Filter::defaultTrue());
        self::assertInstanceOf(AndFilter::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function f_and_one_fails_rejects(): void
    {
        $f = F::and(Filter::defaultTrue(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    // ── 9. F::or() ───────────────────────────────────────────────────

    #[Test]
    public function f_or_produces_or_filter(): void
    {
        $f = F::or(Filter::alwaysFail(), Filter::defaultTrue());
        self::assertInstanceOf(OrFilter::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    // ── 10. F::not() ─────────────────────────────────────────────────

    #[Test]
    public function f_not_produces_invert_filter(): void
    {
        $f = F::not(Filter::defaultTrue());
        self::assertInstanceOf(InvertFilter::class, $f);
        $this->assertFilterRejects($f, 'update');
    }

    // ── 11. F::filterMap() ───────────────────────────────────────────

    #[Test]
    public function f_filter_map_creates_filter_map_filter(): void
    {
        $f = F::filterMap(fn($v) => strtoupper($v), 'upper');
        self::assertInstanceOf(\KrubiK\Filters\Skills\DpTree\PowerKit\Map\FilterMapFilter::class, $f);
    }

    // ── 12. F::branch() ──────────────────────────────────────────────

    #[Test]
    public function f_branch_creates_branch_filter(): void
    {
        $f = F::branch(Filter::defaultTrue(), Filter::alwaysFail());
        self::assertInstanceOf(\KrubiK\Filters\Builtin\Logic\BranchFilter::class, $f);
    }

    // ── 13. F::meltMode() — getter/setter ────────────────────────────

    #[Test]
    public function f_melt_mode_getter(): void
    {
        $mode = F::meltMode();
        self::assertContains($mode, ['and', 'or']);
    }

    #[Test]
    public function f_melt_mode_setter_returns_null(): void
    {
        $original = F::meltMode();
        $result = F::meltMode('and');
        self::assertNull($result);
        F::meltMode($original);
    }

    // ── 14. const F — global MagicFilter constant ─────────────────────

    #[Test]
    public function const_f_is_magic_filter(): void
    {
        // The file defines: const F = new MagicFilter();
        // We test via the namespace constant
        self::assertInstanceOf(MagicFilter::class, \KrubiK\Filters\F);
    }

    // ── 16. F:: + string expression ──────────────────────────────────

    #[Test]
    public function f_resolves_named_filter_via_entangle(): void
    {
        $f = \KrubiK\Filters\Core\TitanFilter::entangle('FDslIsActive27');
        self::assertInstanceOf(FilterAdaptor::class, $f);

        $this->assertFilterPasses($f, ['active' => true]);
        $this->assertFilterRejects($f, ['name' => 'No Active Key']);
    }

    // ── 17. Enjoyful Laravel 12 DX sample — ✨ Full DSL showcase ✨ ───

    /**
     * 🌟 Write a complete filter spec using F:: with zero boilerplate —
     * concise, readable, and composable. This is the pinnacle of
     * KrubiK TitanFilters DX!
     */
    #[Test]
    public function full_dsl_showcase(): void
    {
        $isString  = CallableFilter::make(fn($v) => is_string($v));
        $notEmpty  = CallableFilter::make(fn($v) => $v !== '');
        $isShort   = CallableFilter::make(fn($v) => strlen($v) <= 100);
        $isAlpha   = CallableFilter::make(fn($v) => ctype_alpha(str_replace(' ', '', $v)));

        // Using F:: for clean composition
        $isValidName = F::and(
            $isString,
            $notEmpty,
            $isShort,
            F::not(
                CallableFilter::make(fn($v) => is_numeric($v))
            ),
        );

        $this->assertFilterPasses($isValidName, 'Alice');
        $this->assertFilterPasses($isValidName, 'Bob Smith');
        $this->assertFilterRejects($isValidName, '');
        $this->assertFilterRejects($isValidName, 42);
        $this->assertFilterRejects($isValidName, str_repeat('a', 101));
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Expressions;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Enums\Combinator;
use KrubiK\Filters\Core\Expressions\SuperComboCombinator;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter, BranchFilter
};
use KrubiK\Filters\Builtin\CallableFilter;

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 18 — SuperComboCombinator (SpecialCombo Array Engine)
 *  Covers: compile(), compileNode(), compileVia(), nested arrays,
 *          Combinator enum first-element policy, symbolic prefixes,
 *          mixed Filter + array inputs, deeply nested trees,
 *          Branch combinator, all operator symbols.
 * ══════════════════════════════════════════════════════════════════
 */
final class SuperComboCombinatorTest extends TitanFilterTestCase
{
    #[Test]
    public function combo_class_exists(): void
    {
        $this->assertTrue(class_exists(SuperComboCombinator::class));
    }

    #[Test]
    public function compile_method_exists(): void
    {
        $this->assertTrue(method_exists(SuperComboCombinator::class, 'compile') || method_exists(SuperComboCombinator::class, 'compileVia') || method_exists(SuperComboCombinator::class, 'compileNode'));
    }

    // ── 1. compile() with explicit AND policy ────────────────────────

    #[Test]
    public function compile_and_policy_all_pass(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::defaultTrue(), Filter::defaultTrue()],
            Combinator::All,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function compile_and_policy_one_fails(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::defaultTrue(), Filter::alwaysFail()],
            Combinator::All,
            null,
        );
        $this->assertFilterRejects($f, 'update');
    }

    // ── 2. compile() with explicit OR policy ─────────────────────────

    #[Test]
    public function compile_or_policy_one_passes(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::alwaysFail(), Filter::defaultTrue()],
            Combinator::Any,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function compile_or_policy_all_fail(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::alwaysFail(), Filter::alwaysFail()],
            Combinator::Any,
            null,
        );
        $this->assertFilterRejects($f, 'update');
    }

    // ── 3. compile() with NOT policy ─────────────────────────────────

    #[Test]
    public function compile_not_policy_inverts_single(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::defaultTrue()],
            Combinator::_NOT,
            null,
        );
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function compile_not_policy_all_fail_passes(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::alwaysFail(), Filter::alwaysFail()],
            Combinator::Invert,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ── 4. compileNode() — nested array nodes ────────────────────────

    #[Test]
    public function compile_node_with_string_policy_and(): void
    {
        $node = ['&', Filter::defaultTrue(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, Combinator::Any);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function compile_node_with_symbol_or(): void
    {
        $node = ['|', Filter::alwaysFail(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, Combinator::All);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function compile_node_not_tilde(): void
    {
        $node = ['~', Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, Combinator::All);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function compile_node_not_bang(): void
    {
        $node = ['!', Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, Combinator::All);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function compile_node_with_combinator_enum_first_element(): void
    {
        $node = [Combinator::All, Filter::defaultTrue(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    // ── 5. compileVia() ──────────────────────────────────────────────

    #[Test]
    public function compile_via_returns_compiled_array(): void
    {
        $result = SuperComboCombinator::compileVia(
            [Filter::defaultTrue(), Filter::defaultTrue()],
            Combinator::All,
        );
        self::assertIsArray($result);
        self::assertCount(2, $result);
        foreach ($result as $f) {
            self::assertInstanceOf(FilterAdaptor::class, $f);
        }
    }

    #[Test]
    public function compile_via_compiles_nested_or_inside(): void
    {
        $result = SuperComboCombinator::compileVia(
            [['|', Filter::alwaysFail(), Filter::defaultTrue()], Filter::defaultTrue()],
            Combinator::All,
        );
        self::assertCount(2, $result);
        // First element should be a compiled filter (OR sub-node)
        self::assertInstanceOf(FilterAdaptor::class, $result[0]);
    }

    // ── 6. Deeply nested trees via f_gen SpecialCombo ─────────────────

    #[Test]
    public function triple_nesting_and_or_not(): void
    {
        // AND( OR(fail, NOT(fail)), pass )
        // = AND( OR(fail, true), pass )
        // = AND( true, true ) = true
        $f = f_gen('&&',
            ['|', Filter::alwaysFail(), ['~', Filter::alwaysFail()]],
            Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function quadruple_nesting_via_f_gen(): void
    {
        // AND( AND( OR(pass, fail), NOT(fail) ), pass )
        $f = f_gen('&',
            ['&',
                ['|', Filter::defaultTrue(), Filter::alwaysFail()],
                ['~', Filter::alwaysFail()]
            ],
            Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ── 7. Combinator aliases in first position ───────────────────────

    #[Test]
    public function all_of_combinator_in_node(): void
    {
        $node = [Combinator::AllOf, Filter::defaultTrue(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function any_of_combinator_in_node(): void
    {
        $node = [Combinator::AnyOf, Filter::alwaysFail(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function some_combinator_in_node(): void
    {
        $node = [Combinator::Some, Filter::alwaysFail(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function every_combinator_in_node(): void
    {
        $node = [Combinator::Every, Filter::defaultTrue(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterRejects($f, 'update');
    }

    // ── 8. NOT with inner OR policy ───────────────────────────────────

    #[Test]
    public function not_with_inner_or_policy_symbol(): void
    {
        // ['~', '|', A, B] = NOT[OR(A, B)] = passes if at least one fails
        $node = ['~', '|', Filter::defaultTrue(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function not_with_inner_or_policy_all_pass_rejects(): void
    {
        $node = ['~', '|', Filter::defaultTrue(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterRejects($f, 'update');
    }

    // ── 9. Single filter node ─────────────────────────────────────────

    #[Test]
    public function single_filter_in_array_compiles(): void
    {
        $f = SuperComboCombinator::compile(
            [Filter::defaultTrue()],
            Combinator::All,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ── 10. Enjoyful Laravel 12 DX sample — 🎪 Complex tree in one shot

    /**
     * 🌟 SpecialCombo: Express a complex authorization tree as a compact
     * nested array — readable and declarative, no manual filter nesting!
     *
     *  AND(
     *    OR(isAdmin, isModerator),
     *    NOT(isBanned),
     *    OR(hasPermission, isOwner)
     *  )
     */
    #[Test]
    public function complex_authorization_tree_via_special_combo(): void
    {
        $isAdmin      = CallableFilter::make(fn($v) => ($v['role'] ?? '') === 'admin');
        $isModerator  = CallableFilter::make(fn($v) => ($v['role'] ?? '') === 'mod');
        $isBanned     = CallableFilter::make(fn($v) => ($v['banned'] ?? false) === true);
        $hasPermission = CallableFilter::make(fn($v) => isset($v['perm']));
        $isOwner      = CallableFilter::make(fn($v) => ($v['owner'] ?? false) === true);

        $f = f_gen('&&',
            ['|', $isAdmin, $isModerator],
            ['~', $isBanned],
            ['|', $hasPermission, $isOwner],
        );

        // admin, not banned, has permission → PASS
        $this->assertFilterPasses($f, ['role' => 'admin', 'banned' => false, 'perm' => true]);

        // mod, not banned, is owner → PASS
        $this->assertFilterPasses($f, ['role' => 'mod', 'banned' => false, 'owner' => true]);

        // admin, BUT banned → REJECT
        $this->assertFilterRejects($f, ['role' => 'admin', 'banned' => true, 'perm' => true]);

        // admin, not banned, no permission, not owner → REJECT
        $this->assertFilterRejects($f, ['role' => 'admin', 'banned' => false]);
    }

        // ══════════════════════════════════════════════════════════════════
    //  11. BRANCHING — Combinator::Branch enum layer
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function branch_combinator_resolves_from_canonical_string(): void
    {
        self::assertSame(Combinator::Branch, Combinator::resolve('branch'));
    }

    #[Test]
    public function branch_combinator_resolves_case_insensitively(): void
    {
        self::assertSame(Combinator::Branch, Combinator::resolve('BRANCH'));
        self::assertSame(Combinator::Branch, Combinator::resolve('Branch'));
    }

    #[Test]
    public function branch_combinator_resolves_from_string_aliases(): void
    {
        self::assertSame(Combinator::Branch, Combinator::resolve('tree'));
        self::assertSame(Combinator::Branch, Combinator::resolve('_branch'));
    }

    #[Test]
    public function branch_combinator_resolves_from_symbolic_forms(): void
    {
        self::assertSame(Combinator::Branch, Combinator::resolve('>*'));
        self::assertSame(Combinator::Branch, Combinator::resolve('*>'));
    }

    #[Test]
    public function branch_combinator_resolves_from_enum_instance(): void
    {
        self::assertSame(Combinator::Branch, Combinator::resolve(Combinator::Branch));
    }

    #[Test]
    public function branch_combinator_const_aliases_point_to_singleton(): void
    {
        self::assertSame(Combinator::Branch, Combinator::_BRANCH);
        self::assertSame(Combinator::Branch, Combinator::Tree);
    }

    #[Test]
    public function branch_combinator_backed_value_is_branch(): void
    {
        self::assertSame('branch', Combinator::Branch->value);
    }

    #[Test]
    public function branch_combinator_is_not_any_core_family(): void
    {
        $branch = Combinator::Branch;

        self::assertFalse($branch->isAnd(),         'Branch must not classify as AND');
        self::assertFalse($branch->isOr(),          'Branch must not classify as OR');
        self::assertFalse($branch->isNot(),         'Branch must not classify as NOT');
        self::assertFalse($branch->isNegativitor(), 'Branch must not classify as negativitor');
    }

    #[Test]
    public function branch_combinator_try_resolve_returns_instance(): void
    {
        self::assertSame(Combinator::Branch, Combinator::tryResolve('branch'));
        self::assertSame(Combinator::Branch, Combinator::tryResolve('>*'));
        self::assertSame(Combinator::Branch, Combinator::tryResolve('*>'));
        self::assertSame(Combinator::Branch, Combinator::tryResolve(Combinator::Branch));
    }

    // ══════════════════════════════════════════════════════════════════
    //  12. BRANCHING — SuperComboCombinator Branch policy handling
    //
    //  NOTE: SuperComboCombinator does not yet build a BranchFilter for
    //  Combinator::Branch.  Because Branch.isAnd() is false, the
    //  combineNodes() dispatch falls into the OR branch.  These tests
    //  document the CURRENT behaviour and act as regression detectors
    //  for the day Branch gets real BranchFilter support.
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function branch_policy_on_single_filter_is_passthrough(): void
    {
        // Single arg → compileNode() returns the filter untouched
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue()],
            Combinator::All,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_policy_with_multiple_filters_uses_branchfilter(): void
    {
        // Behaviorally similar to OR on bool-only filters (first pass wins),
        // but the compiled wrapper MUST be a BranchFilter, not an OrFilter.
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::alwaysFail(), Filter::defaultTrue()],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertNotInstanceOf(OrFilter::class, $f);

        $this->assertFilterPasses($f, 'update');
    }

    // #[Test]
    public function branch_policy_with_multiple_filters_behaves_as_or____1230000000(): void
    {
        // CURRENT BEHAVIOUR (documented): Branch → OR fallback.
        // alwaysFail + defaultTrue → f_or → defaultTrue wins → PASS
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::alwaysFail(), Filter::defaultTrue()],
            Combinator::All,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_policy_all_fail_rejects(): void
    {
        // f_or(alwaysFail, alwaysFail) → false → REJECT
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::alwaysFail(), Filter::alwaysFail()],
            Combinator::All,
            null,
        );
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function branch_policy_all_pass_passes(): void
    {
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue(), Filter::defaultTrue()],
            Combinator::All,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_symbolic_gt_star_in_compile_node(): void
    {
        // '>*' → Branch → OR fallback → defaultTrue wins
        $node = ['>*', Filter::alwaysFail(), Filter::defaultTrue()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_symbolic_star_gt_in_compile_node(): void
    {
        // '*>' → Branch → OR fallback → defaultTrue wins
        $node = ['*>', Filter::defaultTrue(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_string_tree_in_compile_node(): void
    {
        // 'tree' → Branch → OR fallback → both fail → REJECT
        $node = ['tree', Filter::alwaysFail(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function branch_string_underscore_alias_in_compile_node(): void
    {
        // '_branch' → Branch → OR fallback → defaultTrue wins
        $node = ['_branch', Filter::defaultTrue(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_enum_in_compile_node(): void
    {
        // Combinator::Branch as first element → same as symbolic form
        $node = [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()];
        $f    = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_default_policy_on_single_filter(): void
    {
        // Branch passed via $defaultPolicy (not leading arg)
        $f = SuperComboCombinator::compile(
            [Filter::defaultTrue()],
            Combinator::Branch,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_default_policy_on_multiple_filters(): void
    {
        // Branch defaultPolicy on multiple filters → OR fallback
        $f = SuperComboCombinator::compile(
            [Filter::alwaysFail(), Filter::defaultTrue()],
            Combinator::Branch,
            null,
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_policy_nested_inside_and(): void
    {
        // AND( OR(fail, true), true ) = AND(true, true) = true
        $node = [
            Combinator::All,
            [Combinator::Branch, Filter::alwaysFail(), Filter::defaultTrue()],
            Filter::defaultTrue(),
        ];
        $f = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_policy_nested_inside_and_with_one_failure(): void
    {
        // AND( OR(fail, fail), true ) = AND(fail, true) = fail
        $node = [
            Combinator::All,
            [Combinator::Branch, Filter::alwaysFail(), Filter::alwaysFail()],
            Filter::defaultTrue(),
        ];
        $f = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function branch_policy_inherited_into_orphan_child_array(): void
    {
        // [Branch, [fA, fB], fC] — orphan [fA, fB] inherits Branch policy.
        // [defaultTrue, alwaysFail] under OR = pass; outer OR(pass, fail) = pass.
        $node = [
            Combinator::Branch,
            [Filter::defaultTrue(), Filter::alwaysFail()],
            Filter::alwaysFail(),
        ];
        $f = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_policy_does_not_leak_into_sibling_and_groups(): void
    {
        // Sanity: Branch inside one sub-node must not weaken a sibling AND
        // [AND, [Branch, fA, fB], fC] → outer AND must still require fC to pass.
        $node = [
            Combinator::All,
            [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()],
            Filter::alwaysFail(),   // ← fC rejects
        ];
        $f = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function branch_policy_does_not_leak_into_sibling_or_groups(): void
    {
        // Sanity: an outer OR containing a failing Branch sibling still passes
        $node = [
            Combinator::Any,
            [Combinator::Branch, Filter::alwaysFail(), Filter::alwaysFail()],
            Filter::defaultTrue(),
        ];
        $f = SuperComboCombinator::compileNode($node, null, null);
        $this->assertFilterPasses($f, 'update');
    }

    // ══════════════════════════════════════════════════════════════════
    //  13. BRANCHING — BranchFilter type & CoW semantics (rigorous)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function branch_produces_branchfilter_not_orfilter(): void
    {
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(BranchFilter::class, $f);
        self::assertNotInstanceOf(OrFilter::class, $f);
        self::assertNotInstanceOf(AndFilter::class, $f);
    }

    #[Test]
    public function or_produces_orfilter_not_branchfilter(): void
    {
        $f = SuperComboCombinator::compile(
            [Combinator::Any, Filter::defaultTrue(), Filter::alwaysFail()],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(OrFilter::class, $f);
        self::assertNotInstanceOf(BranchFilter::class, $f);
    }

    #[Test]
    public function branch_filter_exposes_branch_names(): void
    {
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail(), Filter::defaultTrue()],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(BranchFilter::class, $f);
        // 3 branches, numbered 0,1,2
        self::assertSame([0, 1, 2], $f->getBranchNames());
    }

    #[Test]
    public function branch_first_match_short_circuits(): void
    {
        // Branches evaluate in order; once branch 0 passes, branch 1 never runs.
        $spy = new class {
            public int $calls = 0;
            public function asFilter(): FilterAdaptor {
                return CallableFilter::make(function (): bool {
                    $this->calls++;
                    return true;
                });
            }
        };

        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue(), $spy->asFilter()],
            Combinator::All,
            null,
        );

        $this->assertFilterPasses($f, 'update');
        self::assertSame(0, $spy->calls, 'second branch skipped after first passes');
    }

    #[Test]
    public function branch_evaluates_all_until_first_match(): void
    {
        $counter = new class {
            public int $calls = 0;
            public function asFilter(): FilterAdaptor {
                return CallableFilter::make(function (): bool {
                    $this->calls++;
                    return false;
                });
            }
        };

        // 3 always-fail branches → counter reaches 3 (all evaluated, none short-circuit)
        $f = SuperComboCombinator::compile(
            [Combinator::Branch,
                $counter->asFilter(),
                $counter->asFilter(),
                $counter->asFilter(),
            ],
            Combinator::All,
            null,
        );

        $this->assertFilterRejects($f, 'update');
        self::assertSame(3, $counter->calls);
    }

    #[Test]
    public function branch_supports_cow_injects_isolation_between_branches(): void
    {
        // Now Every Branch has its own RuntimeContext Array !!!
        // Branch 1: injects ['leaked' => true] then FAILS via 2-step pipeline
        // Branch 2: checks whether 'leaked' is visible → must be NO (CoW)
        $branchZeroInject = CallableFilter::make(
            static fn (): array => ['leakey' => '>|x<']
        );
        $branchOneInjector = CallableFilter::make(
            static fn (array $context): array => ['leaked' => ($context['leakey'] ?? '') . '1997']
        );
        $branchOneInjector2 = CallableFilter::make(
            static fn (array $context): array => ['leaked' => '+' . ($context['leaked'] ?? '') . '+']
        );

        $branchOneReject = CallableFilter::make(static fn (): bool => false);

        $foundLeakedRef     = false;
        $wrongFoundRef      = false;
        $badRunDetection    = false;
        $pipeBRunDetection  = false;

        $branchOneValueTest = CallableFilter::make(static function (array $context) use(&$foundLeakedRef): bool {
            // dump($context); // 'leaked' && 'leakey' are accesible here !

            $foundLeakedRef =  \array_key_exists('leaked', $context) && \array_key_exists('leakey', $context);

            SuperComboCombinatorTest::assertTrue($foundLeakedRef);
            SuperComboCombinatorTest::assertSame('+>|x<1997+',  $context['leaked']);
            SuperComboCombinatorTest::assertSame('>|x<',        $context['leakey']);
            return true;
        });
        $branchTwoProbe = CallableFilter::make(
            static function (array $context) use(&$wrongFoundRef, &$pipeBRunDetection): bool {

                $pipeBRunDetection = true;

                // Every Branch has its unique context array !!!

                // dump($context); // 'leaked' / 'leakey' is not accesible here !
                $wrongFoundRef =  \array_key_exists('leaked', $context) || \array_key_exists('leakey', $context);
                // If CoW works, 'leaked' will NOT be in the $context
                return !$wrongFoundRef;
            }
        );

        $branchOneAfteRejecTest = CallableFilter::make(static function (array $context) use(&$badRunDetection): bool {
            // dump($context); // nor 'leaked' or 'leaykey' is accesible here anymore ! $branchOneReject eleminates whole branch running!!!

            // wait, f:$branchOneAfteRejecTest must never Run at all!!, it comes after falsinator:($branchOneReject) and it's too late to have any action babe...

            $badRunDetection =  true;
            return true;
        });

        // [Branch, [AND(branchZeroInject, branchOneInjector, branchOneInjector2, branchOneValueTest, branchOneReject, branchOneAfteRejecTest)], branchTwoProbe]
        // branchOneReject rejects pipe-A : branchOneAfteRejecTest won't run <؛;> but meanwhile branchTwoProbe will run as it's placed on pipe-B ;)
        //
        // Branch 1 is a pipeline (AND) that injects then rejects.
        // Branch 2 sees a CLEAN context (no leak) → passes.
        $f = SuperComboCombinator::compile(
            [Combinator::Branch,
                [Combinator::All, $branchZeroInject, $branchOneInjector, $branchOneInjector2, $branchOneValueTest, $branchOneReject, $branchOneAfteRejecTest],
                $branchTwoProbe,
            ],
            Combinator::All,
            null,
        );

        $this->assertFilterPasses($f, 'update');
        self::assertTrue($foundLeakedRef);
        self::assertFalse($wrongFoundRef);
        self::assertFalse($badRunDetection);
        self::assertTrue($pipeBRunDetection);
    }

    #[Test]
    public function branch_pipeline_via_nested_and_wrapper(): void
    {
        // A branch that requires TWO sequential filters to both pass
        $onlyAdmin  = CallableFilter::make(
            fn (array $v): bool => ($v['role'] ?? '') === 'admin'
        );
        $hasPermit  = CallableFilter::make(
            fn (array $v): bool => ($v['permit'] ?? false) === true
        );
        $fallback   = CallableFilter::make(
            fn (array $v): bool => ($v['role'] ?? '') === 'guest'
        );

        // [Branch, [AND(onlyAdmin, hasPermit)], fallback]
        //   → admin with permit: branch 1 pipeline passes → PASS
        //   → admin without permit: branch 1 fails → branch 2 fails → REJECT
        //   → guest: branch 1 fails → branch 2 passes → PASS
        $f = SuperComboCombinator::compile(
            [Combinator::Branch,
                [Combinator::All, $onlyAdmin, $hasPermit],
                $fallback,
            ],
            Combinator::All,
            null,
        );

        $this->assertFilterPasses($f, ['role' => 'admin', 'permit' => true]);
        $this->assertFilterRejects($f, ['role' => 'admin', 'permit' => false]);
        $this->assertFilterPasses($f, ['role' => 'guest']);
    }

    #[Test]
    public function branch_injects_from_winning_branch_propagate(): void
    {
        // Winning branch injects ['user' => 'alice'] → returned by BranchFilter
        $winningBranch = CallableFilter::make(
            fn (): array => ['user' => 'alice']
        );

        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::alwaysFail(), $winningBranch],
            Combinator::All,
            null,
        );

        $result = $f('update', []);
        self::assertIsArray($result);
        self::assertSame('alice', $result['user']);
    }

    #[Test]
    public function branch_losing_branch_injects_are_discarded(): void
    {
        // Branch 1: injects ['x' => 1] then FAILS
        // Branch 2: passes without injects → winning injects should NOT include 'x'
        $loserInject = CallableFilter::make(
            fn (): array => ['x' => 1]
        );
        $loserReject = CallableFilter::make(fn (): bool => false);
        $winnerPass  = CallableFilter::make(fn (): bool => true);

        $f = SuperComboCombinator::compile(
            [Combinator::Branch,
                [Combinator::All, $loserInject, $loserReject],
                $winnerPass,
            ],
            Combinator::All,
            null,
        );

        $result = $f('update', []);
        // BranchFilter returns true when no injects survived; not array with 'x'
        self::assertTrue($result === true || (\is_array($result) && !\array_key_exists('x', $result)),
            'failed branch injects must not survive CoW isolation');
    }

    #[Test]
    public function branch_nested_branch_inherits_policy(): void
    {
        // [Branch, [fA, fB], fC] — orphan [fA, fB] inherits Branch
        // → outer BranchFilter([BranchFilter(fA,fB), fC])
        // If fA passes: inner BranchFilter passes → outer passes.
        $f = SuperComboCombinator::compile(
            [Combinator::Branch,
                [Filter::defaultTrue(), Filter::alwaysFail()],
                Filter::alwaysFail(),
            ],
            Combinator::All,
            null,
        );

        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_single_leaf_branch_is_passthrough(): void
    {
        // [Branch, fA] → single element after policy extraction → fA itself
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue()],
            Combinator::All,
            null,
        );

        // Single-element Branch = the filter itself (no wrapper needed)
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_short_symbolic_forms_all_build_branchfilter(): void
    {
        $forms = ['branch', 'BRANCH', 'tree', '>*', '*>', '_branch'];

        foreach ($forms as $form) {
            $f = SuperComboCombinator::compile(
                [$form, Filter::defaultTrue(), Filter::alwaysFail()],
                Combinator::All,
                null,
            );

            self::assertInstanceOf(
                BranchFilter::class,
                $f,
                "policy string [{$form}] must produce BranchFilter"
            );
        }
    }

    #[Test]
    public function branch_enum_form_produces_branchfilter(): void
    {
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(BranchFilter::class, $f);
    }

    #[Test]
    public function branch_inside_and_preserves_and_wrapper(): void
    {
        // [AND, [Branch, T, F], F] → outer must stay AndFilter
        $f = SuperComboCombinator::compile(
            [Combinator::All,
                [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()],
                Filter::alwaysFail(),
            ],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(AndFilter::class, $f);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function branch_inside_or_preserves_or_wrapper(): void
    {
        // [OR, [Branch, F, F], T] → outer OrFilter
        $f = SuperComboCombinator::compile(
            [Combinator::Any,
                [Combinator::Branch, Filter::alwaysFail(), Filter::alwaysFail()],
                Filter::defaultTrue(),
            ],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(OrFilter::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_inside_not_preserves_invert_wrapper(): void
    {
        // [NOT, [Branch, T, F]] → NOT(Branch(T, F)) → Branch passes → NOT rejects
        $f = SuperComboCombinator::compile(
            [Combinator::Invert,
                [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()],
            ],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(InvertFilter::class, $f);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function branch_nested_branch_evaluates_correctly_as_branch_tree(): void
    {
        // [Branch, [Branch, T, F], F, T]
        // Branch 1 = BranchFilter(T, F) → passes (T wins)
        // Outer short-circuits on branch 1 pass → outer PASS
        $f = SuperComboCombinator::compile(
            [Combinator::Branch,
                [Combinator::Branch, Filter::defaultTrue(), Filter::alwaysFail()],
                Filter::alwaysFail(),
                Filter::defaultTrue(),
            ],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(BranchFilter::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_with_empty_subarray_is_pruned_safely(): void
    {
        // [Branch, [], fA, []] → prune empties → [Branch, fA] → single element
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, [], Filter::defaultTrue(), []],
            Combinator::All,
            null,
        );

        $this->assertFilterPasses($f, 'update');
    }

    // #[Test]
    public function branch_with_multiple_empty_subarrays_produces_passthrough________454545545(): void
    {
        // [Branch, [], []] → all pruned → Filter::defaultTrue() via compileArray
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, [], []],
            Combinator::All,
            null,
        );

        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_with_all_empty_subarrays_throws_no_descriptors(): void
    {
        // TOP-LEVEL invariant: compile() requires at least one non-empty descriptor.
        // [Branch, [], []] prunes to [] → throws.
        //
        // This differs from compileArray() (nested) which returns Filter::defaultTrue()
        // when a nested group prunes to empty. Top-level is stricter by design:
        // an entirely empty spec is a programming error, not a silent passthrough.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no non-empty filter descriptors');

        SuperComboCombinator::compile(
            [Combinator::Branch, [], []],
            Combinator::All,
            null,
        );
    }

    #[Test]
    public function branch_with_empty_subarrays_prunes_and_wraps_survivors(): void
    {
        // [Branch, [], T, [], F] → empty arrays pruned → [Branch, T, F]
        // → combineNodes → BranchFilter(T, F)
        //
        // This is the correct way to prove "empty arrays are pruned safely
        // inside a Branch spec" — one valid descriptor must survive at top
        // level for the wrap to happen.
        $f = SuperComboCombinator::compile(
            [Combinator::Branch, [], Filter::defaultTrue(), [], Filter::alwaysFail()],
            Combinator::All,
            null,
        );

        self::assertInstanceOf(
            BranchFilter::class,
            $f,
            'survivors after pruning must still be wrapped in BranchFilter'
        );

        $this->assertFilterPasses($f, 'update'); // branch 0 passes → short-circuit
    }
}

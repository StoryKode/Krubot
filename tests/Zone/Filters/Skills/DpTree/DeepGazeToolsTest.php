<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use LogicException;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\Filter;
use KrubiK\Filters\Base\FilterSignature;
use KrubiK\Filters\Skills\DpTree\DeepGaze\FilterTypeChecker;
use KrubiK\Filters\Skills\DpTree\DeepGaze\MermaidExporter;

/**
 * ══════════════════════════════════════════════════════════════════
 *  DeepGazeToolsTest — نبردهای خشن با ۲ ابزار DeepGaze
 *
 *  Section A — FilterTypeChecker: پایه‌های check()
 *  Section B — FilterTypeChecker: فرمت initial types
 *  Section C — FilterTypeChecker: AND/OR traversal
 *  Section D — FilterTypeChecker: type discriminators
 *  Section E — MermaidExporter: structure
 *  Section F — MermaidExporter: shape per kind
 *  Section G — MermaidExporter: escaping
 *  Section H — MermaidExporter: counter & edges
 *  Section I — حاشیه‌های خشن
 * ══════════════════════════════════════════════════════════════════
 */
final class DeepGazeToolsTest extends TestCase
{
    // ═══════════════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════════════

    private function signedFilter(
        array $required = [],
        array $provided = [],
        string $label = 'signed',
    ): Filter {
        $f = Filter::defaultTrue();
        $f->desc($label, 'filter');
        $f->signature(new FilterSignature(
            requiredTypes: $required,
            providedTypes: $provided,
            nodeKind: 'filter',
            isAsync: false,
        ));
        return $f;
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION A — FilterTypeChecker: basic check() semantics
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function typeChecker_empty_tree_has_zero_violations(): void
    {
        $f = Filter::defaultTrue();
        $violations = FilterTypeChecker::check($f, [], throwOnMismatch: false);
        self::assertSame([], $violations, 'bare filter needs no dependencies');
    }

    #[Test]
    public function typeChecker_default_registered_keys_satisfy_requirements(): void
    {
        foreach (['$bot', '$message', '$update', '$context', '$extra_injects', '$filter_context'] as $preRegistered) {
            $f = $this->signedFilter(required: [$preRegistered]);
            $violations = FilterTypeChecker::check($f, [], throwOnMismatch: false);
            self::assertSame([], $violations, "pre-registered {$preRegistered} satisfies requirement");
        }
    }

    #[Test]
    public function typeChecker_missing_required_type_produces_violation(): void
    {
        $f = $this->signedFilter(required: ['$user']);
        $violations = FilterTypeChecker::check($f, [], throwOnMismatch: false);

        self::assertCount(1, $violations);
        self::assertStringContainsString('$user', $violations[0]);
        self::assertStringContainsString('requires dependency', $violations[0]);
    }

    #[Test]
    public function typeChecker_throws_when_throwOnMismatch_default_true(): void
    {
        $f = $this->signedFilter(required: ['$user']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('TypeCheck Failed');
        FilterTypeChecker::check($f);
    }

    #[Test]
    public function typeChecker_exception_message_includes_count_and_bullets(): void
    {
        $f1 = $this->signedFilter(required: ['$a']);
        $f2 = $this->signedFilter(required: ['$b']);
        $and = $f1->and($f2);

        try {
            FilterTypeChecker::check($and);
            self::fail('Expected LogicException');
        } catch (LogicException $e) {
            $msg = $e->getMessage();
            self::assertStringContainsString('Found 2', $msg);
            self::assertStringContainsString('$a', $msg);
            self::assertStringContainsString('$b', $msg);
            self::assertStringContainsString('- ', $msg, 'violations listed with dash bullets');
        }
    }

    #[Test]
    public function typeChecker_violation_message_lists_available_types(): void
    {
        $f = $this->signedFilter(required: ['$user']);
        $violations = FilterTypeChecker::check($f, [], throwOnMismatch: false);

        self::assertStringContainsString('$bot', $violations[0], 'default $bot listed');
        self::assertStringContainsString('$context', $violations[0], 'default $context listed');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION B — FilterTypeChecker: initial types formats
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function typeChecker_initial_types_string_key_registers_dollar_name(): void
    {
        $f = $this->signedFilter(required: ['$user']);
        $violations = FilterTypeChecker::check($f, ['user' => \stdClass::class], throwOnMismatch: false);

        self::assertSame([], $violations, 'string key "user" → registers "$user"');
    }

    #[Test]
    public function typeChecker_initial_types_also_registers_existing_class(): void
    {
        $f = $this->signedFilter(required: [\stdClass::class]);
        $violations = FilterTypeChecker::check($f, ['user' => \stdClass::class], throwOnMismatch: false);

        self::assertSame([], $violations, 'existing class registered via string key');
    }

    #[Test]
    public function typeChecker_initial_types_fqcn_list_format(): void
    {
        $f = $this->signedFilter(required: [\stdClass::class]);
        $violations = FilterTypeChecker::check($f, [\stdClass::class], throwOnMismatch: false);

        self::assertSame([], $violations, 'bare FQCN list registers the class');
    }

    #[Test]
    public function typeChecker_nonexistent_class_string_still_registers_dollar_name(): void
    {
        $f = $this->signedFilter(required: ['$phantom']);
        $violations = FilterTypeChecker::check(
            $f,
            ['phantom' => 'NonExistent\\ClassName'],
            throwOnMismatch: false,
        );

        self::assertSame([], $violations, '$phantom registered by string key even if class missing');
    }

    #[Test]
    public function typeChecker_initial_types_normalizes_dollar_prefix(): void
    {
        $f = $this->signedFilter(required: ['$user']);
        $violations = FilterTypeChecker::check($f, ['$user' => \stdClass::class], throwOnMismatch: false);

        self::assertSame([], $violations, 'both "user" and "$user" keys register $user');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION C — FilterTypeChecker: AND/OR traversal semantics
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function typeChecker_and_sequential_flow_provides_then_requires(): void
    {
        $provides = $this->signedFilter(provided: ['$magic']);
        $requires = $this->signedFilter(required: ['$magic']);
        $and = $provides->and($requires);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertSame([], $violations, 'AND flows provide → require left-to-right');
    }

    #[Test]
    public function typeChecker_and_sequential_violation_when_order_reversed(): void
    {
        $requires = $this->signedFilter(required: ['$magic']);
        $provides = $this->signedFilter(provided: ['$magic']);
        $and = $requires->and($provides);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertCount(1, $violations, 'require before provide → violation');
        self::assertStringContainsString('$magic', $violations[0]);
    }

    #[Test]
    public function typeChecker_or_both_branches_provide_guarantees_after(): void
    {
        $provA = $this->signedFilter(provided: ['$x']);
        $provB = $this->signedFilter(provided: ['$x']);
        $or = $provA->or($provB);

        $requires = $this->signedFilter(required: ['$x']);
        $and = $or->and($requires);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertSame([], $violations, 'both OR branches provide $x → guaranteed after OR');
    }

    #[Test]
    public function typeChecker_or_partial_branch_does_not_guarantee(): void
    {
        $provA = $this->signedFilter(provided: ['$x']);
        $provB = $this->signedFilter();
        $or = $provA->or($provB);

        $requires = $this->signedFilter(required: ['$x']);
        $and = $or->and($requires);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertCount(1, $violations, 'partial OR → $x NOT guaranteed');
        self::assertStringContainsString('$x', $violations[0]);
    }

    #[Test]
    public function typeChecker_or_reports_violation_in_any_branch(): void
    {
        $badBranch = $this->signedFilter(required: ['$missing']);
        $goodBranch = $this->signedFilter();
        $or = $badBranch->or($goodBranch);

        $violations = FilterTypeChecker::check($or, [], throwOnMismatch: false);
        self::assertCount(1, $violations, 'OR reports violation from ANY branch');
        self::assertStringContainsString('$missing', $violations[0]);
    }

    #[Test]
    public function typeChecker_fork_isolation_in_or(): void
    {
        $provides = $this->signedFilter(provided: ['$leak']);
        $requires = $this->signedFilter(required: ['$leak']);
        $or = $provides->or($requires);

        $violations = FilterTypeChecker::check($or, [], throwOnMismatch: false);
        self::assertCount(1, $violations, '$leak does not cross OR branches');
    }

    #[Test]
    public function typeChecker_and_or_and_deep_nesting_guaranteed(): void
    {
        $or = $this->signedFilter(provided: ['$x'])->or($this->signedFilter(provided: ['$x']));
        $req = $this->signedFilter(required: ['$x']);
        $and = $or->and($req);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertSame([], $violations);
    }

    #[Test]
    public function typeChecker_and_or_and_deep_nesting_broken(): void
    {
        $or = $this->signedFilter(provided: ['$x'])->or($this->signedFilter());
        $req = $this->signedFilter(required: ['$x']);
        $and = $or->and($req);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertCount(1, $violations);
    }

    #[Test]
    public function typeChecker_multiple_violations_reported(): void
    {
        $f1 = $this->signedFilter(required: ['$a']);
        $f2 = $this->signedFilter(required: ['$b']);
        $and = $f1->and($f2);

        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);
        self::assertCount(2, $violations);

        $combined = implode("\n", $violations);
        self::assertStringContainsString('$a', $combined);
        self::assertStringContainsString('$b', $combined);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION D — FilterTypeChecker: type discriminators
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function typeChecker_isAnd_for_and_filter(): void
    {
        $and = Filter::defaultTrue()->and(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isAnd($and));
        self::assertFalse(FilterTypeChecker::isOr($and));
    }

    #[Test]
    public function typeChecker_isOr_for_or_filter(): void
    {
        $or = Filter::defaultTrue()->or(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isOr($or));
        self::assertFalse(FilterTypeChecker::isAnd($or));
    }

    #[Test]
    public function typeChecker_isInvert_for_not_filter(): void
    {
        $not = Filter::defaultTrue()->not();
        self::assertTrue(FilterTypeChecker::isInvert($not));
    }

    #[Test]
    public function typeChecker_isMap_for_map_filter(): void
    {
        $map = F::map(fn($v) => $v);
        self::assertTrue(FilterTypeChecker::isMap($map));
        self::assertFalse(FilterTypeChecker::isFilterMap($map));
    }

    #[Test]
    public function typeChecker_isFilterMap_for_filter_map_filter(): void
    {
        $fm = F::filterMap(fn($v) => $v);
        self::assertTrue(FilterTypeChecker::isFilterMap($fm));
        self::assertFalse(FilterTypeChecker::isMap($fm));
    }

    #[Test]
    public function typeChecker_isTry_for_try_filter(): void
    {
        $try = F::tryFilter(fn($v) => true);
        self::assertTrue(FilterTypeChecker::isTry($try));
    }

    #[Test]
    public function typeChecker_isComposite_true_for_logical_nodes(): void
    {
        self::assertTrue(FilterTypeChecker::isComposite(Filter::defaultTrue()->and(Filter::defaultTrue())));
        self::assertTrue(FilterTypeChecker::isComposite(Filter::defaultTrue()->or(Filter::defaultTrue())));
        self::assertTrue(FilterTypeChecker::isComposite(Filter::defaultTrue()->not()));
    }

    #[Test]
    public function typeChecker_isComposite_false_for_leaf_and_map(): void
    {
        self::assertFalse(FilterTypeChecker::isComposite(Filter::defaultTrue()));
        self::assertFalse(FilterTypeChecker::isComposite(F::map(fn($v) => $v)));
        self::assertFalse(FilterTypeChecker::isComposite(F::tryFilter(fn($v) => true)));
    }

    #[Test]
    public function typeChecker_isImportant_true_for_projection_filters(): void
    {
        self::assertTrue(FilterTypeChecker::isImportant(F::map(fn($v) => $v)), 'map → important');
        self::assertTrue(FilterTypeChecker::isImportant(F::filterMap(fn($v) => $v)), 'filter_map → important');
        self::assertTrue(FilterTypeChecker::isImportant(F::tryFilter(fn($v) => true)), 'try → important');
    }

    #[Test]
    public function typeChecker_isImportant_false_for_plain_filter(): void
    {
        self::assertFalse(FilterTypeChecker::isImportant(Filter::defaultTrue()));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION E — MermaidExporter: structure
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mermaid_output_starts_with_flowchart_td(): void
    {
        $out = MermaidExporter::export(Filter::defaultTrue());
        self::assertStringStartsWith('flowchart TD', $out);
    }

    #[Test]
    public function mermaid_direction_parameter_is_honored(): void
    {
        $out = MermaidExporter::export(Filter::defaultTrue(), 'LR');
        self::assertStringStartsWith('flowchart LR', $out);
    }

    #[Test]
    public function mermaid_output_includes_all_classdef_styling(): void
    {
        $out = MermaidExporter::export(Filter::defaultTrue());
        self::assertStringContainsString('classDef kFilter', $out);
        self::assertStringContainsString('classDef kMap', $out);
        self::assertStringContainsString('classDef kFilterMap', $out);
        self::assertStringContainsString('classDef kInspect', $out);
        self::assertStringContainsString('classDef kLogic', $out);
        self::assertStringContainsString('classDef kFallible', $out);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION F — MermaidExporter: shape per kind
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mermaid_default_filter_uses_rectangular_shape(): void
    {
        $out = MermaidExporter::export(Filter::defaultTrue());
        self::assertMatchesRegularExpression('/N\d+\["<b>FILTER<\/b>/', $out);
        self::assertStringContainsString(':::kFilter', $out);
    }

    #[Test]
    public function mermaid_map_uses_stadium_shape(): void
    {
        $out = MermaidExporter::export(F::map(fn($v) => $v, 'out'));
        self::assertStringContainsString('(["<b>MAP</b>', $out);
        self::assertStringContainsString(':::kMap', $out);
    }

    #[Test]
    public function mermaid_filter_map_uses_parallelogram_shape(): void
    {
        $out = MermaidExporter::export(F::filterMap(fn($v) => $v, 'out'));
        self::assertStringContainsString('[/"<b>FILTER_MAP</b>', $out);
        self::assertStringContainsString(':::kFilterMap', $out);
    }

    #[Test]
    public function mermaid_try_uses_double_circle_shape(): void
    {
        $out = MermaidExporter::export(F::tryFilter(fn($v) => true));
        self::assertStringContainsString('(("<b>TRY</b>', $out);
        self::assertStringContainsString(':::kFallible', $out);
    }

    #[Test]
    public function mermaid_and_uses_hexagon_shape(): void
    {
        $and = Filter::defaultTrue()->and(Filter::defaultTrue());
        $out = MermaidExporter::export($and);
        self::assertStringContainsString('{{"<b>AND</b>', $out);
        self::assertStringContainsString(':::kLogic', $out);
    }

    #[Test]
    public function mermaid_or_uses_hexagon_shape(): void
    {
        $or = Filter::defaultTrue()->or(Filter::defaultTrue());
        $out = MermaidExporter::export($or);
        self::assertStringContainsString('{{"<b>OR</b>', $out);
    }

    #[Test]
    public function mermaid_not_uses_hexagon_shape(): void
    {
        $not = Filter::defaultTrue()->not();
        $out = MermaidExporter::export($not);
        self::assertStringContainsString('{{"<b>NOT</b>', $out);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION G — MermaidExporter: label escaping
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mermaid_label_escapes_double_quotes(): void
    {
        $f = Filter::defaultTrue();
        $f->desc('has "quotes" inside', 'filter');
        $out = MermaidExporter::export($f);

        self::assertStringNotContainsString('"quotes"', $out);
        self::assertStringContainsString("'quotes'", $out);
    }

    #[Test]
    public function mermaid_label_escapes_backticks(): void
    {
        $f = Filter::defaultTrue();
        $f->desc('has `backticks` inside', 'filter');
        $out = MermaidExporter::export($f);

        self::assertStringNotContainsString('`backticks`', $out);
    }

    #[Test]
    public function mermaid_label_strips_newlines(): void
    {
        $f = Filter::defaultTrue();
        $f->desc("line1\nline2", 'filter');
        $out = MermaidExporter::export($f);

        self::assertStringNotContainsString("line1\nline2", $out);
        self::assertStringContainsString('line1', $out);
        self::assertStringContainsString('line2', $out);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION H — MermaidExporter: counter & edges
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mermaid_counter_starts_at_N1(): void
    {
        $out = MermaidExporter::export(Filter::defaultTrue());
        self::assertStringContainsString('N1', $out);
        self::assertStringNotContainsString('N0', $out);
    }

    #[Test]
    public function mermaid_counter_increments_per_node(): void
    {
        $and = Filter::defaultTrue()->and(Filter::defaultTrue());
        $out = MermaidExporter::export($and);

        self::assertStringContainsString('N1', $out);
        self::assertStringContainsString('N2', $out);
        self::assertStringContainsString('N3', $out);
    }

    #[Test]
    public function mermaid_and_sequential_edges_start_and_pass(): void
    {
        $and = Filter::defaultTrue()->and(Filter::defaultTrue());
        $out = MermaidExporter::export($and);

        self::assertStringContainsString('-->|start|', $out, 'first child edge is "start"');
        self::assertStringContainsString('-->|pass|', $out, 'subsequent children edge is "pass"');
    }

    #[Test]
    public function mermaid_or_alternate_edges(): void
    {
        $or = Filter::defaultTrue()->or(Filter::defaultTrue());
        $out = MermaidExporter::export($or);

        self::assertStringContainsString('-->|alt #1|', $out);
        self::assertStringContainsString('-->|alt #2|', $out);
    }

    #[Test]
    public function mermaid_provided_types_badge_appears(): void
    {
        $f = $this->signedFilter(provided: ['$foo', '$bar']);
        $out = MermaidExporter::export($f);

        self::assertStringContainsString('💉', $out);
        self::assertStringContainsString('$foo', $out);
        self::assertStringContainsString('$bar', $out);
    }

    #[Test]
    public function mermaid_nested_and_or_graph_contains_both(): void
    {
        $or = Filter::defaultTrue()->or(Filter::defaultTrue());
        $and = Filter::defaultTrue()->and($or);
        $out = MermaidExporter::export($and);

        self::assertStringContainsString('{{"<b>AND</b>', $out);
        self::assertStringContainsString('{{"<b>OR</b>', $out);
        self::assertStringContainsString('-->|start|', $out);
        self::assertStringContainsString('-->|alt #1|', $out);
        self::assertStringContainsString('-->|alt #2|', $out);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  SECTION I — Harsh edge cases
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mermaid_empty_label_does_not_crash(): void
    {
        $f = Filter::defaultTrue();
        $f->desc('', 'filter');
        $out = MermaidExporter::export($f);

        self::assertStringContainsString('flowchart TD', $out);
        self::assertStringContainsString('<b>FILTER</b>', $out);
    }

    #[Test]
    public function typeChecker_and_chain_long_progressive_provides(): void
    {
        // f1 provides $a, f2 requires $a + provides $b, f3 requires $b
        $f1 = $this->signedFilter(provided: ['$a']);
        $f2 = $this->signedFilter(required: ['$a'], provided: ['$b']);
        $f3 = $this->signedFilter(required: ['$b']);

        $and = $f1->and($f2)->and($f3);
        $violations = FilterTypeChecker::check($and, [], throwOnMismatch: false);

        self::assertSame([], $violations, 'progressive provides flow through AND chain');
    }

    #[Test]
    public function typeChecker_nested_and_inside_and(): void
    {
        $inner = $this->signedFilter(provided: ['$x'])
            ->and($this->signedFilter(required: ['$x'], provided: ['$y']));
        $outer = $inner->and($this->signedFilter(required: ['$y']));

        $violations = FilterTypeChecker::check($outer, [], throwOnMismatch: false);
        self::assertSame([], $violations, 'nested AND flows provide chain');
    }

    #[Test]
    public function typeChecker_or_both_branches_have_internal_violations(): void
    {
        $branchA = $this->signedFilter(required: ['$a']);
        $branchB = $this->signedFilter(required: ['$b']);
        $or = $branchA->or($branchB);

        $violations = FilterTypeChecker::check($or, [], throwOnMismatch: false);
        self::assertCount(2, $violations, 'both OR branch violations reported');
    }

    #[Test]
    public function typeChecker_or_intersects_only_shared_provided_types(): void
    {
        // OR branch A provides $shared + $onlyA, branch B provides $shared + $onlyB
        // After OR: $shared guaranteed, $onlyA and $onlyB NOT
        $a = $this->signedFilter(provided: ['$shared', '$onlyA']);
        $b = $this->signedFilter(provided: ['$shared', '$onlyB']);
        $or = $a->or($b);

        // Require $shared → should pass
        $andShared = $or->and($this->signedFilter(required: ['$shared']));
        $v1 = FilterTypeChecker::check($andShared, [], throwOnMismatch: false);
        self::assertSame([], $v1, '$shared is in both branches → guaranteed');

        // Require $onlyA → should fail
        $andOnlyA = $or->and($this->signedFilter(required: ['$onlyA']));
        $v2 = FilterTypeChecker::check($andOnlyA, [], throwOnMismatch: false);
        self::assertCount(1, $v2, '$onlyA present in only one branch → NOT guaranteed');
    }
}
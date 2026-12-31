<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use LogicException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Invocation\Result;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Core\{
    FBrain, MagicFilter, TitanFilter
};
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Filters\Core\Context\DynamicRef;
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter, BranchFilter
};
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Skills\{
    TitanExaminers, TitanMutators
};
// use KrubiK\Filters\Skills\MagicFilterOperations;
// use KrubiK\Filters\Skills\ExtendedMagicFilterOperations;

use function KrubiK\Filters\f_branch;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 21 — BranchFilter & Branching Methods
 *
 *  Sections:
 *    1..23  — existing BranchFilter + MagicFilter branching coverage
 *    24     — BranchFilter::gates (all-match semantics)
 *    25     — BranchFilter::scxGates (short-circuit)
 *    26     — f_branch helper
 *    27     — F::branch / F::gates facade
 *    28     — MagicFilter::branch / gates with $this as precondition
 *    29     — SpecialCombo in branch pipeline (level-2+) and rejection at top-level
 * ══════════════════════════════════════════════════════════════════
 */
final class BranchFiltersAndMethodsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TitanFilter::deploySkill(TitanExaminers::class);
        TitanFilter::deploySkill(TitanMutators::class);
        // TitanFilter::deploySkill(MagicFilterOperations::class);
        // TitanFilter::deploySkill(ExtendedMagicFilterOperations::class);

        JackPoint::F()->source('__branch_test_src', static fn(): string => 'test', replace: true, pure: true, persist: false);
    }

    private function eq(mixed $expected): MagicFilter
    {
        return F->examiner('eq', $expected);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. BranchFilter — Construction
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function branchfilter_make_with_empty_branches_is_valid(): void
    {
        self::assertInstanceOf(BranchFilter::class, BranchFilter::make([]));
    }

    #[Test]
    public function branchfilter_init_is_equivalent_to_make_empty(): void
    {
        $b = BranchFilter::init();
        self::assertFalse($b(null, []));
    }

    #[Test]
    public function branchfilter_gates_with_no_branches(): void
    {
        self::assertFalse(BranchFilter::gates()('any', []));
    }

    #[Test]
    public function branchfilter_gates_with_single_assoc_array(): void
    {
        $b = BranchFilter::gates([
            'one' => $this->eq('a'),
            'two' => $this->eq('b'),
        ]);
        self::assertSame(['one', 'two'], $b->getBranchNames());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. Immutability
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function add_branch_returns_new_instance(): void
    {
        $original = BranchFilter::make([]);
        $clone    = $original->addBranch($this->eq('pass'));

        self::assertNotSame($original, $clone);
        self::assertSame([], $original->getBranchNames());
        self::assertSame([0], $clone->getBranchNames());
    }

    #[Test]
    public function add_branch_with_explicit_name(): void
    {
        $b = BranchFilter::make([])->addBranch($this->eq('pass'), 'myBranch');
        self::assertSame(['myBranch'], $b->getBranchNames());
    }

    #[Test]
    public function add_gate_is_alias_of_add_branch(): void
    {
        $b = BranchFilter::make([])->addGate($this->eq('x'), 'g');
        self::assertSame(['g'], $b->getBranchNames());
    }

    #[Test]
    public function add_branch_rejects_empty_definition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BranchFilter::make([])->addBranch([]);
    }

    #[Test]
    public function make_rejects_empty_branch_definition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BranchFilter::make([[]]);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. Invocation (pass/fail)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function single_matching_branch_returns_true(): void
    {
        $b = BranchFilter::make([$this->eq('pass')]);
        self::assertTrue ($b('pass', []));
        self::assertFalse($b('fail', []));
    }

    #[Test]
    public function multi_branch_short_circuit_first_match(): void
    {
        $b = BranchFilter::make([
            $this->eq('a'),
            $this->eq('b'),
        ], shortCircuit: true);

        self::assertTrue ($b('a', []));
        self::assertTrue ($b('b', []));
        self::assertFalse($b('c', []));
    }

    #[Test]
    public function multi_branch_all_match_mode(): void
    {
        $b = BranchFilter::make([
            $this->eq('a'),
            $this->eq('b'),
        ], shortCircuit: false);

        self::assertTrue ($b('a', []));
        self::assertTrue ($b('b', []));
        self::assertFalse($b('c', []));
    }

    #[Test]
    public function multi_step_branch_requires_all_steps(): void
    {
        $b = BranchFilter::make([
            [$this->eq('pass'), $this->eq('pass')],
        ]);
        self::assertTrue ($b('pass', []));
        self::assertFalse($b('fail', []));
    }

    #[Test]
    public function multi_step_branch_fails_on_second_step(): void
    {
        $b = BranchFilter::make([
            [$this->eq('pass'), $this->eq('never-matches-this')],
        ]);
        self::assertFalse($b('pass', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. Precondition
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function failing_precondition_short_circuits_whole_branch(): void
    {
        $b = BranchFilter::make(
            branches: [$this->eq('pass')],
            precondition: $this->eq('guard'),
        );
        self::assertFalse($b('pass', []));
        self::assertFalse($b('guard', []));
        self::assertFalse($b('anything', []));
    }

    #[Test]
    public function passing_precondition_allows_branch_evaluation(): void
    {
        $b = BranchFilter::make(
            branches: [$this->eq('guard')],
            precondition: $this->eq('guard'),
        );
        self::assertTrue($b('guard', []));
    }

    #[Test]
    public function precondition_is_evaluated_once_for_multi_branch(): void
    {
        $calls = 0;
        $payload = [
            'currentValue' => 'x',
            'func' => function (mixed $currentValue) use (&$calls): bool {
                $calls++;
                return true;
            },
        ];

        $pre = MagicFilter::forge()->examiner('JudgeVia');

        $b = BranchFilter::make(
            branches: [$this->eq('x'), $this->eq('x'), $this->eq('x')],
            precondition: $pre,
        );

        $b($payload, []);

        self::assertSame(1, $calls, 'precondition invoked exactly once across all branches');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. Fallback (otherwise)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function fallback_used_when_all_primary_branches_reject(): void
    {
        $b = BranchFilter::make([$this->eq('a')])
            ->otherwise($this->eq('fallback'));

        self::assertTrue ($b('a', []));
        self::assertTrue ($b('fallback', []));
        self::assertFalse($b('c', []));
    }

    #[Test]
    public function otherwise_preserves_original_branches(): void
    {
        $original = BranchFilter::make([$this->eq('a')]);
        $withFall = $original->otherwise($this->eq('f'));

        self::assertSame([0], $original->getBranchNames());
        self::assertSame([0], $withFall->getBranchNames());
        self::assertNotSame($original, $withFall);
    }

    #[Test]
    public function no_fallback_means_reject_when_all_branches_fail(): void
    {
        $b = BranchFilter::make([$this->eq('a')]);
        self::assertFalse($b('nope', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. Introspection
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function get_branch_names_returns_registered_keys(): void
    {
        $b = BranchFilter::make([
            $this->eq('a'),
            $this->eq('b'),
        ])->addBranch($this->eq('c'), 'named');

        self::assertSame([0, 1, 'named'], $b->getBranchNames());
    }

    #[Test]
    public function is_pure_returns_bool(): void
    {
        self::assertIsBool(BranchFilter::make([$this->eq('a')])->isPure());
    }

    #[Test]
    public function is_pure_false_when_precondition_is_impure(): void
    {
        $impure = F->attr('obj')->call('someMethod');

        $b = BranchFilter::make(
            branches: [$this->eq('a')],
            precondition: $impure,
        );

        self::assertFalse($b->isPure());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. MagicFilter::branch / gates (existing instance API)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function branch_returns_branchfilter_instance(): void
    {
        $b = $this->eq('a')->branch($this->eq('b'));
        self::assertInstanceOf(BranchFilter::class, $b);
    }

    #[Test]
    public function branch_with_single_assoc_array(): void
    {
        $b = $this->eq('a')->branch([
            'one' => $this->eq('b'),
            'two' => $this->eq('c'),
        ]);
        self::assertInstanceOf(BranchFilter::class, $b);
        self::assertSame(['one', 'two'], $b->getBranchNames());
    }

    #[Test]
    public function gates_is_alias_of_branch(): void
    {
        $b = $this->eq('a')->gates($this->eq('b'));
        self::assertInstanceOf(BranchFilter::class, $b);
    }

    #[Test]
    public function branch_uses_self_as_precondition(): void
    {
        $b = $this->eq('a')->branch($this->eq('a'));
        self::assertTrue ($b('a', []));
        self::assertFalse($b('b', []));
    }

    #[Test]
    public function branch_on_root_always_rejects_when_invoked(): void
    {
        $b = F->branch($this->eq('a'));
        self::assertFalse($b('a', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. where / extract
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function where_on_root_throws(): void
    {
        $this->expectException(LogicException::class);
        F->where($this->eq('a'));
    }

    #[Test]
    public function where_on_terminated_throws(): void
    {
        $terminated = F->examiner('eq', 1);
        $this->expectException(LogicException::class);
        $terminated->where($this->eq('a'));
    }

    #[Test]
    public function where_appends_extraction_segment(): void
    {
        $chain = F->attr('items')->where($this->eq('a'));
        $segments = $chain->getSegments();

        self::assertCount(2, $segments);
        self::assertSame(MagicDNA::Extraction, MagicDNA::from($segments[1]['type']));
        self::assertSame('__where__', $segments[1]['name']);
    }

    #[Test]
    public function where_stores_inner_filter(): void
    {
        $inner = $this->eq('a');
        $chain = F->attr('items')->where($inner);
        self::assertSame($inner, $chain->getSegments()[1]['inner']);
    }

    #[Test]
    public function extract_is_alias_of_where(): void
    {
        $inner = $this->eq('a');
        $c1 = F->attr('items')->where($inner);
        $c2 = F->attr('items')->extract($inner);

        self::assertCount(2, $c1->getSegments());
        self::assertCount(2, $c2->getSegments());
        self::assertSame(
            MagicDNA::from($c1->getSegments()[1]['type']),
            MagicDNA::from($c2->getSegments()[1]['type'])
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. rCombine
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function rcombine_on_root_throws(): void
    {
        $this->expectException(LogicException::class);
        F->rCombine(5, fn ($l, $r) => $l + $r);
    }

    #[Test]
    public function rcombine_on_terminated_throws(): void
    {
        $terminated = F->examiner('eq', 1);
        $this->expectException(LogicException::class);
        $terminated->rCombine(5, fn ($l, $r) => $l + $r);
    }

    #[Test]
    public function rcombine_appends_rcombinate_segment(): void
    {
        $combinator = fn ($l, $r) => $l + $r;
        $chain = F->attr('x')->rCombine(5, $combinator);
        $segments = $chain->getSegments();

        self::assertCount(2, $segments);
        self::assertSame(MagicDNA::RCombinate, MagicDNA::from($segments[1]['type']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. selector / select
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function selector_method_rejects_non_magicfilter_arg(): void
    {
        $this->expectException(\TypeError::class);
        /** @phpstan-ignore-next-line */
        F->attr('x')->selector('not a filter');
    }

    #[Test]
    public function select_via_call_rejects_non_magicfilter_arg(): void
    {
        $this->expectException(LogicException::class);
        F->attr('x')->select('not a filter');
    }

    #[Test]
    public function selector_appends_selector_segment(): void
    {
        $inner = $this->eq('a');
        $chain = F->attr('x')->selector($inner);
        $segments = $chain->getSegments();
        self::assertSame(MagicDNA::Selector, MagicDNA::from($segments[1]['type']));
        self::assertSame($inner, $segments[1]['inner']);
    }

    #[Test]
    public function select_via_call_appends_selector_segment(): void
    {
        $inner = $this->eq('a');
        $chain = F->attr('x')->select($inner);
        $segments = $chain->getSegments();
        self::assertSame(MagicDNA::Selector, MagicDNA::from($segments[1]['type']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. and / or / not
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function and_at_root_with_no_args_returns_self(): void
    {
        $root = MagicFilter::forge();
        self::assertSame($root, $root->and());
    }

    #[Test]
    public function and_on_non_root_with_no_args_returns_andfilter(): void
    {
        $chain = $this->eq('a');
        self::assertInstanceOf(AndFilter::class, $chain->and());
    }

    #[Test]
    public function and_combines_self_and_args(): void
    {
        $chain = $this->eq('a');
        self::assertInstanceOf(AndFilter::class, $chain->and($this->eq('b')));
    }

    #[Test]
    public function or_at_root_with_no_args_returns_self(): void
    {
        $root = MagicFilter::forge();
        self::assertSame($root, $root->or());
    }

    #[Test]
    public function or_on_non_root_with_no_args_returns_orfilter(): void
    {
        $chain = $this->eq('a');
        self::assertInstanceOf(OrFilter::class, $chain->or());
    }

    #[Test]
    public function or_combines_self_and_args(): void
    {
        $chain = $this->eq('a');
        self::assertInstanceOf(OrFilter::class, $chain->or($this->eq('b')));
    }

    #[Test]
    public function not_at_root_with_no_args_throws(): void
    {
        $this->expectException(LogicException::class);
        MagicFilter::forge()->not();
    }

    #[Test]
    public function not_on_non_root_with_no_args_returns_invertfilter(): void
    {
        $chain = $this->eq('a');
        self::assertInstanceOf(InvertFilter::class, $chain->not());
    }

    #[Test]
    public function not_with_args_returns_invertfilter(): void
    {
        $root = MagicFilter::forge();
        self::assertInstanceOf(FilterAdaptor::class, $root->not($this->eq('a')));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  12. __call routing for _and / _or / _not
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function underscore_and_routes_to_and(): void
    {
        $chain = F->attr('x');
        self::assertInstanceOf(AndFilter::class, $chain->_and($this->eq('b')));
    }

    #[Test]
    public function underscore_or_routes_to_or(): void
    {
        $chain = F->attr('x');
        self::assertInstanceOf(OrFilter::class, $chain->_or($this->eq('b')));
    }

    #[Test]
    public function underscore_not_routes_to_not(): void
    {
        $chain = F->attr('x');
        self::assertInstanceOf(InvertFilter::class, $chain->_not());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  13. gen() root-only guard
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function gen_on_non_root_throws(): void
    {
        $chain = F->attr('x');
        $this->expectException(LogicException::class);
        $chain->gen($this->eq('a'));
    }

    #[Test]
    public function gen_at_root_returns_filter_adaptor(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F->gen($this->eq('a')));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  14. meltMode / myMeltMode
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function static_meltmode_default_is_or(): void
    {
        self::assertSame('or', MagicFilter::meltMode());
    }

    #[Test]
    public function static_meltmode_can_be_switched_and_restored(): void
    {
        $original = MagicFilter::meltMode();
        try {
            MagicFilter::meltMode('and');
            self::assertSame('and', MagicFilter::meltMode());
        } finally {
            MagicFilter::meltMode($original);
        }
    }

    #[Test]
    public function static_meltmode_rejects_negativitor(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MagicFilter::meltMode('!');
    }

    #[Test]
    public function my_meltmode_getter_reflects_default(): void
    {
        $f = MagicFilter::forge();
        self::assertSame(MagicFilter::meltMode(), $f->myMeltMode());
    }

    #[Test]
    public function my_meltmode_setter_is_instance_isolated(): void
    {
        $f1 = MagicFilter::forge();
        $f2 = MagicFilter::forge();

        $f1->myMeltMode('and');

        self::assertSame('and', $f1->myMeltMode());
        self::assertSame('or',  $f2->myMeltMode());
    }

    #[Test]
    public function my_meltmode_rejects_negativitor(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MagicFilter::forge()->myMeltMode('!');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  15. important()
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function important_is_false_for_pure_prop_chain(): void
    {
        self::assertFalse(F->attr('name')->important());
    }

    #[Test]
    public function important_is_true_for_method_chain(): void
    {
        self::assertTrue(F->attr('obj')->call('someMethod')->important());
    }

    #[Test]
    public function important_is_cached_after_first_call(): void
    {
        $chain = F->attr('name');
        $first  = $chain->important();
        $second = $chain->important();
        self::assertSame($first, $second);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  16. path / attr / prop / call
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function path_builds_dotted_chain(): void
    {
        $chain = F->path('alpha.beta.gamma');
        $segments = $chain->getSegments();

        self::assertCount(3, $segments);
        self::assertSame('alpha',  $segments[0]['name']);
        self::assertSame('beta',   $segments[1]['name']);
        self::assertSame('gamma',  $segments[2]['name']);
    }

    #[Test]
    public function path_skips_empty_parts(): void
    {
        self::assertCount(2, F->path('alpha..beta')->getSegments());
    }

    #[Test]
    public function path_emits_path_segments_for_unknown_names(): void
    {
        $segments = F->path('someUnknownAlphaBeta')->getSegments();
        self::assertSame(MagicDNA::Path, MagicDNA::from($segments[0]['type']));
    }

    #[Test]
    public function attr_accepts_int_name_and_casts_to_string(): void
    {
        self::assertSame('0', F->attr(0)->getSegments()[0]['name']);
    }

    #[Test]
    public function prop_is_alias_of_attr(): void
    {
        $c1 = F->attr('x');
        $c2 = F->prop('x');
        self::assertSame($c1->getSegments()[0]['name'], $c2->getSegments()[0]['name']);
        self::assertSame(MagicDNA::from($c1->getSegments()[0]['type']), MagicDNA::from($c2->getSegments()[0]['type']));
    }

    #[Test]
    public function call_creates_method_segment(): void
    {
        $chain = F->attr('obj')->call('getValue');
        $segments = $chain->getSegments();
        self::assertCount(2, $segments);
        self::assertSame(MagicDNA::Method, MagicDNA::from($segments[1]['type']));
        self::assertSame('getValue', $segments[1]['name']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  17. src / mutator / examiner guards
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function src_on_non_root_throws(): void
    {
        $chain = F->attr('x');
        $this->expectException(LogicException::class);
        $chain->src('__branch_test_src');
    }

    #[Test]
    public function src_with_unregistered_source_throws(): void
    {
        $root = MagicFilter::forge();
        $this->expectException(LogicException::class);
        $root->src('definitely_unregistered_source_xyz_999');
    }

    #[Test]
    public function src_with_non_bool_persist_throws(): void
    {
        $root = MagicFilter::forge();
        $this->expectException(LogicException::class);
        /** @phpstan-ignore-next-line */
        $root->src('__branch_test_src', persist: 'not_a_bool');
    }

    #[Test]
    public function mutator_with_unregistered_name_throws(): void
    {
        $chain = F->attr('x');
        $this->expectException(LogicException::class);
        $chain->mutator('definitely_unregistered_mutation_xyz_999');
    }

    #[Test]
    public function examiner_with_unregistered_name_throws(): void
    {
        $chain = F->attr('x');
        $this->expectException(LogicException::class);
        $chain->examiner('definitely_unregistered_examiner_xyz_999');
    }

    #[Test]
    public function transmute_is_alias_of_mutator(): void
    {
        $chain = F->attr('x')->transmute('len');
        $segments = $chain->getSegments();
        self::assertSame(MagicDNA::Mutation, MagicDNA::from($segments[1]['type']));
    }

    #[Test]
    public function qualify_is_alias_of_examiner(): void
    {
        $chain = F->attr('x')->qualify('eq', 5);
        self::assertTrue($chain->isTerminated());
        self::assertSame('eq', $chain->getExaminer());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  18. value / ref / hyd
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function value_with_no_args_returns_dynamicref(): void
    {
        self::assertInstanceOf(DynamicRef::class, F->attr('x')->value());
    }

    #[Test]
    public function ref_returns_dynamicref(): void
    {
        self::assertInstanceOf(DynamicRef::class, F->attr('x')->ref());
    }

    #[Test]
    public function hyd_returns_dynamicref(): void
    {
        self::assertInstanceOf(DynamicRef::class, F->attr('x')->hyd());
    }

    #[Test]
    public function value_with_context_evaluates_eagerly(): void
    {
        $ctx = InvocationContext::ignite(['x' => 'hello']);
        $result = F->attr('x')->value($ctx);
        self::assertNotInstanceOf(DynamicRef::class, $result);
        self::assertSame('hello', $result);
    }

    #[Test]
    public function fetch_is_alias_for_resolve(): void
    {
        $ctx = InvocationContext::ignite(['x' => 'hello']);
        $chain = F->attr('x');
        self::assertSame($chain->resolve($ctx), $chain->fetch($ctx));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  19. asTransformer / lift / asFn
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function as_transformer_on_terminated_throws(): void
    {
        $terminated = F->examiner('eq', 1);
        $this->expectException(LogicException::class);
        $terminated->asTransformer();
    }

    #[Test]
    public function as_transformer_returns_closure_for_non_terminated(): void
    {
        self::assertInstanceOf(\Closure::class, F->attr('name')->asTransformer());
    }

    #[Test]
    public function as_transformer_rejects_filter_input(): void
    {
        $t = F->attr('name')->asTransformer();
        $this->expectException(LogicException::class);
        $t(F->attr('other'));
    }

    #[Test]
    public function as_transformer_lifts_result_ok_wrapper(): void
    {
        $t = F->attr('name')->asTransformer();
        $ok = Result::ok(['name' => 'hello']);
        $result = $t($ok);

        self::assertInstanceOf(Result::class, $result);
        self::assertTrue($result->isOk);
    }

    #[Test]
    public function lift_is_alias_of_as_transformer(): void
    {
        $chain = F->attr('name');
        self::assertInstanceOf(\Closure::class, $chain->lift());
        self::assertInstanceOf(\Closure::class, $chain->asFn());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  20. __call routing & guards
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function call_on_terminated_throws(): void
    {
        $terminated = F->examiner('eq', 1);
        $this->expectException(LogicException::class);
        $terminated->someUndefinedMethod();
    }

    #[Test]
    public function unknown_method_on_root_with_args_throws(): void
    {
        $this->expectException(LogicException::class);
        MagicFilter::forge()->totallyUnknownMethod('arg');
    }

    #[Test]
    public function unknown_method_on_root_without_args_falls_back_to_attr(): void
    {
        $root = MagicFilter::forge();
        $result = $root->someUnknownAttributeName999();
        self::assertInstanceOf(MagicFilter::class, $result);
        self::assertSame('someUnknownAttributeName999', $result->getSegments()[0]['name']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  21. pushSegment / terminate protection
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function attr_on_terminated_throws(): void
    {
        $this->expectException(LogicException::class);
        F->examiner('eq', 1)->attr('x');
    }

    #[Test]
    public function mutator_on_terminated_throws(): void
    {
        $this->expectException(LogicException::class);
        F->examiner('eq', 1)->mutator('len');
    }

    #[Test]
    public function examiner_on_terminated_throws(): void
    {
        $this->expectException(LogicException::class);
        F->examiner('eq', 1)->examiner('neq', 2);
    }

    #[Test]
    public function terminate_twice_throws(): void
    {
        $terminated = F->examiner('eq', 1);
        $this->expectException(LogicException::class);
        $terminated->examiner('neq', 2);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  22. resolve / __invoke / root fast-path
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function resolve_on_root_returns_null(): void
    {
        self::assertNull(MagicFilter::forge()->resolve(InvocationContext::ignite()));
    }

    #[Test]
    public function resolve_on_root_without_context_returns_null(): void
    {
        self::assertNull(MagicFilter::forge()->resolve());
    }

    #[Test]
    public function invoke_non_bare_without_context_returns_false(): void
    {
        self::assertFalse(F->attr('name')('anything', []));
    }

    #[Test]
    public function invoke_bare_without_context_evaluates_directly(): void
    {
        $chain = $this->eq('pass');
        self::assertTrue ($chain('pass', []));
        self::assertFalse($chain('fail', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  23. __toString / getSegments / isRoot / accessors
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function to_string_renders_chain(): void
    {
        $chain = F->attr('user')->mutator('len')->examiner('eq', 5);
        $str = (string) $chain;

        self::assertStringContainsString('F::',   $str);
        self::assertStringContainsString('user',  $str);
        self::assertStringContainsString('len()', $str);
        self::assertStringContainsString('eq(',   $str);
    }

    #[Test]
    public function root_is_root_true(): void
    {
        self::assertTrue(MagicFilter::forge()->isRoot());
    }

    #[Test]
    public function chain_with_segment_is_not_root(): void
    {
        self::assertFalse(F->attr('x')->isRoot());
    }

    #[Test]
    public function terminated_root_is_not_root(): void
    {
        self::assertFalse(F->examiner('eq', 1)->isRoot());
    }

    #[Test]
    public function get_examiner_returns_operator_string(): void
    {
        self::assertSame('eq', F->examiner('eq', 5)->getExaminer());
    }

    #[Test]
    public function get_examiner_returns_null_for_non_terminated(): void
    {
        self::assertNull(F->attr('x')->getExaminer());
    }

    #[Test]
    public function get_operator_arguments_returns_all_args(): void
    {
        $chain = F->examiner('eq', 5);
        self::assertSame([5], $chain->getOperatorArguments());
        self::assertSame(5, $chain->getOperatorValue());
    }

    #[Test]
    public function is_terminated_false_for_non_terminated(): void
    {
        self::assertFalse(F->attr('x')->isTerminated());
    }

    #[Test]
    public function is_terminated_true_for_terminated(): void
    {
        self::assertTrue(F->examiner('eq', 1)->isTerminated());
    }

    #[Test]
    public function is_terminated_false_for_root(): void
    {
        self::assertFalse(MagicFilter::forge()->isTerminated());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  24. BranchFilter::gates — all-match semantics (new default)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function gates_evaluates_all_branches_in_all_match_mode(): void
    {
        $counter = 0;
        $counting = CallableFilter::make(function () use (&$counter): bool {
            $counter++;
            return true;
        });

        $b = BranchFilter::gates($counting, $counting, $counting);
        $b('update', []);

        self::assertSame(3, $counter, 'gates is all-match: every branch walked');
    }

    #[Test]
    public function gates_last_write_wins_on_inject_collisions(): void
    {
        $b1 = CallableFilter::make(fn (): array => ['key' => 'first']);
        $b2 = CallableFilter::make(fn (): array => ['key' => 'last']);

        $result = BranchFilter::gates($b1, $b2)('update', []);

        self::assertIsArray($result);
        self::assertSame('last', $result['key'], 'later branch overwrites earlier');
    }

    #[Test]
    public function gates_expands_single_list_array(): void
    {
        $b = BranchFilter::gates([$this->eq('a'), $this->eq('b')]);
        self::assertSame([0, 1], $b->getBranchNames());
    }

    #[Test]
    public function gates_accepts_variadic_named_args(): void
    {
        $b = BranchFilter::gates([
            'start' => $this->eq('start'),
            'help'  => $this->eq('help'),
        ]);
        self::assertSame(['start', 'help'], $b->getBranchNames());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  25. BranchFilter::scxGates — short-circuit (first-match wins)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function scx_gates_short_circuits_on_first_match(): void
    {
        $counter = 0;
        $counting = CallableFilter::make(function () use (&$counter): bool {
            $counter++;
            return true;
        });

        $b = BranchFilter::scxGates($counting, $counting, $counting);
        $b('update', []);

        self::assertSame(1, $counter, 'scxGates stops after first match');
    }

    #[Test]
    public function scx_gates_expands_single_assoc_array(): void
    {
        $b = BranchFilter::scxGates([
            'one' => $this->eq('a'),
            'two' => $this->eq('b'),
        ]);
        self::assertSame(['one', 'two'], $b->getBranchNames());
    }

    #[Test]
    public function scx_gates_expands_single_list_array(): void
    {
        $b = BranchFilter::scxGates([$this->eq('a'), $this->eq('b')]);
        self::assertSame([0, 1], $b->getBranchNames());
    }

    #[Test]
    public function scx_gates_passes_on_second_branch_match(): void
    {
        $b = BranchFilter::scxGates($this->eq('a'), $this->eq('b'));

        self::assertTrue ($b('a', []));
        self::assertTrue ($b('b', []));
        self::assertFalse($b('c', []));
    }

    #[Test]
    public function scx_gates_vs_gates_differ_only_in_short_circuit(): void
    {
        $c1 = 0;
        $c2 = 0;

        $tallier1 = CallableFilter::make(function () use (&$c1): bool {
            $c1++;
            return true;
        });
        $tallier2 = CallableFilter::make(function () use (&$c2): bool {
            $c2++;
            return true;
        });

        BranchFilter::gates($tallier1, $tallier1)('u', []);
        BranchFilter::scxGates($tallier2, $tallier2)('u', []);

        self::assertSame(2, $c1, 'gates: all-match');
        self::assertSame(1, $c2, 'scxGates: short-circuit');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  26. f_branch helper — same parsing as gates
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function f_branch_helper_exists(): void
    {
        self::assertTrue(
            \function_exists('KrubiK\\Filters\\f_branch'),
            'f_branch must be declared in KrubiK\\Filters namespace'
        );
    }

    #[Test]
    public function f_branch_accepts_variadic_filters(): void
    {
        $b = f_branch($this->eq('a'), $this->eq('b'));
        self::assertInstanceOf(BranchFilter::class, $b);
        self::assertSame([0, 1], $b->getBranchNames());
    }

    #[Test]
    public function f_branch_accepts_single_assoc_array(): void
    {
        $b = f_branch([
            'start' => $this->eq('start'),
            'help'  => $this->eq('help'),
        ]);
        self::assertSame(['start', 'help'], $b->getBranchNames());
    }

    #[Test]
    public function f_branch_accepts_single_list_array(): void
    {
        $b = f_branch([$this->eq('a'), $this->eq('b')]);
        self::assertSame([0, 1], $b->getBranchNames());
    }

    #[Test]
    public function f_branch_accepts_variadic_named_args(): void
    {
        $b = f_branch([
            'start' => $this->eq('start'),
            'help'  => $this->eq('help'),
        ]);
        self::assertSame(['start', 'help'], $b->getBranchNames());
    }

    #[Test]
    public function f_branch_is_all_match_by_default(): void
    {
        $counter = 0;
        $counting = CallableFilter::make(function () use (&$counter): bool {
            $counter++;
            return true;
        });

        f_branch($counting, $counting, $counting)('update', []);

        self::assertSame(3, $counter, 'f_branch is all-match');
    }

    #[Test]
    public function f_branch_and_gates_parse_identically(): void
    {
        $arr = [
            'a' => $this->eq('a'),
            'b' => $this->eq('b'),
        ];

        self::assertSame(
            BranchFilter::gates($arr)->getBranchNames(),
            f_branch($arr)->getBranchNames()
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  27. F::branch / F::gates facade
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function f_facade_branch_accepts_named_array(): void
    {
        $b = F::branch([
            'start' => $this->eq('start'),
            'help'  => $this->eq('help'),
        ]);
        self::assertInstanceOf(BranchFilter::class, $b);
        self::assertSame(['start', 'help'], $b->getBranchNames());
    }

    #[Test]
    public function f_facade_gates_is_alias_for_branch(): void
    {
        $b1 = F::branch([$this->eq('a')]);
        $b2 = F::gates([$this->eq('a')]);
        self::assertSame($b1->getBranchNames(), $b2->getBranchNames());
    }

    #[Test]
    public function f_facade_branch_is_all_match(): void
    {
        $counter = 0;
        $counting = CallableFilter::make(function () use (&$counter): bool {
            $counter++;
            return true;
        });

        F::branch($counting, $counting)('update', []);

        self::assertSame(2, $counter, 'F::branch is all-match');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  28. MagicFilter::branch / gates — $this as precondition
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mf_branch_uses_self_as_precondition_with_named_array(): void
    {
        $mf = $this->eq('gate');
        $b = $mf->branch([
            'a' => $this->eq('gate'),
            'b' => $this->eq('other'),
        ]);

        self::assertSame(['a', 'b'], $b->getBranchNames());
        self::assertTrue ($b('gate', []));
        self::assertFalse($b('other', []));
    }

    #[Test]
    public function mf_branch_parses_array_identically_to_f_branch(): void
    {
        $mf = $this->eq('gate');
        $array = [
            'a' => $this->eq('gate'),
            'b' => $this->eq('gate'),
        ];

        self::assertSame(
            f_branch($array)->getBranchNames(),
            $mf->branch($array)->getBranchNames()
        );
    }

    #[Test]
    public function mf_gates_is_alias_for_mf_branch(): void
    {
        $mf = $this->eq('gate');
        $b1 = $mf->branch([$this->eq('gate')]);
        $b2 = $mf->gates([$this->eq('gate')]);
        self::assertSame($b1->getBranchNames(), $b2->getBranchNames());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  29. SpecialCombo placement rules
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function branch_rejects_top_level_special_combo_in_f_branch(): void
    {
        // ['&', f1, f2] at top-level expands to 3 branches;
        // '&' is not a valid filter → throws
        $this->expectException(InvalidArgumentException::class);
        f_branch(['&', $this->eq('a'), $this->eq('b')]);
    }

    #[Test]
    public function branch_rejects_top_level_special_combo_in_gates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        BranchFilter::gates(['&', $this->eq('a'), $this->eq('b')]);
    }

    #[Test]
    public function branch_accepts_special_combo_as_pipeline_step(): void
    {
        // SuperCombo inside a pipeline (level 2) — this is the correct usage
        $b = f_branch([
            'flow' => [
                ['&',
                    $this->eq('a'),
                    $this->eq('a')
                ],
                $this->eq('a')
            ],
        ]);

        self::assertSame(['flow'], $b->getBranchNames());
        self::assertTrue ($b('a', []));
        self::assertFalse($b('b', []));
    }

    #[Test]
    public function branch_accepts_wrapped_single_special_combo_as_one_branch(): void
    {
        // [['&', f1, f2]] — outer [] wraps SpecialCombo as the sole branch
        $b = f_branch([['&', $this->eq('a'), $this->eq('a')]]);

        self::assertSame([0], $b->getBranchNames());
        self::assertTrue($b('a', []));
    }

        // ═══════════════════════════════════════════════════════════════════
    //  30. getGate() — Ultra-Performant branch accessor
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function get_gate_null_key_returns_first_gate(): void
    {
        $b = BranchFilter::gates([
            'first'  => Filter::defaultTrue(),
            'second' => Filter::alwaysFail(),
        ]);

        $gate = $b->getGate();
        self::assertInstanceOf(FilterAdaptor::class, $gate);
        // First gate = 'first' branch → defaultTrue → passes
        self::assertTrue((bool) $gate('update', []));
    }

    #[Test]
    public function get_gate_by_string_key(): void
    {
        $b = BranchFilter::gates([
            'admin' => Filter::defaultTrue(),
            'guest' => Filter::alwaysFail(),
        ]);

        self::assertTrue ((bool) $b->getGate('admin')('update', []));
        self::assertFalse((bool) $b->getGate('guest')('update', []));
    }

    #[Test]
    public function get_gate_by_int_key(): void
    {
        // Numeric keys (variadic unnamed)
        $b = BranchFilter::gates(
            Filter::defaultTrue(),
            Filter::alwaysFail(),
        );

        self::assertTrue ((bool) $b->getGate(0)('update', []));
        self::assertFalse((bool) $b->getGate(1)('update', []));
    }

    #[Test]
    public function get_gate_returns_and_filter_for_multi_step_pipeline(): void
    {
        $b = BranchFilter::gates([
            'flow' => [Filter::defaultTrue(), Filter::alwaysFail()],
        ]);

        $gate = $b->getGate('flow');
        self::assertInstanceOf(AndFilter::class, $gate);
        self::assertFalse((bool) $gate('update', [])); // pipeline: T AND F = reject
    }

    #[Test]
    public function get_gate_returns_single_step_without_wrapping(): void
    {
        $step = Filter::defaultTrue();
        $b = BranchFilter::gates(['single' => $step]);

        // Single-step branch → returns the step itself (no AndFilter wrapper)
        self::assertSame($step, $b->getGate('single'));
    }

    #[Test]
    public function get_gate_on_empty_branchfilter_throws(): void
    {
        $this->expectException(LogicException::class);
        BranchFilter::init()->getGate();
    }

    #[Test]
    public function get_gate_unknown_key_throws(): void
    {
        $b = BranchFilter::gates(['existing' => Filter::defaultTrue()]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no gate');
        $b->getGate('missing');
    }

    #[Test]
    public function get_gate_survives_otherwise(): void
    {
        // otherwise() rebuilds the internal index — getGate must still work
        $b = BranchFilter::gates(['primary' => Filter::alwaysFail()])
            ->otherwise(Filter::defaultTrue());

        // primary is alwaysFail    → getGate('primary') returns the alwaysFail step
        //                          → gate execution returns false
        // otherwise() only wraps when the WHOLE filter has no match; getGate() bypasses fallback
        self::assertFalse((bool) $b->getGate('primary')('update', []));
    }
}

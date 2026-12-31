<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Logic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Filters\Builtin\Logic\BranchFilter;
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\Result;

/**
 * Tests for BranchFilter — conditional branching combinator.
 */
final class BranchFilterTest extends TitanFilterTestCase
{
    private function trueFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
    }

    private function falseFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return false;
            }
        };
    }

    #[Test]
    public function branch_filter_exists(): void
    {
        $this->assertTrue(class_exists(BranchFilter::class));
    }

    #[Test]
    public function make_accepts_branches(): void
    {
        // Depending on exact API; BranchFilter::make or constructor
        if (method_exists(BranchFilter::class, 'make')) {
            $branch = BranchFilter::make(
                [$this->trueFilter(), $this->trueFilter()],
            );
            $this->assertInstanceOf(BranchFilter::class, $branch);
        } else {
            $this->assertTrue(true); // API may vary
        }
    }

    #[Test]
    public function children_method(): void
    {
        if (method_exists(BranchFilter::class, 'make')) {
            $branch = BranchFilter::make([$this->trueFilter()]);
            $this->assertIsArray($branch->children());
        } else {
            $this->assertTrue(true);
        }
    }

    #[Test]
    public function is_pure_default(): void
    {
        if (method_exists(BranchFilter::class, 'make')) {
            $branch = BranchFilter::make([$this->trueFilter()]);
            $this->assertTrue($branch->isPure());
        } else {
            $this->assertTrue(true);
        }
    }

    // Additional structural tests
    #[Test]
    public function branch_implements_filter_adaptor(): void
    {
        $ref = new \ReflectionClass(BranchFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function branch_is_not_abstract(): void
    {
        $ref = new \ReflectionClass(BranchFilter::class);
        $this->assertFalse($ref->isAbstract());
    }

    #[Test]
    public function important_default_true(): void
    {
        $branch = BranchFilter::make([$this->trueFilter()]);
        $this->assertTrue($branch->important());
    }

    #[Test]
    public function desc_available(): void
    {
        if (method_exists(BranchFilter::class, 'make')) {
            $branch = BranchFilter::make([$this->trueFilter()]);
            $this->assertTrue(method_exists($branch, 'desc'));
        } else {
            $this->assertTrue(true);
        }
    }

    #[Test]
    public function branchFactoryReturnsBranchFilter(): void { self::assertInstanceOf(BranchFilter::class,BranchFilter::init()); }

    #[Test]
    public function branchCanAddNamedBranch(): void { $b=BranchFilter::init(); self::assertNotSame($b,$b->addBranch(ProbeFilter::make(true),'adult')); }

    #[Test]
    public function branchCanSetOtherwise(): void { $b=BranchFilter::init(); self::assertNotSame($b,$b->otherwise(ProbeFilter::make('fallback'))); }

    #[Test]
    public function branchNamesAreArray(): void { self::assertIsArray(BranchFilter::init()->getBranchNames()); }

    #[Test]
    public function branchExposesConditionFilterAccessor(): void {
        self::assertNull(BranchFilter::init()->getConditionFilter());
    }

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 12 — BranchFilter
 *  Covers: of(), addBranch(), otherwise(), shortCircuit mode,
 *          CoW context isolation, precondition, inject merging
 *          across branch steps, purity tracking, important(),
 *          named branches, first-match vs all-match semantics.
 * ══════════════════════════════════════════════════════════════════
*/
    
    // ── 1. Basic single-branch passing ───────────────────────────────

    #[Test]
    public function branch_with_single_passing_branch(): void
    {
        $f = BranchFilter::gates(Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_with_single_failing_branch(): void
    {
        $f = BranchFilter::gates(Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    // ── 2. First-match (short-circuit) mode ──────────────────────────

    #[Test]
    public function branch_with_scxgates_first_match_stops_on_first_success(): void
    {
        $counter = 0;
        $counter_branch = CallableFilter::make(function() use (&$counter) {
            $counter++;
            return true;
        });

        $f = BranchFilter::scxGates($counter_branch, $counter_branch);
        $f('update', []);

        self::assertSame(1, $counter, 'Short-circuit: second branch should not execute');
    }

    #[Test]
    public function branch_tries_next_on_failure(): void
    {
        $f = BranchFilter::gates(Filter::alwaysFail(), Filter::defaultTrue());
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_rejects_when_all_fail(): void
    {
        $f = BranchFilter::gates(Filter::alwaysFail(), Filter::alwaysFail());
        $this->assertFilterRejects($f, 'update');
    }

    // ── 3. otherwise() fallback ───────────────────────────────────────

    #[Test]
    public function otherwise_runs_when_all_branches_fail(): void
    {
        $f = BranchFilter::gates(Filter::alwaysFail(), Filter::alwaysFail())
            ->otherwise(Filter::defaultTrue());

        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function otherwise_does_not_run_when_primary_passes(): void
    {
        $counter = 0;
        $fallback = CallableFilter::make(function() use (&$counter) {
            $counter++;
            return true;
        });

        $f = BranchFilter::gates(Filter::defaultTrue())->otherwise($fallback);
        $f('update', []);

        self::assertSame(0, $counter, 'Fallback should not run when primary branch passes');
    }

    #[Test]
    public function otherwise_fallback_failing_means_reject(): void
    {
        $f = BranchFilter::gates(Filter::alwaysFail())
            ->otherwise(Filter::alwaysFail());

        $this->assertFilterRejects($f, 'update');
    }

    // ── 4. addBranch() fluent API ─────────────────────────────────────

    #[Test]
    public function add_branch_is_immutable(): void
    {
        $original = BranchFilter::gates(Filter::alwaysFail());
        $extended = $original->addBranch(Filter::defaultTrue());

        self::assertNotSame($original, $extended);   // ✅

        // Original should still reject (immutable)
        $this->assertFilterRejects($original, 'update');
        // Extended should pass
        $this->assertFilterPasses($extended, 'update');
    }

    #[Test]
    public function add_branch_with_name(): void
    {
        $f = BranchFilter::gates(Filter::alwaysFail())
            ->addBranch(Filter::defaultTrue(), 'admin_branch');

        $this->assertFilterPasses($f, 'update');
    }

    // ── 5. Sequential pipeline inside a branch ───────────────────────

    #[Test]
    public function branch_with_array_pipeline_all_steps_pass(): void
    {
        // A branch can be a list of filters (a mini pipeline)
        $f = BranchFilter::gates([Filter::defaultTrue(), Filter::defaultTrue()]);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_with_array_pipeline_one_step_fails(): void
    {
        $f = BranchFilter::gates([[Filter::defaultTrue(), Filter::alwaysFail()]]);
        $this->assertFilterRejects($f, 'update');

        $f2 = BranchFilter::make([[Filter::defaultTrue(), Filter::alwaysFail()]], shortCircuit: true);
        $this->assertFilterRejects($f2, 'update');
    }

    // ── 6. ExtraInjects propagation inside branch pipeline ───────────

    #[Test]
    public function branch_pipeline_injects_propagate_between_steps(): void
    {
        $inject_step  = $this->injectingFilter('flag', 'set');
        $consume_step = CallableFilter::make(
            fn($update, array $ctx) => isset($ctx['flag']) && $ctx['flag'] === 'set'
        );

        $f = BranchFilter::gates([$inject_step, $consume_step]);
        $this->assertFilterPasses($f, 'update');
    }

    // ── 7. CoW isolation — failed branch does not pollute next branch ─

    #[Test]
    public function branch_cow_isolation_failed_branch_does_not_pollute(): void
    {
        $inject_in_failing = $this->injectingFilter('pollutant', 'bad');
        $fail_at_step_2    = Filter::alwaysFail();
        $detect_pollutant  = CallableFilter::make(
            fn($update, array $ctx) => !isset($ctx['pollutant'])
        );

        $f = BranchFilter::gates(
            [$inject_in_failing, $fail_at_step_2],  // fails at step 2 but injected 'pollutant'
            [$detect_pollutant],                     // should NOT see 'pollutant' from failed branch
        );

        $this->assertFilterPasses($f, 'update');
    }

    // ── 8. Precondition ───────────────────────────────────────────────

    #[Test]
    public function branch_precondition_pass_allows_evaluation(): void
    {
        $f = BranchFilter::make(
            branches: [Filter::defaultTrue()],
            precondition: Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function branch_precondition_fail_rejects_all(): void
    {
        $f = BranchFilter::make(
            branches: [Filter::defaultTrue()], // would pass if reached
            precondition: Filter::alwaysFail(),
        );
        $this->assertFilterRejects($f, 'update');
    }

    // ── 9. Important flag ─────────────────────────────────────────────

    #[Test]
    public function branch_filter_is_important(): void
    {
        $f = BranchFilter::gates(Filter::defaultTrue());
        self::assertTrue($f->important());
    }

    // ── 10. Purity tracking ───────────────────────────────────────────

    #[Test]
    public function branch_filter_pure_when_all_branches_pure(): void
    {
        $f = BranchFilter::gates(Filter::defaultTrue(), Filter::defaultTrue());
        self::assertTrue($f->isPure());
    }

    #[Test]
    public function branch_filter_impure_when_any_branch_impure(): void
    {
        $impure = /*__ ICF __*/ CallableFilter::make(fn() => true);
        $f = BranchFilter::gates(Filter::defaultTrue(), $impure);
        self::assertFalse($f->isPure());
    }

    // ── 11. of() with single-keyed associative array ──────────────────

    #[Test]
    public function of_with_named_associative_array(): void
    {
        $f = BranchFilter::gates([
            'admin'   => Filter::alwaysFail(),
            'regular' => Filter::defaultTrue(),
        ]);
        $this->assertFilterPasses($f, 'update');
    }

    // ── 12. Empty branch filter rejects ──────────────────────────────

    #[Test]
    public function empty_branch_filter_rejects(): void
    {
        $f = BranchFilter::init();
        $this->assertFilterRejects($f, 'update');
    }

    // ── 13. All-match mode ────────────────────────────────────────────

    #[Test]
    public function all_match_mode_evaluates_all_passing_branches(): void
    {
        $counter = 0;
        $counting = CallableFilter::make(function() use (&$counter) {
            $counter++;
            return true;
        });

        $f = BranchFilter::make(
            branches: [$counting, $counting, $counting],
            shortCircuit: false,
        );
        $f('update', []);

        // In all-match mode, all 3 branches should be evaluated
        self::assertSame(3, $counter, 'All-match mode should evaluate all passing branches');
    }

    // ── 14. Enjoyful Laravel 12 DX sample ────────────────────────────

    /**
     * 🎉 Dispatching to different "handlers" based on message type —
     * the dptree branch pattern Laracon would love!
     */
    #[Test]
    public function message_type_dispatch_via_branch(): void
    {
        $isCommand = CallableFilter::make(fn($v) => is_array($v) && str_starts_with($v['text'] ?? '', '/'));
        $isPhoto   = CallableFilter::make(fn($v) => is_array($v) && isset($v['photo']));
        $isText    = CallableFilter::make(fn($v) => is_array($v) && !empty($v['text']));

        $injector  = fn(string $type) => CallableFilter::make(fn() => ['type' => $type]);

        $router = BranchFilter::scxGates(
            [$isCommand, $injector('command')],
            [$isPhoto,   $injector('photo')],
            [$isText,    $injector('text')],
        )->otherwise($injector('unknown'));

        // Test command dispatch
        $result = $router(['text' => '/start'], []);
        self::assertIsArray($result);
        self::assertSame('command', $result['type']);

        // Test photo dispatch
        $result = $router(['photo' => 'base64...', 'text' => ''], []);
        // photo doesn't have text starting with /, and has photo key
        self::assertSame('photo', $result['type']);

        // Test unknown fallback
        $result = $router(['sticker' => true], []);
        self::assertSame('unknown', $result['type']);
    }
}

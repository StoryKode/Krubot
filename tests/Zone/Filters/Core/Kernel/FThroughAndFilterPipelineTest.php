<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Kernel;

use PHPUnit\Framework\Attributes\{
    Test, DataProvider
};
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use LogicException;
use InvalidArgumentException;
use UnexpectedValueException;

use KrubiK\Filters\Core\FThrough;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;
use KrubiK\Filters\Builtin\Logic\AndFilter;
use KrubiK\Filters\Builtin\CallableFilter;

use function KrubiK\Filters\{
    f_pipe, normalize_filter, f_and
};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 15 — FThrough Pipeline Builder
 *  Covers: __construct, onto(), run()/commit()/thenReturn(),
 *          flush(), pending(), immutability (clone-on-write),
 *          ret: true shorthand, Closure editor stages,
 *          FilterAdaptor compose stages, chaining multiple onto().
 * ══════════════════════════════════════════════════════════════════
 */
final class FThroughAndFilterPipelineTest extends TitanFilterTestCase
{
    // ── 1. Construction ───────────────────────────────────────────────

    #[Test]
    public function constructor_accepts_filter_adaptor(): void
    {
        $base = Filter::defaultTrue();
        $ft   = FThrough::the($base);
        self::assertInstanceOf(FThrough::class, $ft);
    }

    // ── 2. pending() ─────────────────────────────────────────────────

    #[Test]
    public function pending_zero_on_fresh_builder(): void
    {
        $ft = FThrough::the(Filter::defaultTrue());
        self::assertSame(0, $ft->pending());
    }

    #[Test]
    public function pending_increases_after_onto(): void
    {
        $ft = FThrough::the(Filter::defaultTrue());
        $ft2 = $ft->onto(fn($f) => $f);
        self::assertSame(0, $ft->pending());
        self::assertSame(1, $ft2->pending());
    }

    // ── 3. onto() — returns builder (ret not given) ───────────────────

    #[Test]
    public function onto_returns_builder_without_ret(): void
    {
        $ft  = FThrough::the(Filter::defaultTrue());
        $ft2 = $ft->onto(fn($f) => $f);
        self::assertInstanceOf(FThrough::class, $ft2);
    }

    #[Test]
    public function onto_is_immutable_clone_on_write(): void
    {
        $ft  = FThrough::the(Filter::defaultTrue());
        $ft2 = $ft->onto(fn($f) => $f);
        // Original unchanged
        self::assertSame(0, $ft->pending());
        self::assertSame(1, $ft2->pending());
    }

    // ── 4. onto() with ret:true — returns FilterAdaptor ────────────

    #[Test]
    public function onto_with_ret_true_returns_filter_adaptor(): void
    {
        $base = Filter::defaultTrue();
        $ft   = FThrough::the($base);
        $result = $ft->onto(fn($f) => $f, ret: true);
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    // ── 5. run() / commit() / thenReturn() ───────────────────────────

    #[Test]
    public function run_returns_filter_adaptor(): void
    {
        $ft = FThrough::the(Filter::defaultTrue());
        $f  = $ft->run(fn($f) => $f);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function commit_alias_returns_filter_adaptor(): void
    {
        $ft = FThrough::the(Filter::defaultTrue());
        $f  = $ft->commit(fn($f) => $f);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function then_return_alias_returns_filter_adaptor(): void
    {
        $ft = FThrough::the(Filter::defaultTrue());
        $f  = $ft->thenReturn(fn($f) => $f);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    // ── 6. Closure editor stage ───────────────────────────────────────

    #[Test]
    public function closure_editor_receives_and_returns_filter(): void
    {
        $base   = Filter::defaultTrue();
        $addAnd = fn(FilterAdaptor $f) => f_and($f, Filter::defaultTrue());

        $ft  = FThrough::the($base);
        $f   = $ft->run($addAnd);

        self::assertInstanceOf(FilterAdaptor::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function closure_editor_can_narrow_filter(): void
    {
        $base  = Filter::defaultTrue();
        $addFail = fn(FilterAdaptor $f) => f_and($f, Filter::alwaysFail());

        $ft = FThrough::the($base);
        $f  = $ft->run($addFail);

        $this->assertFilterRejects($f, 'update');
    }

    // ── 7. FilterAdaptor compose stage ─────────────────────────────

    #[Test]
    public function filter_stage_composes_via_and(): void
    {
        $base   = Filter::defaultTrue();
        $extra  = Filter::defaultTrue();

        $ft = FThrough::the($base);
        $f  = $ft->run($extra);

        self::assertInstanceOf(FilterAdaptor::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function filter_stage_failing_extra_rejects(): void
    {
        $base  = Filter::defaultTrue();
        $extra = Filter::alwaysFail();

        $ft = FThrough::the($base);
        $f  = $ft->run($extra);

        $this->assertFilterRejects($f, 'update');
    }

    // ── 8. flush() ───────────────────────────────────────────────────

    #[Test]
    public function flush_resets_pending_to_zero(): void
    {
        $ft  = FThrough::the(Filter::defaultTrue());
        $ft2 = $ft->onto(fn($f) => $f)->onto(fn($f) => $f);
        self::assertSame(2, $ft2->pending());

        $flushed = $ft2->flush();
        self::assertSame(0, $flushed->pending());
    }

    #[Test]
    public function flush_is_immutable(): void
    {
        $ft  = FThrough::the(Filter::defaultTrue());
        $ft2 = $ft->onto(fn($f) => $f);
        $ft2->flush(); // should not mutate ft2
        self::assertSame(1, $ft2->pending());
    }

    // ── 9. Multiple stages chained ────────────────────────────────────

    #[Test]
    public function multiple_onto_stages_accumulate(): void
    {
        $addExtra = fn(FilterAdaptor $f) => f_and($f, Filter::defaultTrue());

        $ft = FThrough::the(Filter::defaultTrue());
        $f  = $ft->onto($addExtra)->onto($addExtra)->run($addExtra);

        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function multiple_stages_one_fails_whole_chain_fails(): void
    {
        $addFail = fn(FilterAdaptor $f) => f_and($f, Filter::alwaysFail());
        $addPass = fn(FilterAdaptor $f) => f_and($f, Filter::defaultTrue());

        $ft = FThrough::the(Filter::defaultTrue());
        $f  = $ft->onto($addPass)->onto($addFail)->run($addPass);

        $this->assertFilterRejects($f, 'update');
    }

    // ── 10. Enjoyful Laravel 12 DX sample — 🛤️ Pipeline as DSL ──────

    /**
     * 🌟 Build complex filter chains progressively in a readable way —
     * think of it as a fluent builder for middleware-style filter layers,
     * perfectly suited for Laravel 12 service containers.
     */
    #[Test]
    public function progressive_filter_builder_pattern(): void
    {
        $isString  = CallableFilter::make(fn($v) => is_string($v));
        $isLong    = CallableFilter::make(fn($v) => strlen((string)$v) >= 5);
        $noNumbers = CallableFilter::make(fn($v) => !preg_match('/\d/', (string)$v));

        // Build the filter step by step — like middleware registration
        $builder = FThrough::the($isString);

        $stringFilter = $builder->run($isLong);
        $this->assertFilterPasses($stringFilter, 'Hello');
        $this->assertFilterRejects($stringFilter, 'Hi');

        $strictFilter = $builder->onto($isLong)->run($noNumbers);
        $this->assertFilterPasses($strictFilter, 'Hello');
        $this->assertFilterRejects($strictFilter, 'Hello1');
    }

    #[Test]
    public function pipeFactoryReturnsBuilder(): void { self::assertInstanceOf(FThrough::class,f_pipe(ProbeFilter::make(true))); }

    #[Test]
    public function pendingStartsAtZero(): void { self::assertSame(0,f_pipe(ProbeFilter::make(true))->pending()); }

    #[Test]
    public function flushReturnsIndependentEmptyBuilder(): void { $b=f_pipe(ProbeFilter::make(true))->onto(static fn($f)=>$f); self::assertSame(0,$b->flush()->pending()); }

    #[Test]
    public function runFinalizesToFilter(): void { self::assertInstanceOf(\KrubiK\Filters\Base\FilterAdaptor::class,f_pipe(ProbeFilter::make(true))->run()); }

    #[Test]
    public function commitFinalizesToFilter(): void { self::assertInstanceOf(\KrubiK\Filters\Base\FilterAdaptor::class,f_pipe(ProbeFilter::make(true))->commit()); }

    #[Test]
    public function onto_with_positional_ret_true_returns_filter(): void
    {
        $f = FThrough::the(Filter::defaultTrue())->onto(fn($f) => $f, true);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    public function ontoDefersComposition(): void
    {
        $b = f_pipe(ProbeFilter::make(true))->onto(static fn($f) => $f);
        self::assertInstanceOf(FThrough::class, $b);
        self::assertSame(1, $b->pending());
    }

    #[Test]
    public function onto_does_not_invoke_editor_until_compose(): void
    {
        $called = 0;
        $editor = function(FilterAdaptor $f) use (&$called): FilterAdaptor {
            $called++;
            return $f;
        };

        $builder = FThrough::the(Filter::defaultTrue())->onto($editor);
        self::assertSame(0, $called, 'onto() باید lazy باشد');

        $builder->run();
        self::assertSame(1, $called, 'run() باید editor را دقیقاً یک بار صدا بزند');
    }

    #[Test]
    public function invalid_named_ret_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FThrough::the(Filter::defaultTrue())->onto(fn($f) => $f, ret: 'yes');
    }

    #[Test]
    public function ret_flag_in_middle_position_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FThrough::the(Filter::defaultTrue())->run(
            fn($f) => $f,
            true,             // ← وسط لیست، نامعتبر
            fn($f) => $f,
        );
    }

    #[Test]
    public function parse_ret_accepts_numeric_strings(): void
    {
        // '1' → true، '0' → false از طریق normalizeGates
        $f = FThrough::the(Filter::defaultTrue())->onto(fn($f) => $f, ret: '1');
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }
    
    #[Test]
    #[DataProvider('retValues')]
    public function parse_ret_handles_all_documented_types(mixed $input, bool $expectFilter): void
    {
        $result = FThrough::the(Filter::defaultTrue())->onto(fn($f) => $f, ret: $input);
        self::assertSame($expectFilter, $result instanceof FilterAdaptor);
    }
    
    public static function retValues(): array
    {
        return [
            'true'      => [true, true],
            'false'     => [false, false],
            'int 1'     => [1, true],
            'int 0'     => [0, false],
            'int -1'    => [-1, false],
            'float 1.0' => [1.0, true],
            'str "1"'   => ['1', true],
            'str "0"'   => ['0', false],
        ];
    }

    #[Test]
    public function run_throws_when_editor_does_not_return_filter(): void
    {
        $ft = FThrough::the(Filter::defaultTrue());
        $this->expectException(UnexpectedValueException::class);
        $ft->run(fn(FilterAdaptor $f) => 'not a filter');
    }
}

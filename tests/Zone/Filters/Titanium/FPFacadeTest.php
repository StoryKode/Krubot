<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use Closure;
use LogicException;

use KrubiK\Filters\{
    F, FP
};
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\{
    FBrain, MagicFilter
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Invocation\Result;

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

use KrubiK\Helpers\JackPoint;

/**
 * Tests for FP — Deferred filter composition + runtime stages.
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 16 — FP Deferred Composition Facade
 *  Covers: __callStatic, named(), examine(), transmute(), gate(),
 *          factory(), via(), map(), tap(), guard(),
 *          filter-mode vs value-mode duality, stage() composition,
 *          MagicFilter native continuation, Result monad.
 * ══════════════════════════════════════════════════════════════════
 */
final class FPFacadeTest extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        
        JackPoint::F()
            ->mutator('FPTrim16', static fn(string $v) => trim($v), replace: true)
            ->mutator('FPUpper16', static fn(string $v) => strtoupper($v), replace: true, pure: true)
            ->mutator('FDslUpper27', static fn(string $v) => strtoupper($v), replace: true, pure: true)
            ->examine('FPIsString16', static fn($v) => is_string($v), replace: true, pure: true)
            ->examine('FPNotEmpty16',  static fn($v) => is_string($v) && $v !== '', replace: true, pure: true)
            ->examine('FDslNotEmpty27', static fn($v) => !empty($v), replace: true, pure: true);
    }

    #[Test]
    public function FP_exists(): void
    {
        $this->assertTrue(class_exists(FP::class));
    }

    #[Test]
    public function named_returns_closure(): void
    {
        $stage = FP::named('identity'); // may throw if not registered, but structure
        $this->assertInstanceOf(Closure::class, $stage);
    }

    #[Test]
    public function examine_returns_closure(): void
    {
        $this->assertTrue(method_exists(FP::class, 'examine'));
        $stage = FP::examine('someExaminer');
        $this->assertInstanceOf(Closure::class, $stage);
    }

    #[Test]
    public function transmute_returns_closure(): void
    {
        $this->assertTrue(method_exists(FP::class, 'transmute'));
        $stage = FP::transmute('someMutator');
        $this->assertInstanceOf(Closure::class, $stage);
    }

    #[Test]
    public function gate_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'gate'));
    }

    #[Test]
    public function factory_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'factory'));
    }

    #[Test]
    public function via_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'via'));
    }

    #[Test]
    public function map_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'map'));
    }

    #[Test]
    public function tap_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'tap'));
    }

    #[Test]
    public function guard_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'guard'));
    }

    #[Test]
    public function run_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'run'));
    }

    #[Test]
    public function through_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'through'));
    }

    #[Test]
    public function unwrap_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'unwrap'));
    }

    #[Test]
    public function identity_returns_closure(): void
    {
        $id = FP::identity();
        $this->assertInstanceOf(Closure::class, $id);
    }

    #[Test]
    public function box_method_exists(): void
    {
        $this->assertTrue(method_exists(FP::class, 'box'));
    }

    #[Test]
    public function constructor_private(): void
    {
        $ref = new \ReflectionClass(FP::class);
        $ctor = $ref->getConstructor();
        $this->assertTrue($ctor === null || $ctor->isPrivate());
    }

    // ── 1. named() / __callStatic ─────────────────────────────────────

    #[Test]
    public function named_returns_closure_2(): void
    {
        $stage = FP::named('FPIsString16');
        self::assertInstanceOf(\Closure::class, $stage);
    }

    #[Test]
    public function call_static_returns_closure(): void
    {
        $stage = FP::FPIsString16();
        self::assertInstanceOf(\Closure::class, $stage);
    }

    #[Test]
    public function named_in_filter_mode_composes_and(): void
    {
        $base  = CallableFilter::make(fn($v) => is_string($v));
        $stage = FP::named('FPIsString16');
        $result = $stage($base);
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    #[Test]
    public function named_in_value_mode_evaluates_examiner(): void
    {
        $stage  = FP::named('FPIsString16');
        $result = $stage('hello');
        self::assertTrue((bool)$result);
    }

    #[Test]
    public function named_in_value_mode_evaluates_mutation(): void
    {
        $stage  = FP::named('FPUpper16');
        $result = $stage('hello');
        self::assertSame('HELLO', $result);
    }

    // ── 2. examine() ─────────────────────────────────────────────────

    #[Test]
    public function examine_returns_closure_2(): void
    {
        $stage = FP::examine('FPIsString16');
        self::assertInstanceOf(\Closure::class, $stage);
    }

    #[Test]
    public function examine_forces_examiner_dispatch_on_value(): void
    {
        $stage  = FP::examine('FPIsString16');
        $result = $stage('hello');
        self::assertTrue((bool)$result);
    }

    #[Test]
    public function examine_returns_false_when_examiner_fails(): void
    {
        $stage  = FP::examine('FPIsString16');
        $result = $stage(42);
        self::assertFalse((bool)$result);
    }

    #[Test]
    public function examine_passes_actual_value_to_handler(): void
    {
        $captured = null;
        FBrain::storeExaminer('FPCapture16', function($v) use (&$captured) {
            $captured = $v;
            return true;
        }, replace: false, pure: true);

        FP::examine('FPCapture16')('hello');

        self::assertSame('hello', $captured);  // ← این جلوی false-positive را می‌گیرد
    }

    // ── 3. transmute() ───────────────────────────────────────────────

    #[Test]
    public function transmute_returns_closure_2(): void
    {
        $stage = FP::transmute('FPUpper16');
        self::assertInstanceOf(\Closure::class, $stage);
    }

    #[Test]
    public function transmute_forces_mutation_dispatch_on_value(): void
    {
        $stage  = FP::transmute('FPUpper16');
        $result = $stage('world');
        self::assertSame('WORLD', $result);
    }

    // ── 4. gate() ────────────────────────────────────────────────────

    #[Test]
    public function gate_with_filter_in_filter_mode_composes(): void
    {
        $gate  = FP::gate(Filter::defaultTrue());
        $base  = CallableFilter::make(fn() => true);
        $result = $gate($base);
        self::assertInstanceOf(FilterAdaptor::class, $result);
        $this->assertFilterPasses($result, 'update');
    }

    #[Test]
    public function gate_with_filter_in_value_mode_evaluates(): void
    {
        $gate   = FP::gate(Filter::defaultTrue());
        $result = $gate('some_value');
        self::assertTrue((bool)$result);
    }

    #[Test]
    public function gate_with_failing_filter_in_value_mode_rejects(): void
    {
        $gate   = FP::gate(Filter::alwaysFail());
        $result = $gate('some_value');
        self::assertFalse((bool)$result);
    }

    #[Test]
    public function gate_with_closure_factory_in_filter_mode(): void
    {
        $factory = fn() => Filter::defaultTrue();
        $gate    = FP::gate($factory);
        $base    = CallableFilter::make(fn() => true);
        $result  = $gate($base);
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    // ── 5. factory() ─────────────────────────────────────────────────

    #[Test]
    public function factory_returns_closure_2(): void
    {
        $f = FP::factory(fn() => Filter::defaultTrue());
        self::assertInstanceOf(\Closure::class, $f);
    }

    #[Test]
    public function factory_in_filter_mode_composes(): void
    {
        $factory = FP::factory(fn() => Filter::defaultTrue());
        $base    = CallableFilter::make(fn() => true);
        $result  = $factory($base);
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    #[Test]
    public function factory_in_value_mode_throws_logic_exception(): void
    {
        $factory = FP::factory(fn() => Filter::defaultTrue());
        $this->expectException(LogicException::class);
        $factory('raw_value'); // value mode not allowed for factory
    }

    // ── 6. via() ─────────────────────────────────────────────────────

    #[Test]
    public function via_editor_receives_and_returns_filter(): void
    {
        $via    = FP::via(fn(FilterAdaptor $f) => f_and($f, Filter::defaultTrue()));
        $base   = CallableFilter::make(fn() => true);
        $result = $via($base);
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    #[Test]
    public function via_failing_editor_produces_failing_filter(): void
    {
        $via    = FP::via(fn(FilterAdaptor $f) => f_and($f, Filter::alwaysFail()));
        $base   = CallableFilter::make(fn() => true);
        $result = $via($base);
        $this->assertFilterRejects($result, 'update');
    }

    // ── 7. map() ─────────────────────────────────────────────────────

    #[Test]
    public function map_transforms_value(): void
    {
        $mapper  = FP::map(fn($v) => strtoupper($v));
        $result  = $mapper('hello');
        self::assertSame('HELLO', $result);
    }

    #[Test]
    public function map_in_filter_mode_throws(): void
    {
        $mapper = FP::map(fn($v) => strtoupper($v));
        $this->expectException(LogicException::class);
        $base = CallableFilter::make(fn() => true);
        $mapper($base); // filter mode not allowed for map
    }

    // ── 8. tap() ─────────────────────────────────────────────────────

    #[Test]
    public function tap_preserves_original_value(): void
    {
        $sideEffect = null;
        $tapper  = FP::tap(function($v) use (&$sideEffect) {
            $sideEffect = $v;
            return 'ignored_return';
        });
        $result = $tapper('original');
        self::assertSame('original', $result);
        self::assertSame('original', $sideEffect);
    }

    #[Test]
    public function tap_in_filter_mode_throws(): void
    {
        $tapper = FP::tap(fn($v) => null);
        $this->expectException(LogicException::class);
        $base = CallableFilter::make(fn() => true);
        $tapper($base);
    }

    // ── 9. guard() ───────────────────────────────────────────────────

    #[Test]
    public function guard_passes_value_when_predicate_passes(): void
    {
        $guard  = FP::guard(Filter::defaultTrue());
        $result = $guard('value');
        self::assertNotFalse($result);
    }

    #[Test]
    public function guard_returns_error_when_predicate_fails(): void
    {
        $guard  = FP::guard(Filter::alwaysFail(), error: 'blocked');
        $result = $guard('value');
        // On failure, guard returns the error or a Result::err
        self::assertNotSame('value', $result);
    }

    // ── 10. Enjoyful Laravel 12 DX sample — 🎭 Composable Stages ────

    /**
     * 🌟 FP stages as reusable middleware-like transformers —
     * compose them into complex pipelines without touching the
     * filter constructors directly. Pure functional elegance!
    */
    #[Test]
    public function composable_fp_stages_pattern(): void
    {
        // Value-mode pipeline: trim → check not empty
        $trim     = FP::transmute('FPTrim16');
        $notEmpty = FP::examine('FPNotEmpty16');

        $value  = $trim('  hello  ');
        $passed = $notEmpty($value);

        self::assertSame('hello', $value);
        self::assertTrue((bool)$passed);

        // Empty after trim → fails
        $blank  = $trim('   ');
        $passed2 = $notEmpty($blank);
        self::assertFalse((bool)$passed2);
    }

    // ── 15. Combined F + FP pipeline ─────────────────────────────────

    #[Test]
    public function f_and_fp_combined_filter_pipeline(): void
    {
        // Build filter with F::and
        $filterPart = F::and(
            CallableFilter::make(fn($v) => is_string($v)),
            CallableFilter::make(fn($v) => strlen($v) > 2),
        );

        // Extend with FP stage
        $fpStage = FP::examine('FDslNotEmpty27');
        $combined = $fpStage($filterPart);

        self::assertInstanceOf(FilterAdaptor::class, $combined);
        $this->assertFilterPasses($combined, 'Hello');
        $this->assertFilterRejects($combined, 'Hi');

        // Build filter with F::gen
        $filterPart2 = f_and(
            F::gen(fn($v) => is_string($v)),
            F::gen(fn($v) => strlen($v) > 2)
        );

        // Extend with FP stage
        $fpStage2 = FP::examine('FPIsString16');
        $combined2 = $fpStage2($filterPart2);

        self::assertInstanceOf(FilterAdaptor::class, $combined2);
        $this->assertFilterPasses($combined2, 'Hello');
        $this->assertFilterRejects($combined2, -786);
    }
}

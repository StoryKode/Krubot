<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Fallible;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use RuntimeException;
use InvalidArgumentException;
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Filters\Core\Exceptions\FalliblePanicException;
use KrubiK\Invocation\Result;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 11 — TryFilter & Fallible System
 *  Covers: all 4 FalliblePolicy modes, exception catching,
 *          onError callback, catchOnly whitelist, Result monad,
 *          PanicAbort exception propagation, impurity flag,
 *          important() under CaptureIntoContext, TryFilterMapFilter.
 * ══════════════════════════════════════════════════════════════════
 */
final class TryFilterFallibleTest extends TitanFilterTestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  TryFilter — normal pass/fail
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function try_filter_passes_on_true(): void
    {
        $f = TryFilter::make(fn() => true);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function try_filter_rejects_on_false(): void
    {
        $f = TryFilter::make(fn() => false);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function try_filter_rejects_on_null(): void
    {
        $f = TryFilter::make(fn() => null);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function try_filter_passes_on_result_ok(): void
    {
        $f = TryFilter::make(fn() => Result::ok(true));
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function try_filter_rejects_on_result_err(): void
    {
        $f = TryFilter::make(fn() => Result::err('error'));
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function try_filter_passes_array_as_inject_bag(): void
    {
        $f = TryFilter::make(fn() => ['user' => 'Alice']);
        $result = $f('update', []);
        self::assertIsArray($result);
        self::assertArrayHasKey('user', $result);
    }

    // ═══════════════════════════════════════════════════════════════
    //  FalliblePolicy::RejectSilently (default)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function reject_silently_on_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('oops'),
            FalliblePolicy::RejectSilently,
        );
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function reject_silently_swallows_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('silent'),
            FalliblePolicy::RejectSilently,
        );
        // Should NOT propagate the exception
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  FalliblePolicy::RejectAndReport
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function reject_and_report_calls_on_error_handler(): void
    {
        $reported = null;
        $f = TryFilter::make(
            fn() => throw new RuntimeException('error'),
            FalliblePolicy::RejectAndReport,
            onError: function($error) use (&$reported) {
                $reported = $error;
            },
        );
        $result = $f('update', []);
        self::assertSame(false, $result);
        self::assertInstanceOf(RuntimeException::class, $reported);
    }

    #[Test]
    public function reject_and_report_still_rejects(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('x'),
            FalliblePolicy::RejectAndReport,
            onError: fn($e) => null, // handler is a no-op
        );
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  FalliblePolicy::CaptureIntoContext
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function capture_into_context_passes_even_on_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('captured'),
            FalliblePolicy::CaptureIntoContext,
        );
        // CaptureIntoContext: passes the gate even on failure, injects the error
        $result = $f('update', []);
        self::assertNotFalse($result);
    }

    #[Test]
    public function capture_into_context_injects_error(): void
    {
        $e = new RuntimeException('captured_error');
        $f = TryFilter::make(
            fn() => throw $e,
            FalliblePolicy::CaptureIntoContext,
            errorInjectKey: 'my_error',
        );
        $result = $f('update', []);
        self::assertIsArray($result);
        self::assertArrayHasKey('my_error', $result);
        self::assertSame($e, $result['my_error']);
    }

    #[Test]
    public function capture_into_context_important_flag(): void
    {
        $f = TryFilter::make(fn() => true, FalliblePolicy::CaptureIntoContext);
        self::assertTrue($f->important());
    }

    // ═══════════════════════════════════════════════════════════════
    //  FalliblePolicy::PanicAbort
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function panic_abort_throws_fallible_panic_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('trigger panic'),
            FalliblePolicy::PanicAbort,
        );
        $this->expectException(FalliblePanicException::class);
        $f('update', []);
    }

    #[Test]
    public function panic_abort_does_not_swallow_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('panic trigger'),
            FalliblePolicy::PanicAbort,
        );
        try {
            $f('update', []);
            $this->fail('Expected FalliblePanicException');
        } catch (FalliblePanicException) {
            self::assertTrue(true); // correctly thrown
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  catchOnly whitelist
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function catch_only_catches_specified_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new InvalidArgumentException('caught'),
            FalliblePolicy::RejectSilently,
            catchOnly: [InvalidArgumentException::class],
        );
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function catch_only_rethrows_non_whitelisted_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new RuntimeException('not caught'),
            FalliblePolicy::RejectSilently,
            catchOnly: [InvalidArgumentException::class],
        );
        $this->expectException(RuntimeException::class);
        $f('update', []);
    }

    // ═══════════════════════════════════════════════════════════════
    //  Fallible panic — always propagates regardless of policy
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function fallible_panic_exception_always_propagates(): void
    {
        $f = TryFilter::make(
            fn() => throw new FalliblePanicException('abort'),
            FalliblePolicy::RejectSilently, // normally catches all
        );
        $this->expectException(FalliblePanicException::class);
        $f('update', []);
    }

    // ═══════════════════════════════════════════════════════════════
    //  Purity & important()
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function try_filter_is_always_impure(): void
    {
        $f = TryFilter::make(fn() => true);
        self::assertFalse($f->isPure());
    }

    #[Test]
    public function try_filter_important_flag_explicit(): void
    {
        $f = TryFilter::make(fn() => true, important: true);
        self::assertTrue($f->important());
    }

    #[Test]
    public function try_filter_important_false_by_default(): void
    {
        $f = TryFilter::make(fn() => true, FalliblePolicy::RejectSilently);
        self::assertFalse($f->important());
    }

    // ═══════════════════════════════════════════════════════════════
    //  FalliblePolicy enum
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function fallible_policy_has_four_cases(): void
    {
        $cases = FalliblePolicy::cases();
        self::assertCount(4, $cases);
    }

    #[Test]
    public function fallible_policy_values_are_strings(): void
    {
        foreach (FalliblePolicy::cases() as $case) {
            self::assertIsString($case->value);
        }
    }

    #[Test]
    public function fallible_policy_reject_silently_value(): void
    {
        self::assertSame('reject_silently', FalliblePolicy::RejectSilently->value);
    }

    #[Test]
    public function fallible_policy_panic_abort_value(): void
    {
        self::assertSame('panic_abort', FalliblePolicy::PanicAbort->value);
    }

    // ═══════════════════════════════════════════════════════════════
    //  Enjoyful Laravel 12 DX sample — 🌸 Railway + TryFilter 🌸
    // ═══════════════════════════════════════════════════════════════

    /**
     * Pattern: Use TryFilter to safely validate external service responses
     * without crashing the whole dispatch loop — pure Railway-Oriented
     * filter composition that Laravel 12+ developers will love.
     */
    #[Test]
    public function railway_oriented_try_filter_chain(): void
    {
        $externalService = fn($v) => $v['premium'] ?? false;

        $premiumFilter = TryFilter::make(
            function($update) use ($externalService) {
                $isPremium = $externalService($update);
                return $isPremium ? ['tier' => 'premium'] : false;
            },
            FalliblePolicy::RejectSilently,
        );

        $result = $premiumFilter(['premium' => true], []);
        self::assertIsArray($result);
        self::assertSame('premium', $result['tier']);

        $result2 = $premiumFilter(['premium' => false], []);
        self::assertSame(false, $result2);
    }
}

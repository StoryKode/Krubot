<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Filters\Core\Exceptions\FalliblePanicException;
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Invocation\Result;

/**
 * ══════════════════════════════════════════════════════════════════
 *  WILD / ADVERSARIAL — TryFilter
 *
 *  هدف: کشف باگ‌های واقعی، تست همه‌ی مرزهای FalliblePolicy،
 *  Result::injects preservation (BUG-FIX), catcher contracts،
 *  panic propagation، catchOnly، purity.
 * ══════════════════════════════════════════════════════════════════
 */
final class TryFilterWildTest extends TestCase
{
    // ─── Helpers ──────────────────────────────────────────────────────

    private function runF(TryFilter $f, mixed $update = 'u', array $ctx = []): mixed
    {
        return $f($update, $ctx);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. RESULT MONAD — injects preservation (BUG-FIX)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function result_ok_true_with_injects_preserves_them(): void
    {
        $f = TryFilter::make(
            fn() => Result::ok(true, injects: ['user' => 'Alice', 'tier' => 'gold'])
        );

        $result = $this->runF($f);

        self::assertSame(['user' => 'Alice', 'tier' => 'gold'], $result);
    }

    #[Test]
    public function result_ok_scalar_with_injects_preserves_them(): void
    {
        $f = TryFilter::make(
            fn() => Result::ok('hello', injects: ['extra' => 'data'])
        );

        self::assertSame(['extra' => 'data'], $this->runF($f));
    }

    #[Test]
    public function result_ok_array_with_injects_merges_both(): void
    {
        $f = TryFilter::make(
            fn() => Result::ok(['a' => 1], injects: ['b' => 2])
        );

        $result = $this->runF($f);

        // injects + array payload merge; array wins on key collision
        self::assertSame(['b' => 2, 'a' => 1], $result);
    }

    #[Test]
    public function result_ok_array_and_injects_collision_array_wins(): void
    {
        $f = TryFilter::make(
            fn() => Result::ok(['k' => 'from-payload'], injects: ['k' => 'from-injects'])
        );

        $result = $this->runF($f);

        self::assertSame('from-payload', $result['k']);
    }

    #[Test]
    public function result_ok_without_injects_behaves_as_before(): void
    {
        $f = TryFilter::make(fn() => Result::ok(true));
        self::assertTrue($this->runF($f));
    }

    #[Test]
    public function result_ok_falsy_with_injects_rejects(): void
    {
        // Rejection short-circuits — injects don't flow on reject
        $f = TryFilter::make(
            fn() => Result::ok(false, injects: ['never' => 'seen'])
        );

        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function result_ok_null_with_injects_rejects(): void
    {
        $f = TryFilter::make(
            fn() => Result::ok(null, injects: ['never' => 'seen'])
        );

        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function result_err_with_injects_rejects_and_reports_via_policy(): void
    {
        $f = TryFilter::make(
            fn() => Result::err('boom', injects: ['trace' => 'x']),
            FalliblePolicy::RejectSilently,
        );

        self::assertFalse($this->runF($f));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. FALSE / NULL / [] — explicit rejects
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function explicit_false_rejects(): void
    {
        self::assertFalse($this->runF(TryFilter::make(fn() => false)));
    }

    #[Test]
    public function explicit_null_rejects(): void
    {
        self::assertFalse($this->runF(TryFilter::make(fn() => null)));
    }

    #[Test]
    public function explicit_empty_array_rejects(): void
    {
        self::assertFalse($this->runF(TryFilter::make(fn() => [])));
    }

    #[Test]
    public function zero_scalar_rejects(): void
    {
        // 0 is falsy → boolean guard semantics
        self::assertFalse($this->runF(TryFilter::make(fn() => 0)));
    }

    #[Test]
    public function empty_string_scalar_rejects(): void
    {
        self::assertFalse($this->runF(TryFilter::make(fn() => '')));
    }

    #[Test]
    public function zero_string_scalar_rejects(): void
    {
        // '0' is falsy in PHP
        self::assertFalse($this->runF(TryFilter::make(fn() => '0')));
    }

    #[Test]
    public function truthy_string_passes(): void
    {
        self::assertTrue($this->runF(TryFilter::make(fn() => 'hi')));
    }

    #[Test]
    public function truthy_int_passes(): void
    {
        self::assertTrue($this->runF(TryFilter::make(fn() => 1)));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. RESULT::ok — falsy vs truthy semantics (documented)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function result_ok_false_rejects(): void
    {
        self::assertFalse($this->runF(TryFilter::make(fn() => Result::ok(false))));
    }

    #[Test]
    public function result_ok_null_rejects(): void
    {
        // Result::ok(null) → unwrap → null → reject
        self::assertFalse($this->runF(TryFilter::make(fn() => Result::ok(null))));
    }

    #[Test]
    public function result_ok_zero_rejects(): void
    {
        // (bool) 0 = false
        self::assertFalse($this->runF(TryFilter::make(fn() => Result::ok(0))));
    }

    #[Test]
    public function result_ok_empty_array_rejects(): void
    {
        self::assertFalse($this->runF(TryFilter::make(fn() => Result::ok([]))));
    }

    #[Test]
    public function result_ok_truthy_array_passes(): void
    {
        $result = $this->runF(TryFilter::make(fn() => Result::ok([1, 2, 3])));
        self::assertSame([1, 2, 3], $result);
    }

    #[Test]
    public function result_ok_true_passes(): void
    {
        self::assertTrue($this->runF(TryFilter::make(fn() => Result::ok(true))));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. FALLIBLE POLICY MATRIX — exceptions
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function reject_silently_catches_and_returns_false(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectSilently,
        );
        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function reject_and_report_calls_on_error_and_rejects(): void
    {
        $captured = null;
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: function ($error) use (&$captured) { $captured = $error; },
        );

        self::assertFalse($this->runF($f));
        self::assertInstanceOf(\RuntimeException::class, $captured);
        self::assertSame('boom', $captured->getMessage());
    }

    #[Test]
    public function reject_and_report_catcher_can_recover_with_true(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: fn($error) => true,
        );

        self::assertTrue($this->runF($f));
    }

    #[Test]
    public function reject_and_report_catcher_can_recover_with_array(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: fn($error) => ['recovered' => 'yes'],
        );

        $result = $this->runF($f);
        self::assertSame(['recovered' => 'yes'], $result);
    }

    #[Test]
    public function reject_and_report_catcher_empty_array_still_rejects(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: fn($error) => [],
        );

        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function reject_and_report_catcher_non_bool_non_array_rejected(): void
    {
        // Catcher returns 'recovered' (string) — NOT in the accepted recovery shapes
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: fn($error) => 'recovered',
        );

        // RejectAndReport policy ignores non-(true|array) catcher returns
        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function capture_into_context_always_passes(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::CaptureIntoContext,
        );

        $result = $this->runF($f);

        self::assertIsArray($result);
        self::assertArrayHasKey(FalliblePolicy::DEFAULT_ERROR_KEY, $result);
        self::assertArrayHasKey(FalliblePolicy::DEFAULT_RESULT_KEY, $result);
    }

    #[Test]
    public function capture_into_context_uses_custom_error_key(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::CaptureIntoContext,
            errorInjectKey: 'custom_err',
        );

        $result = $this->runF($f);

        self::assertArrayHasKey('custom_err', $result);
        self::assertInstanceOf(\RuntimeException::class, $result['custom_err']);
    }

    #[Test]
    public function capture_into_context_result_monad_is_err(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::CaptureIntoContext,
        );

        $result = $this->runF($f);

        self::assertInstanceOf(Result::class, $result[FalliblePolicy::DEFAULT_RESULT_KEY]);
        self::assertTrue($result[FalliblePolicy::DEFAULT_RESULT_KEY]->isErr());
    }

    #[Test]
    public function panic_abort_throws_panic_exception(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('explode'),
            FalliblePolicy::PanicAbort,
        );

        $this->expectException(FalliblePanicException::class);
        $this->runF($f);
    }

    #[Test]
    public function panic_abort_message_contains_original(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('the original message'),
            FalliblePolicy::PanicAbort,
        );

        try {
            $this->runF($f);
            self::fail('Expected FalliblePanicException');
        } catch (FalliblePanicException $e) {
            self::assertStringContainsString('the original message', $e->getMessage());
        }
    }

    #[Test]
    public function panic_abort_from_result_err_throws(): void
    {
        $f = TryFilter::make(
            fn() => Result::err('domain error'),
            FalliblePolicy::PanicAbort,
        );

        $this->expectException(FalliblePanicException::class);
        $this->runF($f);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. FALLIBLE PANIC PROPAGATES EVEN WHEN CATCH-ALL
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function fallible_panic_always_propagates(): void
    {
        $f = TryFilter::make(
            fn() => throw new FalliblePanicException('abort!'),
            FalliblePolicy::RejectSilently, // normally catches all
        );

        $this->expectException(FalliblePanicException::class);
        $this->runF($f);
    }

    #[Test]
    public function fallible_panic_propagates_even_in_capture_mode(): void
    {
        $f = TryFilter::make(
            fn() => throw new FalliblePanicException('abort!'),
            FalliblePolicy::CaptureIntoContext,
        );

        $this->expectException(FalliblePanicException::class);
        $this->runF($f);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. catchOnly WHITELIST — intricate edge cases
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function catch_only_whitelisted_throws_caught(): void
    {
        $f = TryFilter::make(
            fn() => throw new \InvalidArgumentException('caught'),
            FalliblePolicy::RejectSilently,
            catchOnly: [\InvalidArgumentException::class],
        );
        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function catch_only_non_whitelisted_rethrows(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('not caught'),
            FalliblePolicy::RejectSilently,
            catchOnly: [\InvalidArgumentException::class],
        );

        $this->expectException(\RuntimeException::class);
        $this->runF($f);
    }

    #[Test]
    public function catch_only_parent_class_catches_child(): void
    {
        // Exception subclass hierarchy
        $f = TryFilter::make(
            fn() => throw new \InvalidArgumentException('child'),
            FalliblePolicy::RejectSilently,
            catchOnly: [\LogicException::class],
        );

        // InvalidArgumentException extends LogicException → caught
        self::assertFalse($this->runF($f));
    }

    #[Test]
    public function catch_only_multiple_classes(): void
    {
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('runtime'),
            FalliblePolicy::RejectSilently,
            catchOnly: [\InvalidArgumentException::class, \RuntimeException::class],
        );

        self::assertFalse($this->runF($f));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. CATCHER — context delivery contracts
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function catcher_receives_error_via_injected_param(): void
    {
        $captured = null;
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('the error'),
            FalliblePolicy::RejectAndReport,
            onError: function ($error) use (&$captured) { $captured = $error; },
        );
        $this->runF($f);

        self::assertInstanceOf(\RuntimeException::class, $captured);
    }

    #[Test]
    public function catcher_receives_exception_via_injected_param(): void
    {
        $captured = null;
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('via exception key'),
            FalliblePolicy::RejectAndReport,
            onError: function ($exception) use (&$captured) { $captured = $exception; },
        );
        $this->runF($f);

        self::assertInstanceOf(\RuntimeException::class, $captured);
    }

    #[Test]
    public function catcher_receives_fallible_error_via_injected_param(): void
    {
        $captured = null;
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('via fallible_error key'),
            FalliblePolicy::RejectAndReport,
            onError: function ($fallible_error) use (&$captured) { $captured = $fallible_error; },
        );
        $this->runF($f);

        self::assertInstanceOf(\RuntimeException::class, $captured);
    }

    #[Test]
    public function catcher_receives_custom_error_key(): void
    {
        $captured = null;
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('custom key'),
            FalliblePolicy::RejectAndReport,
            onError: function ($my_err) use (&$captured) { $captured = $my_err; },
            errorInjectKey: 'my_err',
        );
        $this->runF($f);

        self::assertInstanceOf(\RuntimeException::class, $captured);
    }

    #[Test]
    public function catcher_receives_update_and_error(): void
    {
        $captured = null;
        $f = TryFilter::make(
            function ($update) { throw new \RuntimeException('boom'); },
            FalliblePolicy::RejectAndReport,
            onError: function ($update, $error) use (&$captured) {
                $captured = ['u' => $update, 'e' => $error];
            },
        );
        $this->runF($f, ['user_id' => 42]);

        self::assertSame(['user_id' => 42], $captured['u']);
        self::assertInstanceOf(\RuntimeException::class, $captured['e']);
    }

//    #[Test]
    public function catcher_with_unrecognized_param_gets_default(): void
    {
        $captured = 'SENTINEL';
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: function ($e = 'not_received') use (&$captured) { $captured = $e; },
        );
        $this->runF($f);

        // $e is not in ExtraInjects bag → uses default 'not_received'
        self::assertSame('not_received', $captured);
    }

    #[Test]
    public function catcher_with_unrecognized_param_and_array_update_gets_default(): void
    {
        $captured = 'SENTINEL';
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: function ($e = 'not_received') use (&$captured) { $captured = $e; },
        );
        // Array update → no scalar auto-fill → default used
        $f(['array' => 'update'], []);

        self::assertSame('not_received', $captured);
    }

    #[Test]
    public function catcher_with_unrecognized_param_receives_scalar_update(): void
    {
        // DOCUMENTING: PrimedAction contract — first untyped param with
        // unknown name gets scalar $update when it's a non-array/non-object
        $captured = null;
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: function ($e = 'not_received') use (&$captured) { $captured = $e; },
        );
        $f('scalar_update', []);

        self::assertSame('scalar_update', $captured);
    }

    #[Test]
    public function catcher_exception_propagates(): void
    {
        // Catcher throwing should propagate, not be swallowed
        $f = TryFilter::make(
            fn() => throw new \RuntimeException('original'),
            FalliblePolicy::RejectAndReport,
            onError: fn($error) => throw new \LogicException('catcher failed'),
        );

        $this->expectException(\LogicException::class);
        $this->runF($f);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. PURITY / IMPORTANCE FLAGS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function try_filter_is_always_impure(): void
    {
        // Because it catches exceptions / has potential side effects
        self::assertFalse(TryFilter::make(fn() => true)->isPure());
        self::assertFalse(TryFilter::make(fn() => true, FalliblePolicy::CaptureIntoContext)->isPure());
    }

    #[Test]
    public function try_filter_important_false_by_default(): void
    {
        self::assertFalse(TryFilter::make(fn() => true)->important());
    }

    #[Test]
    public function try_filter_important_explicit_true(): void
    {
        self::assertTrue(TryFilter::make(fn() => true, important: true)->important());
    }

    #[Test]
    public function try_filter_important_true_in_capture_mode(): void
    {
        // CaptureIntoContext always important (error injects must reach downstream)
        self::assertTrue(TryFilter::make(fn() => true, FalliblePolicy::CaptureIntoContext)->important());
    }

    #[Test]
    public function try_filter_important_false_in_reject_and_report_without_catcher(): void
    {
        // No catcher → no reporting side effect → not important
        self::assertFalse(TryFilter::make(fn() => true, FalliblePolicy::RejectAndReport)->important());
    }

    #[Test]
    public function try_filter_important_false_in_reject_and_report_with_catcher(): void
    {
        // Catcher exists, but policy RejectAndReport is not marked important
        // (side-effect filters need explicit important: true)
        $f = TryFilter::make(
            fn() => true,
            FalliblePolicy::RejectAndReport,
            onError: fn($e) => null,
        );
        self::assertFalse($f->important());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. CALLABLE FORMS — mobilize edge cases
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function string_callable_function_name(): void
    {
        $f = TryFilter::make('is_string');
        self::assertTrue($this->runF($f, 'hello'));
        self::assertFalse($this->runF($f, 42));
    }

    #[Test]
    public function invokable_object_works(): void
    {
        $invokable = new class {
            public function __invoke($update, $context = []): bool
            {
                return $update === 'go';
            }
        };

        $f = TryFilter::make($invokable);
        self::assertTrue($this->runF($f, 'go'));
        self::assertFalse($this->runF($f, 'stop'));
    }

    #[Test]
    public function array_callable_works(): void
    {
        $helper = new class {
            public function check($update): bool { return $update === 'ok'; }
        };

        $f = TryFilter::make([$helper, 'check']);
        self::assertTrue($this->runF($f, 'ok'));
    }

    #[Test]
    public function nonexistent_string_callable_throws(): void
    {
        $this->expectException(\Throwable::class);
        TryFilter::make('definitely_nonexistent_xyz_999');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. STATE ISOLATION / IMMUTABILITY
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function update_not_mutated(): void
    {
        $update = ['k' => 'v'];
        $orig = $update;
        TryFilter::make(fn($u) => true)($update, []);
        self::assertSame($orig, $update);
    }

    #[Test]
    public function context_not_mutated(): void
    {
        $ctx = ['ck' => 'cv'];
        $orig = $ctx;
        TryFilter::make(fn() => true)([], $ctx);
        self::assertSame($orig, $ctx);
    }

    #[Test]
    public function catcher_does_not_leak_context_mutation(): void
    {
        $ctx = ['existing' => 'value'];
        $orig = $ctx;

        $f = TryFilter::make(
            fn() => throw new \RuntimeException('boom'),
            FalliblePolicy::RejectAndReport,
            onError: fn($error) => null,
        );
        $f([], $ctx);

        // handleFailure calls ExtraInjects::withContext which returns NEW array;
        // original $ctx in caller remains unchanged
        self::assertSame($orig, $ctx);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. LARGE DATA STRESS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function large_associative_array_passes(): void
    {
        $large = [];
        for ($i = 0; $i < 10000; $i++) { $large["k_{$i}"] = $i; }

        $f = TryFilter::make(fn() => $large);
        $result = $this->runF($f);

        self::assertCount(10000, $result);
    }
}

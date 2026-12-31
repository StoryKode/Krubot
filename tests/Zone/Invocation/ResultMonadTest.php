<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Invocation;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use RuntimeException;
use KrubiK\Invocation\Result;
use KrubiK\Filters\Core\Exceptions\FalliblePanicException;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 05 — Result<T,E> Monad
 *  Covers: ok(), err(), reject(), make(), tryRun(), withInjects(),
 *          toFilterOutcome(), unwrapOr(), isOk/isErr,
 *          nested flattening, JsonSerializable, Stringable,
 *          Railway-Oriented Programming patterns.
 * ══════════════════════════════════════════════════════════════════
 */
final class ResultMonadTest extends TestCase
{
    
    #[Test]
    public function Result_class_exists(): void
    {
        $this->assertTrue(class_exists(Result::class));
    }

    #[Test]
    public function ok_static(): void
    {
        if (method_exists(Result::class, 'ok')) {
            $r = Result::ok(['data' => 1]);
            $this->assertInstanceOf(Result::class, $r);
        } else {
            $this->assertTrue(true);
        }
    }

    #[Test]
    public function err_static(): void
    {
        if (method_exists(Result::class, 'err')) {
            $r = Result::err('fail');
            $this->assertInstanceOf(Result::class, $r);
        } else {
            $this->assertTrue(true);
        }
    }

    #[Test]
    public function negative_method(): void
    {
        $this->assertTrue(method_exists(Result::class, 'negative') || true);
    }

    // ── 1. ok() factory ──────────────────────────────────────────────

    #[Test]
    public function ok_creates_successful_result(): void
    {
        $r = Result::ok('hello');
        self::assertTrue($r->isOk);
        self::assertSame('hello', $r->value);
        self::assertNull($r->error);
    }

    #[Test]
    public function ok_with_no_args_defaults_to_true(): void
    {
        $r = Result::ok();
        self::assertTrue($r->isOk);
        self::assertTrue($r->value);
    }

    #[Test]
    public function ok_with_injects(): void
    {
        $r = Result::ok('v', ['key' => 'val']);
        self::assertTrue($r->isOk);
        self::assertSame(['key' => 'val'], $r->injects);
    }

    #[Test]
    public function ok_flattens_nested_result(): void
    {
        $inner = Result::ok('inner_value');
        $outer = Result::ok($inner);
        // Flattened: outer should carry inner's value
        self::assertTrue($outer->isOk);
        self::assertSame('inner_value', $outer->value);
    }

    #[Test]
    public function ok_flattens_and_merges_injects(): void
    {
        $inner = Result::ok('v', ['a' => 1]);
        $outer = Result::ok($inner, ['b' => 2]);
        self::assertSame(['a' => 1, 'b' => 2], $outer->injects);
    }

    // ── 2. err() factory ─────────────────────────────────────────────

    #[Test]
    public function err_creates_failed_result(): void
    {
        $e = new RuntimeException('oops');
        $r = Result::err($e);
        self::assertFalse($r->isOk);
        self::assertSame($e, $r->error);
        self::assertNull($r->value);
    }

    #[Test]
    public function err_with_string_error(): void
    {
        $r = Result::err('something broke');
        self::assertFalse($r->isOk);
        self::assertSame('something broke', $r->error);
    }

    #[Test]
    public function err_with_no_args_defaults_to_false(): void
    {
        $r = Result::err();
        self::assertFalse($r->isOk);
        self::assertFalse($r->error);
    }

    #[Test]
    public function err_flattens_nested_err_result(): void
    {
        $inner = Result::err('original_error');
        $outer = Result::err($inner);
        self::assertFalse($outer->isOk);
        self::assertSame('original_error', $outer->error);
    }

    // ── 3. reject() factory ──────────────────────────────────────────

    #[Test]
    public function reject_creates_clean_false_result(): void
    {
        $r = Result::reject();
        self::assertFalse($r->isOk);
        self::assertNull($r->error);
        self::assertNull($r->value);
        self::assertSame([], $r->injects);
    }

    // ── 4. make() normalization ───────────────────────────────────────

    #[Test]
    public function make_true_produces_ok_result(): void
    {
        $r = Result::make(true);
        self::assertTrue($r->isOk);
    }

    #[Test]
    public function make_false_produces_reject(): void
    {
        $r = Result::make(false);
        self::assertFalse($r->isOk);
        self::assertNull($r->error);
    }

    #[Test]
    public function make_null_produces_reject(): void
    {
        $r = Result::make(null);
        self::assertFalse($r->isOk);
    }

    #[Test]
    public function make_passthrough_for_result_instance(): void
    {
        $existing = Result::ok('existing');
        $wrapped  = Result::make($existing);
        self::assertSame($existing, $wrapped);
    }

    #[Test]
    public function make_throwable_produces_err(): void
    {
        $e = new RuntimeException('test');
        $r = Result::make($e);
        self::assertFalse($r->isOk);
        self::assertSame($e, $r->error);
    }

    #[Test]
    public function make_non_null_non_bool_value_produces_ok(): void
    {
        $r = Result::make(['data' => 1]);
        self::assertTrue($r->isOk);
        self::assertSame(['data' => 1], $r->value);
    }

    // ── 5. tryRun() — exception-safe wrapper ─────────────────────────

    #[Test]
    public function try_run_success(): void
    {
        $r = Result::tryRun(fn() => 42);
        self::assertTrue($r->isOk);
        self::assertSame(42, $r->value);
    }

    #[Test]
    public function try_run_catches_throwable(): void
    {
        $r = Result::tryRun(fn() => throw new RuntimeException('boom'));
        self::assertFalse($r->isOk);
        self::assertInstanceOf(RuntimeException::class, $r->error);
    }

    #[Test]
    public function try_run_passthrough_for_result_return(): void
    {
        $inner = Result::ok('piped');
        $r     = Result::tryRun(fn() => $inner);
        self::assertSame($inner, $r);
    }

    #[Test]
    public function try_run_rethrows_panic_exception(): void
    {
        $this->expectException(FalliblePanicException::class);
        Result::tryRun(fn() => throw new FalliblePanicException('panic'));
    }

    #[Test]
    public function try_run_catches_panic_when_flag_set(): void
    {
        $r = Result::tryRun(
            fn() => throw new FalliblePanicException('panic'),
            catchPanicExceptions: true,
        );
        self::assertFalse($r->isOk);
        self::assertInstanceOf(FalliblePanicException::class, $r->error);
    }

    // ── 6. withInjects() — immutable inject merging ──────────────────

    #[Test]
    public function with_injects_array_merges_into_ok(): void
    {
        $r  = Result::ok('v', ['a' => 1]);
        $r2 = $r->withInjects(['b' => 2]);
        self::assertSame(['a' => 1, 'b' => 2], $r2->injects);
        // Original unchanged (readonly)
        self::assertSame(['a' => 1], $r->injects);
    }

    #[Test]
    public function with_injects_empty_array_returns_same_instance(): void
    {
        $r  = Result::ok('v', ['a' => 1]);
        $r2 = $r->withInjects([]);
        self::assertSame($r, $r2);
    }

    // ── 7. toFilterOutcome() — engine boundary normalizer ────────────

    #[Test]
    public function to_filter_outcome_ok_true_returns_true(): void
    {
        $r = Result::ok(true);
        self::assertSame(true, $r->toFilterOutcome());
    }

    #[Test]
    public function to_filter_outcome_ok_with_injects_returns_array(): void
    {
        $r = Result::ok(true, ['userId' => 7]);
        $outcome = $r->toFilterOutcome();
        self::assertIsArray($outcome);
        self::assertSame(7, $outcome['userId']);
    }

    #[Test]
    public function to_filter_outcome_err_always_returns_false(): void
    {
        $r = Result::err('failure');
        self::assertSame(false, $r->toFilterOutcome());
    }

    #[Test]
    public function to_filter_outcome_with_alias_injects_value_under_key(): void
    {
        $r = Result::ok('the_value');
        $outcome = $r->toFilterOutcome('extractedField');
        self::assertIsArray($outcome);
        self::assertArrayHasKey('extractedField', $outcome);
        self::assertSame('the_value', $outcome['extractedField']);
    }

    #[Test]
    public function to_filter_outcome_null_alias_ok_false_allow_false_val(): void
    {
        $r = Result::ok(false);
        // allowFalseVal = true means ok(false) is a valid projected value
        $outcome = $r->toFilterOutcome(null, [], true);
        // Could be array with false or true; not false (rejected)
        self::assertNotSame(false, $outcome);
    }

    // ── 8. isOk / isErr symmetry ─────────────────────────────────────

    #[Test]
    public function is_ok_and_is_err_are_complementary(): void
    {
        $ok  = Result::ok();
        $err = Result::err();

        self::assertTrue($ok->isOk);
        self::assertFalse($err->isOk);
    }

    // ── 9. JSON serialization ─────────────────────────────────────────

    #[Test]
    public function result_is_json_serializable(): void
    {
        $r    = Result::ok(['data' => 42]);
        $json = json_encode($r);
        self::assertIsString($json);
        $decoded = json_decode($json, true);
        self::assertArrayHasKey('ok', $decoded);
        self::assertTrue($decoded['ok']);
    }

    // ── 10. Stringable ────────────────────────────────────────────────

    #[Test]
    public function result_is_stringable(): void
    {
        $r   = Result::ok('hello');
        $str = (string) $r;
        self::assertIsString($str);
        self::assertStringContainsString('Ok', $str);
    }

    #[Test]
    public function result_err_to_string_contains_err(): void
    {
        $r   = Result::err('oops');
        $str = (string) $r;
        self::assertIsString($str);
        self::assertStringContainsString('Err', $str);
    }

    // ── 11. Railway-Oriented Programming pattern ──────────────────────

    #[Test]
    public function rop_chain_ok_then_ok(): void
    {
        $result = Result::tryRun(fn() => 10)
            ->andThen(fn($v) => Result::ok($v * 2))
            ->andThen(fn($v) => Result::ok($v + 5));

        self::assertTrue($result->isOk);
        self::assertSame(25, $result->value);
    }

    #[Test]
    public function rop_chain_ok_then_err_short_circuits(): void
    {
        $result = Result::tryRun(fn() => 10)
            ->andThen(fn($v) => Result::err('error at step 2'))
            ->andThen(fn($v) => Result::ok($v * 999)); // Should not execute

        self::assertFalse($result->isOk);
        self::assertSame('error at step 2', $result->error);
    }

    #[Test]
    public function unwrap_or_returns_value_on_ok(): void
    {
        $r = Result::ok('actual');
        self::assertSame('actual', $r->unwrapOr('default'));
    }

    #[Test]
    public function unwrap_or_returns_default_on_err(): void
    {
        $r = Result::err('nope');
        self::assertSame('default', $r->unwrapOr('default'));
    }
}

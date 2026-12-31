<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use ArrayObject;
use Closure;
use Generator;
use stdClass;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use InvalidArgumentException;

use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilterMapFilter;
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Filters\Core\Exceptions\FalliblePanicException;
use KrubiK\Invocation\Result;

/**
 * ══════════════════════════════════════════════════════════════════
 *  WILD / ADVERSARIAL — TryFilterMapFilter
 *
 *  هدف: تست forMap vs forFilterMap semantics، list preservation (BUG-FIX)،
 *  falsy scalar projection (BUG-FIX)، Result::injects preservation (BUG-FIX)،
 *  numeric-key filter (BUG-FIX)، dual-channel، FalliblePolicy، catcher.
 * ══════════════════════════════════════════════════════════════════
 */
final class TryFilterMapFilterWildTest extends TestCase
{
    // ═══════════════════════════════════════════════════════════════════
    //  1. FOR_FILTER_MAP — null/false = None = reject
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function for_filter_map_rejects_on_null(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => null);
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function for_filter_map_rejects_on_false(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => false);
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function for_filter_map_result_ok_null_rejects(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => Result::ok(null));
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function for_filter_map_result_ok_false_rejects(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => Result::ok(false));
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function for_filter_map_projects_zero_scalar(): void
    {
        // BUG-FIX: was rejecting; now projects under 'mp_val'
        $f = TryFilterMapFilter::forFilterMap(fn() => 0);
        self::assertSame(['mp_val' => 0], $f('u', []));
    }

    #[Test]
    public function for_filter_map_projects_empty_string_scalar(): void
    {
        // BUG-FIX: was rejecting; now projects
        $f = TryFilterMapFilter::forFilterMap(fn() => '');
        self::assertSame(['mp_val' => ''], $f('u', []));
    }

    #[Test]
    public function for_filter_map_projects_truthy_scalar(): void
    {
        // BUG-FIX: was returning `true` (value lost); now projects
        $f = TryFilterMapFilter::forFilterMap(fn() => 'hello');
        self::assertSame(['mp_val' => 'hello'], $f('u', []));
    }

    #[Test]
    public function for_filter_map_rejects_on_empty_array(): void
    {
        // [] is treated as null-like reject for filter_map (None)
        $f = TryFilterMapFilter::forFilterMap(fn() => []);
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function for_filter_map_result_ok_array_passes(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => Result::ok(['a' => 1, 'b' => 2]));
        self::assertSame(['a' => 1, 'b' => 2], $f('u', []));
    }

    #[Test]
    public function for_filter_map_result_ok_zero_projects(): void
    {
        // BUG-FIX: was rejecting
        $f = TryFilterMapFilter::forFilterMap(fn() => Result::ok(0));
        self::assertSame(['mp_val' => 0], $f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. FOR_MAP — always projects (including falsy scalars)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function for_map_projects_null_scalar(): void
    {
        // BUG-FIX: was rejecting via (bool) null; now projects
        $f = TryFilterMapFilter::forMap(fn() => null);
        self::assertSame(['mp_val' => null], $f('u', []));
    }

    #[Test]
    public function for_map_projects_false_scalar(): void
    {
        // BUG-FIX: was rejecting via (bool) false; now projects
        $f = TryFilterMapFilter::forMap(fn() => false);
        self::assertSame(['mp_val' => false], $f('u', []));
    }

    #[Test]
    public function for_map_projects_zero_scalar(): void
    {
        // BUG-FIX: was rejecting; now projects
        $f = TryFilterMapFilter::forMap(fn() => 0);
        self::assertSame(['mp_val' => 0], $f('u', []));
    }

    #[Test]
    public function for_map_projects_empty_string(): void
    {
        // BUG-FIX: was rejecting; now projects
        $f = TryFilterMapFilter::forMap(fn() => '');
        self::assertSame(['mp_val' => ''], $f('u', []));
    }

    #[Test]
    public function for_map_projects_result_ok_null(): void
    {
        $f = TryFilterMapFilter::forMap(fn() => Result::ok(null));
        self::assertSame(['mp_val' => null], $f('u', []));
    }

    #[Test]
    public function for_map_projects_result_ok_false(): void
    {
        $f = TryFilterMapFilter::forMap(fn() => Result::ok(false));
        self::assertSame(['mp_val' => false], $f('u', []));
    }

    #[Test]
    public function for_map_result_err_rejects(): void
    {
        $f = TryFilterMapFilter::forMap(fn() => Result::err('boom'));
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function for_map_empty_array_returns_true(): void
    {
        // forMap: [] → pass (no injects)
        $f = TryFilterMapFilter::forMap(fn() => []);
        self::assertTrue($f('u', []));
    }

    #[Test]
    public function for_map_direct_false_returns_false(): void
    {
        // forMap: [] → pass (no injects)
        $f1 = TryFilterMapFilter::forMap(fn() => false);
        self::assertFalse($f1('u', [])['mp_val']);

        $f2 = TryFilterMapFilter::forMap(fn() => [false]);
        self::assertSame([false], $f2('u', [])['mpdv']);

        $f3 = TryFilterMapFilter::forMap(fn() => false, injectAs: 'res_key');
        self::assertFalse($f3('u', [])['res_key']);

        $f4 = TryFilterMapFilter::forMap(fn() => [false], injectAs: 'res_mon_key');
        self::assertSame([false], $f4('u', [])['res_mon_key']);
        self::assertSame([false], $f4('u', [])['fallible_result']?->unwrap());

        $f5 = TryFilterMapFilter::forMap(fn() => [false], injectAs: 'res_mon_key', retriedResultKey: 'retried_tpkvalue');
        self::assertSame([false], $f5('u', [])['res_mon_key']);
        self::assertSame([false], $f5('u', [])['retried_tpkvalue']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. LIST-ARRAY PRESERVATION (BUG-FIX)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function list_array_preserved_under_mapped(): void
    {
        // BUG-FIX: was `true` (data loss); now ['mpdv' => [...]]
        $f = TryFilterMapFilter::forFilterMap(fn() => [1, 2, 3]);
        self::assertSame(['mpdv' => [1, 2, 3]], $f('u', []));
    }

    #[Test]
    public function list_array_via_result_ok_preserved(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => Result::ok([1, 2, 3]));
        self::assertSame(['mpdv' => [1, 2, 3]], $f('u', []));
    }

    #[Test]
    public function for_map_list_array_preserved(): void
    {
        $f = TryFilterMapFilter::forMap(fn() => [10, 20, 30]);
        self::assertSame(['mpdv' => [10, 20, 30]], $f('u', []));
    }

    #[Test]
    public function large_list_preserved(): void
    {
        $list = range(1, 1000);
        $f = TryFilterMapFilter::forFilterMap(fn() => $list);
        self::assertSame(['mpdv' => $list], $f('u', []));
    }

    #[Test]
    public function list_of_objects_preserved_under_mapped(): void
    {
        $obj1 = new stdClass(); $obj1->name = 'a';
        $obj2 = new stdClass(); $obj2->name = 'b';
        $list = [$obj1, $obj2];

        $f = TryFilterMapFilter::forFilterMap(fn() => $list);
        self::assertSame(['mpdv' => $list], $f('u', []));
    }

    #[Test]
    public function list_with_null_false_zero_preserved(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => [null, false, 0, '']);
        self::assertSame(['mpdv' => [null, false, 0, '']], $f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. NUMERIC-KEY HANDLING (BUG-FIX)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function numeric_string_keys_become_list_and_wrap(): void
    {
        // PHP converts '0','1' to int 0,1 → list → wrapped
        $f = TryFilterMapFilter::forFilterMap(fn() => ['0' => 'zero', '1' => 'one']);
        self::assertSame(['mpdv' => [0 => 'zero', 1 => 'one']], $f('u', []));
    }

    #[Test]
    public function sparse_int_keys_wrap_under_mapped(): void
    {
        // [1 => 'a', 2 => 'b'] — not list, no valid string keys → wrap
        $f = TryFilterMapFilter::forFilterMap(fn() => [1 => 'a', 2 => 'b']);
        self::assertSame(['mpdv' => [1 => 'a', 2 => 'b']], $f('u', []));
    }

    #[Test]
    public function numeric_like_string_key_01_not_merged(): void
    {
        // BUG-FIX: was merging '01' (is_numeric check now filters it)
        $f = TryFilterMapFilter::forFilterMap(fn() => ['01' => 'lead']);
        self::assertSame(['mpdv' => ['01' => 'lead']], $f('u', []));
    }

    #[Test]
    public function numeric_like_key_mixed_with_valid_merges_valid_only(): void
    {
        // '01' (invalid) dropped, 'a' (valid) merged
        $f = TryFilterMapFilter::forFilterMap(fn() => ['01' => 'lead', 'a' => 'valid']);
        self::assertSame(['a' => 'valid'], $f('u', []));
    }

    #[Test]
    public function empty_string_key_filtered_out(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => ['' => 'empty', 'a' => 'ok']);
        self::assertSame(['a' => 'ok'], $f('u', []));
    }

    #[Test]
    public function only_empty_string_key_wraps_under_mapped(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => ['' => 'x']);
        self::assertSame(['mpdv' => ['' => 'x']], $f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. ASSOCIATIVE ARRAY PASSTHROUGH
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function associative_array_passes_through(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => ['user' => 'Alice', 'role' => 'admin']);
        self::assertSame(['user' => 'Alice', 'role' => 'admin'], $f('u', []));
    }

    #[Test]
    public function mixed_valid_and_int_keys_only_valid_survive(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => ['a' => 1, 0 => 2, 'b' => 3]);
        self::assertSame(['a' => 1, 'b' => 3], $f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. OBJECT AUTO-KEYING
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function object_auto_keyed_under_fqcn(): void
    {
        $obj = new stdClass();
        $f = TryFilterMapFilter::forFilterMap(fn() => $obj);
        $result = $f('u', []);

        self::assertArrayHasKey(stdClass::class, $result);
        self::assertSame($obj, $result[stdClass::class]);
    }

    #[Test]
    public function closure_auto_keyed(): void
    {
        $closure = fn() => 'x';
        $f = TryFilterMapFilter::forFilterMap(fn() => $closure);
        $result = $f('u', []);

        self::assertArrayHasKey(Closure::class, $result);
    }

    #[Test]
    public function generator_auto_keyed(): void
    {
        $gen = (function () { yield 1; })();
        $f = TryFilterMapFilter::forFilterMap(fn() => $gen);
        $result = $f('u', []);

        self::assertArrayHasKey(Generator::class, $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. DUAL-CHANNEL INJECT AS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function inject_as_string_projects(): void
    {
        $f = TryFilterMapFilter::forFilterMap(fn() => 'hello', injectAs: 'greeting');
        $result = $f('u', []);

        self::assertSame('hello', $result['greeting']);
        self::assertArrayHasKey(FalliblePolicy::DEFAULT_RESULT_KEY, $result);
        self::assertInstanceOf(Result::class, $result[FalliblePolicy::DEFAULT_RESULT_KEY]);
    }

    #[Test]
    public function inject_as_dual_channel(): void
    {
        $obj = new ArrayObject([1, 2]);
        $f = TryFilterMapFilter::forFilterMap(
            fn() => $obj,
            injectAs: ['items', ArrayObject::class],
        );
        $result = $f('u', []);

        self::assertSame($obj, $result['items']);
        self::assertSame($obj, $result[ArrayObject::class]);
        self::assertArrayHasKey(FalliblePolicy::DEFAULT_RESULT_KEY, $result);
    }

    #[Test]
    public function inject_as_type_only(): void
    {
        $obj = new ArrayObject([1, 2]);
        $f = TryFilterMapFilter::forFilterMap(
            fn() => $obj,
            injectAs: ['type' => ArrayObject::class],
        );
        $result = $f('u', []);

        self::assertSame($obj, $result[ArrayObject::class]);
    }

    #[Test]
    public function inject_as_empty_array_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TryFilterMapFilter::forFilterMap(fn() => 'x', injectAs: []);
    }

    #[Test]
    public function inject_as_empty_strin_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TryFilterMapFilter::forFilterMap(fn() => 'hello', injectAs: '')('u', []);
    }

    #[Test]
    public function inject_as_projects_null_for_filter_map_capture(): void
    {
        // Dual-channel + null from mapper: forFilterMap rejects
        $f = TryFilterMapFilter::forFilterMap(fn() => null, injectAs: 'x');
        self::assertFalse($f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. RESULT INJECTS PRESERVATION (BUG-FIX)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function result_ok_scalar_with_injects_preserves_both(): void
    {
        // BUG-FIX: injects were lost after unwrap
        $f = TryFilterMapFilter::forFilterMap(
            fn() => Result::ok('hello', injects: ['sideband' => 'yes'])
        );

        $result = $f('u', []);

        self::assertSame('yes', $result['sideband']);
        self::assertSame('hello', $result['mp_val']);
    }

    #[Test]
    public function result_ok_array_with_injects_merges(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => Result::ok(['a' => 1], injects: ['b' => 2])
        );

        $result = $f('u', []);

        self::assertSame(1, $result['a']);
        self::assertSame(2, $result['b']);
    }

    #[Test]
    public function result_ok_list_with_injects_wraps_and_merges(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => Result::ok([1, 2, 3], injects: ['meta' => 'v'])
        );

        $result = $f('u', []);

        self::assertSame('v', $result['meta']);
        self::assertSame([1, 2, 3], $result['mpdv']);
    }

    #[Test]
    public function result_ok_false_in_for_filter_map_rejects_injects_lost(): void
    {
        // Rejection path doesn't carry injects
        $f = TryFilterMapFilter::forFilterMap(
            fn() => Result::ok(false, injects: ['never' => 'seen'])
        );
        self::assertFalse($f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. FALLIBLE POLICIES
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function reject_silently_on_exception(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::RejectSilently,
        );
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function reject_and_report_calls_catcher_and_rejects(): void
    {
        $captured = null;
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('BoomBiX-1405!!!'),
            policy: FalliblePolicy::RejectAndReport,
            onError: function ($error) use (&$captured) { $captured = $error; },
        );

        self::assertFalse($f('u', []));

        self::assertInstanceOf(\RuntimeException::class, $captured);
        self::assertSame('BoomBiX-1405!!!', $captured->getMessage());
    }

    #[Test]
    public function reject_and_report_catcher_can_recover_with_value(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::RejectAndReport,
            onError: fn($error) => 'recovered',
        );

        $result = $f('u', []);

        // Catcher's value goes through normalizeSuccessOutput
        self::assertSame(['mp_val' => 'recovered'], $result);
    }

    #[Test]
    public function reject_and_report_catcher_can_recover_with_result_ok(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::RejectAndReport,
            onError: fn($error) => Result::ok(['recovered' => true]),
        );

        $result = $f('u', []);

        self::assertIsArray($result);
        self::assertSame(true, $result['recovered']);
    }

    #[Test]
    public function reject_and_report_catcher_result_err_still_rejects(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::RejectAndReport,
            onError: fn($error) => Result::err('still failed'),
        );

        self::assertFalse($f('u', []));
    }

    #[Test]
    public function capture_into_context_always_passes_with_error(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::CaptureIntoContext,
        );

        $result = $f('u', []);

        self::assertIsArray($result);
        self::assertArrayHasKey(FalliblePolicy::DEFAULT_ERROR_KEY, $result);
        self::assertArrayHasKey(FalliblePolicy::DEFAULT_RESULT_KEY, $result);
        self::assertInstanceOf(Result::class, $result[FalliblePolicy::DEFAULT_RESULT_KEY]);
        self::assertTrue($result[FalliblePolicy::DEFAULT_RESULT_KEY]->isErr());
    }

    #[Test]
    public function capture_into_context_with_inject_as_projects_null(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            injectAs: 'user',
            policy: FalliblePolicy::CaptureIntoContext,
        );

        $result = $f('u', []);

        self::assertArrayHasKey('user', $result);
        self::assertNull($result['user']); // mapped to null on failure
    }

    #[Test]
    public function panic_abort_throws_fallible_panic_exception(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('panic trigger'),
            policy: FalliblePolicy::PanicAbort,
        );

        $this->expectException(FalliblePanicException::class);
        $f('u', []);
    }

    #[Test]
    public function fallible_panic_exception_always_propagates(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new FalliblePanicException('abort'),
            policy: FalliblePolicy::RejectSilently,
        );

        $this->expectException(FalliblePanicException::class);
        $f('u', []);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. catchOnly WHITELIST
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function catch_only_whitelisted_caught(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new InvalidArgumentException('caught'),
            catchOnly: [InvalidArgumentException::class],
        );
        self::assertFalse($f('u', []));
    }

    #[Test]
    public function catch_only_non_whitelisted_rethrows(): void
    {
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('not caught'),
            catchOnly: [InvalidArgumentException::class],
        );

        $this->expectException(\RuntimeException::class);
        $f('u', []);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. PURITY / IMPORTANCE
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function try_filter_map_is_always_impure(): void
    {
        self::assertFalse(TryFilterMapFilter::forFilterMap(fn() => 'x')->isPure());
        self::assertFalse(TryFilterMapFilter::forMap(fn() => 'x')->isPure());
    }

    #[Test]
    public function important_false_by_default(): void
    {
        self::assertFalse(TryFilterMapFilter::forFilterMap(fn() => 'x')->important());
        self::assertFalse(TryFilterMapFilter::forMap(fn() => 'x')->important());
    }

    #[Test]
    public function important_true_explicit(): void
    {
        self::assertTrue(TryFilterMapFilter::forFilterMap(fn() => 'x', important: true)->important());
    }

    #[Test]
    public function important_true_in_capture_mode(): void
    {
        self::assertTrue(
            TryFilterMapFilter::forFilterMap(
                fn() => 'x',
                policy: FalliblePolicy::CaptureIntoContext,
            )->important()
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  12. CALLABLE FORMS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function string_function_name_works(): void
    {
        $f = TryFilterMapFilter::forFilterMap('strtoupper');
        self::assertSame(['mp_val' => 'HELLO'], $f('hello', []));
    }

    #[Test]
    public function invokable_object_works(): void
    {
        $invokable = new class {
            public function __invoke($update, $context = []): string { return 'from-invokable'; }
        };

        $f = TryFilterMapFilter::forFilterMap($invokable);
        self::assertSame(['mp_val' => 'from-invokable'], $f('u', []));
    }

    #[Test]
    public function array_callable_works(): void
    {
        $helper = new class {
            public function compute($u): string { return 'computed'; }
        };

        $f = TryFilterMapFilter::forFilterMap([$helper, 'compute']);
        self::assertSame(['mp_val' => 'computed'], $f('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  13. STATE ISOLATION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function update_not_mutated(): void
    {
        $u = ['k' => 'v']; $orig = $u;
        TryFilterMapFilter::forFilterMap(fn() => 'x')($u, []);
        self::assertSame($orig, $u);
    }

    #[Test]
    public function context_not_mutated(): void
    {
        $c = ['ck' => 'cv']; $orig = $c;
        TryFilterMapFilter::forFilterMap(fn() => 'x')([], $c);
        self::assertSame($orig, $c);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  14. CATCHER CONTEXT DELIVERY
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function catcher_receives_error(): void
    {
        $captured = null;
        $f = TryFilterMapFilter::forFilterMap(
            fn() => throw new \RuntimeException('boom'),
            policy: FalliblePolicy::RejectAndReport,
            onError: function ($error) use (&$captured) { $captured = $error; },
        );
        $f('u', []);

        self::assertInstanceOf(\RuntimeException::class, $captured);
    }

    #[Test]
    public function catcher_receives_error_and_update(): void
    {
        $captured = null;
        $f = TryFilterMapFilter::forFilterMap(
            function ($update) { throw new \RuntimeException('boom'); },
            policy: FalliblePolicy::RejectAndReport,
            onError: function ($update, $error) use (&$captured) {
                $captured = ['u' => $update, 'e' => $error];
            },
        );
        $f(['key' => 'val'], []);

        self::assertSame(['key' => 'val'], $captured['u']);
        self::assertInstanceOf(\RuntimeException::class, $captured['e']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  15. LARGE DATA STRESS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function large_associative_array_handled(): void
    {
        $large = [];
        for ($i = 0; $i < 10000; $i++) { $large["k_{$i}"] = $i; }

        $f = TryFilterMapFilter::forFilterMap(fn() => $large);
        $result = $f('u', []);

        self::assertCount(10000, $result);
        self::assertSame(9999, $result['k_9999']);
    }

    #[Test]
    public function large_list_array_handled(): void
    {
        $large = range(1, 10000);
        $f = TryFilterMapFilter::forFilterMap(fn() => $large);
        $result = $f('u', []);

        self::assertSame($large, $result['mpdv']);
    }
}

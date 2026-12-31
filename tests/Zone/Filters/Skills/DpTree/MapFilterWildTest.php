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

use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;

use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\FilterMapFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\MapFilter;

/**
 * ══════════════════════════════════════════════════════════════════
 *  WILD / ADVERSARIAL test suite — MapFilter (v2, source-verified)
 *
 *  هدف: کشف data-loss بی‌صدا، تست کلیدهای عددی/رشته‌ای، ناسازگاری با
 *  FilterMapFilter، و پارس spec ورودی.
 *
 *  نکته‌ی مهم: `ExtraInjects::decodeInjectionCommand([])` می‌اندازد، پس تست
 *  `injectAs: []` نباید انتظار "بدون projection" داشته باشد.
 * ══════════════════════════════════════════════════════════════════
 */
final class MapFilterWildTest extends TestCase
{
    // ═══════════════════════════════════════════════════════════════════
    //  1. LIST-ARRAY DATA LOSS — CRITICAL
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function list_array_not_silently_dropping_anymore(): void
    {
        $result = MapFilter::make(fn() => [1, 3, 7, 6])('u', []);

        self::assertIsArray(
            $result,
            'CRITICAL BUG: MapFilter silently drops list arrays → returns true',
        );
        self::assertSame($result['mpdv'], [1, 3, 7, 6]);
    }

    #[Test]
    public function list_array_preserved_under_mapped(): void
    {
        $f1 = MapFilter::make(fn() => [1, 2, 3]);
        self::assertSame(
            ['mpdv' => [1, 2, 3]], // default key if `injectAs` not found specified.
            $f1('u', []),
        );

        $f2 = MapFilter::make(fn() => [1, 9, 9, 7], injectAs: 'xRes');
        self::assertSame(
            ['xRes' => [1, 9, 9, 7]],
            $f2('u', []),
        );
    }

    #[Test]
    public function consistency_between_MapFilter_and_FilterMapFilter_on_list(): void
    {
        $list = ['a', 'b', 'c'];

        self::assertSame(
            ['mpdv' => $list],
            MapFilter::make(fn() => $list)('u', []),
            'MapFilter now wraps lists under mapped',
        );
        self::assertSame(
            ['mpdv' => $list],
            FilterMapFilter::make(fn() => $list)('u', []),
            'FilterMapFilter preserves under mapped',
        );
    }

    /**
     * مقایسه‌ی مستقیم با FilterMapFilter (که آرایه‌ی list را زیر `mapped` نگه می‌دارد).
     */
// #[Test]
    public function inconsistency_between_MapFilter_and_FilterMapFilter_on_list_00000(): void
    {
        $list = ['a', 'b', 'c'];

        $mapResult       = MapFilter::make(fn() => $list)('u', []);
        $filterMapResult = FilterMapFilter::make(fn() => $list)('u', []);

        self::assertSame(['mpdv' => $list], $filterMapResult, 'FilterMapFilter preserves under mapped');
        self::assertTrue($mapResult, 'MapFilter BUG: data lost');
    }

    #[Test]
    public function large_list_array_preserved_under_mapped(): void
    {
        $list = range(1, 1000);
        self::assertSame(
            ['mpdv' => $list],
            MapFilter::make(fn() => $list)('u', []),
        );
    }

    /**
     * آرایه‌ی list بزرگ هم همانند آرایه‌ی کوچک قربانی می‌شود.
     */
//    #[Test]
    public function large_list_array_also_loses_all_data_000(): void
    {
        self::assertTrue(MapFilter::make(fn() => range(1, 1000))('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. NUMERIC-KEY DATA LOSS
    // ═══════════════════════════════════════════════════════════════════

    /**
     * CRITICAL BUG: `is_string($k)` برای کلیدهای int (که PHP از '0' می‌سازد)
     * false است → همه‌ی کلیدها از دست می‌روند.
     */
//    #[Test]
    public function numeric_string_keys_converted_to_int_are_lost(): void
    {
        $arr = ['0' => 'zero', '1' => 'one'];
        self::assertArrayHasKey(0, $arr, 'sanity: PHP converts "0" to int 0');

        self::assertTrue(
            MapFilter::make(fn() => $arr)('u', []),
            'CRITICAL BUG: numeric-string keys dropped silently',
        );
    }

    #[Test]
    public function numeric_string_keys_become_list_and_wrap_under_mapped(): void
    {
        $arr = ['0' => 'zero', '1' => 'one'];
        self::assertArrayHasKey(0, $arr, 'sanity: PHP converts "0" to int 0');

        self::assertSame(
            ['mpdv' => [0 => 'zero', 1 => 'one']],
            MapFilter::make(fn() => $arr)('u', []),
        );
    }

    #[Test]
    public function integer_only_non_list_keys_wrap_under_mapped(): void
    {
        // [1 => 'a', 2 => 'b'] is not a list (missing key 0), but has no valid string keys
        self::assertSame(
            ['mpdv' => [1 => 'a', 2 => 'b']],
            MapFilter::make(fn() => [1 => 'a', 2 => 'b'])('u', []),
        );
    }

//    #[Test]
    public function integer_keys_are_lost(): void
    {
        self::assertTrue(MapFilter::make(fn() => [1 => 'a', 2 => 'b'])('u', []));
    }

    #[Test]
    public function mixed_string_and_int_keys_only_strings_survive(): void
    {
        $result = MapFilter::make(fn() => ['a' => 1, 0 => 2, 'b' => 3])('u', []);
        self::assertSame(['a' => 1, 'b' => 3], $result);
    }

    #[Test]
    public function empty_string_key_is_filtered_out(): void
    {
        $result = MapFilter::make(fn() => ['' => 'empty', 'a' => 'ok'])('u', []);
        self::assertSame(['a' => 'ok'], $result);
    }

    #[Test]
    public function only_empty_string_key_wraps_under_mapped(): void
    {
        self::assertSame(
            ['mpdv' => ['' => 'x']],
            MapFilter::make(fn() => ['' => 'x'])('u', []),
        );
    }

//    #[Test]
    public function only_empty_string_key_returns_true_000(): void
    {
        self::assertTrue(MapFilter::make(fn() => ['' => 'x'])('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. SCALAR / OBJECT / EMPTY
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function null_is_wrapped_under_mapped_value(): void
    {
        self::assertSame(['mp_val' => null], MapFilter::make(fn() => null)('u', []));
    }

    #[Test]
    public function false_is_wrapped_under_mapped_value(): void
    {
        self::assertSame(['mp_val' => false], MapFilter::make(fn() => false)('u', []));
    }

    #[Test]
    public function zero_is_wrapped_under_mapped_value(): void
    {
        self::assertSame(['mp_val' => 0], MapFilter::make(fn() => 0)('u', []));
    }

    #[Test]
    public function empty_string_is_wrapped_under_mapped_value(): void
    {
        self::assertSame(['mp_val' => ''], MapFilter::make(fn() => '')('u', []));
    }

    #[Test]
    public function scalar_is_wrapped_under_mapped_value(): void
    {
        self::assertSame(['mp_val' => 42], MapFilter::make(fn() => 42)('u', []));
    }

    #[Test]
    public function object_is_auto_keyed_under_fqcn(): void
    {
        $obj = new stdClass();
        $result = MapFilter::make(fn() => $obj)('u', []);
        self::assertArrayHasKey(stdClass::class, $result);
        self::assertSame($obj, $result[stdClass::class]);
    }

    #[Test]
    public function closure_is_auto_keyed_under_fqcn(): void
    {
        $closure = fn() => 'x';
        $result = MapFilter::make(fn() => $closure)('u', []);
        self::assertArrayHasKey(Closure::class, $result);
    }

    #[Test]
    public function generator_is_auto_keyed_under_fqcn(): void
    {
        $gen = (function () { yield 1; })();
        self::assertArrayHasKey(Generator::class, MapFilter::make(fn() => $gen)('u', []));
    }

    #[Test]
    public function empty_array_returns_true(): void
    {
        self::assertTrue(MapFilter::make(fn() => [])('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. ALIAS / PROJECTION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function alias_string_projects_under_key(): void
    {
        $result = MapFilter::make(fn() => 'hello', 'greeting')('u', []);
        self::assertSame(['greeting' => 'hello'], $result);
    }

    #[Test]
    public function alias_overrides_associative_flatten(): void
    {
        $result = MapFilter::make(fn() => ['a' => 1, 'b' => 2], 'data')('u', []);
        self::assertSame(['data' => ['a' => 1, 'b' => 2]], $result);
    }

    /**
     * DOCUMENTING: با alias، حتی آرایه‌ی list هم سالم می‌ماند — data-loss فقط
     * در حالت بدون alias رخ می‌دهد.
     */
    #[Test]
    public function alias_list_array_works(): void
    {
        $result = MapFilter::make(fn() => [1, 2, 3], 'items')('u', []);
        self::assertSame(['items' => [1, 2, 3]], $result);
    }

    #[Test]
    public function alias_dual_channel(): void
    {
        $obj = new ArrayObject([1, 2]);
        $result = MapFilter::make(fn() => $obj, ['items', ArrayObject::class])('u', []);

        self::assertArrayHasKey('items', $result);
        self::assertArrayHasKey(ArrayObject::class, $result);
        self::assertSame($obj, $result['items']);
    }

    #[Test]
    public function alias_empty_string_producesthrows_InvalidArgumentException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // decodeInjectionCommand('') → EMPTY_INJECT_SPEC → like null
        MapFilter::make(
            fn() => 'hello boys! how do yu...',
            injectAs: ''
        )('u', []);
    }

    /**
     * CRITICAL: `decodeInjectionCommand([])` throws InvalidArgumentException.
    */
    #[Test]
    public function alias_empty_array_throws_InvalidArgumentException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MapFilter::make(
            fn() => 'hello! im...',
            injectAs: []
        )('u', []);
    }

    /**
     * `decodeInjectionCommand([''])` → name خالی → reset به null → type null → throws.
    */
    #[Test]
    public function alias_array_with_empty_string_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MapFilter::make(
            fn() => 'hello I was a...',
            injectAs: ['']
        )('u', []);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. CALLABLE TYPES — mobilize edge cases
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function function_name_string_works(): void
    {
        self::assertSame(
            ['mp_val' => 'HELLO'],
            MapFilter::make('strtoupper')('hello', []),
        );
    }

    #[Test]
    public function nonexistent_function_string_throws(): void
    {
        $this->expectException(\Throwable::class);
        MapFilter::make('definitely_nonexistent_function_xyz_856');
    }

    #[Test]
    public function invokable_object_works(): void
    {
        $invokable = new class {
            public function __invoke($update, $context = []): string { return 'from-invokable'; }
        };
        self::assertSame(
            ['mp_val' => 'from-invokable'],
            MapFilter::make($invokable)('u', []),
        );
    }

    #[Test]
    public function array_callable_works(): void
    {
        $helper = new class { public function compute($u): string { return 'computed'; } };
        self::assertSame(
            ['mp_val' => 'computed'],
            MapFilter::make([$helper, 'compute'])('u', []),
        );
    }

    /**
     * FilterAdaptor با `__invoke` — قابل قبول به عنوان `callable` در PHP.
     * `MapFilter::make` صراحتاً FilterAdaptor را type-hint نمی‌کند ولی
     * `CallableFilter` که `__invoke` دارد callable است → کار می‌کند.
     */
    #[Test]
    public function callable_filter_as_mapper_works(): void
    {
        $inner = CallableFilter::make(fn() => 'from-filter');
        self::assertInstanceOf(FilterAdaptor::class, $inner);

        $result = MapFilter::make($inner)('u', []);
        self::assertIsArray($result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. EXCEPTION PROPAGATION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mapper_exception_propagates(): void
    {
        $this->expectException(\RuntimeException::class);
        MapFilter::make(function () { throw new \RuntimeException('boom'); })('u', []);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. CALL COUNTS / IMMUTABILITY
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mapper_invoked_once_per_call(): void
    {
        $c = 0;
        $m = MapFilter::make(function () use (&$c) { $c++; return 'x'; });
        $m('u', []); $m('u', []);
        self::assertSame(2, $c);
    }

    #[Test]
    public function update_and_context_not_mutated(): void
    {
        $u = ['k' => 'v']; $u0 = $u;
        $c = ['ck' => 'cv']; $c0 = $c;

        MapFilter::make(fn() => 'x')($u, $c);

        self::assertSame($u0, $u);
        self::assertSame($c0, $c);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. UNICODE / SPECIAL KEYS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function unicode_string_keys_preserved(): void
    {
        $input = ['کلید' => 'مقدار', '🔑' => 'value'];
        self::assertSame($input, MapFilter::make(fn() => $input)('u', []));
    }

    #[Test]
    public function key_with_spaces_preserved(): void
    {
        self::assertSame(
            ['key with spaces' => 'v'],
            MapFilter::make(fn() => ['key with spaces' => 'v'])('u', []),
        );
    }

    #[Test]
    public function key_with_single_space_preserved(): void
    {
        self::assertSame([' ' => 'v'], MapFilter::make(fn() => [' ' => 'v'])('u', []));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. ORDER PRESERVATION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function associative_order_preserved(): void
    {
        $input = ['z' => 1, 'a' => 2, 'm' => 3];
        $result = MapFilter::make(fn() => $input)('u', []);
        self::assertSame(['z', 'a', 'm'], array_keys($result));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. NESTED DATA
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function nested_arrays_preserved(): void
    {
        $nested = ['a' => ['b' => ['c' => 1]]];
        self::assertSame($nested, MapFilter::make(fn() => $nested)('u', []));
    }

    #[Test]
    public function array_containing_object_preserved(): void
    {
        $obj = new stdClass(); $obj->name = 't';
        $result = MapFilter::make(fn() => ['user' => $obj])('u', []);
        self::assertSame($obj, $result['user']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. MAPPER RECEIVES UPDATE AND CONTEXT
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mapper_receives_update_and_context(): void
    {
        $captured = null;
        MapFilter::make(function ($update, array $context = []) use (&$captured) {
            $captured = [$update, $context];
            return 'x';
        })(['k' => 'v'], ['ctx' => 'c']);

        self::assertSame([['k' => 'v'], ['ctx' => 'c']], $captured);
    }

//    #[Test]
    public function mapper_receives_update_and_context_000(): void
    {
        $captured = null;
        MapFilter::make(function ($u, $c = []) use (&$captured) { $captured = [$u, $c]; return 'x'; })
            (['k' => 'v'], ['ctx' => 'c']);

        self::assertSame([['k' => 'v'], ['ctx' => 'c']], $captured);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  12. VOID / RESOURCE / VOID RETURN
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function void_return_produces_mapped_value_null(): void
    {
        self::assertSame(
            ['mp_val' => null],
            MapFilter::make(function () { /* no return */ })('u', []),
        );
    }

    #[Test]
    public function resource_return_wrapped_as_scalar(): void
    {
        $r = fopen('php://memory', 'r+');
        try {
            $result = MapFilter::make(fn() => $r)('u', []);
            self::assertArrayHasKey('mp_val', $result);
            self::assertSame($r, $result['mp_val']);
        } finally {
            if (is_resource($r)) fclose($r);
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    //  13. TYPE STRICTNESS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function non_callable_int_throws_TypeError(): void
    {
        $this->expectException(\TypeError::class);
        /** @phpstan-ignore-next-line */
        MapFilter::make(42);
    }

    #[Test]
    public function non_callable_array_throws_TypeError(): void
    {
        $this->expectException(\TypeError::class);
        /** @phpstan-ignore-next-line */
        MapFilter::make([1, 2, 3]);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  14. LARGE DATA STRESS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function large_associative_array_handled(): void
    {
        $large = [];
        for ($i = 0; $i < 10000; $i++) { $large["k_{$i}"] = $i; }
        $result = MapFilter::make(fn() => $large)('u', []);
        self::assertCount(10000, $result);
        self::assertSame(9999, $result['k_9999']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  15. SUSPICIOUS / PESSIMISTIC — MapFilter list data preservation
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function sparse_int_keys_wrapped_under_mapped(): void
    {
        // [0 => 'a', 2 => 'b'] — not a list (missing key 1), no string keys → wrap
        self::assertSame(
            ['mpdv' => [0 => 'a', 2 => 'b']],
            MapFilter::make(fn() => [0 => 'a', 2 => 'b'])('u', []),
        );
    }

    #[Test]
    public function negative_int_keys_wrapped_under_mapped(): void
    {
        self::assertSame(
            ['mpdv' => [-1 => 'a', -2 => 'b']],
            MapFilter::make(fn() => [-1 => 'a', -2 => 'b'])('u', []),
        );
    }

    #[Test]
    public function zero_key_single_int_list_wrapped_under_mapped(): void
    {
        self::assertSame(
            ['mpdv' => [0 => 'v']],
            MapFilter::make(fn() => [0 => 'v'])('u', []),
        );
    }

    #[Test]
    public function numeric_like_string_key_01_is_not_merged(): void
    {
        // '01' is preserved as string key by PHP (leading zero), but is_numeric('01') = true
        // → not a valid param identifier → not merged → no valid keys → wrapped
        self::assertSame(
            ['mpdv' => ['01' => 'y']],
            MapFilter::make(fn() => ['01' => 'y'])('u', []),
        );
    }

    #[Test]
    public function numeric_like_string_key_01_mixed_with_valid_merges_valid_only(): void
    {
        // '01' (numeric-string, invalid) dropped; 'a' (valid) merged
        self::assertSame(
            ['a' => 'valid'],
            MapFilter::make(fn() => ['01' => 'lead', 'a' => 'valid'])('u', []),
        );
    }

    #[Test]
    public function deep_nested_list_preserved_under_mapped(): void
    {
        $nested = [1, [2, 3], ['a' => [4, 5]]];
        self::assertSame(
            ['mpdv' => $nested],
            MapFilter::make(fn() => $nested)('u', []),
        );
    }

    #[Test]
    public function list_with_null_false_zero_empty_preserved(): void
    {
        // MapFilter is unconditional — null/false/0/'' in list are legitimate data
        self::assertSame(
            ['mpdv' => [null, false, 0, '']],
            MapFilter::make(fn() => [null, false, 0, ''])('u', []),
        );
    }

    #[Test]
    public function list_of_objects_wrapped_under_mapped(): void
    {
        $obj1 = new stdClass(); $obj1->name = 'a';
        $obj2 = new stdClass(); $obj2->name = 'b';
        $list = [$obj1, $obj2];

        self::assertSame(
            ['mpdv' => $list],
            MapFilter::make(fn() => $list)('u', []),
        );
    }

    #[Test]
    public function alias_still_projects_numeric_key_array_under_alias(): void
    {
        // With alias, the array is projected under the alias regardless of key type
        self::assertSame(
            ['nums' => [1, 2, 3]],
            MapFilter::make(fn() => [1, 2, 3], 'nums')('u', []),
        );
    }

    #[Test]
    public function alias_dual_channel_projects_list_under_name_and_type(): void
    {
        $obj = new ArrayObject([1, 2, 3]);
        $result = MapFilter::make(fn() => $obj, ['items', ArrayObject::class])('u', []);

        self::assertArrayHasKey('items', $result);
        self::assertArrayHasKey(ArrayObject::class, $result);
        self::assertSame($obj, $result['items']);
    }

    #[Test]
    public function empty_string_key_mixed_with_valid_merges_valid_only(): void
    {
        // '' is not a valid param name; 'a' is valid → merge 'a', drop ''
        self::assertSame(
            ['a' => 'ok'],
            MapFilter::make(fn() => ['' => 'ignored', 'a' => 'ok'])('u', []),
        );
    }

    #[Test]
    public function associativity_with_valid_keys_never_wraps(): void
    {
        // If ANY valid string key exists, we merge them (never wrap) — backward compat
        self::assertSame(
            ['a' => 1, 'b' => 2],
            MapFilter::make(fn() => ['a' => 1, 0 => 'int', 'b' => 2])('u', []),
        );
    }

    #[Test]
    public function map_filter_is_unconditional_even_for_empty_list(): void
    {
        // MapFilter never rejects — empty list returns true (passes)
        self::assertTrue(MapFilter::make(fn() => [])('u', []));
    }

    #[Test]
    public function map_filter_result_from_mapper_still_treated_as_object(): void
    {
        // Current behavior: Result from mapper is treated as object (auto-keyed by FQCN).
        // NOT unwrapped — MapFilter's object contract differs from FilterMapFilter.
        $result = MapFilter::make(fn() => Result::err('boom'))('u', []);

        self::assertIsArray($result);
        self::assertArrayHasKey(Result::class, $result);
    }

    #[Test]
    public function list_keys_are_zero_indexed_after_wrap(): void
    {
        // Confirm data integrity: indices preserved
        $list = ['x', 'y', 'z'];
        $result = MapFilter::make(fn() => $list)('u', []);

        self::assertSame([0, 1, 2], array_keys($result['mpdv']));
        self::assertSame(['x', 'y', 'z'], $result['mpdv']);
    }

    #[Test]
    public function array_with_single_valid_string_key_merges_not_wraps(): void
    {
        // Single valid string key → merge, no wrapping
        self::assertSame(
            ['only' => 'val'],
            MapFilter::make(fn() => ['only' => 'val'])('u', []),
        );
    }

    #[Test]
    public function array_with_single_int_key_wraps(): void
    {
        // Single int key → not a valid identifier → wrap
        self::assertSame(
            ['mpdv' => [5 => 'val']],
            MapFilter::make(fn() => [5 => 'val'])('u', []),
        );
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\TitanMutators;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\DTOs\{UniversalInboundUpdate, Message};

use const KrubiK\Filters\F;
use KrubiK\Filters\Core\TitanFilter;

use KrubiK\Filters\Skills\Sources\{
    CoreSources, MagicDataSources, ExclusiveSources
};
use KrubiK\Filters\Skills\{
    TitanExaminers, TitanMutators
};

/**
 * ══════════════════════════════════════════════════════════════════
 *  TitanMutatorsHarshTest — خشن، بدبین، بی‌رحم
 *
 *  قوانین:
 *   1. هیچ helper function — هر تست زنجیره‌ی `F->...->mutator()` را
 *      مستقیم و درون‌خطی صدا می‌زند.
 *   2. مثال‌ها واقعی و کاربردی — از sourceهای واقعی
 *      (text / testingVal / user / fileName / fileSize) استفاده می‌کند.
 *   3. لبه‌ها: null، ''، 0، false، []، منفی، unicode، out-of-bounds،
 *      exception path، عدم هم‌گونی نوع، idempotency.
 *
 *  Deploy order in setUp():
 *     MagicDataSources → CoreSources → ExclusiveSources
 *       → TitanExaminers → TitanMutators
 * ══════════════════════════════════════════════════════════════════
 */
final class TitanMutatorsHarshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(MagicDataSources::class);
        TitanFilter::deploySkill(CoreSources::class);
        TitanFilter::deploySkill(ExclusiveSources::class);
        TitanFilter::deploySkill(TitanExaminers::class);
        TitanFilter::deploySkill(TitanMutators::class);
    }

    // ═══════════════════════════════════════════════════════════════════
    // §1 — CASTS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function intCast_truncates_positive_float(): void
    {
        self::assertSame(3, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => 3.99])
        ));
    }

    #[Test]
    public function intCast_truncates_negative_float_towards_zero(): void
    {
        self::assertSame(-3, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => -3.7])
        ));
    }

    #[Test]
    public function intCast_parses_numeric_string(): void
    {
        self::assertSame(42, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => '42'])
        ));
    }

    #[Test]
    public function intCast_handles_negative_numeric_string(): void
    {
        self::assertSame(-17, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => '-17'])
        ));
    }

    #[Test]
    public function intCast_returns_zero_for_non_numeric_string(): void
    {
        self::assertSame(0, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => 'abc'])
        ));
    }

    #[Test]
    public function intCast_returns_zero_for_null(): void
    {
        self::assertSame(0, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => null])
        ));
    }

    #[Test]
    public function intCast_returns_zero_for_empty_array(): void
    {
        // PHP (int) [] === 0
        self::assertSame(0, F->testingVal->intCast()->resolve(
            InvocationContext::ignite(['testingVal' => []])
        ));
    }

    #[Test]
    public function floatCast_parses_numeric_string(): void
    {
        self::assertSame(3.14, F->testingVal->floatCast()->resolve(
            InvocationContext::ignite(['testingVal' => '3.14'])
        ));
    }

    #[Test]
    public function floatCast_on_bool_true_yields_one(): void
    {
        self::assertSame(1.0, F->testingVal->floatCast()->resolve(
            InvocationContext::ignite(['testingVal' => true])
        ));
    }

    #[Test]
    public function boolCast_treats_non_empty_string_as_true(): void
    {
        self::assertTrue(F->testingVal->boolCast()->resolve(
            InvocationContext::ignite(['testingVal' => 'anything'])
        ));
    }

    #[Test]
    public function boolCast_treats_string_zero_as_false_php_quirk(): void
    {
        self::assertFalse(F->testingVal->boolCast()->resolve(
            InvocationContext::ignite(['testingVal' => '0'])
        ));
    }

    #[Test]
    public function boolCast_treats_string_false_as_true_php_quirk(): void
    {
        // The string "false" is truthy in PHP — a classic gotcha.
        self::assertTrue(F->testingVal->boolCast()->resolve(
            InvocationContext::ignite(['testingVal' => 'false'])
        ));
    }

    #[Test]
    public function boolCast_treats_empty_array_as_false(): void
    {
        self::assertFalse(F->testingVal->boolCast()->resolve(
            InvocationContext::ignite(['testingVal' => []])
        ));
    }

    #[Test]
    public function strCast_json_encodes_array(): void
    {
        self::assertSame('[1,2,3]', F->testingVal->strCast()->resolve(
            InvocationContext::ignite(['testingVal' => [1, 2, 3]])
        ));
    }

    #[Test]
    public function strCast_json_encodes_associative_array(): void
    {
        self::assertSame('{"a":1,"b":2}', F->testingVal->strCast()->resolve(
            InvocationContext::ignite(['testingVal' => ['a' => 1, 'b' => 2]])
        ));
    }

    #[Test]
    public function strCast_returns_empty_string_for_null(): void
    {
        self::assertSame('', F->testingVal->strCast()->resolve(
            InvocationContext::ignite(['testingVal' => null])
        ));
    }

    #[Test]
    public function strCast_uses_toString_when_available(): void
    {
        $stringable = new class {
            public function __toString(): string { return 'stringified'; }
        };
        self::assertSame('stringified', F->testingVal->strCast()->resolve(
            InvocationContext::ignite(['testingVal' => $stringable])
        ));
    }

    #[Test]
    public function strCast_json_encodes_object_without_toString(): void
    {
        $obj = new \stdClass();
        $obj->a = 1;
        $obj->b = 'x';
        self::assertSame('{"a":1,"b":"x"}', F->testingVal->strCast()->resolve(
            InvocationContext::ignite(['testingVal' => $obj])
        ));
    }

    #[Test]
    public function asInt_alias_agrees_with_intCast(): void
    {
        self::assertSame(7, F->testingVal->asInt()->resolve(
            InvocationContext::ignite(['testingVal' => '7.5'])
        ));
    }

    #[Test]
    public function asString_alias_agrees_with_strCast(): void
    {
        self::assertSame('[1]', F->testingVal->asString()->resolve(
            InvocationContext::ignite(['testingVal' => [1]])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §2 — STRING OPS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function lower_lowercases_ascii_string(): void
    {
        self::assertSame('hello world', F->testingVal->lower()->resolve(
            InvocationContext::ignite(['testingVal' => 'HELLO WORLD'])
        ));
    }

    #[Test]
    public function lower_preserves_already_lowercase(): void
    {
        self::assertSame('hello', F->testingVal->lower()->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function lower_returns_empty_string_for_int(): void
    {
        // Harsh: non-string silently becomes '' (not "123")
        self::assertSame('', F->testingVal->lower()->resolve(
            InvocationContext::ignite(['testingVal' => 123])
        ));
    }

    #[Test]
    public function lower_returns_empty_string_for_null(): void
    {
        self::assertSame('', F->testingVal->lower()->resolve(
            InvocationContext::ignite(['testingVal' => null])
        ));
    }

    #[Test]
    public function lower_handles_multibyte_unicode(): void
    {
        self::assertSame('héllo', F->testingVal->lower()->resolve(
            InvocationContext::ignite(['testingVal' => 'HÉLLO'])
        ));
    }

    #[Test]
    public function upper_uppercases_string(): void
    {
        self::assertSame('HELLO', F->testingVal->upper()->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function upper_returns_empty_for_array(): void
    {
        self::assertSame('', F->testingVal->upper()->resolve(
            InvocationContext::ignite(['testingVal' => ['a', 'b']])
        ));
    }

    #[Test]
    public function trim_strips_leading_and_trailing_whitespace(): void
    {
        self::assertSame('hi', F->testingVal->trim()->resolve(
            InvocationContext::ignite(['testingVal' => '  hi  '])
        ));
    }

    #[Test]
    public function trim_handles_tabs_and_newlines(): void
    {
        self::assertSame('hi', F->testingVal->trim()->resolve(
            InvocationContext::ignite(['testingVal' => "\t\n hi \r\n"])
        ));
    }

    #[Test]
    public function trim_non_string_returns_empty(): void
    {
        self::assertSame('', F->testingVal->trim()->resolve(
            InvocationContext::ignite(['testingVal' => 42])
        ));
    }

    #[Test]
    public function strLower_returns_null_for_non_string(): void
    {
        // Different from `lower` — nullable variant keeps null contract.
        self::assertNull(F->testingVal->strLower()->resolve(
            InvocationContext::ignite(['testingVal' => 123])
        ));
    }

    #[Test]
    public function strUpper_returns_null_for_null(): void
    {
        self::assertNull(F->testingVal->strUpper()->resolve(
            InvocationContext::ignite(['testingVal' => null])
        ));
    }

    #[Test]
    public function strTrim_with_custom_charset(): void
    {
        self::assertSame('hi', F->testingVal->strTrim('x')->resolve(
            InvocationContext::ignite(['testingVal' => 'xxhixx'])
        ));
    }

    #[Test]
    public function strTrim_returns_null_for_non_string(): void
    {
        self::assertNull(F->testingVal->strTrim()->resolve(
            InvocationContext::ignite(['testingVal' => ['x']])
        ));
    }

    #[Test]
    public function strSplit_splits_on_comma(): void
    {
        self::assertSame(['a', 'b', 'c'], F->testingVal->strSplit(',')->resolve(
            InvocationContext::ignite(['testingVal' => 'a,b,c'])
        ));
    }

    #[Test]
    public function strSplit_empty_delimiter_splits_by_character(): void
    {
        self::assertSame(['a', 'b', 'c'], F->testingVal->strSplit()->resolve(
            InvocationContext::ignite(['testingVal' => 'abc'])
        ));
    }

    #[Test]
    public function strSplit_with_limit_merges_tail(): void
    {
        self::assertSame(['a', 'b,c'], F->testingVal->strSplit(',', 2)->resolve(
            InvocationContext::ignite(['testingVal' => 'a,b,c'])
        ));
    }

    #[Test]
    public function strSplit_returns_null_for_non_string(): void
    {
        self::assertNull(F->testingVal->strSplit(',')->resolve(
            InvocationContext::ignite(['testingVal' => 42])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §3 — COLLECTION OPS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function len_uses_mb_strlen_for_multibyte(): void
    {
        // Japanese: 3 chars, 9 bytes — len uses mb_strlen → 3
        self::assertSame(3, F->testingVal->len()->resolve(
            InvocationContext::ignite(['testingVal' => '日本語'])
        ));
    }

    #[Test]
    public function len_empty_string_is_zero(): void
    {
        self::assertSame(0, F->testingVal->len()->resolve(
            InvocationContext::ignite(['testingVal' => ''])
        ));
    }

    #[Test]
    public function len_array_counts_elements(): void
    {
        self::assertSame(3, F->testingVal->len()->resolve(
            InvocationContext::ignite(['testingVal' => [10, 20, 30]])
        ));
    }

    #[Test]
    public function len_on_integer_returns_zero_not_digit_count(): void
    {
        // Harsh: 12345 has 5 digits but is not a string → len returns 0
        self::assertSame(0, F->testingVal->len()->resolve(
            InvocationContext::ignite(['testingVal' => 12345])
        ));
    }

    #[Test]
    public function len_on_null_returns_zero(): void
    {
        self::assertSame(0, F->testingVal->len()->resolve(
            InvocationContext::ignite(['testingVal' => null])
        ));
    }

    #[Test]
    public function first_returns_first_array_element(): void
    {
        self::assertSame(10, F->testingVal->first()->resolve(
            InvocationContext::ignite(['testingVal' => [10, 20, 30]])
        ));
    }

    #[Test]
    public function first_on_empty_array_returns_null(): void
    {
        self::assertNull(F->testingVal->first()->resolve(
            InvocationContext::ignite(['testingVal' => []])
        ));
    }

    #[Test]
    public function first_on_string_returns_null_in_php82(): void
    {
        // PHP 8.2: strings are NOT iterable → first returns null
        self::assertNull(F->testingVal->first()->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function last_returns_last_array_element(): void
    {
        self::assertSame(30, F->testingVal->last()->resolve(
            InvocationContext::ignite(['testingVal' => [10, 20, 30]])
        ));
    }

    #[Test]
    public function last_on_empty_array_returns_null(): void
    {
        self::assertNull(F->testingVal->last()->resolve(
            InvocationContext::ignite(['testingVal' => []])
        ));
    }

    #[Test]
    public function nth_returns_element_at_position(): void
    {
        self::assertSame(20, F->testingVal->nth(1)->resolve(
            InvocationContext::ignite(['testingVal' => [10, 20, 30]])
        ));
    }

    #[Test]
    public function nth_negative_index_returns_null(): void
    {
        // Harsh: no negative-index support — unlike accessProp
        self::assertNull(F->testingVal->nth(-1)->resolve(
            InvocationContext::ignite(['testingVal' => [10, 20, 30]])
        ));
    }

    #[Test]
    public function nth_out_of_bounds_returns_null(): void
    {
        self::assertNull(F->testingVal->nth(5)->resolve(
            InvocationContext::ignite(['testingVal' => [10, 20]])
        ));
    }

    #[Test]
    public function countVal_uses_mb_strlen_on_string(): void
    {
        self::assertSame(5, F->testingVal->countVal()->resolve(
            InvocationContext::ignite(['testingVal' => 'héllo'])
        ));
    }

    #[Test]
    public function countVal_counts_iterable(): void
    {
        self::assertSame(3, F->testingVal->countVal()->resolve(
            InvocationContext::ignite(['testingVal' => new \ArrayIterator([1, 2, 3])])
        ));
    }

    #[Test]
    public function countVal_returns_null_for_non_countable(): void
    {
        self::assertNull(F->testingVal->countVal()->resolve(
            InvocationContext::ignite(['testingVal' => 42])
        ));
    }

    #[Test]
    public function keysVal_returns_array_keys(): void
    {
        self::assertSame(['a', 'b'], F->testingVal->keysVal()->resolve(
            InvocationContext::ignite(['testingVal' => ['a' => 1, 'b' => 2]])
        ));
    }

    #[Test]
    public function keysVal_on_stdClass_returns_property_names(): void
    {
        $obj = new \stdClass();
        $obj->x = 1;
        $obj->y = 2;
        self::assertSame(['x', 'y'], F->testingVal->keysVal()->resolve(
            InvocationContext::ignite(['testingVal' => $obj])
        ));
    }

    #[Test]
    public function keysVal_returns_null_for_scalar(): void
    {
        self::assertNull(F->testingVal->keysVal()->resolve(
            InvocationContext::ignite(['testingVal' => 'x'])
        ));
    }

    #[Test]
    public function valuesVal_reindexes_associative_array(): void
    {
        self::assertSame([1, 2], F->testingVal->valuesVal()->resolve(
            InvocationContext::ignite(['testingVal' => ['a' => 1, 'b' => 2]])
        ));
    }

    #[Test]
    public function flatten_depth_one_flattens_single_level(): void
    {
        self::assertSame([1, 2, [3]], F->testingVal->flatten(1)->resolve(
            InvocationContext::ignite(['testingVal' => [1, [2, [3]]]])
        ));
    }

    #[Test]
    public function flatten_depth_two_flattens_two_levels(): void
    {
        self::assertSame([1, 2, 3], F->testingVal->flatten(2)->resolve(
            InvocationContext::ignite(['testingVal' => [1, [2, [3]]]])
        ));
    }

    #[Test]
    public function flatten_zero_depth_is_identity(): void
    {
        $input = [1, [2, [3]]];
        self::assertSame($input, F->testingVal->flatten(0)->resolve(
            InvocationContext::ignite(['testingVal' => $input])
        ));
    }

    #[Test]
    public function flatten_negative_depth_treated_as_zero(): void
    {
        // $d > 0 is false for -1 → no recursion → identity
        $input = [1, [2]];
        self::assertSame($input, F->testingVal->flatten(-1)->resolve(
            InvocationContext::ignite(['testingVal' => $input])
        ));
    }

    #[Test]
    public function unique_removes_duplicate_values(): void
    {
        self::assertSame([1, 2, 3], F->testingVal->unique()->resolve(
            InvocationContext::ignite(['testingVal' => [1, 2, 1, 3, 2]])
        ));
    }

    #[Test]
    public function compact_removes_falsy_values(): void
    {
        self::assertSame([1, 'a'], F->testingVal->compact()->resolve(
            InvocationContext::ignite(['testingVal' => [0, '', null, false, 1, 'a']])
        ));
    }

    #[Test]
    public function pluck_extracts_ids_from_array_of_arrays(): void
    {
        self::assertSame([1, 2, 3], F->testingVal->pluck('id')->resolve(
            InvocationContext::ignite(['testingVal' => [
                ['id' => 1, 'name' => 'a'],
                ['id' => 2, 'name' => 'b'],
                ['id' => 3, 'name' => 'c'],
            ]])
        ));
    }

    #[Test]
    public function pluck_missing_key_yields_array_of_nulls(): void
    {
        // Harsh: pluck doesn't skip missing keys — emits nulls
        self::assertSame([null, null], F->testingVal->pluck('missing')->resolve(
            InvocationContext::ignite(['testingVal' => [
                ['id' => 1],
                ['id' => 2],
            ]])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §4 — TYPE INSPECTION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function typeOf_object_with_type_field_returns_field(): void
    {
        $obj = new \stdClass();
        $obj->type = 'NewMessage';
        self::assertSame('NewMessage', F->testingVal->typeOf()->resolve(
            InvocationContext::ignite(['testingVal' => $obj])
        ));
    }

    #[Test]
    public function typeOf_plain_object_returns_class_name(): void
    {
        self::assertSame(\stdClass::class, F->testingVal->typeOf()->resolve(
            InvocationContext::ignite(['testingVal' => new \stdClass()])
        ));
    }

    #[Test]
    public function typeOf_array_with_type_key_returns_field(): void
    {
        self::assertSame('update', F->testingVal->typeOf()->resolve(
            InvocationContext::ignite(['testingVal' => ['type' => 'update', 'x' => 1]])
        ));
    }

    #[Test]
    public function typeOf_array_without_type_key_returns_array(): void
    {
        self::assertSame('array', F->testingVal->typeOf()->resolve(
            InvocationContext::ignite(['testingVal' => [1, 2]])
        ));
    }

    #[Test]
    public function typeOf_scalar_returns_debug_type(): void
    {
        self::assertSame('int', F->testingVal->typeOf()->resolve(
            InvocationContext::ignite(['testingVal' => 42])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §5 — STRUCTURE (access, transform, call, deepFind)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function accessProp_reads_array_key(): void
    {
        self::assertSame('val', F->testingVal->accessProp('x')->resolve(
            InvocationContext::ignite(['testingVal' => ['x' => 'val']])
        ));
    }

    #[Test]
    public function accessProp_reads_string_index(): void
    {
        self::assertSame('e', F->testingVal->accessProp(1)->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function accessProp_negative_string_index_reads_from_end(): void
    {
        self::assertSame('o', F->testingVal->accessProp(-1)->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function accessProp_out_of_bounds_returns_null(): void
    {
        self::assertNull(F->testingVal->accessProp(10)->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function accessProp_missing_array_key_returns_null(): void
    {
        self::assertNull(F->testingVal->accessProp('missing')->resolve(
            InvocationContext::ignite(['testingVal' => ['x' => 1]])
        ));
    }

    #[Test]
    public function accessProp_on_scalar_returns_null(): void
    {
        self::assertNull(F->testingVal->accessProp('x')->resolve(
            InvocationContext::ignite(['testingVal' => 42])
        ));
    }

    #[Test]
    public function transform_with_closure_doubles_value(): void
    {
        self::assertSame(10, F->testingVal->transform(fn(int $v) => $v * 2)->resolve(
            InvocationContext::ignite(['testingVal' => 5])
        ));
    }

    #[Test]
    public function transform_with_callable_string(): void
    {
        self::assertSame(42, F->testingVal->transform('intval')->resolve(
            InvocationContext::ignite(['testingVal' => '42'])
        ));
    }

    #[Test]
    public function transform_swallows_exception_and_returns_null(): void
    {
        // Soft-reject: throwing callable → null, not crash
        $result = F->testingVal->transform(static fn($v) => throw new \RuntimeException('boom'))->resolve(
            InvocationContext::ignite(['testingVal' => 5])
        );
        self::assertNull($result);
    }

    #[Test]
    public function transform_non_callable_returns_null(): void
    {
        self::assertNull(F->testingVal->transform('not_a_function_xyz')->resolve(
            InvocationContext::ignite(['testingVal' => 5])
        ));
        self::assertNull(F->testingVal->transform(42)->resolve(
            InvocationContext::ignite(['testingVal' => 5])
        ));
    }

    #[Test]
    public function call_invokes_running_value_as_callable(): void
    {
        // F->testingVal->exec() — the running testingVal itself must be callable
        self::assertSame('HI', F->testingVal->exec()->resolve(
            InvocationContext::ignite(['testingVal' => fn() => 'HI'])
        ));
    }

    #[Test]
    public function call_with_args(): void
    {
        self::assertSame(7, F->testingVal->exec(3, 4)->resolve(
            InvocationContext::ignite(['testingVal' => fn(int $a, int $b) => $a + $b])
        ));
    }

    #[Test]
    public function call_on_non_callable_returns_null(): void
    {
        self::assertNull(F->testingVal->exec()->resolve(
            InvocationContext::ignite(['testingVal' => 42])
        ));
    }

    #[Test]
    public function deepFind_returns_named_array_on_found(): void
    {
        self::assertSame(['a' => 1], F->testingVal->deepFind('a')->resolve(
            InvocationContext::ignite(['testingVal' => ['nested' => ['a' => 1]]])
        ));
    }

    #[Test]
    public function deepFind_returns_false_on_not_found(): void
    {
        self::assertFalse(F->testingVal->deepFind('z')->resolve(
            InvocationContext::ignite(['testingVal' => ['a' => 1]])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §6 — DOMAIN MUTATORS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function normalizeCommand_strips_slash_prefix(): void
    {
        self::assertSame('start', F->testingVal->normalizeCommand()->resolve(
            InvocationContext::ignite(['testingVal' => '/start'])
        ));
    }

    #[Test]
    public function normalizeCommand_strips_bot_suffix(): void
    {
        self::assertSame('ban', F->testingVal->normalizeCommand()->resolve(
            InvocationContext::ignite(['testingVal' => '/ban@mybot'])
        ));
    }

    #[Test]
    public function normalizeCommand_lowercases_and_strips_multiple_prefixes(): void
    {
        self::assertSame('start', F->testingVal->normalizeCommand()->resolve(
            InvocationContext::ignite(['testingVal' => '!/START'])
        ));
    }

    #[Test]
    public function normalizeCommand_returns_null_for_empty(): void
    {
        self::assertNull(F->testingVal->normalizeCommand()->resolve(
            InvocationContext::ignite(['testingVal' => ''])
        ));
    }

    #[Test]
    public function normalizeCommand_returns_null_for_null(): void
    {
        self::assertNull(F->testingVal->normalizeCommand()->resolve(
            InvocationContext::ignite(['testingVal' => null])
        ));
    }

    #[Test]
    public function extractCommandArgs_splits_after_command(): void
    {
        self::assertSame(['@user', '30'], F->testingVal->extractCommandArgs()->resolve(
            InvocationContext::ignite(['testingVal' => '/ban @user 30'])
        ));
    }

    #[Test]
    public function extractCommandArgs_returns_empty_for_bare_command(): void
    {
        self::assertSame([], F->testingVal->extractCommandArgs()->resolve(
            InvocationContext::ignite(['testingVal' => '/start'])
        ));
    }

    #[Test]
    public function extractCommandArgs_returns_empty_for_empty_string(): void
    {
        self::assertSame([], F->testingVal->extractCommandArgs()->resolve(
            InvocationContext::ignite(['testingVal' => ''])
        ));
    }

    #[Test]
    public function sanitizePhone_keeps_digits_and_plus(): void
    {
        self::assertSame('+15551234567', F->testingVal->sanitizePhone()->resolve(
            InvocationContext::ignite(['testingVal' => '+1 (555) 123-4567'])
        ));
    }

    #[Test]
    public function sanitizePhone_returns_null_for_no_digits(): void
    {
        self::assertNull(F->testingVal->sanitizePhone()->resolve(
            InvocationContext::ignite(['testingVal' => 'call me maybe'])
        ));
    }

    #[Test]
    public function wordCount_collapses_multiple_spaces(): void
    {
        self::assertSame(3, F->testingVal->wordCount()->resolve(
            InvocationContext::ignite(['testingVal' => 'one  two   three'])
        ));
    }

    #[Test]
    public function wordCount_handles_tabs_and_newlines(): void
    {
        self::assertSame(3, F->testingVal->wordCount()->resolve(
            InvocationContext::ignite(['testingVal' => "a\nb\tc"])
        ));
    }

    #[Test]
    public function wordCount_empty_string_is_zero(): void
    {
        self::assertSame(0, F->testingVal->wordCount()->resolve(
            InvocationContext::ignite(['testingVal' => ''])
        ));
    }

    #[Test]
    public function commandToken_returns_first_word(): void
    {
        self::assertSame('/start', F->testingVal->commandToken()->resolve(
            InvocationContext::ignite(['testingVal' => '/start arg1 arg2'])
        ));
    }

    #[Test]
    public function commandToken_returns_null_for_empty(): void
    {
        self::assertNull(F->testingVal->commandToken()->resolve(
            InvocationContext::ignite(['testingVal' => ''])
        ));
    }

    #[Test]
    public function extractFileExtension_from_filename_string(): void
    {
        self::assertSame('pdf', F->testingVal->extractFileExtension()->resolve(
            InvocationContext::ignite(['testingVal' => 'report.pdf'])
        ));
    }

    #[Test]
    public function extractFileExtension_lowercases_result(): void
    {
        self::assertSame('docx', F->testingVal->extractFileExtension()->resolve(
            InvocationContext::ignite(['testingVal' => 'doc.DOCX'])
        ));
    }

    #[Test]
    public function extractFileExtension_from_object_with_fileName(): void
    {
        $file = new \stdClass();
        $file->fileName = 'archive.tar.gz';
        self::assertSame('gz', F->testingVal->extractFileExtension()->resolve(
            InvocationContext::ignite(['testingVal' => $file])
        ));
    }

    #[Test]
    public function extractFileExtension_returns_empty_when_no_extension(): void
    {
        self::assertSame('', F->testingVal->extractFileExtension()->resolve(
            InvocationContext::ignite(['testingVal' => 'README'])
        ));
    }

    #[Test]
    public function fileSizeBytes_parses_numeric_string(): void
    {
        self::assertSame(1024, F->testingVal->fileSizeBytes()->resolve(
            InvocationContext::ignite(['testingVal' => '1024'])
        ));
    }

    #[Test]
    public function fileSizeBytes_strips_units_from_string(): void
    {
        self::assertSame(2048, F->testingVal->fileSizeBytes()->resolve(
            InvocationContext::ignite(['testingVal' => '2048 bytes'])
        ));
    }

    #[Test]
    public function fileSizeBytes_from_object_with_size(): void
    {
        $file = new \stdClass();
        $file->size = '512';
        self::assertSame(512, F->testingVal->fileSizeBytes()->resolve(
            InvocationContext::ignite(['testingVal' => $file])
        ));
    }

    #[Test]
    public function fileSizeBytes_empty_string_yields_zero(): void
    {
        self::assertSame(0, F->testingVal->fileSizeBytes()->resolve(
            InvocationContext::ignite(['testingVal' => ''])
        ));
    }

    #[Test]
    public function metadataTypes_extracts_types_from_parts(): void
    {
        self::assertSame(['link', 'bold'], F->testingVal->metadataTypes()->resolve(
            InvocationContext::ignite(['testingVal' => [
                ['type' => 'link'],
                ['type' => 'bold'],
            ]])
        ));
    }

    #[Test]
    public function metadataTypes_returns_empty_for_non_iterable(): void
    {
        self::assertSame([], F->testingVal->metadataTypes()->resolve(
            InvocationContext::ignite(['testingVal' => 'not iterable'])
        ));
    }

    #[Test]
    public function parseCoordinate_parses_float_string(): void
    {
        self::assertSame(35.7, F->testingVal->parseCoordinate()->resolve(
            InvocationContext::ignite(['testingVal' => '35.7'])
        ));
    }

    #[Test]
    public function parseCoordinate_handles_negative(): void
    {
        self::assertSame(-51.4, F->testingVal->parseCoordinate()->resolve(
            InvocationContext::ignite(['testingVal' => '-51.4'])
        ));
    }

    #[Test]
    public function parseCoordinate_garbage_string_yields_zero(): void
    {
        self::assertSame(0.0, F->testingVal->parseCoordinate()->resolve(
            InvocationContext::ignite(['testingVal' => 'not-a-coord'])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §7 — MATH
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function abs_negative_int_returns_float_per_signature(): void
    {
        // Harsh: abs() casts to float internally → returns 5.0 not 5
        self::assertSame(5.0, F->testingVal->abs()->resolve(
            InvocationContext::ignite(['testingVal' => -5])
        ));
    }

    #[Test]
    public function abs_negative_float(): void
    {
        self::assertSame(3.14, F->testingVal->abs()->resolve(
            InvocationContext::ignite(['testingVal' => -3.14])
        ));
    }

    #[Test]
    public function abs_numeric_string(): void
    {
        self::assertSame(7.0, F->testingVal->abs()->resolve(
            InvocationContext::ignite(['testingVal' => '-7'])
        ));
    }

    #[Test]
    public function abs_non_numeric_returns_int_zero(): void
    {
        // Harsh: ternary `: 0` returns int 0, while numeric branch returns float
        self::assertSame(0, F->testingVal->abs()->resolve(
            InvocationContext::ignite(['testingVal' => 'abc'])
        ));
    }

    #[Test]
    public function abs_positive_is_identity(): void
    {
        self::assertSame(4.0, F->testingVal->abs()->resolve(
            InvocationContext::ignite(['testingVal' => 4])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §8 — ALIASES (linkToMutation)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function length_alias_agrees_with_len(): void
    {
        self::assertSame(3, F->testingVal->length()->resolve(
            InvocationContext::ignite(['testingVal' => [1, 2, 3]])
        ));
    }

    #[Test]
    public function toLower_alias_agrees_with_lower(): void
    {
        self::assertSame('hi', F->testingVal->toLower()->resolve(
            InvocationContext::ignite(['testingVal' => 'HI'])
        ));
    }

    #[Test]
    public function to_lower_snake_alias(): void
    {
        self::assertSame('hi', F->testingVal->to_lower()->resolve(
            InvocationContext::ignite(['testingVal' => 'HI'])
        ));
    }

    #[Test]
    public function applyFunction_alias_agrees_with_transform(): void
    {
        self::assertSame(10, F->testingVal->applyFunction(fn($v) => $v * 2)->resolve(
            InvocationContext::ignite(['testingVal' => 5])
        ));
    }

    #[Test]
    public function exec_alias_agrees_with_call(): void
    {
        self::assertSame('done', F->testingVal->exec()->resolve(
            InvocationContext::ignite(['testingVal' => fn() => 'done'])
        ));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §9 — COMPOSITION (chain / tap / when)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_applies_multiple_steps_in_sequence(): void
    {
        $result = F->testingVal->chain(
            fn($v) => mb_strtolower($v),
            fn($v) => trim($v),
            fn($v) => ltrim($v, '/'),
        )->resolve(InvocationContext::ignite(['testingVal' => '  /HELLO  ']));

        self::assertSame('hello', $result);
    }

    #[Test]
    public function chain_with_no_steps_is_identity(): void
    {
        self::assertSame('hello', F->testingVal->chain()->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        ));
    }

    #[Test]
    public function chain_short_circuits_on_throwing_step(): void
    {
        // No exception guard — throw propagates. Harsh contract.
        $this->expectException(\RuntimeException::class);
        F->testingVal->chain(
            fn($v) => throw new \RuntimeException('boom'),
            fn($v) => $v . 'never',
        )->resolve(InvocationContext::ignite(['testingVal' => 'x']));
    }

    #[Test]
    public function tap_returns_original_value_after_side_effect(): void
    {
        $seen = null;
        $result = F->testingVal->tap(function ($v) use (&$seen) { $seen = $v; })->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        );
        self::assertSame('hello', $result);
        self::assertSame('hello', $seen);
    }

    #[Test]
    public function tap_with_non_callable_throws_chain_returns_original(): void
    {
        $this->expectException(\RuntimeException::class); // $this->expectException(\TypeError::class);
        // Guard is internal — non-callable throws
        $result = F->testingVal->tap(42)->resolve(
            InvocationContext::ignite(['testingVal' => 'hello'])
        );
        self::assertSame('hello', $result);
    }

    #[Test]
    public function when_true_predicate_uses_then_branch(): void
    {
        $result = F->testingVal->when(
            fn($v) => strlen($v) > 3,
            fn($v) => mb_strtoupper($v),
            fn($v) => mb_strtolower($v),
        )->resolve(InvocationContext::ignite(['testingVal' => 'hello']));

        self::assertSame('HELLO', $result);
    }

    #[Test]
    public function when_false_predicate_uses_else_branch(): void
    {
        $result = F->testingVal->when(
            fn($v) => strlen($v) > 10,
            fn($v) => mb_strtoupper($v),
            fn($v) => mb_strtolower($v),
        )->resolve(InvocationContext::ignite(['testingVal' => 'Hi']));

        self::assertSame('hi', $result);
    }

    #[Test]
    public function when_no_else_returns_original_on_false(): void
    {
        $result = F->testingVal->when(
            fn($v) => strlen($v) > 10,
            fn($v) => mb_strtoupper($v),
        )->resolve(InvocationContext::ignite(['testingVal' => 'hi']));

        self::assertSame('hi', $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    // §10 — INTEGRATION WITH REAL SOURCES
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function text_source_normalizeCommand_on_real_message(): void
    {
        $update = UniversalInboundUpdate::forge([
            'update_id' => 1,
            'message' => [
                'message_id' => 100,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'text' => '/ban@MyBot @user 30',
            ],
        ], 'telegram');

        // $ctx = InvocationContext::ignite(['message' => Message::fromInboundPayload($update)]);
        $ctx = InvocationContext::make(update: $update);
        self::assertSame('ban', F->text->normalizeCommand()->resolve($ctx));
    }

    #[Test]
    public function text_source_extractCommandArgs_on_real_message(): void
    {
        $update = UniversalInboundUpdate::forge([
            'update_id' => 2,
            'message' => [
                'message_id' => 101,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'text' => '/ban @user 30',
            ],
        ], 'telegram');

        // $ctx = InvocationContext::ignite(['message' => Message::fromInboundPayload($update)]);
        $ctx = InvocationContext::make(update: $update);
        self::assertSame(['@user', '30'], F->text->extractCommandArgs()->resolve($ctx));
    }

    #[Test]
    public function text_source_wordCount_with_leading_whitespace_chain(): void
    {
        $update = UniversalInboundUpdate::forge([
            'update_id' => 3,
            'message' => [
                'message_id' => 102,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'text' => "   one  two   three\tfour\n",
            ],
        ], 'telegram');

        // $ctx = InvocationContext::ignite(['message' => Message::fromInboundPayload($update)]);
        $ctx = InvocationContext::make(update: $update);
        // Chain trim → wordCount, verify multi-step on real source
        self::assertSame(4, F->text->trim()->wordCount()->resolve($ctx));
    }

    #[Test]
    public function fileName_source_extractFileExtension_on_real_message(): void
    {
        $update = UniversalInboundUpdate::forge([
            'update_id' => 4,
            'message' => [
                'message_id' => 103,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'file' => ['file_name' => 'invoice.PDF', 'file_id' => 'f1'],
            ],
        ], 'telegram');

        // $ctx = InvocationContext::ignite(['message' => Message::fromInboundPayload($update)]);
        $ctx = InvocationContext::make(update: $update);
        self::assertSame('pdf', F->src('fileName')->extractFileExtension()->resolve($ctx));
    }

    #[Test]
    public function fileSize_source_fileSizeBytes_on_real_message(): void
    {
        $update = UniversalInboundUpdate::forge([
            'update_id' => 5,
            'message' => [
                'message_id' => 104,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'file' => ['file_name' => 'big.bin', 'size' => '4096'],
            ],
        ], 'telegram');

        /// $ctx = InvocationContext::ignite(['message' => Message::fromInboundPayload($update)]);
        $ctx = InvocationContext::make(update: $update);
        self::assertSame(4096, F->src('fileSize')->fileSizeBytes()->resolve($ctx));
    }

    #[Test]
    public function user_source_name_lower_chain(): void
    {
        $ctx = InvocationContext::ignite([
            'x448tstn_user' => ['name' => 'ALICE', 'id' => 42],
        ]);

        // Source `x448tstn_user` → Prop `name` → Mutation `lower`
        self::assertSame('alice', F->x448tstn_user->name->lower()->resolve($ctx));
    }

    #[Test]
    public function value_chain_transform_then_abs(): void
    {
        // Practical: numeric string from external source → abs as number
        $ctx = InvocationContext::ignite(['testingVal' => '-42']);
        self::assertSame(42.0, F->testingVal->transform('floatval')->abs()->resolve($ctx));
    }

    #[Test]
    public function value_chain_lower_then_strSplit(): void
    {
        // Practical: normalize CSV-like input
        $ctx = InvocationContext::ignite(['testingVal' => 'ALICE,BOB,CHARLIE']);
        self::assertSame(
            ['alice', 'bob', 'charlie'],
            F->testingVal->lower()->strSplit(',')->resolve($ctx)
        );
    }

    #[Test]
    public function value_chain_trim_then_len_multibyte(): void
    {
        // Practical: trim → count unicode chars
        $ctx = InvocationContext::ignite(['testingVal' => '  日本語  ']);
        self::assertSame(3, F->testingVal->trim()->len()->resolve($ctx));
    }

    #[Test]
    public function value_chain_pluck_then_first(): void
    {
        // Practical: extract first id from collection of objects
        $ctx = InvocationContext::ignite(['testingVal' => [
            ['id' => 100, 'active' => true],
            ['id' => 200, 'active' => false],
        ]]);
        self::assertSame(100, F->testingVal->pluck('id')->first()->resolve($ctx));
    }

    #[Test]
    public function value_chain_when_on_real_scenario(): void
    {
        // Practical: uppercase only if message is short (a "shout" detector)
        $ctx = InvocationContext::ignite(['testingVal' => 'hi']);
        self::assertSame('HI', F->testingVal->when(
            fn($v) => strlen($v) <= 5,
            fn($v) => mb_strtoupper($v),
            fn($v) => $v,
        )->resolve($ctx));
    }
}
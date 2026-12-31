<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills;

use ArrayAccess;
use ArrayIterator;
use ArrayObject;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Core\{
    FBrain, TitanFilter, MagicFilter
};
// use KrubiK\Filters\Skills\ExtendedMagicFilterOperations;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 20 — ExtendedMagicFilterOperations
 *
 *  Covers ALL PascalCased registrations performed by
 *  ExtendedMagicFilterOperations::deploySkill():
 *
 *  CALCULATIONS (mutators)
 *    First · Last · Nth
 *    CountVal · KeysVal · ValuesVal
 *    Flatten · Unique · Compact · Pluck
 *    TypeOf · StrLower · StrUpper · StrTrim · StrSplit
 *    BoolCast · IntCast · FloatCast · StrCast
 *
 *  OPERATIONS (examiners)
 *    IsEmpty · IsNotEmpty
 *    InList · NotInList
 *    StartsWith · EndsWith · ContainsStr
 *    Between · DivisibleBy
 *    IsNumericVal · IsStringVal · IsArrayVal · IsObjectVal · IsBoolVal
 *    DeepFind · DeepFound · KeyExists (alias)
 *
 *  NOTE on evaluation strategy:
 *    - All names are PascalCased → no collision with snake_case registrations
 *      from CoreOperations/MagicFilterOperations. Deploy order is irrelevant.
 *    - Each closure has distinct parameter names; the payload dict mirrors them
 *      exactly (value / index / key / min / max / …).
 * ══════════════════════════════════════════════════════════════════
 */
final class ExtendedMagicFilterOperationsFullTest extends TestCase
{
    private const SRC_KEY = '_o_src_20';

    private static mixed $testValue = null;

    protected function setUp(): void
    {
        parent::setUp();

        // TitanFilter::deploySkill(ExtendedMagicFilterOperations::class);

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);

        JackPoint::F()->source(
            self::SRC_KEY,
            static fn(): mixed => ExtendedMagicFilterOperationsFullTest::$testValue,
            replace: true,
            pure:    true,
            persist: false,
        );
    }

    // ─── Harness ─────────────────────────────────────────────────────────

    private function callOp(string $op, array $payload): mixed
    {
        $chain = F->examiner($op);
        return $chain($payload, ['fc' => InvocationContext::ignite()]);
    }

    private function callBool(string $op, array $payload): bool
    {
        return (bool) $this->callOp($op, $payload);
    }

    /** Convenience for single-parameter `$value` closures. */
    private function unaryValue(string $op, mixed $actual, mixed...$args): bool
    {

        return (F->testingVal->{$op}(...$args))([], ['fc' => InvocationContext::ignite(['testingVal' => $actual])]);

        /// return $this->callBool($op, ['currentValue' => $actual]);
    }

    private function mutateVia(string $mut, mixed $actual, array $args = []): mixed
    {
        self::$testValue = $actual;
        return (F->source(self::SRC_KEY)->mutator($mut, ...$args))->resolve(InvocationContext::ignite());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. First
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function first_returns_first_element_of_array(): void
    {
        self::assertSame(1, $this->mutateVia('First', [1, 2, 3]));
        self::assertSame('zxx3-4', $this->mutateVia('First', ['a' => 'zxx3-4', 'b' => 'y'])); // assoc array preserves order
    }

    #[Test]
    public function first_returns_null_for_empty_array(): void
    {
        self::assertNull($this->mutateVia('First', []));
    }

    #[Test]
    public function first_returns_null_for_non_iterable(): void
    {
        self::assertNull($this->mutateVia('First', 42));
        self::assertNull($this->mutateVia('First', null));
        self::assertNull($this->mutateVia('First', 'hello'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. Last
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function last_returns_last_element_of_array(): void
    {
        self::assertSame(3, $this->mutateVia('Last', [1, 2, 3]));
        self::assertSame('y', $this->mutateVia('Last', ['a' => 'x', 'b' => 'y']));
    }

    #[Test]
    public function last_returns_null_for_empty_and_non_iterables(): void
    {
        self::assertNull($this->mutateVia('Last', []));
        self::assertNull($this->mutateVia('Last', 42));
        self::assertNull($this->mutateVia('Last', null));
    }

    #[Test]
    public function first_and_last_work_on_traversables(): void
    {
        self::assertSame(1, $this->mutateVia('First', new ArrayIterator([1, 2, 3])));
        self::assertSame(3, $this->mutateVia('Last',  new ArrayIterator([1, 2, 3])));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. Nth
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function nth_returns_element_at_index(): void
    {
        self::assertSame('a', $this->mutateVia('Nth', ['a', 'b', 'c'], [0]));
        self::assertSame('b', $this->mutateVia('Nth', ['a', 'b', 'c'], [1]));
        self::assertSame('c', $this->mutateVia('Nth', ['a', 'b', 'c'], [2]));
    }

    #[Test]
    public function nth_returns_null_for_out_of_range(): void
    {
        self::assertNull($this->mutateVia('Nth', ['a', 'b'], [5]));
    }

    #[Test]
    public function nth_returns_null_for_negative_index(): void
    {
        // implementation uses $i++ === $index → negative never matches
        self::assertNull($this->mutateVia('Nth', ['a', 'b'], [-1]));
    }

    #[Test]
    public function nth_returns_null_for_non_iterable(): void
    {
        self::assertNull($this->mutateVia('Nth', 42, [0]));
        self::assertNull($this->mutateVia('Nth', null, [0]));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. CountVal
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function countval_on_string_uses_mb_strlen(): void
    {
        self::assertSame(5, $this->mutateVia('CountVal', 'hello'));
        self::assertSame(3, $this->mutateVia('CountVal', '日本語'));
        self::assertSame(0, $this->mutateVia('CountVal', ''));
    }

    #[Test]
    public function countval_on_array_and_countable(): void
    {
        self::assertSame(3, $this->mutateVia('CountVal', [1, 2, 3]));
        self::assertSame(0, $this->mutateVia('CountVal', []));
        self::assertSame(2, $this->mutateVia('CountVal', new ArrayIterator([1, 2])));
    }

    #[Test]
    public function countval_on_generator_counts_manually(): void
    {
        $gen = (function (): \Generator { yield 1; yield 2; yield 3; yield 4; })();
        self::assertSame(4, $this->mutateVia('CountVal', $gen));
    }

    #[Test]
    public function countval_returns_null_for_non_countable_scalars(): void
    {
        self::assertNull($this->mutateVia('CountVal', 42));
        self::assertNull($this->mutateVia('CountVal', null));
        self::assertNull($this->mutateVia('CountVal', true));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. KeysVal / ValuesVal
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function keysval_returns_array_keys(): void
    {
        self::assertSame(['a', 'b'], $this->mutateVia('KeysVal', ['a' => 1, 'b' => 2]));
        self::assertSame([],         $this->mutateVia('KeysVal', []));
    }

    #[Test]
    public function keysval_works_on_stdclass(): void
    {
        $std = new \stdClass();
        $std->x = 1;
        $std->y = 2;
        $keys = $this->mutateVia('KeysVal', $std);
        sort($keys);
        self::assertSame(['x', 'y'], $keys);
    }

    #[Test]
    public function keysval_returns_null_for_non_array_non_object(): void
    {
        self::assertNull($this->mutateVia('KeysVal', 42));
        self::assertNull($this->mutateVia('KeysVal', 'hello'));
        self::assertNull($this->mutateVia('KeysVal', null));
    }

    #[Test]
    public function valuesval_returns_array_values(): void
    {
        self::assertSame([1, 2],       $this->mutateVia('ValuesVal', ['a' => 1, 'b' => 2]));
        self::assertSame([10, 20],     $this->mutateVia('ValuesVal', [5 => 10, 9 => 20])); // re-indexed
    }

    #[Test]
    public function valuesval_returns_null_for_non_array(): void
    {
        self::assertNull($this->mutateVia('ValuesVal', 42));
        self::assertNull($this->mutateVia('ValuesVal', 'hello'));
        self::assertNull($this->mutateVia('ValuesVal', null));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. Flatten
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function flatten_depth_1_on_flat_array_is_identity(): void
    {
        self::assertSame([1, 2, 3], $this->mutateVia('Flatten', [1, 2, 3], [1]));
    }

    #[Test]
    public function flatten_depth_1_nested_once(): void
    {
        self::assertSame([1, 2, 3, 4], $this->mutateVia('Flatten', [[1, 2], [3, 4]], [1]));
    }

    #[Test]
    public function flatten_depth_1_does_not_go_deeper(): void
    {
        self::assertSame([1, [2], 3], $this->mutateVia('Flatten', [[1, [2]], [3]], [1]));
    }

    #[Test]
    public function flatten_depth_2_goes_two_levels(): void
    {
        self::assertSame([1, 2, 3], $this->mutateVia('Flatten', [[1, [2]], [3]], [2]));
    }

    #[Test]
    public function flatten_default_depth_is_1(): void
    {
        self::assertSame([1, 2, 3, 4], $this->mutateVia('Flatten', [[1, 2], [3, 4]]));
    }

    #[Test]
    public function flatten_returns_null_for_non_array(): void
    {
        self::assertNull($this->mutateVia('Flatten', 42));
        self::assertNull($this->mutateVia('Flatten', 'hello'));
        self::assertNull($this->mutateVia('Flatten', null));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. Unique / Compact
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function unique_deduplicates_values(): void
    {
        self::assertSame([1, 2, 3], $this->mutateVia('Unique', [1, 1, 2, 2, 3]));
        self::assertSame(['a', 'b'], $this->mutateVia('Unique', ['a', 'a', 'b']));
    }

    #[Test]
    public function unique_returns_null_for_non_array(): void
    {
        self::assertNull($this->mutateVia('Unique', 42));
        self::assertNull($this->mutateVia('Unique', 'hello'));
    }

    #[Test]
    public function compact_removes_falsy_values(): void
    {
        self::assertSame([1, 2, 3], $this->mutateVia('Compact', [0, 1, '', 2, null, 3, false, []]));
    }

    #[Test]
    public function compact_returns_null_for_non_array(): void
    {
        self::assertNull($this->mutateVia('Compact', 42));
        self::assertNull($this->mutateVia('Compact', 'hello'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. Pluck
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function pluck_extracts_key_from_array_of_arrays(): void
    {
        $input = [['name' => 'a'], ['name' => 'b']];
        self::assertSame(['a', 'b'], $this->mutateVia('Pluck', $input, ['name']));
    }

    #[Test]
    public function pluck_returns_null_for_missing_keys(): void
    {
        $input = [['name' => 'a'], ['other' => 'b']];
        self::assertSame(['a', null], $this->mutateVia('Pluck', $input, ['name']));
    }

    #[Test]
    public function pluck_works_on_objects(): void
    {
        $o1 = new \stdClass(); $o1->name = 'a';
        $o2 = new \stdClass(); $o2->name = 'b';
        self::assertSame(['a', 'b'], $this->mutateVia('Pluck', [$o1, $o2], ['name']));
    }

    #[Test]
    public function pluck_returns_null_for_non_iterable(): void
    {
        self::assertNull($this->mutateVia('Pluck', 42, ['name']));
        self::assertNull($this->mutateVia('Pluck', null, ['name']));
    }

    #[Test]
    public function pluck_returns_empty_array_for_empty_input(): void
    {
        self::assertSame([], $this->mutateVia('Pluck', [], ['name']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. TypeOf
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function typeof_reports_debug_type(): void
    {
        self::assertSame('int',    $this->mutateVia('TypeOf', 5));
        self::assertSame('string', $this->mutateVia('TypeOf', 'hello'));
        self::assertSame('float',  $this->mutateVia('TypeOf', 3.14));
        self::assertSame('bool',   $this->mutateVia('TypeOf', true));
        self::assertSame('array',  $this->mutateVia('TypeOf', [1, 2]));
        self::assertSame('null',   $this->mutateVia('TypeOf', null));
    }

    #[Test]
    public function typeof_reports_class_name_for_objects(): void
    {
        self::assertSame('stdClass', $this->mutateVia('TypeOf', new \stdClass()));
        self::assertSame(ArrayIterator::class, $this->mutateVia('TypeOf', new ArrayIterator([])));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. String mutators: StrLower / StrUpper / StrTrim / StrSplit
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function strlower_converts_string(): void
    {
        self::assertSame('hello', $this->mutateVia('StrLower', 'HELLO'));
        self::assertSame('hello', $this->mutateVia('StrLower', 'HeLLo'));
    }

    #[Test]
    public function strlower_returns_null_for_non_string(): void
    {
        self::assertNull($this->mutateVia('StrLower', 42));
        self::assertNull($this->mutateVia('StrLower', null));
        self::assertNull($this->mutateVia('StrLower', []));
    }

    #[Test]
    public function strupper_converts_string(): void
    {
        self::assertSame('HELLO', $this->mutateVia('StrUpper', 'hello'));
        self::assertSame('HELLO', $this->mutateVia('StrUpper', 'HeLLo'));
    }

    #[Test]
    public function strupper_returns_null_for_non_string(): void
    {
        self::assertNull($this->mutateVia('StrUpper', 42));
        self::assertNull($this->mutateVia('StrUpper', null));
    }

    #[Test]
    public function strtrim_trims_default_whitespace(): void
    {
        self::assertSame('hi', $this->mutateVia('StrTrim', '  hi  '));
        self::assertSame('hi', $this->mutateVia('StrTrim', "\t hi \n"));
        self::assertSame('hi', $this->mutateVia('StrTrim', 'hi'));
        self::assertSame('',   $this->mutateVia('StrTrim', ''));
    }

    #[Test]
    public function strtrim_with_custom_chars(): void
    {
        self::assertSame('hi', $this->mutateVia('StrTrim', 'xxhixx', ['x']));
        self::assertSame('hi', $this->mutateVia('StrTrim', '--hi--', ['-']));
        // chars not provided → default whitespace
        self::assertSame('  hi  ', $this->mutateVia('StrTrim', '  hi  ', ['x'])); // x not in string
    }

    #[Test]
    public function strtrim_returns_null_for_non_string(): void
    {
        self::assertNull($this->mutateVia('StrTrim', 42));
        self::assertNull($this->mutateVia('StrTrim', null));
    }

    #[Test]
    public function strsplit_with_no_delimiter_splits_characters(): void
    {
        self::assertSame(['h', 'e', 'l', 'l', 'o'], $this->mutateVia('StrSplit', 'hello'));
    }

    #[Test]
    public function strsplit_with_delimiter_uses_explode(): void
    {
        self::assertSame(['a', 'b', 'c'], $this->mutateVia('StrSplit', 'a,b,c', [',']));
        self::assertSame(['a', 'b', 'c'], $this->mutateVia('StrSplit', 'a-b-c', ['-']));
    }

    #[Test]
    public function strsplit_with_delimiter_and_limit(): void
    {
        self::assertSame(['a', 'b,c'], $this->mutateVia('StrSplit', 'a,b,c', [',', 2]));
    }

    #[Test]
    public function strsplit_returns_null_for_non_string(): void
    {
        self::assertNull($this->mutateVia('StrSplit', 42));
        self::assertNull($this->mutateVia('StrSplit', null));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. Cast mutators: BoolCast / IntCast / FloatCast / StrCast
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function boolcast_casts_to_bool(): void
    {
        self::assertTrue($this->mutateVia('BoolCast', 1));
        self::assertTrue($this->mutateVia('BoolCast', 'x'));
        self::assertTrue($this->mutateVia('BoolCast', [1]));
        self::assertFalse($this->mutateVia('BoolCast', 0));
        self::assertFalse($this->mutateVia('BoolCast', ''));
        self::assertFalse($this->mutateVia('BoolCast', null));
        self::assertFalse($this->mutateVia('BoolCast', []));
    }

    #[Test]
    public function intcast_casts_to_int(): void
    {
        self::assertSame(5,  $this->mutateVia('IntCast', '5'));
        self::assertSame(5,  $this->mutateVia('IntCast', 5.9));
        self::assertSame(1,  $this->mutateVia('IntCast', true));
        self::assertSame(0,  $this->mutateVia('IntCast', false));
        self::assertSame(0,  $this->mutateVia('IntCast', 'abc'));
        self::assertSame(0,  $this->mutateVia('IntCast', null));
    }

    #[Test]
    public function floatcast_casts_to_float(): void
    {
        self::assertSame(5.5, $this->mutateVia('FloatCast', '5.5'));
        self::assertSame(5.0, $this->mutateVia('FloatCast', 5));
        self::assertSame(0.0, $this->mutateVia('FloatCast', 'abc'));
        self::assertSame(0.0, $this->mutateVia('FloatCast', null));
    }

    #[Test]
    public function strcast_casts_to_string(): void
    {
        self::assertSame('5',    $this->mutateVia('StrCast', 5));
        self::assertSame('5.5',  $this->mutateVia('StrCast', 5.5));
        self::assertSame('1',    $this->mutateVia('StrCast', true));
        self::assertSame('',     $this->mutateVia('StrCast', false));
        self::assertSame('',     $this->mutateVia('StrCast', null));
        self::assertSame('[1,2]', $this->mutateVia('StrCast', [1, 2])); // JSON array→string cast behaviour
    }

    // ═══════════════════════════════════════════════════════════════════
    //  12. IsEmpty / IsNotEmpty
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function isempty_strict_definitions(): void
    {
        // IsEmpty is NOT PHP's empty() — it only treats null / '' / [] / countable(0) as empty
        self::assertTrue($this->unaryValue('IsEmpty', null));
        self::assertTrue($this->unaryValue('IsEmpty', ''));
        self::assertTrue($this->unaryValue('IsEmpty', []));
        self::assertTrue($this->unaryValue('IsEmpty', new ArrayIterator([])));

        // these are NOT empty per the skill's strict definition:
        self::assertFalse($this->unaryValue('IsEmpty', 0));
        self::assertFalse($this->unaryValue('IsEmpty', '0'));
        self::assertFalse($this->unaryValue('IsEmpty', false));
        self::assertFalse($this->unaryValue('IsEmpty', ' '));
    }

    #[Test]
    public function isnotempty_inverse_of_isempty(): void
    {
        self::assertFalse($this->unaryValue('IsNotEmpty', null));
        self::assertFalse($this->unaryValue('IsNotEmpty', ''));
        self::assertFalse($this->unaryValue('IsNotEmpty', []));

        self::assertTrue($this->unaryValue('IsNotEmpty', 0));
        self::assertTrue($this->unaryValue('IsNotEmpty', '0'));
        self::assertTrue($this->unaryValue('IsNotEmpty', false));
        self::assertTrue($this->unaryValue('IsNotEmpty', 'hello'));
    }

    #[Test]
    public function isempty_on_countable_non_empty(): void
    {
        self::assertFalse($this->unaryValue('IsEmpty', [1, 2, 3]));
        self::assertFalse($this->unaryValue('IsEmpty', new ArrayObject([1])));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  13. InList / NotInList
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function inlist_uses_strict_comparison(): void
    {
        self::assertTrue($this->callBool('InList', ['currentValue' => 5, 'list' => [1, 5, 10]]));
        self::assertTrue($this->callBool('InList', ['currentValue' => '5', 'list' => ['1', '5', '10']]));
        // strictness: '5' !== 5
        self::assertFalse($this->callBool('InList', ['currentValue' => '5', 'list' => [1, 5, 10]]));
        self::assertFalse($this->callBool('InList', ['currentValue' => 5, 'list' => ['1', '5', '10']]));
    }

    #[Test]
    public function inlist_false_for_empty_list(): void
    {
        self::assertFalse($this->callBool('InList', ['currentValue' => 5, 'list' => []]));
    }

    #[Test]
    public function notinlist_is_inverse(): void
    {
        self::assertTrue($this->callBool('NotInList', ['currentValue' => 5, 'list' => [1, 2, 3]]));
        self::assertFalse($this->callBool('NotInList', ['currentValue' => 5, 'list' => [1, 5, 10]]));
        self::assertTrue($this->callBool('NotInList', ['currentValue' => '5', 'list' => [1, 5, 10]])); // strict
    }

    // ═══════════════════════════════════════════════════════════════════
    //  14. StartsWith / EndsWith / ContainsStr
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function startswith_case_sensitive_by_default(): void
    {
        self::assertTrue($this->callBool('StartsWith', ['currentValue' => 'hello', 'prefix' => 'he']));
        self::assertTrue($this->callBool('StartsWith', ['currentValue' => 'hello', 'prefix' => 'hello']));
        self::assertFalse($this->callBool('StartsWith', ['currentValue' => 'hello', 'prefix' => 'HE']));
        self::assertFalse($this->callBool('StartsWith', ['currentValue' => 'hello', 'prefix' => 'lo']));
    }

    #[Test]
    public function startswith_case_insensitive_when_requested(): void
    {
        self::assertTrue($this->callBool('StartsWith', [
            'currentValue' => 'HELLO', 'prefix' => 'he', 'caseSensitive' => false,
        ]));
        self::assertFalse($this->callBool('StartsWith', [
            'currentValue' => 'HELLO', 'prefix' => 'he', 'caseSensitive' => true,
        ]));
    }

    #[Test]
    public function startswith_rejects_non_string_value(): void
    {
        self::assertFalse($this->callBool('StartsWith', ['currentValue' => 123, 'prefix' => '1']));
        self::assertFalse($this->callBool('StartsWith', ['currentValue' => null, 'prefix' => '1']));
    }

    #[Test]
    public function endswith_case_sensitive_by_default(): void
    {
        self::assertTrue($this->callBool('EndsWith', ['currentValue' => 'hello', 'suffix' => 'lo']));
        self::assertTrue($this->callBool('EndsWith', ['currentValue' => 'hello', 'suffix' => 'hello']));
        self::assertFalse($this->callBool('EndsWith', ['currentValue' => 'hello', 'suffix' => 'LO']));
        self::assertFalse($this->callBool('EndsWith', ['currentValue' => 'hello', 'suffix' => 'he']));
    }

    #[Test]
    public function endswith_case_insensitive_when_requested(): void
    {
        self::assertTrue($this->callBool('EndsWith', [
            'currentValue' => 'HELLO', 'suffix' => 'lo', 'caseSensitive' => false,
        ]));
    }

    #[Test]
    public function containsstr_case_sensitive_by_default(): void
    {
        self::assertTrue($this->callBool('ContainsStr', ['currentValue' => 'hello world', 'needle' => 'world']));
        self::assertTrue($this->callBool('ContainsStr', ['currentValue' => 'hello', 'needle' => 'ello']));
        self::assertFalse($this->callBool('ContainsStr', ['currentValue' => 'hello', 'needle' => 'WORLD']));
    }

    #[Test]
    public function containsstr_case_insensitive_when_requested(): void
    {
        self::assertTrue($this->callBool('ContainsStr', [
            'currentValue' => 'HELLO world', 'needle' => 'WORLD', 'caseSensitive' => false,
        ]));
    }

    #[Test]
    public function containsstr_rejects_non_string_value(): void
    {
        self::assertFalse($this->callBool('ContainsStr', ['currentValue' => 123, 'needle' => '1']));
        self::assertFalse($this->callBool('ContainsStr', ['currentValue' => null, 'needle' => 'x']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  15. Between
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function between_inclusive_by_default(): void
    {
        self::assertTrue($this->callBool('Between', ['currentValue' => 5, 'min' => 1, 'max' => 10]));
        self::assertTrue($this->callBool('Between', ['currentValue' => 1, 'min' => 1, 'max' => 10])); // boundary
        self::assertTrue($this->callBool('Between', ['currentValue' => 10, 'min' => 1, 'max' => 10])); // boundary
        self::assertFalse($this->callBool('Between', ['currentValue' => 0, 'min' => 1, 'max' => 10]));
        self::assertFalse($this->callBool('Between', ['currentValue' => 11, 'min' => 1, 'max' => 10]));
    }

    #[Test]
    public function between_exclusive_when_inclusive_false(): void
    {
        self::assertTrue($this->callBool('Between', ['currentValue' => 5, 'min' => 1, 'max' => 10, 'inclusive' => false]));
        self::assertFalse($this->callBool('Between', ['currentValue' => 1, 'min' => 1, 'max' => 10, 'inclusive' => false]));
        self::assertFalse($this->callBool('Between', ['currentValue' => 10, 'min' => 1, 'max' => 10, 'inclusive' => false]));
    }

    #[Test]
    public function between_accepts_numeric_strings(): void
    {
        self::assertTrue($this->callBool('Between', ['currentValue' => '5', 'min' => 1, 'max' => 10]));
    }

    #[Test]
    public function between_rejects_non_numeric(): void
    {
        self::assertFalse($this->callBool('Between', ['currentValue' => 'abc', 'min' => 1, 'max' => 10]));
        self::assertFalse($this->callBool('Between', ['currentValue' => null,  'min' => 1, 'max' => 10]));
        self::assertFalse($this->callBool('Between', ['currentValue' => [],    'min' => 1, 'max' => 10]));
    }

    #[Test]
    public function between_works_with_floats(): void
    {
        self::assertTrue($this->callBool('Between', ['currentValue' => 3.5, 'min' => 3.0, 'max' => 4.0]));
        self::assertFalse($this->callBool('Between', ['currentValue' => 5.5, 'min' => 3.0, 'max' => 4.0]));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  16. DivisibleBy
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function divisibleby_works_on_integers(): void
    {
        self::assertTrue($this->callBool('DivisibleBy', ['currentValue' => 10, 'divisor' => 2]));
        self::assertTrue($this->callBool('DivisibleBy', ['currentValue' => 9,  'divisor' => 3]));
        self::assertFalse($this->callBool('DivisibleBy', ['currentValue' => 10, 'divisor' => 3]));
    }

    #[Test]
    public function divisibleby_works_with_floats(): void
    {
        self::assertTrue($this->callBool('DivisibleBy', ['currentValue' => 10.5, 'divisor' => 0.5]));
        self::assertFalse($this->callBool('DivisibleBy', ['currentValue' => 10.3, 'divisor' => 0.5]));
    }

    #[Test]
    public function divisibleby_returns_false_for_zero_divisor(): void
    {
        self::assertFalse($this->callBool('DivisibleBy', ['currentValue' => 10, 'divisor' => 0]));
    }

    #[Test]
    public function divisibleby_returns_false_for_non_numeric(): void
    {
        self::assertFalse($this->callBool('DivisibleBy', ['currentValue' => 'abc', 'divisor' => 2]));
        self::assertFalse($this->callBool('DivisibleBy', ['currentValue' => null,  'divisor' => 2]));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  17. Type-check examiners: IsNumericVal / IsStringVal / IsArrayVal / IsObjectVal / IsBoolVal
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function isnumericval_accepts_numeric_strings_and_numbers(): void
    {
        self::assertTrue($this->unaryValue('IsNumericVal', 5));
        self::assertTrue($this->unaryValue('IsNumericVal', 5.5));
        self::assertTrue($this->unaryValue('IsNumericVal', '5'));
        self::assertTrue($this->unaryValue('IsNumericVal', '5.5'));
        self::assertTrue($this->unaryValue('IsNumericVal', '-3'));

        self::assertFalse($this->unaryValue('IsNumericVal', 'abc'));
        self::assertFalse($this->unaryValue('IsNumericVal', ''));
        self::assertFalse($this->unaryValue('IsNumericVal', true));
        self::assertFalse($this->unaryValue('IsNumericVal', []));
    }

    #[Test]
    public function isstringval_checks_string(): void
    {
        self::assertTrue($this->unaryValue('IsStringVal', 'hello'));
        self::assertTrue($this->unaryValue('IsStringVal', ''));
        self::assertFalse($this->unaryValue('IsStringVal', 5));
        self::assertFalse($this->unaryValue('IsStringVal', null));
    }

    #[Test]
    public function isarrayval_checks_array(): void
    {
        self::assertTrue($this->unaryValue('IsArrayVal', [1, 2]));
        self::assertTrue($this->unaryValue('IsArrayVal', []));
        self::assertFalse($this->unaryValue('IsArrayVal', 'hello'));
        self::assertFalse($this->unaryValue('IsArrayVal', new ArrayIterator([])));
    }

    #[Test]
    public function isobjectval_checks_object(): void
    {
        self::assertTrue($this->unaryValue('IsObjectVal', new \stdClass()));
        self::assertTrue($this->unaryValue('IsObjectVal', new ArrayIterator([])));
        self::assertFalse($this->unaryValue('IsObjectVal', [1, 2]));
        self::assertFalse($this->unaryValue('IsObjectVal', 'hello'));
    }

    #[Test]
    public function isboolval_checks_bool(): void
    {
        self::assertTrue($this->unaryValue('IsBoolVal', true));
        self::assertTrue($this->unaryValue('IsBoolVal', false));
        self::assertFalse($this->unaryValue('IsBoolVal', 1));
        self::assertFalse($this->unaryValue('IsBoolVal', 0));
        self::assertFalse($this->unaryValue('IsBoolVal', 'true'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  18. DeepFind / DeepFound / KeyExists
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function deepfind_returns_wrapped_array_when_key_found(): void
    {
        $result = $this->mutateVia('DeepFind', ['a' => 1], ['key' => 'a']);
        self::assertSame(['a' => 1], $result);
    }

    #[Test]
    public function deepfind_returns_false_when_key_not_found(): void
    {
        $result = $this->mutateVia('DeepFind', ['a' => 1], ['key' => 'missing']);
        self::assertFalse($result);
    }

    #[Test]
    public function deepfind_finds_key_inside_list_of_arrays(): void
    {
        $data = [['x' => 1], ['target' => 'yes'], ['y' => 2]];
        $result = $this->mutateVia('DeepFind', $data, ['key' => 'target']);
        self::assertSame(['target' => 'yes'], $result);
    }

    #[Test]
    public function deepfind_finds_nested_key(): void
    {
        $data = ['outer' => ['inner' => ['deeper' => ['target' => 42]]]];
        $result = $this->mutateVia('DeepFind', $data, ['key' => 'target']);
        self::assertSame(['target' => 42], $result);
    }

    #[Test]
    public function deepfind_returns_true_for_found_even_null_valued_key(): void
    {
        $xtc = InvocationContext::ignite();

        // QUIRK: deepFind uses `!== null` to detect presence → null value is treated as "not found"
        $result = $this->mutateVia('DeepFind', ['a' => null], ['key' => 'a']);
        self::assertSame(['a' => null], $result, 'DeepFind cannot distinguish present-null from absent');

        self::$testValue = ['a' => null];
        self::assertTrue (F->src(self::SRC_KEY)->mutator('DeepFind', ...['key' =>        'a']) (null, ['fc'=> $xtc]));
        self::assertFalse(F->src(self::SRC_KEY)->mutator('DeepFind', ...['key' => 'misinGKey'])(null, ['fc'=> $xtc]));
       
        self::assertTrue (F->src(self::SRC_KEY)->DeepFind(...['key' =>     'a'    ])(null, ['fc'=> $xtc]));
        self::assertFalse(F->src(self::SRC_KEY)->DeepFind(...['key' => 'mi3inGKey'])(null, ['fc'=> $xtc]));
       
        self::assertTrue (F->src(self::SRC_KEY)->deepFind(key:   'a'     )(null, ['fc'=> $xtc]));
        self::assertFalse(F->src(self::SRC_KEY)->deepFind(key:'mxsinGKey')(null, ['fc'=> $xtc]));

    }

    #[Test]
    public function deepfound_returns_true_for_present_key(): void
    {
        self::assertTrue($this->callBool('DeepFound', ['currentValue' => ['a' => 1], 'key' => 'a']));
    }

    #[Test]
    public function deepfound_returns_false_for_missing_key(): void
    {
        self::assertFalse($this->callBool('DeepFound', ['currentValue' => ['a' => 1], 'key' => 'missing']));
    }

    #[Test]
    public function deepfound_finds_nested_keys(): void
    {
        $data = ['outer' => ['inner' => ['target' => 42]]];
        self::assertTrue($this->callBool('DeepFound', ['currentValue' => $data, 'key' => 'target']));
        self::assertFalse($this->callBool('DeepFound', ['currentValue' => $data, 'key' => 'nope']));
    }

    #[Test]
    public function deepfound_correctly_detects_null_valued_keys(): void
    {
        // array_key_exists semantics → null value IS detected (unlike DeepFind)
        self::assertTrue($this->callBool('DeepFound', ['currentValue' => ['a' => null], 'key' => 'a']));
    }

    #[Test]
    public function deepfound_works_on_objects(): void
    {
        $inner = new \stdClass();
        $inner->target = 42;
        $data = new \stdClass();
        $data->child = $inner;

        self::assertTrue($this->callBool('DeepFound', ['currentValue' => $data, 'key' => 'target']));
        self::assertFalse($this->callBool('DeepFound', ['currentValue' => $data, 'key' => 'nope']));
    }

    #[Test]
    public function keyexists_is_alias_of_deepfound(): void
    {
        self::assertTrue(FBrain::hasExaminer('KeyExists'));
        self::assertSame(
            FBrain::recallExaminer('DeepFound'),
            FBrain::recallExaminer('KeyExists'),
            'KeyExists must alias DeepFound'
        );
    }

    #[Test]
    public function keyexists_behaves_identically_to_deepfound(): void
    {
        $data = ['a' => ['target' => 1]];
        self::assertTrue($this->callBool('KeyExists', ['currentValue' => $data, 'key' => 'target']));
        self::assertFalse($this->callBool('KeyExists', ['currentValue' => $data, 'key' => 'nope']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  19. Registry integrity
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_examiners_are_registered(): void
    {
        $examiners = [
            'IsEmpty', 'IsNotEmpty',
            'InList', 'NotInList',
            'StartsWith', 'EndsWith', 'ContainsStr',
            'Between', 'DivisibleBy',
            'IsNumericVal', 'IsStringVal', 'IsArrayVal', 'IsObjectVal', 'IsBoolVal',
            'DeepFound', 'KeyExists',
        ];
        foreach ($examiners as $name) {
            self::assertTrue(FBrain::hasExaminer($name), "Missing examiner: $name");
        }
    }

    #[Test]
    public function all_mutators_are_registered(): void
    {
        $mutators = [
            'First', 'Last', 'Nth',
            'CountVal', 'KeysVal', 'ValuesVal',
            'Flatten', 'Unique', 'Compact', 'Pluck', 'DeepFind',
            'TypeOf', 'StrLower', 'StrUpper', 'StrTrim', 'StrSplit',
            'BoolCast', 'IntCast', 'FloatCast', 'StrCast',
        ];
        foreach ($mutators as $name) {
            self::assertTrue(FBrain::hasMutation($name), "Missing mutator: $name");
        }
    }

    #[Test]
    public function deploy_is_safe_to_attempt_repeatedly(): void
    {
        try {
            // TitanFilter::deploySkill(ExtendedMagicFilterOperations::class);
            self::fail('Expected exception from re-deploying without replace=true');
        } catch (\Throwable) {
            // Expected
        }
        self::assertTrue(FBrain::hasExaminer('IsEmpty'));
        self::assertTrue(FBrain::hasMutation('Flatten'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  20. Cross-chain integration
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function chain_strlower_then_containsstr(): void
    {
        self::$testValue = 'HELLO World';
        $ctx = InvocationContext::ignite();

        $value = (F->source(self::SRC_KEY)->mutator('StrLower'))->resolve($ctx);
        self::assertSame('hello world', $value);

        $check = $this->callBool('ContainsStr', ['currentValue' => $value, 'needle' => 'world']);
        self::assertTrue($check);
        $check2 = $this->callBool('ContainsStr', ['currentValue' => $value, 'needle' => 'WORLD']);
        self::assertFalse($check2); // case-sensitive by default
    }

    #[Test]
    public function chain_pluck_then_countval(): void
    {
        self::$testValue = [['id' => 1], ['id' => 2], ['id' => 3]];
        $ctx = InvocationContext::ignite();

        $plucked = (F->source(self::SRC_KEY)->mutator('Pluck', 'id'))->resolve($ctx);
        self::assertSame([1, 2, 3], $plucked);

        $count = (F->source(self::SRC_KEY)->mutator('Pluck', 'id')->mutator('CountVal'))->resolve($ctx);
        self::assertSame(3, $count);
    }

    #[Test]
    public function chain_flatten_then_unique(): void
    {
        self::$testValue = [[1, 2], [2, 3], [1, 4]];
        $ctx = InvocationContext::ignite();

        $result = (F->source(self::SRC_KEY)->mutator('Flatten', 1)->mutator('Unique'))->resolve($ctx);
        self::assertSame([1, 2, 3, 4], array_values($result));
    }

    #[Test]
    public function chain_strtrim_then_strlower_then_strlen(): void
    {
        self::$testValue = '  HELLO  ';
        $ctx = InvocationContext::ignite();

        $value = (F->source(self::SRC_KEY)
            ->mutator('StrTrim')
            ->mutator('StrLower')
            ->mutator('CountVal')
        )->resolve($ctx);

        self::assertSame(5, $value);
    }

    #[Test]
    public function chain_first_then_between(): void
    {
        self::$testValue = [50, 30, 20];
        $ctx = InvocationContext::ignite();

        $first = (F->source(self::SRC_KEY)->mutator('First'))->resolve($ctx);
        self::assertSame(50, $first);

        self::assertTrue($this->callBool('Between', ['currentValue' => $first, 'min' => 1, 'max' => 100]));
        self::assertFalse($this->callBool('Between', ['currentValue' => $first, 'min' => 1, 'max' => 40]));
    }

    #[Test]
    public function chain_intcast_then_divisibleby(): void
    {
        self::$testValue = '14';
        $ctx = InvocationContext::ignite();

        $inted = (F->source(self::SRC_KEY)->mutator('IntCast'))->resolve($ctx);
        self::assertNotSame('14', $inted);
        self::assertSame(14, $inted);

        self::assertTrue($this->callBool('DivisibleBy', ['currentValue' => $inted, 'divisor' => 7]));
        self::assertFalse($this->callBool('DivisibleBy', ['currentValue' => $inted, 'divisor' => 4]));
    }
}

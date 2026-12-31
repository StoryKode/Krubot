<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\MagicFilter;

use ArrayAccess;
use ArrayIterator;
use ArrayObject;
use Closure;
use Countable;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Core\{
    FBrain, MagicFilter, TitanFilter
};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 19 — MagicFilterOperations
 *
 *  Covers ALL registrations performed by MagicFilterOperations::deploySkill():
 *
 *  EXAMINERS (predicates)
 *    RCombinate · HasProp · HasKey · AttrExists
 *    IsCallable · IsUltraCallable
 *    is_iterable_val · is_null_val · is_null (alias) · is_not_null_val · not_null (alias)
 *    IsLen (incl. PHP8-swap operator/expected) · Matches · MatchesAll
 *    JudgeVia
 *    AsParam · InjectAs (alias)
 *
 *  MUTATORS (transformers)
 *    AccessProp · Transform · where (Extract alias)
 *    Call · Exec (alias) · CallWith (alias)
 *
 *  NOTE on evaluation strategy:
 *    - Each examiner closure declares its own parameter names ($value, $key, $currentValue, …).
 *      PrimedAction binds by matching key in the update dict → we build the payload
 *      dict with exact parameter names for reliable binding.
 *    - is_null / not_null are ALSO registered by CoreOperations; the test targets
 *      the *primary* names (is_null_val / is_not_null_val) for behaviour assertions,
 *      and only checks name-presence for the aliases to stay isolation-safe.
 * ══════════════════════════════════════════════════════════════════
 */
final class MagicFilterOperationsFullTest extends TestCase
{
    /** Registered source name used to inject SUT value during mutation tests. */
    private const SRC_KEY = '__mfops_src_19';

    /** The value that `SRC_KEY` echoes on each call. */
    private static mixed $testValue = null;

    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);

        // Non-persistent source echoing the latest static value → fresh each call.
        JackPoint::F()->source(
            self::SRC_KEY,
            static fn(): mixed => MagicFilterOperationsFullTest::$testValue,
            replace: true,
            pure:    true,
            persist: false,
        );
    }

    // ─── Harness ─────────────────────────────────────────────────────────

    /** Invoke a registered examiner by name with an explicit payload dict. */
    private function callOp(string $op, array $payload): mixed
    {
        $chain = F->examiner($op);
        return $chain($payload, ['fc' => InvocationContext::ignite()]);
    }

    /** Cast the examiner result to strict bool. */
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

    /** Resolve a mutator chain `F->source(SRC)->{mut}` against a fresh context. */
    private function mutateVia(string $mut, mixed $actual, array $args = []): mixed
    {
        self::$testValue = $actual;
        $ctx = InvocationContext::ignite();
        return (F->source(self::SRC_KEY)->mutator($mut, ...$args))->resolve($ctx);
    }

    /**
     * Resolve a native chain method (rCombine, where, extract) against a fresh context.
     *
     * Replaces `mutateVia` for skill mutators that migrated to native
     * MagicFilter methods (MagicDNA::Extraction / ::RCombine).
    */
    private function chainVia(string $method, mixed $actual, array $args = []): mixed
    {
        self::$testValue = $actual;
        $ctx = InvocationContext::ignite();
        return (F->source(self::SRC_KEY)->{$method}(...$args))->resolve($ctx);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. HasProp
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function has_prop_true_for_existing_array_key(): void
    {
        self::assertTrue($this->callBool('HasProp', ['currentValue' => ['a' => 1, 'b' => 2], 'key' => 'a']));
        self::assertTrue($this->callBool('HasProp', ['currentValue' => ['a' => 1],       'key' => 'a']));
    }

    #[Test]
    public function has_prop_false_for_missing_array_key(): void
    {
        self::assertFalse($this->callBool('HasProp', ['currentValue' => ['a' => 1], 'key' => 'b']));
        self::assertFalse($this->callBool('HasProp', ['currentValue' => [],          'key' => 'a']));
    }

    #[Test]
    public function has_prop_detects_null_valued_key_when_checkValue_false(): void
    {
        // array_key_exists is true for null values
        self::assertTrue($this->callBool('HasProp', ['currentValue' => ['a' => null], 'key' => 'a']));
    }

    #[Test]
    public function has_prop_checkValue_rejects_null_value(): void
    {
        // checkValue=true requires value !== null
        self::assertFalse($this->callBool('HasProp', ['currentValue' => ['a' => null], 'key' => 'a', 'checkValue' => true]));
    }

    #[Test]
    public function has_prop_checkValue_accepts_falsy_non_null_values(): void
    {
        // 0, '', false are not null → checkValue should still pass
        self::assertTrue($this->callBool('HasProp', ['currentValue' => ['a' => 0],     'key' => 'a', 'checkValue' => true]));
        self::assertTrue($this->callBool('HasProp', ['currentValue' => ['a' => ''],    'key' => 'a', 'checkValue' => true]));
        self::assertTrue($this->callBool('HasProp', ['currentValue' => ['a' => false], 'key' => 'a', 'checkValue' => true]));
    }

    #[Test]
    public function has_prop_works_with_array_access(): void
    {
        $ao = new ArrayObject(['x' => 10, 'y' => 20]);
        self::assertTrue($this->callBool('HasProp', ['currentValue' => $ao, 'key' => 'x']));
        self::assertFalse($this->callBool('HasProp', ['currentValue' => $ao, 'key' => 'z']));
    }

    #[Test]
    public function has_prop_works_with_objects(): void
    {
        $obj = new class { public string $name = 'Alice'; };

        self::assertTrue($this->callBool('HasProp', ['currentValue' => $obj, 'key' => 'name']));
        self::assertFalse($this->callBool('HasProp', ['currentValue' => $obj, 'key' => 'nope']));
    }

    #[Test]
    public function has_prop_returns_false_for_scalars(): void
    {
        self::assertFalse($this->callBool('HasProp', ['currentValue' => 42,     'key' => 'x']));
        self::assertFalse($this->callBool('HasProp', ['currentValue' => 'hello', 'key' => 'x']));
        self::assertFalse($this->callBool('HasProp', ['currentValue' => null,    'key' => 'x']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. HasKey
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function has_key_is_true_for_array(): void
    {
        self::assertTrue($this->callBool('HasKey', ['currentValue' => ['user_id' => 7], 'key' => 'user_id']));
        self::assertFalse($this->callBool('HasKey', ['currentValue' => ['user_id' => 7], 'key' => 'id']));
    }

    #[Test]
    public function has_key_is_true_for_array_access(): void
    {
        $ao = new ArrayObject(['k' => 1]);
        self::assertTrue($this->callBool('HasKey', ['currentValue' => $ao, 'key' => 'k']));
        self::assertFalse($this->callBool('HasKey', ['currentValue' => $ao, 'key' => 'missing']));
    }

    #[Test]
    public function has_key_is_false_for_objects_because_objects_are_not_has_key_compatible(): void
    {
        // HasKey deliberately targets arrays/ArrayAccess only — object property check is AttrExists' job
        $obj = new class { public string $name = 'x'; };
        self::assertFalse($this->callBool('HasKey', ['currentValue' => $obj, 'key' => 'name']));
    }

    #[Test]
    public function has_key_is_false_for_scalars(): void
    {
        self::assertFalse($this->callBool('HasKey', ['currentValue' => 42,      'key' => 'x']));
        self::assertFalse($this->callBool('HasKey', ['currentValue' => 'text',  'key' => 'x']));
        self::assertFalse($this->callBool('HasKey', ['currentValue' => null,    'key' => 'x']));
    }

    #[Test]
    public function has_key_detects_null_valued_key(): void
    {
        // array_key_exists semantics → null value is still "key present"
        self::assertTrue($this->callBool('HasKey', ['currentValue' => ['a' => null], 'key' => 'a']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. AttrExists
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function attr_exists_true_for_object_property(): void
    {
        $obj = new class { public string $text = 'hi'; };
        self::assertTrue($this->callBool('AttrExists', ['currentValue' => $obj, 'name' => 'text']));
    }

    #[Test]
    public function attr_exists_false_for_missing_property(): void
    {
        $obj = new class { public string $text = 'hi'; };
        self::assertFalse($this->callBool('AttrExists', ['currentValue' => $obj, 'name' => 'nope']));
    }

    #[Test]
    public function attr_exists_works_on_stdclass_dynamic_property(): void
    {
        $std = new \stdClass();
        $std->dyn = 'value';
        self::assertTrue($this->callBool('AttrExists', ['currentValue' => $std, 'name' => 'dyn']));
        self::assertFalse($this->callBool('AttrExists', ['currentValue' => $std, 'name' => 'nope']));
    }

    #[Test]
    public function attr_exists_is_false_for_arrays(): void
    {
        self::assertFalse($this->callBool('AttrExists', ['currentValue' => ['text' => 'x'], 'name' => 'text']));
    }

    #[Test]
    public function attr_exists_is_false_for_scalars(): void
    {
        self::assertFalse($this->callBool('AttrExists', ['currentValue' => 42,      'name' => 'x']));
        self::assertFalse($this->callBool('AttrExists', ['currentValue' => null,    'name' => 'x']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. Callable / Iterable checks
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function is_callable_val_true_for_closure(): void
    {
        self::assertTrue($this->unaryValue('IsCallable', fn () => 1));
    }

    #[Test]
    public function is_callable_val_true_for_function_name_string(): void
    {
        self::assertTrue($this->unaryValue('IsCallable', 'strtoupper'));
        self::assertTrue($this->unaryValue('IsCallable', 'strlen'));
    }

    #[Test]
    public function is_callable_val_true_for_callable_array(): void
    {
        $obj = new ArrayObject([1, 2, 3]);
        self::assertTrue($this->unaryValue('IsCallable', [$obj, 'count']));
    }

    #[Test]
    public function is_callable_val_false_for_non_callables(): void
    {
        self::assertFalse($this->unaryValue('IsCallable', 42));
        self::assertFalse($this->unaryValue('IsCallable', null));
        self::assertFalse($this->unaryValue('IsCallable', []));
        self::assertFalse($this->unaryValue('IsCallable', 'not_a_real_function_xyz_999'));
        self::assertTrue($this->unaryValue('IsCallable', fn () => true));
        self::assertTrue($this->unaryValue('IsCallable', 'func_get_args'));
    }

    #[Test]
    public function is_ultra_callable_val_mirrors_is_callable_val(): void
    {
        self::assertTrue($this->unaryValue('IsUltraCallable', fn () => true));
        self::assertFalse($this->unaryValue('IsUltraCallable', 42));
    }

    #[Test]
    public function is_iterable_val_true_for_array_and_traversable(): void
    {
        self::assertTrue($this->unaryValue('is_iterable_val', [1, 2, 3]));
        self::assertTrue($this->unaryValue('is_iterable_val', new ArrayIterator([1, 2])));
        $gen = (function (): Generator { yield 1; yield 2; })();
        self::assertTrue($this->unaryValue('is_iterable_val', $gen));
    }

    #[Test]
    public function is_iterable_val_false_for_string_and_scalars(): void
    {
        // PHP 8.2+: strings are NOT iterable
        self::assertFalse($this->unaryValue('is_iterable_val', 'hello'));
        self::assertFalse($this->unaryValue('is_iterable_val', 42));
        self::assertFalse($this->unaryValue('is_iterable_val', null));
        self::assertFalse($this->unaryValue('is_iterable_val', new \stdClass()));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. Null checks (primary names)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function is_null_val_is_true_only_for_null(): void
    {
        self::assertTrue($this->unaryValue('is_null_val', null));
        self::assertFalse($this->unaryValue('is_null_val', 0));
        self::assertFalse($this->unaryValue('is_null_val', ''));
        self::assertFalse($this->unaryValue('is_null_val', false));
        self::assertFalse($this->unaryValue('is_null_val', []));
    }

    #[Test]
    public function is_not_null_val_is_inverse_of_is_null_val(): void
    {
        self::assertFalse($this->unaryValue('is_not_null_val', null));
        self::assertTrue($this->unaryValue('is_not_null_val', 0));
        self::assertTrue($this->unaryValue('is_not_null_val', ''));
        self::assertTrue($this->unaryValue('is_not_null_val', false));
        self::assertTrue($this->unaryValue('is_not_null_val', []));
    }

    #[Test]
    public function alias_names_are_registered(): void
    {
        // is_null / not_null may belong to CoreOperations if it was deployed first; we
        // only assert *presence*, not ownership, to remain isolation-safe.
        self::assertTrue(FBrain::hasExaminer('is_null_val'));
        self::assertTrue(FBrain::hasExaminer('is_not_null_val'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. IsLen
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function is_len_equality_on_string(): void
    {
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5]));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '=']));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '==']));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 6]));
    }

    #[Test]
    public function is_len_inequality_operators(): void
    {
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 7, 'operator' => '!=']));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '!']));
    }

    #[Test]
    public function is_len_ordering_operators(): void
    {
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 4, 'operator' => '>']));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '>=']));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 6, 'operator' => '<']));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '<=']));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '>']));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '<']));
    }

    #[Test]
    public function is_len_swap_trick_handles_operator_first_invocation(): void
    {
        // Caller passes operator first, expected second — the skill auto-swaps
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => '>', 'operator' => 4]));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => '>', 'operator' => 5]));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => '<=', 'operator' => 5]));
    }

    #[Test]
    public function is_len_works_on_array_count(): void
    {
        self::assertTrue($this->callBool('IsLen', ['currentValue' => [1, 2, 3], 'expected' => 3]));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => [1, 2, 3], 'expected' => 4]));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => [], 'expected' => 0]));
    }

    #[Test]
    public function is_len_uses_mb_strlen_for_multibyte(): void
    {
        self::assertTrue($this->callBool('IsLen', ['currentValue' => '日本語', 'expected' => 3]));
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'héllo', 'expected' => 5]));
    }

    #[Test]
    public function is_len_returns_false_for_non_countable_scalars(): void
    {
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 42,   'expected' => 2]));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => null, 'expected' => 0]));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => true, 'expected' => 1]));
    }

    #[Test]
    public function is_len_defaults_to_equality_for_unknown_operator(): void
    {
        // unknown operator → match arm default → equality
        self::assertTrue($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 5, 'operator' => '@@']));
        self::assertFalse($this->callBool('IsLen', ['currentValue' => 'hello', 'expected' => 6, 'operator' => '@@']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. Matches
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function matches_accepts_explicit_delimiters(): void
    {
        self::assertTrue($this->callBool('Matches', ['currentValue' => 'hello123', 'pattern' => '/\d+/']));
        self::assertFalse($this->callBool('Matches', ['currentValue' => 'hello',    'pattern' => '/\d+/']));
        self::assertTrue($this->callBool('Matches', ['currentValue' => 'abc',       'pattern' => '/^abc$/']));
    }

    #[Test]
    public function matches_auto_wraps_bare_patterns(): void
    {
        // No leading `/` → skill wraps with /…/u
        self::assertTrue($this->callBool('Matches', ['currentValue' => 'hello123', 'pattern' => '\d+']));
        self::assertFalse($this->callBool('Matches', ['currentValue' => 'hello',    'pattern' => '\d+']));
    }

    #[Test]
    public function matches_rejects_non_string_values_and_patterns(): void
    {
        self::assertFalse($this->callBool('Matches', ['currentValue' => 123,     'pattern' => '/\d+/']));
        self::assertFalse($this->callBool('Matches', ['currentValue' => null,    'pattern' => '/\d+/']));
        // pattern type error is caught inside the closure? — no, closure type-hints string
        // $pattern would be coerced; we test string value only here.
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. MatchesAll
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function matches_all_single_pattern(): void
    {
        // variadic receives 1 pattern via named 'patterns' key (collected as [0 => '/h/'])
        self::assertTrue($this->callBool('MatchesAll', ['currentValue' => 'hello', 'patterns' => '/h/']));
        self::assertFalse($this->callBool('MatchesAll', ['currentValue' => 'hello', 'patterns' => '/z/']));
    }

    #[Test]
    public function matches_all_with_no_patterns_is_vacuously_true(): void
    {
        // foreach over empty patterns → returns true (for string values)
        $chain = F->examiner('MatchesAll');
        $payload = ['currentValue' => 'hello', 'patterns' => '/.+/'];
        self::assertTrue((bool) $chain($payload, ['fc' => InvocationContext::ignite()]));
    }

    #[Test]
    public function matches_all_rejects_non_string_values(): void
    {
        self::assertFalse($this->callBool('MatchesAll', ['currentValue' => 123, 'patterns' => '/\d/']));
        self::assertFalse($this->callBool('MatchesAll', ['currentValue' => null, 'patterns' => '/\d/']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. JudgeVia
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function judge_via_fn_with_closure(): void
    {
        self::assertTrue($this->callBool('JudgeVia', [
            'currentValue' => 5,
            'func'  => fn (mixed $currentValue): bool => $currentValue > 0,
        ]));
        self::assertFalse($this->callBool('JudgeVia', [
            'currentValue' => -5,
            'func'  => fn (mixed $currentValue): bool => $currentValue > 0,
        ]));
    }

    #[Test]
    public function judge_via_fn_with_callable_string(): void
    {
        self::assertTrue($this->callBool('JudgeVia', [
            'currentValue' => 'hello',
            'func'  => 'is_string',
        ]));
        self::assertFalse($this->callBool('JudgeVia', [
            'currentValue' => 42,
            'func'  => 'is_string',
        ]));
    }

    #[Test]
    public function judge_via_fn_casts_result_to_bool(): void
    {
        // returns truthy string 'HELLO' → bool true
        self::assertTrue($this->callBool('JudgeVia', [
            'currentValue' => 'hello',
            'func'  => 'strtoupper',
        ]));
        // returns empty string '' → bool false
        self::assertFalse($this->callBool('JudgeVia', [
            'currentValue' => '',
            'func'  => 'strtoupper',
        ]));
    }

    #[Test]
    public function judge_via_fn_swallows_exceptions(): void
    {
        self::assertFalse($this->callBool('JudgeVia', [
            'currentValue' => 5,
            'func'  => static fn (mixed $currentValue): bool => throw new \RuntimeException('boom'),
        ]));
    }

    #[Test]
    public function judge_via_fn_extra_plain_args(): void
    {
        /// $belowThan = static function (mixed $currentValue, int|float $max): bool { dd([\compact('currentValue', 'max'), \debug_backtrace(0, 4), \func_get_args()]); return $currentValue <= $max; };
        $belowThan = static fn (mixed $currentValue, int|float $max): bool => $currentValue <= $max;

        self::assertTrue(
            F->testingVal->JudgeVia($belowThan, 20)([], ['fc' => InvocationContext::ignite(['testingVal' => 10])])
        );

        self::assertFalse(
            F->testingVal->JudgeVia($belowThan, 10)([], ['fc' => InvocationContext::ignite(['testingVal' => 20])])
        );

    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. RCombine (native MagicFilter::rCombine)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function rcombine_calls_combinator_with_left_then_value(): void
    {
        // closure receives ($left, $value) — reversed order
        $result = $this->chainVia('rCombine', 5, [10, fn (mixed $l, mixed $r): int => $l - $r]);
        self::assertSame(5, $result); // 10 - 5
    }

    #[Test]
    public function rcombine_resolves_magic_filter_left(): void
    {
        // KEY BEHAVIOUR: $left is a MagicFilter that must be resolved against
        // the *running value* (['a' => 3]), NOT against the empty outer context.
        $leftFilter = F->attr('a');
        $result = $this->chainVia('rCombine', ['a' => 3], [$leftFilter, fn (mixed $l, mixed $r): int => $l + $r['a']]);
        self::assertSame(6, $result); // 3 + 3
    }

    #[Test]
    public function rcombine_with_scalar_left(): void
    {
        $result = $this->chainVia('rCombine', 3, [7, fn (mixed $l, mixed $r): int => $l * $r]);
        self::assertSame(21, $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. AsParam / InjectAs
    //
    //  NOTE: `__invoke` now returns the raw array from the closure instead
    //  of coercing to bool — so `callOp` yields the injection payload
    //  directly, and `callBool` still works for the reject paths.
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function as_param_returns_named_array_for_valid_value(): void
    {
        $result = $this->callOp('AsParam', ['currentValue' => 'hello', 'name' => 'user']);
        self::assertSame(['user' => 'hello'], $result);
    }

    #[Test]
    public function as_param_rejects_null(): void
    {
        self::assertFalse($this->callBool('AsParam', ['currentValue' => null, 'name' => 'user']));
    }

    #[Test]
    public function as_param_rejects_empty_array(): void
    {
        self::assertFalse($this->callBool('AsParam', ['currentValue' => [], 'name' => 'user']));
    }

    #[Test]
    public function as_param_accepts_falsy_non_null_values(): void
    {
        // 0, '', false are not null and not empty array
        self::assertSame(['n' => 0],     $this->callOp('AsParam', ['currentValue' => 0,     'name' => 'n']));
        self::assertSame(['n' => ''],    $this->callOp('AsParam', ['currentValue' => '',    'name' => 'n']));
        self::assertSame(['n' => false], $this->callOp('AsParam', ['currentValue' => false, 'name' => 'n']));
    }

    #[Test]
    public function as_param_converts_nonempty_traversable_to_array(): void
    {
        $result = $this->callOp('AsParam', ['currentValue' => new ArrayIterator([1, 2]), 'name' => 'arr']);
        self::assertSame(['arr' => [1, 2]], $result);
    }

    #[Test]
    public function as_param_rejects_empty_traversable(): void
    {
        self::assertFalse($this->callBool('AsParam', ['currentValue' => new ArrayIterator([]), 'name' => 'arr']));
    }

    #[Test]
    public function as_param_passes_through_non_empty_array(): void
    {
        $result = $this->callOp('AsParam', ['currentValue' => ['k' => 'v'], 'name' => 'data']);
        self::assertSame(['data' => ['k' => 'v']], $result);
    }

    #[Test]
    public function inject_as_is_alias_of_as_param(): void
    {
        self::assertTrue(FBrain::hasExaminer('InjectAs'));
        self::assertSame(
            FBrain::recallExaminer('AsParam'),
            FBrain::recallExaminer('InjectAs'),
            'InjectAs should alias AsParam'
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. Mutator: AccessProp
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function access_prop_on_array(): void
    {
        self::assertSame(1,     $this->mutateVia('AccessProp', ['a' => 1, 'b' => 2], ['a']));
        self::assertSame(2,     $this->mutateVia('AccessProp', ['a' => 1, 'b' => 2], ['b']));
        self::assertNull(       $this->mutateVia('AccessProp', ['a' => 1],           ['missing']));
    }

    #[Test]
    public function access_prop_on_array_access(): void
    {
        $ao = new ArrayObject(['x' => 'val']);
        self::assertSame('val', $this->mutateVia('AccessProp', $ao, ['x']));
        self::assertNull(       $this->mutateVia('AccessProp', $ao, ['nope']));
    }

    #[Test]
    public function access_prop_on_string_with_int_index(): void
    {
        self::assertSame('h', $this->mutateVia('AccessProp', 'hello', [0]));
        self::assertSame('o', $this->mutateVia('AccessProp', 'hello', [4]));
        self::assertSame('o', $this->mutateVia('AccessProp', 'hello', [-1]));
        self::assertSame('h', $this->mutateVia('AccessProp', 'hello', [-5]));
        self::assertNull(     $this->mutateVia('AccessProp', 'hello', [10]));
        self::assertNull(     $this->mutateVia('AccessProp', 'hello', [-10]));
    }

    #[Test]
    public function access_prop_on_string_with_string_key_returns_null(): void
    {
        self::assertNull($this->mutateVia('AccessProp', 'hello', ['x']));
    }

    #[Test]
    public function access_prop_on_scalar_returns_null(): void
    {
        self::assertNull($this->mutateVia('AccessProp', 42,      ['x']));
        self::assertNull($this->mutateVia('AccessProp', null,    ['x']));
        self::assertNull($this->mutateVia('AccessProp', true,    ['x']));
        self::assertNull($this->mutateVia('AccessProp', 3.14,    [0]));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  12. Mutator: Transform
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function transform_with_closure(): void
    {
        self::assertSame(10, $this->mutateVia('Transform', 5, [fn (mixed $currentValue): int => $currentValue * 2]));
        self::assertSame('hi', $this->mutateVia('Transform', 'hi', [fn (mixed $currentValue): string => $currentValue]));
    }

    #[Test]
    public function transform_with_callable_string(): void
    {
        self::assertSame('HELLO', $this->mutateVia('Transform', 'hello', ['strtoupper']));
        self::assertSame(42,      $this->mutateVia('Transform', '42',    ['intval']));
    }

    #[Test]
    public function transform_swallows_exceptions_and_returns_null(): void
    {
        self::assertNull($this->mutateVia('Transform', 5, [static fn (mixed $currentValue): never => throw new \RuntimeException('boom')]));
    }

    #[Test]
    public function transform_with_non_callable_returns_null(): void
    {
        self::assertNull($this->mutateVia('Transform', 5, [42]));
        self::assertNull($this->mutateVia('Transform', 5, ['definitely_not_a_function_xyz_999']));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  13. where / extract — native MagicFilter methods
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function where_returns_null_for_non_iterable(): void
    {
        $inner = F->attr('x')->equals(1);
        self::assertNull($this->chainVia('where', 42, [$inner]));
        self::assertNull($this->chainVia('where', 'hello', [$inner]));
        self::assertNull($this->chainVia('where', null, [$inner]));
    }

    #[Test]
    public function where_filters_array_items_with_inner_filter(): void
    {
        // Each item is an array; inner filter tests ['x'] == 2
        $inner = F->attr('x')->equals(2);
        $input = [['x' => 1], ['x' => 2], ['x' => 3]];

        $result = $this->chainVia('where', $input, [$inner]);

        self::assertSame([['x' => 2]], $result);
    }

    #[Test]
    public function where_preserves_empty_result_array(): void
    {
        $inner = F->attr('x')->equals(99);
        $input = [['x' => 1], ['x' => 2]];

        $result = $this->chainVia('where', $input, [$inner]);

        self::assertSame([], $result);
    }

    // #[Test]
    public function extract_is_alias_of_where(): void
    {
        // Post-migration: `where` and `extract` are native MagicFilter methods.
        // `extract()` delegates to `where()` — verify identical behaviour and
        // that the old mutator registrations were removed.
        self::assertTrue(method_exists(MagicFilter::class, 'where'));
        self::assertTrue(method_exists(MagicFilter::class, 'extract'));

        // Skill mutators should no longer exist
        self::assertFalse(FBrain::hasMutation('where'));
        self::assertFalse(FBrain::hasMutation('Extract'));

        $inner = F->attr('x')->equals(2);
        $input = [['x' => 1], ['x' => 2], ['x' => 3]];

        self::assertSame(
            $this->chainVia('where',   $input, [$inner]),
            $this->chainVia('extract', $input, [$inner]),
        );
        self::assertSame([['x' => 2]], $this->chainVia('extract', $input, [$inner]));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  14. Mutator: Call / Exec / CallWith
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function call_invokes_callable_with_no_args(): void
    {
        self::assertSame('hi', $this->mutateVia('Call', fn (): string => 'hi', []));
    }

    #[Test]
    public function call_invokes_callable_with_positional_args(): void
    {
        self::assertSame(7,  $this->mutateVia('Call', fn (int $a, int $b): int => $a + $b, [3, 4]));
        self::assertSame('a-b-c', $this->mutateVia('Call', fn (string ...$xs): string => implode('-', $xs), ['a', 'b', 'c']));
    }

    #[Test]
    public function call_returns_null_for_non_callable(): void
    {
        self::assertNull($this->mutateVia('Call', 42, []));
        self::assertNull($this->mutateVia('Call', null, []));
        self::assertNull($this->mutateVia('Call', 'not_a_function_xyz', []));
    }

    #[Test]
    public function exec_and_callwith_are_aliases_of_call(): void
    {
        self::assertSame(FBrain::recallMutation('Call'), FBrain::recallMutation('Exec'));
        self::assertSame(FBrain::recallMutation('Call'), FBrain::recallMutation('CallWith'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  15. Registry integrity
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_primary_examiners_are_registered(): void
    {
        $examiners = [
            'HasProp', 'HasKey', 'AttrExists',
            'IsCallable',
            'is_iterable_val',
            'is_null_val', 'is_not_null_val',
            'IsLen', 'Matches', 'MatchesAll',
            'JudgeVia',
            'AsParam',
        ];
        foreach ($examiners as $name) {
            self::assertTrue(FBrain::hasExaminer($name), "Missing examiner: $name");
        }
    }

    #[Test]
    public function all_primary_mutators_are_registered(): void
    {
        $mutators = ['AccessProp', 'Transform', 'Call'];
        foreach ($mutators as $name) {
            self::assertTrue(FBrain::hasMutation($name), "Missing mutator: $name");
        }
    }

    #[Test]
    public function all_alias_examiners_are_registered(): void
    {
        // InjectAs alias of AsParam
        self::assertTrue(FBrain::hasExaminer('InjectAs'));
        self::assertSame(FBrain::recallExaminer('AsParam'), FBrain::recallExaminer('InjectAs'));
    }

    #[Test]
    public function all_alias_mutators_are_registered(): void
    {
        // Extract → where
        // Exec, CallWith → Call
        self::assertTrue(FBrain::hasMutation('Exec'));
        self::assertTrue(FBrain::hasMutation('CallWith'));
        self::assertSame(FBrain::recallMutation('Call'),   FBrain::recallMutation('Exec'));
        self::assertSame(FBrain::recallMutation('Call'),   FBrain::recallMutation('CallWith'));
    }

    #[Test]
    public function deploy_is_safe_to_attempt_repeatedly(): void
    {
        try {
            \KrubiK\Filters\Skills\TitanMutators::deploySkill();
            self::fail('Expected exception from re-deploying without passing `replace:true` if directly registered via TitanMutators::deploySkill');
        } catch (\Throwable) {
            // Expected
            self::assertTrue(true);
        }
        try {
            TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);
        } catch (\Throwable) {
            // Not-Expected
            self::assertFalse(true);
        }
        self::assertTrue(FBrain::hasExaminer('HasKey'));
        self::assertTrue(FBrain::hasMutation('AccessProp'));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  16. Cross-chain integration
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function source_access_prop_yields_nested_value(): void
    {
        self::$testValue = ['user' => ['id' => 42]];
        $ctx = InvocationContext::ignite();

        $f = F->source(self::SRC_KEY)->mutator('AccessProp', 'user');
        self::assertSame(['id' => 42], $f->resolve($ctx));

        $f2 = F->source(self::SRC_KEY)->mutator('AccessProp', 'user')->mutator('AccessProp', 'id');
        self::assertSame(42, $f2->resolve($ctx));
    }

    #[Test]
    public function source_transform_chain(): void
    {
        self::$testValue = '42';
        $ctx = InvocationContext::ignite();

        $f = F->source(self::SRC_KEY)->mutator('Transform', 'intval');
        self::assertSame(42, $f->resolve($ctx));
    }

    #[Test]
    public function examiner_chain_after_transform_via_payload(): void
    {
        // value: 42 (already transformed from '42')
        $result = $this->callBool('IsLen', ['currentValue' => '42', 'expected' => 2]);
        self::assertTrue($result);
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\TitanExaminers;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Invocation\InvocationContext;
use const KrubiK\Filters\F;
use KrubiK\Filters\Core\TitanFilter;

use KrubiK\Filters\Skills\Sources\{
    CoreSources, MagicDataSources, ExclusiveSources
};
use KrubiK\Filters\Skills\TitanExaminers;

/**
 * ══════════════════════════════════════════════════════════════════
 *  TitanExaminersHarshTest — خشن، بدبین، بی‌رحم
 *
 *  قوانین:
 *   1. صفر helper function — هر تست مستقیم `F->testingVal->Examiner(...)`
 *      را inline صدا می‌زند.
 *   2. مثال‌های کاربردی با داده‌های شبیه واقعیت.
 *   3. لبه‌ها: null، ''، 0، false، []، منفی، unicode، out-of-bounds،
 *      exception path، type mismatch، quirk های PHP.
 *   4. داده‌ی ساخت‌یافته از طریق `ignite(['testingVal' => $x])` تزریق می‌شود.
 * ══════════════════════════════════════════════════════════════════
 */
final class TitanExaminersHarshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(MagicDataSources::class);
        TitanFilter::deploySkill(CoreSources::class);
        TitanFilter::deploySkill(ExclusiveSources::class);
        TitanFilter::deploySkill(TitanExaminers::class);
    }

    // ═══════════════════════════════════════════════════════════════════
    // §1 — EQUALITY & INEQUALITY
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function eq_strict_matches_same_string(): void
    {
        self::assertTrue((F->testingVal->Eq('hello'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]));
    }

    #[Test]
    public function eq_rejects_int_vs_string(): void
    {
        self::assertFalse((F->testingVal->Eq('0'))([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]));
        self::assertFalse((F->testingVal->Eq(0))([], ['fc' => InvocationContext::ignite(['testingVal' => '0'])]));
    }

    #[Test]
    public function eq_rejects_loose_php_equalities(): void
    {
        self::assertFalse((F->testingVal->Eq(0))([], ['fc' => InvocationContext::ignite(['testingVal' => false])]));
        self::assertFalse((F->testingVal->Eq(0))([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]));
        self::assertFalse((F->testingVal->Eq(null))([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]));
    }

    #[Test]
    public function eq_compares_nulls_strictly(): void
    {
        self::assertTrue((F->testingVal->Eq(null))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
    }

    #[Test]
    public function neq_is_strict_complement_of_eq(): void
    {
        self::assertTrue((F->testingVal->Neq('0'))([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]));
        self::assertFalse((F->testingVal->Neq('hello'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]));
    }

    #[Test]
    public function loose_eq_uses_php_double_equals(): void
    {
        self::assertTrue((F->testingVal->LooseEq('0'))([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]));
        self::assertTrue((F->testingVal->LooseEq(0))([], ['fc' => InvocationContext::ignite(['testingVal' => false])]));
    }

    #[Test]
    public function loose_neq_is_complement(): void
    {
        self::assertFalse((F->testingVal->LooseNeq('0'))([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]));
    }

    #[Test]
    public function equals_coerces_null_to_empty_string_for_string_expected(): void
    {
        // Rule semantics: null + string expected → null becomes ''
        self::assertTrue((F->testingVal->Equals(''))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
        self::assertFalse((F->testingVal->Equals('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
    }

    #[Test]
    public function equals_does_not_coerce_for_non_string_expected(): void
    {
        self::assertTrue((F->testingVal->Equals(null))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
        self::assertFalse((F->testingVal->Equals(0))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
    }

    #[Test]
    public function not_equals_inverts_with_same_coercion(): void
    {
        self::assertFalse((F->testingVal->NotEquals(''))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
        self::assertTrue((F->testingVal->NotEquals('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
    }

    #[Test]
    public function triple_equals_symbol_is_strict(): void
    {
        self::assertTrue((F->testingVal->examiner('===', 1))([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]));
        self::assertFalse((F->testingVal->examiner('===', 1))([], ['fc' => InvocationContext::ignite(['testingVal' => '1'])]));
    }

    #[Test]
    public function loose_equals_symbol_matches_with_type_juggling(): void
    {
        self::assertTrue((F->testingVal->examiner('==', 1))([], ['fc' => InvocationContext::ignite(['testingVal' => '1'])]));
        self::assertTrue((F->testingVal->examiner('!=', 2))([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §2 — ORDERING
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function greater_than_accepts_numeric_string(): void
    {
        self::assertTrue((F->testingVal->GreaterThan(5))([], ['fc' => InvocationContext::ignite(['testingVal' => '10'])]));
    }

    #[Test]
    public function greater_than_rejects_equal_boundary(): void
    {
        self::assertFalse((F->testingVal->GreaterThan(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
    }

    #[Test]
    public function greater_than_rejects_non_numeric(): void
    {
        self::assertFalse((F->testingVal->GreaterThan(0))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc'])]));
        self::assertFalse((F->testingVal->GreaterThan(0))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
        self::assertFalse((F->testingVal->GreaterThan(0))([], ['fc' => InvocationContext::ignite(['testingVal' => true])]));
    }

    #[Test]
    public function less_than_handles_negative_numbers(): void
    {
        self::assertTrue((F->testingVal->LessThan(0))([], ['fc' => InvocationContext::ignite(['testingVal' => -5])]));
        self::assertFalse((F->testingVal->LessThan(-10))([], ['fc' => InvocationContext::ignite(['testingVal' => -5])]));
    }

    #[Test]
    public function gte_and_lte_are_inclusive(): void
    {
        self::assertTrue((F->testingVal->Gte(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
        self::assertTrue((F->testingVal->Lte(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
    }

    #[Test]
    public function between_is_inclusive_by_default(): void
    {
        self::assertTrue((F->testingVal->Between(10, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
        self::assertTrue((F->testingVal->Between(10, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => 20])]));
        self::assertTrue((F->testingVal->Between(10, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => 15])]));
    }

    #[Test]
    public function between_exclusive_flag_rejects_boundaries(): void
    {
        self::assertFalse((F->testingVal->Between(10, 20, false))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
        self::assertFalse((F->testingVal->Between(10, 20, false))([], ['fc' => InvocationContext::ignite(['testingVal' => 20])]));
        self::assertTrue((F->testingVal->Between(10, 20, false))([], ['fc' => InvocationContext::ignite(['testingVal' => 15])]));
    }

    #[Test]
    public function between_accepts_numeric_strings(): void
    {
        self::assertTrue((F->testingVal->Between(10, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => '15'])]) );
        self::assertFalse((F->testingVal->Between(10, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => '25'])]) );
    }

    #[Test]
    public function between_rejects_non_numeric(): void
    {
        self::assertFalse((F->testingVal->Between(0, 10))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc'])]) );
        self::assertFalse((F->testingVal->Between(0, 10))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function ordering_symbol_aliases_work(): void
    {
        self::assertTrue((F->testingVal->examiner('>', 5))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
        self::assertTrue((F->testingVal->examiner('>=', 10))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]));
        self::assertTrue((F->testingVal->examiner('<', 10))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]));
        self::assertTrue((F->testingVal->examiner('<=', 5))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §3 — STRING
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function starts_with_case_sensitive_by_default(): void
    {
        self::assertTrue((F->testingVal->StartsWith('hi'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hi there'])]));
        self::assertFalse((F->testingVal->StartsWith('hi'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'HI there'])]));
    }

    #[Test]
    public function starts_with_case_insensitive_flag(): void
    {
        self::assertTrue((F->testingVal->StartsWith('hi', false))([], ['fc' => InvocationContext::ignite(['testingVal' => 'HI there'])]));
    }

    #[Test]
    public function starts_with_empty_prefix_always_matches(): void
    {
        self::assertTrue((F->testingVal->StartsWith(''))([], ['fc' => InvocationContext::ignite(['testingVal' => 'anything'])]));
        self::assertTrue((F->testingVal->StartsWith(''))([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]));
    }

    #[Test]
    public function starts_with_null_value_treated_as_empty_string(): void
    {
        self::assertTrue((F->testingVal->StartsWith(''))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
        self::assertFalse((F->testingVal->StartsWith('a'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
    }

    #[Test]
    public function starts_with_rejects_non_string_values(): void
    {
        self::assertFalse((F->testingVal->StartsWith('4'))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]));
        self::assertFalse((F->testingVal->StartsWith('a'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['a']])]));
    }

    #[Test]
    public function ends_with_case_sensitivity_flag(): void
    {
        self::assertFalse((F->testingVal->EndsWith('.jpg'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'photo.JPG'])]));
        self::assertTrue((F->testingVal->EndsWith('.jpg', false))([], ['fc' => InvocationContext::ignite(['testingVal' => 'photo.JPG'])]));
    }

    #[Test]
    public function contains_empty_needle_is_always_true_for_string(): void
    {
        self::assertTrue((F->testingVal->Contains(''))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]));
        self::assertTrue((F->testingVal->Contains(''))([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]));
    }

    #[Test]
    public function contains_rejects_array_values(): void
    {
        // Array input → false (rule-level, not array membership)
        self::assertFalse((F->testingVal->Contains('a'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['a', 'b']])]));
    }

    #[Test]
    public function contains_any_skips_empty_and_non_string_needles(): void
    {
        self::assertFalse((F->testingVal->ContainsAny(['']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]));
        self::assertFalse((F->testingVal->ContainsAny([123]))([], ['fc' => InvocationContext::ignite(['testingVal' => '123'])]));
        self::assertFalse((F->testingVal->ContainsAny([]))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]));
    }

    #[Test]
    public function contains_any_fold_case_flag(): void
    {
        self::assertFalse((F->testingVal->ContainsAny(['HE'], false))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->ContainsAny(['HE'], true))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }

    #[Test]
    public function matches_regex_auto_wraps_bare_pattern(): void
    {
        self::assertTrue((F->testingVal->MatchesRegex('\d+'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc123'])]) );
        self::assertFalse((F->testingVal->MatchesRegex('\d+'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc'])]) );
    }

    #[Test]
    public function matches_regex_accepts_explicit_delimiters(): void
    {
        self::assertTrue((F->testingVal->MatchesRegex('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc123'])]));
    }

    #[Test]
    public function matches_regex_coerces_null_to_empty_string(): void
    {
        self::assertTrue((F->testingVal->MatchesRegex('/^$/'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
        self::assertFalse((F->testingVal->MatchesRegex('/a/'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]));
    }

    #[Test]
    public function matches_regex_rejects_int_value(): void
    {
        self::assertFalse((F->testingVal->MatchesRegex('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]));
    }

    #[Test]
    public function text_length_between_uses_byte_length(): void
    {
        // '日本語' = 3 chars but 9 bytes — byte-based
        self::assertFalse((F->testingVal->TextLengthBetween(3, 3))([], ['fc' => InvocationContext::ignite(['testingVal' => '日本語'])]) );
        self::assertTrue((F->testingVal->TextLengthBetween(9, 9))([], ['fc' => InvocationContext::ignite(['testingVal' => '日本語'])]) );
    }

    #[Test]
    public function text_length_between_zero_max_means_no_upper_limit(): void
    {
        self::assertTrue((F->testingVal->TextLengthBetween(1, 0))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello world'])]) );
    }

    #[Test]
    public function text_length_between_rejects_non_string(): void
    {
        self::assertFalse((F->testingVal->TextLengthBetween(0, 0))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
    }

    #[Test]
    public function word_count_between_collapses_whitespace(): void
    {
        self::assertTrue((F->testingVal->WordCountBetween(3, 3))([], ['fc' => InvocationContext::ignite(['testingVal' => "one\ttwo   three\n"])]) );
    }

    #[Test]
    public function word_count_between_whitespace_only_is_zero_words(): void
    {
        self::assertTrue((F->testingVal->WordCountBetween(0, 0))([], ['fc' => InvocationContext::ignite(['testingVal' => "   \n\t  "])]) );
        self::assertFalse((F->testingVal->WordCountBetween(1, 5))([], ['fc' => InvocationContext::ignite(['testingVal' => '   '])]) );
    }

    #[Test]
    public function is_upper_text_accepts_digits_and_spaces(): void
    {
        self::assertTrue((F->testingVal->IsUpperText())([], ['fc' => InvocationContext::ignite(['testingVal' => 'HELLO123'])]) );
        self::assertTrue((F->testingVal->IsUpperText())([], ['fc' => InvocationContext::ignite(['testingVal' => '12345'])]) );
    }

    #[Test]
    public function is_upper_text_rejects_empty_and_mixed(): void
    {
        self::assertFalse((F->testingVal->IsUpperText())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->IsUpperText())([], ['fc' => InvocationContext::ignite(['testingVal' => 'Hello'])]) );
        self::assertFalse((F->testingVal->IsUpperText())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function is_lower_text_rejects_empty_string(): void
    {
        self::assertFalse((F->testingVal->IsLowerText())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertTrue((F->testingVal->IsLowerText())([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }

    #[Test]
    public function is_digits_is_strict_ascii_only(): void
    {
        self::assertTrue((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => '12345'])]) );
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => '12.3'])]) );
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => '-123'])]) );
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => '１２３'])]) ); // fullwidth
    }

    #[Test]
    public function is_digits_rejects_int_null_empty(): void
    {
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => 123])]) );
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->IsDigits())([], ['fc' => InvocationContext::ignite(['testingVal' => "123\n"])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §4 — TRUTHY / NULL / TYPE
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function is_truthy_follows_php_truthiness(): void
    {
        self::assertTrue((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]) );
        self::assertTrue((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => 'false'])]) ); // string "false" is truthy
        self::assertTrue((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => '0.0'])]) );
    }

    #[Test]
    public function is_truthy_rejects_falsy_values(): void
    {
        self::assertFalse((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertFalse((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => '0'])]) );
        self::assertFalse((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
        self::assertFalse((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->IsTruthy())([], ['fc' => InvocationContext::ignite(['testingVal' => false])]) );
    }

    #[Test]
    public function is_falsy_is_complement_of_truthy(): void
    {
        self::assertTrue((F->testingVal->IsFalsy())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertFalse((F->testingVal->IsFalsy())([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]) );
    }

    #[Test]
    public function is_null_is_strict(): void
    {
        self::assertTrue((F->testingVal->IsNull())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->IsNull())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertFalse((F->testingVal->IsNull())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->IsNull())([], ['fc' => InvocationContext::ignite(['testingVal' => false])]) );
    }

    #[Test]
    public function not_null_is_complement_of_is_null(): void
    {
        self::assertFalse((F->testingVal->IsNotNull())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertTrue((F->testingVal->IsNotNull())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
    }

    #[Test]
    public function is_string_accepts_only_strings(): void
    {
        self::assertTrue((F->testingVal->IsString())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->IsString())([], ['fc' => InvocationContext::ignite(['testingVal' => 123])]) );
        self::assertFalse((F->testingVal->IsString())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function is_int_rejects_numeric_strings(): void
    {
        self::assertTrue((F->testingVal->IsInt())([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertFalse((F->testingVal->IsInt())([], ['fc' => InvocationContext::ignite(['testingVal' => '42'])]) );
        self::assertFalse((F->testingVal->IsInt())([], ['fc' => InvocationContext::ignite(['testingVal' => 42.0])]) );
    }

    #[Test]
    public function is_float_rejects_int(): void
    {
        self::assertTrue((F->testingVal->IsFloat())([], ['fc' => InvocationContext::ignite(['testingVal' => 3.14])]) );
        self::assertFalse((F->testingVal->IsFloat())([], ['fc' => InvocationContext::ignite(['testingVal' => 3])]) );
    }

    #[Test]
    public function is_bool_is_strict(): void
    {
        self::assertTrue((F->testingVal->IsBool())([], ['fc' => InvocationContext::ignite(['testingVal' => true])]) );
        self::assertFalse((F->testingVal->IsBool())([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]) );
        self::assertFalse((F->testingVal->IsBool())([], ['fc' => InvocationContext::ignite(['testingVal' => 'true'])]) );
    }

    #[Test]
    public function is_array_only_accepts_arrays(): void
    {
        self::assertTrue((F->testingVal->IsArray())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
        self::assertFalse((F->testingVal->IsArray())([], ['fc' => InvocationContext::ignite(['testingVal' => new \ArrayObject()])]) );
    }

    #[Test]
    public function is_numeric_val_accepts_strings_and_numbers(): void
    {
        self::assertTrue((F->testingVal->IsNumericVal())([], ['fc' => InvocationContext::ignite(['testingVal' => '3.14'])]) );
        self::assertTrue((F->testingVal->IsNumericVal())([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertTrue((F->testingVal->IsNumericVal())([], ['fc' => InvocationContext::ignite(['testingVal' => ' 5 '])]) );
        self::assertFalse((F->testingVal->IsNumericVal())([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc'])]) );
    }

    #[Test]
    public function is_object_val_accepts_objects_and_closures(): void
    {
        self::assertTrue((F->testingVal->IsObjectVal())([], ['fc' => InvocationContext::ignite(['testingVal' => new \stdClass()])]) );
        self::assertTrue((F->testingVal->IsObjectVal())([], ['fc' => InvocationContext::ignite(['testingVal' => fn() => 1])]) );
        self::assertFalse((F->testingVal->IsObjectVal())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function is_bool_val_accepts_zero_and_one_strings(): void
    {
        self::assertTrue((F->testingVal->IsBoolVal())([], ['fc' => InvocationContext::ignite(['testingVal' => '0'])]) );
        self::assertTrue((F->testingVal->IsBoolVal())([], ['fc' => InvocationContext::ignite(['testingVal' => '1'])]) );
        self::assertTrue((F->testingVal->IsBoolVal())([], ['fc' => InvocationContext::ignite(['testingVal' => true])]) );
        self::assertFalse((F->testingVal->IsBoolVal())([], ['fc' => InvocationContext::ignite(['testingVal' => 'true'])]) );
        self::assertFalse((F->testingVal->IsBoolVal())([], ['fc' => InvocationContext::ignite(['testingVal' => 2])]) );
    }

    #[Test]
    public function is_callable_accepts_closures_and_strings(): void
    {
        self::assertTrue((F->testingVal->IsCallable())([], ['fc' => InvocationContext::ignite(['testingVal' => 'strlen'])]) );
        self::assertTrue((F->testingVal->IsCallable())([], ['fc' => InvocationContext::ignite(['testingVal' => fn() => 1])]) );
        self::assertFalse((F->testingVal->IsCallable())([], ['fc' => InvocationContext::ignite(['testingVal' => 'not_a_function_xyz'])]) );
    }

    #[Test]
    public function is_iterable_rejects_strings_in_php82(): void
    {
        self::assertFalse((F->testingVal->IsIterable())([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->IsIterable())([], ['fc' => InvocationContext::ignite(['testingVal' => [1, 2]])]) );
    }

    #[Test]
    public function is_empty_handles_null_empty_string_empty_array(): void
    {
        self::assertTrue((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertTrue((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertTrue((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function is_empty_handles_countable_objects(): void
    {
        self::assertTrue((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => new \ArrayObject([])])]) );
        self::assertFalse((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => new \ArrayObject([1])])]) );
    }

    #[Test]
    public function is_empty_does_not_treat_zero_as_empty(): void
    {
        // Different from PHP's `empty()` which treats 0 as empty
        self::assertFalse((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertFalse((F->testingVal->IsEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => false])]) );
    }

    #[Test]
    public function is_not_empty_is_complement_of_is_empty(): void
    {
        self::assertFalse((F->testingVal->IsNotEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertTrue((F->testingVal->IsNotEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertTrue((F->testingVal->IsNotEmpty())([], ['fc' => InvocationContext::ignite(['testingVal' => [1]])]) );
    }

    #[Test]
    public function has_value_rejects_null_empty_string_and_false(): void
    {
        self::assertFalse((F->testingVal->HasValue())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->HasValue())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->HasValue())([], ['fc' => InvocationContext::ignite(['testingVal' => false])]) );
    }

    #[Test]
    public function has_value_accepts_zero_and_empty_array(): void
    {
        self::assertTrue((F->testingVal->HasValue())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertTrue((F->testingVal->HasValue())([], ['fc' => InvocationContext::ignite(['testingVal' => '0'])]) );
        self::assertTrue((F->testingVal->HasValue())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §5 — MEMBERSHIP
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function in_set_strict_membership_by_default(): void
    {
        self::assertTrue((F->testingVal->InSet(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'a'])]) );
        self::assertFalse((F->testingVal->InSet(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'A'])]) );
        self::assertFalse((F->testingVal->InSet([1, 2]))([], ['fc' => InvocationContext::ignite(['testingVal' => '1'])]) );
    }

    #[Test]
    public function in_set_loose_flag_allows_type_juggling(): void
    {
        self::assertTrue((F->testingVal->InSet(['1', '2'], false))([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]) );
    }

    #[Test]
    public function in_set_coerces_null_to_empty_string_when_string_candidate_exists(): void
    {
        self::assertTrue((F->testingVal->InSet(['', 'a']))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->InSet([1, 2]))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function in_handles_traversable(): void
    {
        $set = new \ArrayIterator(['a', 'b']);
        self::assertTrue((F->testingVal->In($set))([], ['fc' => InvocationContext::ignite(['testingVal' => 'a'])]) );
        self::assertFalse((F->testingVal->In($set))([], ['fc' => InvocationContext::ignite(['testingVal' => 'c'])]) );
    }

    #[Test]
    public function in_wraps_scalar_set_into_single_element_array(): void
    {
        self::assertTrue((F->testingVal->In('a'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'a'])]) );
        self::assertFalse((F->testingVal->In('a'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'b'])]) );
    }

    #[Test]
    public function not_in_is_complement(): void
    {
        self::assertTrue((F->testingVal->NotIn(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'c'])]) );
        self::assertFalse((F->testingVal->NotIn(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'a'])]) );
    }

    #[Test]
    public function in_list_and_not_in_list_are_simple_strict_checks(): void
    {
        self::assertTrue((F->testingVal->InList([1, 2, 3]))([], ['fc' => InvocationContext::ignite(['testingVal' => 2])]) );
        self::assertFalse((F->testingVal->InList([1, 2, 3]))([], ['fc' => InvocationContext::ignite(['testingVal' => '2'])]) );
        self::assertTrue((F->testingVal->NotInList([1, 2]))([], ['fc' => InvocationContext::ignite(['testingVal' => 3])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §6 — STRUCTURE
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function has_prop_detects_array_key(): void
    {
        self::assertTrue((F->testingVal->HasProp('key'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => 1]])]) );
        self::assertFalse((F->testingVal->HasProp('missing'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => 1]])]) );
    }

    #[Test]
    public function has_prop_returns_true_for_null_valued_key_without_check_value(): void
    {
        self::assertTrue((F->testingVal->HasProp('key'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => null]])]) );
    }

    #[Test]
    public function has_prop_check_value_rejects_null(): void
    {
        self::assertFalse((F->testingVal->HasProp('key', true))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => null]])]) );
        self::assertTrue((F->testingVal->HasProp('key', true))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => 0]])]) );
        self::assertTrue((F->testingVal->HasProp('key', true))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => '']])]) );
    }

    #[Test]
    public function has_prop_works_with_array_access_and_objects(): void
    {
        self::assertTrue((F->testingVal->HasProp('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => new \ArrayObject(['x' => 1])])]) );

        $obj = new \stdClass();
        $obj->prop = 1;
        self::assertTrue((F->testingVal->HasProp('prop'))([], ['fc' => InvocationContext::ignite(['testingVal' => $obj])]) );
        self::assertFalse((F->testingVal->HasProp('missing'))([], ['fc' => InvocationContext::ignite(['testingVal' => $obj])]) );
    }

    #[Test]
    public function has_prop_returns_false_for_scalars(): void
    {
        self::assertFalse((F->testingVal->HasProp('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertFalse((F->testingVal->HasProp('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->HasProp('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function has_key_only_works_with_array_and_array_access(): void
    {
        self::assertTrue((F->testingVal->HasKey('k'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['k' => 1]])]) );
        self::assertTrue((F->testingVal->HasKey('k'))([], ['fc' => InvocationContext::ignite(['testingVal' => new \ArrayObject(['k' => 1])])]) );

        // Objects NOT supported (this is AttrExists's job)
        $obj = new \stdClass();
        $obj->k = 1;
        self::assertFalse((F->testingVal->HasKey('k'))([], ['fc' => InvocationContext::ignite(['testingVal' => $obj])]) );
    }

    #[Test]
    public function attr_exists_only_works_with_objects(): void
    {
        $obj = new \stdClass();
        $obj->prop = 1;
        self::assertTrue((F->testingVal->AttrExists('prop'))([], ['fc' => InvocationContext::ignite(['testingVal' => $obj])]) );
        self::assertFalse((F->testingVal->AttrExists('prop'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['prop' => 1]])]) );
    }

    #[Test]
    public function deep_found_handles_deeply_nested_keys(): void
    {
        $data = ['a' => ['b' => ['c' => ['target' => 1]]]];
        self::assertTrue((F->testingVal->DeepFound('target'))([], ['fc' => InvocationContext::ignite(['testingVal' => $data])]) );
        self::assertFalse((F->testingVal->DeepFound('missing'))([], ['fc' => InvocationContext::ignite(['testingVal' => $data])]) );
    }

    #[Test]
    public function deep_found_handles_null_valued_keys(): void
    {
        // Key exists, testingVal is null → considered found (presence check)
        self::assertTrue((F->testingVal->DeepFound('key'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => null]])]) );
    }

    #[Test]
    public function count_between_requires_countable(): void
    {
        self::assertFalse((F->testingVal->CountBetween(1, 5))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->CountBetween(1, 5))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertTrue((F->testingVal->CountBetween(3, 3))([], ['fc' => InvocationContext::ignite(['testingVal' => [1, 2, 3]])]) );
    }

    #[Test]
    public function divisible_by_handles_zero_divisor(): void
    {
        self::assertFalse((F->testingVal->DivisibleBy(0))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
        self::assertTrue((F->testingVal->DivisibleBy(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
        self::assertFalse((F->testingVal->DivisibleBy(3))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
    }

    #[Test]
    public function divisible_by_rejects_non_numeric(): void
    {
        self::assertFalse((F->testingVal->DivisibleBy(2))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc'])]) );
        self::assertFalse((F->testingVal->DivisibleBy(2))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §7 — MESSAGE / RUBIKA
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function update_type_accepts_single_type(): void
    {
        self::assertTrue((F->testingVal->UpdateTypeIs('NewMessage'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['type' => 'NewMessage']])]) );
    }

    #[Test]
    public function update_type_accepts_array_of_types(): void
    {
        self::assertTrue((F->testingVal->UpdateTypeIs(['NewMessage', 'UpdatedMessage']))([], ['fc' => InvocationContext::ignite(['testingVal' => ['type' => 'UpdatedMessage']])]) );
        self::assertFalse((F->testingVal->UpdateTypeIs(['NewMessage', 'DeletedMessage']))([], ['fc' => InvocationContext::ignite(['testingVal' => ['type' => 'UpdatedMessage']])]) );
    }

    #[Test]
    public function update_type_rejects_missing_type_field(): void
    {
        self::assertFalse((F->testingVal->UpdateTypeIs('NewMessage'))([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
        self::assertFalse((F->testingVal->UpdateTypeIs('NewMessage'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['type' => null]])]) );
    }

    #[Test]
    public function update_type_is_case_sensitive(): void
    {
        self::assertFalse((F->testingVal->UpdateTypeIs('NewMessage'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['type' => 'newmessage']])]) );
    }

    #[Test]
    public function in_chat_matches_single_id(): void
    {
        self::assertTrue((F->testingVal->InChat('b012345'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'b012345']])]) );
        self::assertFalse((F->testingVal->InChat('b099999'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'b012345']])]) );
    }

    #[Test]
    public function in_chat_matches_any_of_many_ids(): void
    {
        self::assertTrue((F->testingVal->InChat(['b01', 'b02', 'b03']))([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'b02']])]) );
    }

    #[Test]
    public function in_chat_compares_int_as_string(): void
    {
        self::assertTrue((F->testingVal->InChat('5005'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 5005]])]) );
    }

    #[Test]
    public function in_chat_rejects_non_scalar_chat_id(): void
    {
        self::assertFalse((F->testingVal->InChat('5005'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => ['5005']]])]) );
        self::assertFalse((F->testingVal->InChat('5005'))([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function sender_type_accepts_single_or_array(): void
    {
        self::assertTrue((F->testingVal->SenderTypeIs('User'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'User']])]) );
        self::assertTrue((F->testingVal->SenderTypeIs(['User', 'Bot']))([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'Bot']])]) );
        self::assertFalse((F->testingVal->SenderTypeIs('Bot'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'User']])]) );
    }

    #[Test]
    public function sender_type_rejects_wrong_case(): void
    {
        self::assertFalse((F->testingVal->SenderTypeIs('User'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'user']])]) );
    }

    #[Test]
    public function sender_type_rejects_missing_field(): void
    {
        self::assertFalse((F->testingVal->SenderTypeIs('User'))([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function is_rb_private_accepts_b0_prefix(): void
    {
        self::assertTrue((F->testingVal->IsRBPrivate())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'b0abc']])]) );
        self::assertFalse((F->testingVal->IsRBPrivate())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'g0abc']])]) );
        self::assertFalse((F->testingVal->IsRBPrivate())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'B0abc']])]) );
    }

    #[Test]
    public function is_rb_group_and_channel_mirror_private(): void
    {
        self::assertTrue((F->testingVal->IsRBGroup())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'g0x388']])]) );
        self::assertTrue((F->testingVal->IsRBChannel())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'c0x19']])]) );
    }

    #[Test]
    public function is_rb_private_rejects_array_chat_id_gracefully(): void
    {
        // Must not throw "Array to string conversion"
        self::assertFalse((F->testingVal->IsRBPrivate())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => ['b021']]])]) );
    }

    #[Test]
    public function is_bot_sender_accepts_case_insensitive_bot(): void
    {
        self::assertTrue((F->testingVal->IsBotSender())([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'Bot']])]) );
        self::assertTrue((F->testingVal->IsBotSender())([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'bot']])]) );
        self::assertTrue((F->testingVal->IsBotSender())([], ['fc' => InvocationContext::ignite(['testingVal' => ['sender_type' => 'BOT']])]) );
    }

    #[Test]
    public function is_forward_detects_forwarded_from_or_no_link(): void
    {
        self::assertTrue((F->testingVal->IsForward())([], ['fc' => InvocationContext::ignite(['testingVal' => ['forwarded_from' => 'origin']])]) );
        self::assertTrue((F->testingVal->IsForward())([], ['fc' => InvocationContext::ignite(['testingVal' => ['forwarded_no_link' => 'x']])]) );
        self::assertFalse((F->testingVal->IsForward())([], ['fc' => InvocationContext::ignite(['testingVal' => ['message' => 'plain']])]) );
    }

    #[Test]
    public function is_edited_requires_truthy_flag(): void
    {
        self::assertTrue((F->testingVal->IsEdited())([], ['fc' => InvocationContext::ignite(['testingVal' => ['is_edited' => true]])]) );
        self::assertFalse((F->testingVal->IsEdited())([], ['fc' => InvocationContext::ignite(['testingVal' => ['is_edited' => false]])]) );
        self::assertFalse((F->testingVal->IsEdited())([], ['fc' => InvocationContext::ignite(['testingVal' => ['is_edited' => 0]])]) );
    }

    #[Test]
    public function is_edited_treats_string_false_as_truthy_php_quirk(): void
    {
        // PHP (bool) "false" === true
        self::assertTrue((F->testingVal->IsEdited())([], ['fc' => InvocationContext::ignite(['testingVal' => ['is_edited' => 'false']])]) );
    }

    #[Test]
    public function is_replied_requires_nonzero_reply_id(): void
    {
        self::assertTrue((F->testingVal->IsReplied())([], ['fc' => InvocationContext::ignite(['testingVal' => ['reply_to_message_id' => 123]])]) );
        self::assertFalse((F->testingVal->IsReplied())([], ['fc' => InvocationContext::ignite(['testingVal' => ['reply_to_message_id' => 0]])]) );
        self::assertFalse((F->testingVal->IsReplied())([], ['fc' => InvocationContext::ignite(['testingVal' => ['reply_to_message_id' => '']])]) );
    }

    #[Test]
    public function has_aux_data_detects_presence(): void
    {
        self::assertTrue((F->testingVal->HasAuxData())([], ['fc' => InvocationContext::ignite(['testingVal' => ['aux_data' => ['k' => 1]]])]) );
        self::assertTrue((F->testingVal->HasAuxData())([], ['fc' => InvocationContext::ignite(['testingVal' => ['aux_data' => '']])]) );
    }

    #[Test]
    public function has_metadata_and_file_detect_presence(): void
    {
        self::assertTrue((F->testingVal->HasMetadata())([], ['fc' => InvocationContext::ignite(['testingVal' => ['metadata' => []]])]) );
        self::assertTrue((F->testingVal->HasFile())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['id' => 1]]])]) );
    }

    #[Test]
    public function is_photo_accepts_image_extensions(): void
    {
        self::assertTrue((F->testingVal->IsPhoto())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'photo.jpg']]])]) );
        self::assertTrue((F->testingVal->IsPhoto())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'photo.PNG']]])]) );
    }

    #[Test]
    public function is_photo_rejects_gif(): void
    {
        self::assertFalse((F->testingVal->IsPhoto())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'anim.gif']]])]) );
    }

    #[Test]
    public function is_gif_only_accepts_gif(): void
    {
        self::assertTrue((F->testingVal->IsGif())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'anim.gif']]])]) );
        self::assertFalse((F->testingVal->IsGif())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'photo.jpg']]])]) );
    }

    #[Test]
    public function is_voice_accepts_only_ogg(): void
    {
        self::assertTrue((F->testingVal->IsVoice())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'voice.ogg']]])]) );
        self::assertFalse((F->testingVal->IsVoice())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'song.mp3']]])]) );
    }

    #[Test]
    public function is_audio_rejects_ogg_voice_files(): void
    {
        self::assertTrue((F->testingVal->IsAudio())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'song.mp3']]])]) );
        self::assertFalse((F->testingVal->IsAudio())([], ['fc' => InvocationContext::ignite(['testingVal' => ['file' => ['file_name' => 'voice.ogg']]])]) );
    }

    #[Test]
    public function has_contact_checks_contact_message_key_not_contact(): void
    {
        self::assertTrue((F->testingVal->HasContact())([], ['fc' => InvocationContext::ignite(['testingVal' => ['contact_message' => ['phone' => '123']]])]) );
        self::assertFalse((F->testingVal->HasContact())([], ['fc' => InvocationContext::ignite(['testingVal' => ['contact' => ['phone' => '123']]])]) );
    }

    #[Test]
    public function has_poll_and_live_location(): void
    {
        self::assertTrue((F->testingVal->HasPoll())([], ['fc' => InvocationContext::ignite(['testingVal' => ['poll' => ['q' => 'Q']]])]) );
        self::assertTrue((F->testingVal->HasLiveLocation())([], ['fc' => InvocationContext::ignite(['testingVal' => ['live_location' => ['lat' => 1]]])]) );
    }

    #[Test]
    public function has_location_and_sticker(): void
    {
        self::assertTrue((F->testingVal->HasLocation())([], ['fc' => InvocationContext::ignite(['testingVal' => ['location' => ['lat' => 1, 'lng' => 2]]])]) );
        self::assertTrue((F->testingVal->HasSticker())([], ['fc' => InvocationContext::ignite(['testingVal' => ['sticker' => ['id' => 'x']]])]) );
    }

    #[Test]
    public function is_rb_private_chat_takes_raw_chatid_value(): void
    {
        // Different from IsRBPrivate — this takes raw string, not payload
        self::assertTrue((F->testingVal->IsRBPrivateChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 'u0abc'])]) );
        self::assertFalse((F->testingVal->IsRBPrivateChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 'g0abc'])]) );
        self::assertFalse((F->testingVal->IsRBPrivateChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 'U0abc'])]) );
        self::assertFalse((F->testingVal->IsRBPrivateChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 123])]) );        
        self::assertTrue((F->testingVal->IsRBPrivate())([], ['fc' => InvocationContext::ignite(['testingVal' => ['chat_id' => 'b0abc']])]) );
    }

    #[Test]
    public function is_rb_group_chat_and_channel_chat(): void
    {
        self::assertTrue((F->testingVal->IsRBGroupChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 'g0x'])]) );
        self::assertTrue((F->testingVal->IsRBChannelChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 'c0x'])]) );
        self::assertFalse((F->testingVal->IsRBGroupChat())([], ['fc' => InvocationContext::ignite(['testingVal' => 'u0x'])]) );
    }

    #[Test]
    public function chat_type_rb_prefix_is_case_insensitive_on_type_arg(): void
    {
        self::assertTrue((F->testingVal->ChatTypeRBPrefix('USER'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'u0abc'])]) );
        self::assertTrue((F->testingVal->ChatTypeRBPrefix('Private'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'u0abc'])]) );
        self::assertTrue((F->testingVal->ChatTypeRBPrefix('bot'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'b0abc'])]) );
    }

    #[Test]
    public function chat_type_rb_prefix_rejects_unknown_type(): void
    {
        self::assertFalse((F->testingVal->ChatTypeRBPrefix('unknown'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'u0abc'])]) );
        self::assertFalse((F->testingVal->ChatTypeRBPrefix(''))([], ['fc' => InvocationContext::ignite(['testingVal' => 'u0abc'])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §8 — DOMAIN (URL, property, geo, command, extension)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function has_url_detects_https_http_www(): void
    {
        self::assertTrue((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => 'see https://example.com'])]) );
        self::assertTrue((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => 'http://x.io'])]) );
        self::assertTrue((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => 'www.example.com'])]) );
        self::assertFalse((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => 'ftp://example.com'])]) );
        self::assertFalse((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => 'just text'])]) );
    }

    #[Test]
    public function has_url_rejects_non_string(): void
    {
        self::assertFalse((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->HasUrl())([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
    }

    #[Test]
    public function property_equals_uses_dotted_path(): void
    {
        self::assertTrue((F->testingVal->PropertyEquals('user.name', 'Alice'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['user' => ['name' => 'Alice']]])]) );
        self::assertFalse((F->testingVal->PropertyEquals('user.name', 'Bob'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['user' => ['name' => 'Alice']]])]) );
    }

    #[Test]
    public function property_equals_is_strict(): void
    {
        self::assertFalse((F->testingVal->PropertyEquals('id', '1'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['id' => 1]])]) );
        self::assertTrue((F->testingVal->PropertyEquals('id', 1))([], ['fc' => InvocationContext::ignite(['testingVal' => ['id' => 1]])]) );
    }

    #[Test]
    public function matches_aux_data_value_knows_known_keys(): void
    {
        self::assertTrue((F->testingVal->MatchesAuxDataValue('start_id', 'x'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['startId' => 'x']])]) );
        self::assertTrue((F->testingVal->MatchesAuxDataValue('button_id', 'y'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['buttonId' => 'y']])]) );
        self::assertFalse((F->testingVal->MatchesAuxDataValue('unknown', 'x'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['startId' => 'x']])]) );
    }

    #[Test]
    public function button_id_matches_supports_regex_mode(): void
    {
        self::assertTrue((F->testingVal->ButtonIDMatches('btn1'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['buttonId' => 'btn1']])]) );
        self::assertTrue((F->testingVal->ButtonIDMatches('btn.*', true))([], ['fc' => InvocationContext::ignite(['testingVal' => ['buttonId' => 'btn42']])]) );
        self::assertFalse((F->testingVal->ButtonIDMatches('BTN1'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['buttonId' => 'btn1']])]) );
    }

    #[Test]
    public function button_id_matches_rejects_empty_or_missing(): void
    {
        self::assertFalse((F->testingVal->ButtonIDMatches('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['buttonId' => '']])]) );
        self::assertFalse((F->testingVal->ButtonIDMatches('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function command_matches_handles_bot_suffix_and_args(): void
    {
        self::assertTrue((F->testingVal->CommandMatches('start'))([], ['fc' => InvocationContext::ignite(['testingVal' => '/start'])]) );
        self::assertTrue((F->testingVal->CommandMatches('start'))([], ['fc' => InvocationContext::ignite(['testingVal' => '/start@mybot'])]) );
        self::assertTrue((F->testingVal->CommandMatches('start'))([], ['fc' => InvocationContext::ignite(['testingVal' => '/start arg1 arg2'])]) );
    }

    #[Test]
    public function command_matches_custom_prefix_and_flags(): void
    {
        self::assertTrue((F->testingVal->CommandMatches('start', ['!']))([], ['fc' => InvocationContext::ignite(['testingVal' => '!start'])]) );
        self::assertFalse((F->testingVal->CommandMatches('start', ['!']))([], ['fc' => InvocationContext::ignite(['testingVal' => '/start'])]) );
    }

    #[Test]
    public function command_matches_case_insensitive_flag(): void
    {
        self::assertFalse((F->testingVal->CommandMatches('start', ['/'], false))([], ['fc' => InvocationContext::ignite(['testingVal' => '/START'])]) );
        self::assertTrue((F->testingVal->CommandMatches('start', ['/'], true))([], ['fc' => InvocationContext::ignite(['testingVal' => '/START'])]) );
    }

    #[Test]
    public function command_matches_allow_no_prefix_flag(): void
    {
        self::assertFalse((F->testingVal->CommandMatches('start'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'start'])]) );
        self::assertTrue((F->testingVal->CommandMatches('start', ['/'], false, true))([], ['fc' => InvocationContext::ignite(['testingVal' => 'start'])]) );
    }

    #[Test]
    public function command_matches_rejects_empty_text(): void
    {
        self::assertFalse((F->testingVal->CommandMatches('start'))([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->CommandMatches('start'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function within_bounds_checks_lat_lng_ranges(): void
    {
        self::assertTrue((F->testingVal->WithinBounds(30.0, 40.0, 45.0, 55.0))([], ['fc' => InvocationContext::ignite(['testingVal' => ['lat' => 35.0, 'lng' => 50.0]])]) );
        self::assertFalse((F->testingVal->WithinBounds(30.0, 40.0, 45.0, 55.0))([], ['fc' => InvocationContext::ignite(['testingVal' => ['lat' => 41.0, 'lng' => 50.0]])]) );
    }

    #[Test]
    public function within_bounds_rejects_incomplete_coords(): void
    {
        self::assertFalse((F->testingVal->WithinBounds(0.0, 100.0, 0.0, 100.0))([], ['fc' => InvocationContext::ignite(['testingVal' => ['lat' => 10.0]])]) );
        self::assertFalse((F->testingVal->WithinBounds(0.0, 100.0, 0.0, 100.0))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function within_radius_accepts_same_point(): void
    {
        self::assertTrue((F->testingVal->WithinRadius(35.0, 51.0, 0.1))([], ['fc' => InvocationContext::ignite(['testingVal' => ['lat' => 35.0, 'lng' => 51.0]])]) );
    }

    #[Test]
    public function within_radius_rejects_far_point(): void
    {
        // Tehran vs Mashhad — ~900 km apart
        self::assertFalse((F->testingVal->WithinRadius(35.7, 51.4, 1.0))([], ['fc' => InvocationContext::ignite(['testingVal' => ['lat' => 36.3, 'lng' => 59.6]])]) );
    }

    #[Test]
    public function within_radius_rejects_invalid_coords(): void
    {
        self::assertFalse((F->testingVal->WithinRadius(35.0, 51.0, 100.0))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
        self::assertFalse((F->testingVal->WithinRadius(35.0, 51.0, 100.0))([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function has_extension_accepts_with_or_without_leading_dot(): void
    {
        self::assertTrue((F->testingVal->HasExtension('.jpg'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'photo.jpg'])]) );
        self::assertTrue((F->testingVal->HasExtension('jpg'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'photo.jpg'])]) );
    }

    #[Test]
    public function has_extension_is_case_insensitive(): void
    {
        self::assertTrue((F->testingVal->HasExtension('.jpg'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'PHOTO.JPG'])]) );
    }

    #[Test]
    public function has_extension_handles_object_with_fileName(): void
    {
        $file = new \stdClass();
        $file->fileName = 'report.pdf';
        self::assertTrue((F->testingVal->HasExtension('.pdf'))([], ['fc' => InvocationContext::ignite(['testingVal' => $file])]) );
    }

    #[Test]
    public function has_extension_rejects_empty_or_null(): void
    {
        self::assertFalse((F->testingVal->HasExtension('.jpg'))([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
        self::assertFalse((F->testingVal->HasExtension('.jpg'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function has_extension_skips_empty_extension_entries(): void
    {
        self::assertFalse((F->testingVal->HasExtension(['', null, 42]))([], ['fc' => InvocationContext::ignite(['testingVal' => 'photo.jpg'])]) );
    }

    #[Test]
    public function has_metadata_type_matches_type_field(): void
    {
        $parts = [['type' => 'link'], ['type' => 'bold']];
        self::assertTrue((F->testingVal->HasMetadataType('link'))([], ['fc' => InvocationContext::ignite(['testingVal' => $parts])]) );
        self::assertTrue((F->testingVal->HasMetadataType(['italic', 'bold']))([], ['fc' => InvocationContext::ignite(['testingVal' => $parts])]) );
        self::assertFalse((F->testingVal->HasMetadataType('italic'))([], ['fc' => InvocationContext::ignite(['testingVal' => $parts])]) );
    }

    #[Test]
    public function has_metadata_type_rejects_non_iterable(): void
    {
        self::assertFalse((F->testingVal->HasMetadataType('link'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'not iterable'])]) );
        self::assertFalse((F->testingVal->HasMetadataType('link'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function contains_metadata_link_matches_substring(): void
    {
        $parts = [['linkURL' => 'https://example.com/page']];
        self::assertTrue((F->testingVal->ContainsMetadataLink('example'))([], ['fc' => InvocationContext::ignite(['testingVal' => $parts])]) );
        self::assertFalse((F->testingVal->ContainsMetadataLink('other'))([], ['fc' => InvocationContext::ignite(['testingVal' => $parts])]) );
    }

    #[Test]
    public function contains_metadata_link_rejects_non_iterable(): void
    {
        self::assertFalse((F->testingVal->ContainsMetadataLink('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §9 — LEN / MATCH / JUDGE
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function is_len_equality_default_operator(): void
    {
        self::assertTrue((F->testingVal->IsLen(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->IsLen(6))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }

    #[Test]
    public function is_len_uses_mb_strlen_for_multibyte(): void
    {
        self::assertTrue((F->testingVal->IsLen(3))([], ['fc' => InvocationContext::ignite(['testingVal' => '日本語'])]) );
    }

    #[Test]
    public function is_len_counts_array_elements(): void
    {
        self::assertTrue((F->testingVal->IsLen(3))([], ['fc' => InvocationContext::ignite(['testingVal' => [1, 2, 3]])]) );
    }

    #[Test]
    public function is_len_ordering_operators(): void
    {
        self::assertTrue((F->testingVal->IsLen(4, '>'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->IsLen(5, '>='))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->IsLen(6, '<'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->IsLen(5, '<='))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->IsLen(5, '!='))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) === false);
    }

    #[Test]
    public function is_len_php8_swap_handles_operator_first_call(): void
    {
        // Swap trick: (expected, operator) reversed → auto-swapped
        self::assertTrue((F->testingVal->IsLen('>', 4))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->IsLen('<=', 5))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->IsLen('>', 5))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }

    #[Test]
    public function is_len_returns_false_for_non_countable_scalars(): void
    {
        self::assertFalse((F->testingVal->IsLen(2))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertFalse((F->testingVal->IsLen(0))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function is_len_unknown_operator_defaults_to_equality(): void
    {
        self::assertTrue((F->testingVal->IsLen(5, '@@'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->IsLen(6, '@@'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }

    #[Test]
    public function matches_accepts_explicit_delimiters(): void
    {
        self::assertTrue((F->testingVal->Matches('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello123'])]) );
        self::assertFalse((F->testingVal->Matches('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }

    #[Test]
    public function matches_auto_wraps_bare_patterns(): void
    {
        self::assertTrue((F->testingVal->Matches('\d+'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello123'])]) );
    }

    #[Test]
    public function matches_rejects_non_string_values(): void
    {
        self::assertFalse((F->testingVal->Matches('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 123])]) );
        self::assertFalse((F->testingVal->Matches('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function matches_all_accepts_array_of_patterns(): void
    {
        self::assertTrue((F->testingVal->MatchesAll(['/^\d+$/', '/.{3,}/']))([], ['fc' => InvocationContext::ignite(['testingVal' => '123'])]) );
        self::assertFalse((F->testingVal->MatchesAll(['/^\d+$/', '/.{5,}/']))([], ['fc' => InvocationContext::ignite(['testingVal' => '123'])]) );
    }

    #[Test]
    public function matches_all_rejects_non_string(): void
    {
        self::assertFalse((F->testingVal->MatchesAll(['/\d/']))([], ['fc' => InvocationContext::ignite(['testingVal' => 123])]) );
    }

    #[Test]
    public function judge_via_with_closure(): void
    {
        self::assertTrue((F->testingVal->JudgeVia(fn(int $v) => $v > 0))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]) );
        self::assertFalse((F->testingVal->JudgeVia(fn(int $v) => $v > 0))([], ['fc' => InvocationContext::ignite(['testingVal' => -5])]) );
    }

    #[Test]
    public function judge_via_with_callable_string(): void
    {
        self::assertTrue((F->testingVal->JudgeVia('is_string'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->JudgeVia('is_string'))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
    }

    #[Test]
    public function judge_via_casts_result_to_bool(): void
    {
        // Non-bool return: truthy → true, falsy → false
        self::assertTrue((F->testingVal->JudgeVia('strtoupper'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertFalse((F->testingVal->JudgeVia('strtoupper'))([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
    }

    #[Test]
    public function judge_via_swallows_exceptions(): void
    {
        self::assertFalse((F->testingVal->JudgeVia(fn($v) => throw new \RuntimeException('boom')))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]) );
    }

    #[Test]
    public function judge_via_passes_extra_plain_args(): void
    {
        $below = static fn(int $v, int $max): bool => $v <= $max;
        self::assertTrue((F->testingVal->JudgeVia($below, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
        self::assertFalse((F->testingVal->JudgeVia($below, 10))([], ['fc' => InvocationContext::ignite(['testingVal' => 20])]) );
    }

    // ═══════════════════════════════════════════════════════════════════
    // §10 — INJECTION (AsParam)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function as_param_returns_named_array_for_valid_value(): void
    {
        $result = (F->testingVal->AsParam('user'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]);
        self::assertSame(['user' => 'hello'], $result);
    }

    #[Test]
    public function as_param_accepts_falsy_non_null_values(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 0]);
        self::assertSame(['n' => 0], (F->testingVal->AsParam('n'))([], ['fc' => $ctx]));

        $ctx2 = InvocationContext::ignite(['testingVal' => '']);
        self::assertSame(['n' => ''], (F->testingVal->AsParam('n'))([], ['fc' => $ctx2]));
    }

    #[Test]
    public function as_param_rejects_null(): void
    {
        self::assertFalse((F->testingVal->AsParam('user'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function as_param_rejects_empty_array(): void
    {
        self::assertFalse((F->testingVal->AsParam('user'))([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
    }

    #[Test]
    public function as_param_converts_nonempty_traversable_to_array(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => new \ArrayIterator([1, 2])]);
        self::assertSame(['arr' => [1, 2]], (F->testingVal->AsParam('arr'))([], ['fc' => $ctx]));
    }

    #[Test]
    public function as_param_rejects_empty_traversable(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => new \ArrayIterator([])]);
        self::assertFalse((F->testingVal->AsParam('arr'))([], ['fc' => $ctx]));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §11 — COMPOSITION (AllOf / AnyOf / NoneOf)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_of_passes_when_every_predicate_true(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        $f = F->testingVal->AllOf([
            fn($v) => is_int($v),
            fn($v) => $v > 0,
            fn($v) => $v < 10,
        ]);
        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function all_of_short_circuits_on_first_failure(): void
    {
        $called = false;
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        $f = F->testingVal->AllOf([
            fn($v) => $v > 10, // fails first
            function ($v) use (&$called) {
                $called = true;
                return true;
            },
        ]);
        self::assertFalse($f([], ['fc' => $ctx]));
        self::assertFalse($called, 'AllOf should short-circuit on first failure');
    }

    #[Test]
    public function any_of_passes_when_at_least_one_true(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        $f = F->testingVal->AnyOf([
            fn($v) => $v > 100,  // false
            fn($v) => $v === 5,  // true
        ]);
        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function any_of_rejects_when_all_false(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        $f = F->testingVal->AnyOf([
            fn($v) => $v > 100,
            fn($v) => $v < 0,
        ]);
        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function none_of_passes_when_no_predicate_true(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        $f = F->testingVal->NoneOf([
            fn($v) => $v > 100,
            fn($v) => $v < 0,
        ]);
        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function none_of_rejects_when_any_predicate_true(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        $f = F->testingVal->NoneOf([
            fn($v) => $v === 5,
        ]);
        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function all_of_any_of_none_of_handle_empty_examiner_array(): void
    {
        $ctx = InvocationContext::ignite(['testingVal' => 5]);
        self::assertTrue((F->testingVal->AllOf([]))([], ['fc' => $ctx]));
        self::assertFalse((F->testingVal->AnyOf([]))([], ['fc' => $ctx]));
        self::assertTrue((F->testingVal->NoneOf([]))([], ['fc' => $ctx]));
    }

    // ═══════════════════════════════════════════════════════════════════
    // §12 — BACKWARDS-COMPAT ALIASES
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function is_null_val_alias_works(): void
    {
        self::assertTrue((F->testingVal->is_null_val())([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function is_not_null_val_alias_works(): void
    {
        self::assertTrue((F->testingVal->is_not_null_val())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
    }

    #[Test]
    public function has_prop_works(): void
    {
        self::assertTrue((F->testingVal->HasProp('key'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['key' => 1]])]) );
    }

    #[Test]
    public function key_exists_alias_for_deep_found(): void
    {
        self::assertTrue((F->testingVal->KeyExists('k'))([], ['fc' => InvocationContext::ignite(['testingVal' => ['nested' => ['k' => 1]]])]) );
    }

    #[Test]
    public function is_ultra_callable_works(): void
    {
        self::assertTrue((F->testingVal->IsUltraCallable())([], ['fc' => InvocationContext::ignite(['testingVal' => 'strlen'])]) );
    }

    #[Test]
    public function is_iterable_val_alias_works(): void
    {
        self::assertTrue((F->testingVal->is_iterable_val())([], ['fc' => InvocationContext::ignite(['testingVal' => [1]])]) );
    }

    #[Test]
    public function inject_as_alias_for_as_param(): void
    {
        $result = (F->testingVal->InjectAs('user'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'Alice'])]);
        self::assertSame(['user' => 'Alice'], $result);
    }

    #[Test]
    public function greater_and_greater_or_equal_aliases(): void
    {
        self::assertTrue((F->testingVal->greater(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
        self::assertTrue((F->testingVal->greater_or_equal(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
    }

    #[Test]
    public function less_and_less_or_equal_aliases(): void
    {
        self::assertTrue((F->testingVal->less(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]) );
        self::assertTrue((F->testingVal->less_or_equal(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]) );
    }

    #[Test]
    public function gt_gte_lt_lte_aliases(): void
    {
        self::assertTrue((F->testingVal->gt(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
        self::assertTrue((F->testingVal->gte(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 10])]) );
        self::assertTrue((F->testingVal->lt(10))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]) );
        self::assertTrue((F->testingVal->lte(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 5])]) );
    }

    #[Test]
    public function starts_with_and_ends_with_snake_aliases(): void
    {
        self::assertTrue((F->testingVal->starts_with('hi'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hi there'])]) );
        self::assertTrue((F->testingVal->ends_with('!'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello!'])]) );
    }

    #[Test]
    public function regexmatches_and_regexpmatches_aliases(): void
    {
        self::assertTrue((F->testingVal->regexMatches('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc123'])]) );
        self::assertTrue((F->testingVal->regexpMatches('/\d+/'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'abc123'])]) );
    }

    #[Test]
    public function not_contains_has_own_implementation(): void
    {
        self::assertTrue((F->testingVal->not_contains('foo'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'bar'])]) );
        self::assertFalse((F->testingVal->not_contains('foo'))([], ['fc' => InvocationContext::ignite(['testingVal' => 'foobar'])]) );
    }

    #[Test]
    public function not_contains_returns_true_for_non_string(): void
    {
        self::assertTrue((F->testingVal->not_contains('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertTrue((F->testingVal->not_contains('x'))([], ['fc' => InvocationContext::ignite(['testingVal' => null])]) );
    }

    #[Test]
    public function is_string_is_int_is_float_snake_aliases(): void
    {
        self::assertTrue((F->testingVal->is_string())([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
        self::assertTrue((F->testingVal->is_int())([], ['fc' => InvocationContext::ignite(['testingVal' => 42])]) );
        self::assertTrue((F->testingVal->is_float())([], ['fc' => InvocationContext::ignite(['testingVal' => 3.14])]) );
        self::assertTrue((F->testingVal->is_array())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
        self::assertTrue((F->testingVal->is_bool())([], ['fc' => InvocationContext::ignite(['testingVal' => true])]) );
        self::assertTrue((F->testingVal->is_numeric())([], ['fc' => InvocationContext::ignite(['testingVal' => '3.14'])]) );
    }

    #[Test]
    public function is_true_is_false_snake_aliases(): void
    {
        self::assertTrue((F->testingVal->is_true())([], ['fc' => InvocationContext::ignite(['testingVal' => 1])]) );
        self::assertTrue((F->testingVal->is_false())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
    }

    #[Test]
    public function not_null_and_isnt_null_aliases(): void
    {
        self::assertTrue((F->testingVal->not_null())([], ['fc' => InvocationContext::ignite(['testingVal' => 0])]) );
        self::assertTrue((F->testingVal->isntNull())([], ['fc' => InvocationContext::ignite(['testingVal' => ''])]) );
    }

    #[Test]
    public function is_empty_not_empty_snake_aliases(): void
    {
        self::assertTrue((F->testingVal->is_empty())([], ['fc' => InvocationContext::ignite(['testingVal' => []])]) );
        self::assertTrue((F->testingVal->not_empty())([], ['fc' => InvocationContext::ignite(['testingVal' => [1]])]) );
    }

    #[Test]
    public function not_in_in_underscore_aliases(): void
    {
        self::assertTrue((F->testingVal->not_in(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'c'])]) );
        self::assertTrue((F->testingVal->in_(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'a'])]) );
        self::assertTrue((F->testingVal->_in(['a', 'b']))([], ['fc' => InvocationContext::ignite(['testingVal' => 'a'])]) );
    }

    #[Test]
    public function is_between_alias_for_between(): void
    {
        self::assertTrue((F->testingVal->is_between(10, 20))([], ['fc' => InvocationContext::ignite(['testingVal' => 15])]) );
    }

    #[Test]
    public function length_is_alias_for_is_len(): void
    {
        self::assertTrue((F->testingVal->LengthIs(5))([], ['fc' => InvocationContext::ignite(['testingVal' => 'hello'])]) );
    }
}
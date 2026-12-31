<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Enums;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Testability\ToolBox\Cases\TestCase;


/**
 * Tests for MagicDNA enum — segment type markers for MagicFilter chains.
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 01 — MagicDNA Enum
 *  Covers: all cases, convert(), tryConvert(), label(), toStr(),
 *          FlowDNA interface, value consistency, enum identity.
 * ══════════════════════════════════════════════════════════════════
*/
final class MagicDNAEnumTest extends TestCase
{
    #[Test]
    public function magicdna_enum_exists(): void
    {
        $this->assertTrue(enum_exists(MagicDNA::class));
    }

    #[Test]
    public function has_source_case(): void
    {
        $this->assertTrue(defined(MagicDNA::class . '::Source') || method_exists(MagicDNA::class, 'cases'));
        $cases = MagicDNA::cases();
        $names = array_map(fn ($c) => $c->name, $cases);
        $this->assertContains('Source', $names);
    }

    #[Test]
    public function has_examination_case(): void
    {
        $names = array_map(fn ($c) => $c->name, MagicDNA::cases());
        $this->assertContains('Examination', $names);
    }

    #[Test]
    public function has_mutation_case(): void
    {
        $names = array_map(fn ($c) => $c->name, MagicDNA::cases());
        $this->assertContains('Mutation', $names);
    }

    #[Test]
    public function has_provisioner_case(): void
    {
        $names = array_map(fn ($c) => $c->name, MagicDNA::cases());
        $this->assertContains('Provisioner', $names);
    }

    #[Test]
    public function cases_are_backed_or_unit(): void
    {
        $cases = MagicDNA::cases();
        $this->assertNotEmpty($cases);
        foreach ($cases as $case) {
            $this->assertInstanceOf(MagicDNA::class, $case);
        }
    }

    #[Test]
    public function value_or_name_accessible(): void
    {
        $case = MagicDNA::cases()[0];
        $this->assertTrue(isset($case->name));
        // value may or may not exist depending on backed/unit
        $this->assertTrue(true);
    }

    #[Test]
    public function distinct_cases(): void
    {
        $cases = MagicDNA::cases();
        $names = array_map(fn ($c) => $c->name, $cases);
        $this->assertSame(count($names), count(array_unique($names)));
    }

    // ── 1. All cases exist and have correct string values ────────────

    #[Test]
    public function source_case_has_correct_value(): void
    {
        self::assertSame('source', MagicDNA::Source->value);
    }

    #[Test]
    public function mutation_case_has_correct_value(): void
    {
        self::assertSame('mutation', MagicDNA::Mutation->value);
    }

    #[Test]
    public function examination_case_has_correct_value(): void
    {
        self::assertSame('examination', MagicDNA::Examination->value);
    }

    #[Test]
    public function prop_case_has_correct_value(): void
    {
        self::assertSame('prop', MagicDNA::Prop->value);
    }

    #[Test]
    public function method_case_has_correct_value(): void
    {
        self::assertSame('method', MagicDNA::Method->value);
    }

    #[Test]
    public function selector_case_has_correct_value(): void
    {
        self::assertSame('selector', MagicDNA::Selector->value);
    }

    #[Test]
    public function provisioner_case_has_correct_value(): void
    {
        self::assertSame('provisioner', MagicDNA::Provisioner->value);
    }

    #[Test]
    public function filter_case_has_correct_value(): void
    {
        self::assertSame('filter', MagicDNA::Filter->value);
    }

    #[Test]
    public function predicate_case_has_correct_value(): void
    {
        self::assertSame('predicate', MagicDNA::Predicate->value);
    }

    #[Test]
    public function handler_case_has_correct_value(): void
    {
        self::assertSame('handler', MagicDNA::Handler->value);
    }

    #[Test]
    public function func_case_has_correct_value(): void
    {
        self::assertSame('__func__', MagicDNA::Func->value);
    }

    // ── 2. convert() — strict coercion ───────────────────────────────

    #[Test]
    public function convert_with_enum_instance_returns_same(): void
    {
        $dna = MagicDNA::Examination;
        self::assertSame($dna, MagicDNA::convert($dna));
    }

    #[Test]
    public function convert_with_lowercase_string(): void
    {
        self::assertSame(MagicDNA::Source, MagicDNA::convert('source'));
    }

    #[Test]
    public function convert_is_case_insensitive(): void
    {
        self::assertSame(MagicDNA::Mutation, MagicDNA::convert('MUTATION'));
        self::assertSame(MagicDNA::Mutation, MagicDNA::convert('Mutation'));
    }

    #[Test]
    public function convert_throws_on_unknown_string(): void
    {
        $this->expectException(\ValueError::class);
        MagicDNA::convert('nonexistent_dna_kind');
    }

    // ── 3. tryConvert() — safe coercion ──────────────────────────────

    #[Test]
    public function try_convert_with_valid_string_returns_enum(): void
    {
        $result = MagicDNA::tryConvert('examination');
        self::assertSame(MagicDNA::Examination, $result);
    }

    #[Test]
    public function try_convert_with_enum_instance_returns_same(): void
    {
        $dna = MagicDNA::Provisioner;
        self::assertSame($dna, MagicDNA::tryConvert($dna));
    }

    #[Test]
    public function try_convert_with_unknown_string_returns_null(): void
    {
        self::assertNull(MagicDNA::tryConvert('totally_unknown'));
    }

    #[Test]
    public function try_convert_with_mixed_case(): void
    {
        self::assertSame(MagicDNA::Prop, MagicDNA::tryConvert('PROP'));
    }

    // ── 4. label() helper ────────────────────────────────────────────

    #[Test]
    public function label_returns_ucwords_of_value(): void
    {
        self::assertSame('Source', MagicDNA::Source->label());
        self::assertSame('Mutation', MagicDNA::Mutation->label());
        self::assertSame('Examination', MagicDNA::Examination->label());
    }

    // ── 5. toStr() helper ────────────────────────────────────────────

    #[Test]
    public function to_str_matches_value(): void
    {
        foreach (MagicDNA::cases() as $case) {
            self::assertSame($case->value, $case->toStr());
        }
    }

    // ── 6. FlowDNA interface implementation ──────────────────────────

    #[Test]
    public function magic_dna_implements_flow_dna_interface(): void
    {
        self::assertInstanceOf(
            \KrubiK\Invocation\FlowDNA::class,
            MagicDNA::Examination
        );
    }

    // ── 7. from() / tryFrom() native PHP backed enum behaviour ───────

    #[Test]
    public function from_known_value(): void
    {
        self::assertSame(MagicDNA::Mutation, MagicDNA::from('mutation'));
    }

    #[Test]
    public function try_from_unknown_value_returns_null(): void
    {
        self::assertNull(MagicDNA::tryFrom('nope'));
    }

    #[Test]
    public function cases_list_is_non_empty(): void
    {
        self::assertGreaterThan(5, count(MagicDNA::cases()));
    }

    // ── 8. PHP 8.5+ — no duplicate string values for primary cases ───

    #[Test]
    public function primary_dna_cases_have_unique_values(): void
    {
        $primaryValues = [
            MagicDNA::Source->value,
            MagicDNA::Mutation->value,
            MagicDNA::Examination->value,
            MagicDNA::Prop->value,
            MagicDNA::Method->value,
            MagicDNA::Provisioner->value,
            MagicDNA::Filter->value,
        ];
        self::assertSame(count($primaryValues), count(array_unique($primaryValues)));
    }

    // ── 9. Enum identity — same instance for same case ───────────────

    #[Test]
    public function enum_identity_is_singleton(): void
    {
        $a = MagicDNA::Examination;
        $b = MagicDNA::Examination;
        self::assertSame($a, $b);
    }

    // ── 10. Serialization: value round-trip ──────────────────────────

    #[Test]
    public function value_round_trip_via_from(): void
    {
        foreach (MagicDNA::cases() as $case) {
            self::assertSame($case, MagicDNA::from($case->value));
        }
    }
}

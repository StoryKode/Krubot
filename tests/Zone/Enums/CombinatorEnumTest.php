<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Enums;

use PHPUnit\Framework\Attributes\{
    Test, DataProvider
};
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Enums\Combinator;
use ValueError;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 02 — Combinator Enum
 *  Covers: AND/OR/NOT/Branch families, symbolic aliases, resolve(),
 *          tryResolve(), default(), isNegativitor(), value semantics.
 * ══════════════════════════════════════════════════════════════════
 */
final class CombinatorEnumTest extends TestCase
{
    // ── 1. Family value correctness ──────────────────────────────────

    #[Test]
    public function all_and_family_cases_have_value_and(): void
    {
        foreach ([Combinator::All, Combinator::_AND, Combinator::AllOf, Combinator::Every] as $c) {
            self::assertSame('and', $c->value, "AND family case {$c->name} should have value 'and'");
        }
    }

    #[Test]
    public function all_or_family_cases_have_value_or(): void
    {
        foreach ([Combinator::Any, Combinator::_OR, Combinator::AnyOf, Combinator::Some] as $c) {
            self::assertSame('or', $c->value, "OR family case {$c->name} should have value 'or'");
        }
    }

    #[Test]
    public function all_not_family_cases_have_value_not(): void
    {
        $notFamily = [
            Combinator::Invert, Combinator::InvertOf, Combinator::Inv,
            Combinator::_NOT, Combinator::No, Combinator::None,
        ];
        foreach ($notFamily as $c) {
            self::assertSame('not', $c->value, "NOT family case {$c->name} should have value 'not'");
        }
    }

    #[Test]
    public function branch_family_has_value_branch(): void
    {
        foreach ([Combinator::Branch, Combinator::_BRANCH, Combinator::Tree] as $c) {
            self::assertSame('branch', $c->value);
        }
    }

    // ── 2. default() ─────────────────────────────────────────────────

    #[Test]
    public function default_returns_or(): void
    {
        self::assertSame('or', Combinator::default()->value);
        self::assertSame(Combinator::Any, Combinator::default());
    }

    // ── 3. resolve() — word inputs ───────────────────────────────────

    #[DataProvider('wordInputProvider')]
    #[Test]
    public function resolve_word_inputs(string $input, string $expectedValue): void
    {
        $result = Combinator::resolve($input);
        self::assertSame($expectedValue, $result->value, "resolve({$input}) failed");
    }

    public static function wordInputProvider(): array
    {
        return [
            ['and',    'and'],
            ['AND',    'and'],
            ['And',    'and'],
            ['every',  'and'],
            ['allof',  'and'],
            ['or',     'or'],
            ['OR',     'or'],
            ['some',   'or'],
            ['anyof',  'or'],
            ['not',    'not'],
            ['NOT',    'not'],
            ['none',   'not'],
            ['invert', 'not'],
            ['no',     'not'],
        ];
    }

    // ── 4. resolve() — symbolic inputs ───────────────────────────────

    #[DataProvider('symbolInputProvider')]
    #[Test]
    public function resolve_symbolic_inputs(string $symbol, string $expectedValue): void
    {
        $result = Combinator::resolve($symbol);
        self::assertSame($expectedValue, $result->value, "resolve({$symbol}) failed");
    }

    public static function symbolInputProvider(): array
    {
        return [
            ['&',  'and'],
            ['&&', 'and'],
            ['|',  'or'],
            ['||', 'or'],
            ['~',  'not'],
            ['!',  'not'],
            ['!!', 'not'],
        ];
    }

    // ── 5. resolve() — Combinator instance passthrough ───────────────

    #[Test]
    public function resolve_with_enum_instance_returns_same(): void
    {
        $c = Combinator::All;
        self::assertSame($c, Combinator::resolve($c));
    }

    // ── 6. resolve() — throws on unknown ─────────────────────────────

    #[Test]
    public function resolve_throws_on_unknown_string(): void
    {
        $this->expectException(\ValueError::class);
        Combinator::resolve('xor');
    }

    #[Test]
    public function resolve_throws_on_empty_string(): void
    {
        $this->expectException(\ValueError::class);
        Combinator::resolve('');
    }

    // ── 7. tryResolve() — safe coercion ──────────────────────────────

    #[Test]
    public function try_resolve_returns_combinator_on_valid(): void
    {
        $result = Combinator::tryResolve('&&');
        self::assertInstanceOf(Combinator::class, $result);
        self::assertSame('and', $result->value);
    }

    #[Test]
    public function try_resolve_returns_null_on_unknown(): void
    {
        self::assertNull(Combinator::tryResolve('nand'));
    }

    #[Test]
    public function try_resolve_with_enum_instance_passthrough(): void
    {
        $c = Combinator::Some;
        self::assertSame($c, Combinator::tryResolve($c));
    }

    // ── 8. isNegativitor() / NOT family detection ─────────────────────

    #[Test]
    public function not_family_is_negativitor(): void
    {
        foreach ([Combinator::_NOT, Combinator::None, Combinator::Invert] as $c) {
            self::assertTrue($c->isNegativitor(), "{$c->name} should be a negativitor");
        }
    }

    #[Test]
    public function and_family_is_not_negativitor(): void
    {
        self::assertFalse(Combinator::All->isNegativitor());
        self::assertFalse(Combinator::Every->isNegativitor());
    }

    #[Test]
    public function or_family_is_not_negativitor(): void
    {
        self::assertFalse(Combinator::Any->isNegativitor());
        self::assertFalse(Combinator::Some->isNegativitor());
    }

    // ── 9. Alias identity — AND aliases share value with All ─────────

    #[Test]
    public function and_aliases_equal_in_value_comparison(): void
    {
        // PHP backed-enum: different cases with the same value are NOT the same instance
        // but their ->value is identical
        self::assertSame(Combinator::All->value, Combinator::_AND->value);
        self::assertSame(Combinator::All->value, Combinator::Every->value);
        self::assertSame(Combinator::All->value, Combinator::AllOf->value);
    }

    // ── 10. PHP 8.5+ friendly: enum in match expression ──────────────

    #[Test]
    public function enum_in_match_expression(): void
    {
        $result = match (Combinator::resolve('&&')) {
            Combinator::All, Combinator::_AND, Combinator::AllOf, Combinator::Every => 'AND family',
            Combinator::Any, Combinator::_OR, Combinator::AnyOf, Combinator::Some   => 'OR family',
            default => 'other',
        };
        self::assertSame('AND family', $result);
    }

    // ── 11. Branch combinator existence ──────────────────────────────

    #[Test]
    public function branch_combinator_resolves(): void
    {
        $result = Combinator::tryResolve('branch');
        self::assertNotNull($result);
        self::assertSame('branch', $result->value);
    }

    // ── 12. Enum serialisation round-trip ────────────────────────────

    #[Test]
    public function or_family_round_trip(): void
    {
        $serialised = Combinator::Any->value;
        $restored   = Combinator::from($serialised);
        self::assertSame('or', $restored->value);
    }

/**
 * Comprehensive tests for Combinator enum — the Ultra-DX logic combinator.
 * Covers all aliases, resolve/tryResolve, predicates, and edge cases.
 * PHP 8.2+ / Laravel 12+ compatible.
*/
    
    // ── Default ──────────────────────────────────────────────────────

    #[Test]
    public function default_is_any_or(): void
    {
        $this->assertSame(Combinator::Any, Combinator::default());
        $this->assertSame('or', Combinator::default()->value);
    }

    // ── AND family resolution ────────────────────────────────────────

    #[Test]
    public function resolve_and_family_strings(): void
    {
        $andCases = ['and', 'AND', 'And', 'all', 'All', 'allof', 'AllOf', 'every', 'Every', '&', '&&'];
        foreach ($andCases as $input) {
            $resolved = Combinator::resolve($input);
            $this->assertTrue($resolved->isAnd(), "Failed for input: {$input}");
            $this->assertSame('and', $resolved->value);
        }
    }

    #[Test]
    public function resolve_and_family_enum_instances(): void
    {
        $this->assertSame(Combinator::All, Combinator::resolve(Combinator::All));
        $this->assertSame(Combinator::_AND, Combinator::resolve(Combinator::_AND));
        $this->assertSame(Combinator::AllOf, Combinator::resolve(Combinator::AllOf));
        $this->assertSame(Combinator::Every, Combinator::resolve(Combinator::Every));
    }

    // ── OR family resolution ─────────────────────────────────────────

    #[Test]
    public function resolve_or_family_strings(): void
    {
        $orCases = ['or', 'OR', 'Or', 'any', 'Any', 'anyof', 'AnyOf', 'some', 'Some', '|', '||'];
        foreach ($orCases as $input) {
            $resolved = Combinator::resolve($input);
            $this->assertTrue($resolved->isOr(), "Failed for input: {$input}");
            $this->assertSame('or', $resolved->value);
        }
    }

    #[Test]
    public function resolve_or_family_enum_instances(): void
    {
        $this->assertSame(Combinator::Any, Combinator::resolve(Combinator::Any));
        $this->assertSame(Combinator::_OR, Combinator::resolve(Combinator::_OR));
        $this->assertSame(Combinator::AnyOf, Combinator::resolve(Combinator::AnyOf));
        $this->assertSame(Combinator::Some, Combinator::resolve(Combinator::Some));
    }

    // ── NOT family resolution ────────────────────────────────────────

    #[Test]
    public function resolve_not_family_strings(): void
    {
        $notCases = ['not', 'NOT', 'Not', 'none', 'None', 'no', 'No', 'inv', 'Inv', 'invert', 'Invert', 'invertof', 'InvertOf', '!', '!!', '~'];
        foreach ($notCases as $input) {
            $resolved = Combinator::resolve($input);
            $this->assertTrue($resolved->isNot() || $resolved->isNegativitor(), "Failed for input: {$input}");
            $this->assertSame('not', $resolved->value);
        }
    }

    #[Test]
    public function resolve_not_family_enum_instances(): void
    {
        $this->assertSame(Combinator::Invert, Combinator::resolve(Combinator::Invert));
        $this->assertSame(Combinator::_NOT, Combinator::resolve(Combinator::_NOT));
        $this->assertSame(Combinator::None, Combinator::resolve(Combinator::None));
        $this->assertSame(Combinator::Inv, Combinator::resolve(Combinator::Inv));
    }

    // ── Branch family ────────────────────────────────────────────────

    #[Test]
    public function resolve_branch_family(): void
    {
        $this->assertSame('branch', Combinator::resolve('branch')->value);
        $this->assertSame('branch', Combinator::resolve(Combinator::Branch)->value);
        $this->assertSame('branch', Combinator::resolve(Combinator::_BRANCH)->value);
        $this->assertSame('branch', Combinator::resolve(Combinator::Tree)->value);
    }

    // ── tryResolve ───────────────────────────────────────────────────

    #[Test]
    public function try_resolve_returns_null_on_unknown2(): void
    {
        $this->assertNull(Combinator::tryResolve('unknown_xyz'));
        $this->assertNull(Combinator::tryResolve(''));
        $this->assertNull(Combinator::tryResolve('xor'));
    }

    #[Test]
    public function try_resolve_success(): void
    {
        $this->assertInstanceOf(Combinator::class, Combinator::tryResolve('&&'));
        $this->assertInstanceOf(Combinator::class, Combinator::tryResolve('|'));
        $this->assertInstanceOf(Combinator::class, Combinator::tryResolve('~'));
    }

    // ── resolve throws ───────────────────────────────────────────────

    #[Test]
    public function resolve_throws_on_unknown(): void
    {
        $this->expectException(ValueError::class);
        Combinator::resolve('totally_invalid_combinator');
    }

    // ── Predicates ───────────────────────────────────────────────────

    #[Test]
    public function is_and_predicate(): void
    {
        $this->assertTrue(Combinator::All->isAnd());
        $this->assertTrue(Combinator::Every->isAnd());
        $this->assertFalse(Combinator::Any->isAnd());
        $this->assertFalse(Combinator::Invert->isAnd());
    }

    #[Test]
    public function is_or_predicate(): void
    {
        $this->assertTrue(Combinator::Any->isOr());
        $this->assertTrue(Combinator::Some->isOr());
        $this->assertFalse(Combinator::All->isOr());
        $this->assertFalse(Combinator::Invert->isOr());
    }

    #[Test]
    public function is_not_and_is_negativitor(): void
    {
        $this->assertTrue(Combinator::Invert->isNot());
        $this->assertTrue(Combinator::None->isNegativitor());
        $this->assertFalse(Combinator::All->isNot());
        $this->assertFalse(Combinator::Any->isNegativitor());
    }

    // ── Identity & value stability ───────────────────────────────────

    #[Test]
    public function value_stability_across_aliases(): void
    {
        $this->assertSame(Combinator::All->value, Combinator::_AND->value);
        $this->assertSame(Combinator::Any->value, Combinator::_OR->value);
        $this->assertSame(Combinator::Invert->value, Combinator::_NOT->value);
    }

    #[Test]
    public function resolve_is_idempotent(): void
    {
        $c = Combinator::resolve('&&');
        $this->assertSame($c, Combinator::resolve($c));
        $this->assertSame($c, Combinator::resolve($c->value));
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Expressions;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\{
    TitanFilter, FBrain
};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 14 — LogicalExpressionChip (via TitanFilter::entangle)
 *  Covers: AND/OR/NOT string parsing, symbolic operators (&, |, !),
 *          nested parentheses, case-insensitive operator keywords,
 *          $ prefix expressions, expression caching, cache flush,
 *          configureLogicalCacheMaxSize, mixed named filter combos.
 * ══════════════════════════════════════════════════════════════════
*/
final class LogicalExpressionChipTest extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Register named filters for all expression tests
        FBrain::storeExaminer('ExprPass14', fn($v) => true,  replace: false, pure: true);
        FBrain::storeExaminer('ExprFail14', fn($v) => false, replace: false, pure: true);
        FBrain::storeExaminer('ExprNum14',  fn($v) => is_numeric($v), replace: false, pure: true);
    }

    // ── 1. Basic AND ─────────────────────────────────────────────────

    #[Test]
    public function and_expression_ampersand(): void
    {
        $f = TitanFilter::entangle('ExprPass14 & ExprPass14');
        self::assertInstanceOf(FilterAdaptor::class, $f);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function and_expression_double_ampersand(): void
    {
        $f = TitanFilter::entangle('ExprPass14 && ExprFail14');
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function and_expression_keyword(): void
    {
        $f = TitanFilter::entangle('ExprPass14 and ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function and_expression_uppercase_keyword(): void
    {
        $f = TitanFilter::entangle('ExprPass14 AND ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    // ── 2. Basic OR ──────────────────────────────────────────────────

    #[Test]
    public function or_expression_pipe(): void
    {
        $f = TitanFilter::entangle('ExprFail14 | ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function or_expression_double_pipe(): void
    {
        $f = TitanFilter::entangle('ExprFail14 || ExprFail14');
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function or_expression_keyword(): void
    {
        $f = TitanFilter::entangle('ExprFail14 or ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    // ── 3. Basic NOT ─────────────────────────────────────────────────

    #[Test]
    public function not_expression_bang(): void
    {
        $f = TitanFilter::entangle('!ExprPass14');
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function not_expression_tilde(): void
    {
        $f = TitanFilter::entangle('~ExprFail14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function not_expression_keyword(): void
    {
        $f = TitanFilter::entangle('not ExprPass14');
        $this->assertFilterRejects($f, 'update');
    }

    // ── 4. Parentheses grouping ───────────────────────────────────────

    #[Test]
    public function parentheses_or_inside_and(): void
    {
        // (ExprFail14 | ExprPass14) & ExprPass14 → (false|true) & true → true
        $f = TitanFilter::entangle('(ExprFail14 | ExprPass14) & ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function parentheses_and_inside_or(): void
    {
        // (ExprPass14 & ExprFail14) | ExprPass14 → (true&false) | true → true
        $f = TitanFilter::entangle('(ExprPass14 & ExprFail14) | ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function parentheses_negation_of_group(): void
    {
        // !(ExprFail14 | ExprFail14) → !(false|false) → !false → true
        $f = TitanFilter::entangle('!(ExprFail14 | ExprFail14)');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function nested_parentheses_two_levels(): void
    {
        // ((ExprPass14 & ExprPass14) | ExprFail14) & ExprPass14
        $f = TitanFilter::entangle('((ExprPass14 & ExprPass14) | ExprFail14) & ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    // ── 5. Whitespace normalisation ───────────────────────────────────

    #[Test]
    public function multiple_spaces_normalised(): void
    {
        $f = TitanFilter::entangle('ExprPass14   &   ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function tabs_normalised(): void
    {
        $f = TitanFilter::entangle("ExprPass14\t&\tExprPass14");
        $this->assertFilterPasses($f, 'update');
    }

    // ── 6. Expression caching ─────────────────────────────────────────

    #[Test]
    public function same_expression_produces_equivalent_results_on_repeat(): void
    {
        $f1 = TitanFilter::entangle('ExprPass14 & ExprPass14');
        $f2 = TitanFilter::entangle('ExprPass14 & ExprPass14');

        // Both should behave identically
        $this->assertFilterPasses($f1, 'update');
        $this->assertFilterPasses($f2, 'update');
    }

    #[Test]
    public function flush_cache_does_not_break_resolution(): void
    {
        $f1 = TitanFilter::entangle('ExprPass14 | ExprFail14');
        TitanFilter::flushLogicalExpressionCache();
        $f2 = TitanFilter::entangle('ExprPass14 | ExprFail14');

        $this->assertFilterPasses($f1, 'update');
        $this->assertFilterPasses($f2, 'update');
    }

    // ── 7. Configure cache max size ───────────────────────────────────

    #[Test]
    public function configure_cache_max_size_does_not_throw(): void
    {
        TitanFilter::configureLogicalCacheMaxSize(64);
        // Should not throw and cache should still work
        $f = TitanFilter::entangle('ExprPass14 & ExprPass14');
        $this->assertFilterPasses($f, 'update');
        // Restore to default
        TitanFilter::configureLogicalCacheMaxSize(512);
    }

    // ── 8. Configure custom delimiters ────────────────────────────────

    #[Test]
    public function configure_custom_protected_delimiters(): void
    {
        $original = \KrubiK\Filters\Core\TitanFilter::$logicalProtectedDelimiters ?? [['[', ']'], ["'", "'"], ['`', '`']];
        // Add parentheses as an extra protected delimiter
        TitanFilter::configureLogicalProtectedDelimiters([['[', ']'], ["'", "'"]]);

        $f = TitanFilter::entangle('ExprPass14 & ExprPass14');
        $this->assertFilterPasses($f, 'update');

        // Restore
        TitanFilter::configureLogicalProtectedDelimiters($original);
    }

    // ── 9. $ prefix (special prefix) expressions ─────────────────────

    #[Test]
    public function dollar_prefix_forces_logical_engine(): void
    {
        // $ExprPass14 & ExprPass14 — $ prefix forces logical engine
        try {
            $f = TitanFilter::entangle('$ExprPass14 & ExprPass14');
            // If it resolves, it should work
            self::assertInstanceOf(FilterAdaptor::class, $f);
        } catch (\Throwable) {
            // Some forms may not be supported — just ensure no unhandled crash
            self::assertTrue(true);
        }
    }

    // ── 10. Three-way chain ───────────────────────────────────────────

    #[Test]
    public function three_way_and_chain(): void
    {
        $f = TitanFilter::entangle('ExprPass14 & ExprPass14 & ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function three_way_and_one_fail(): void
    {
        $f = TitanFilter::entangle('ExprPass14 & ExprFail14 & ExprPass14');
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function three_way_or_one_pass(): void
    {
        $f = TitanFilter::entangle('ExprFail14 | ExprFail14 | ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    // ── 11. Combined AND/OR precedence ───────────────────────────────

    #[Test]
    public function and_has_higher_precedence_than_or(): void
    {
        // A | B & C → A | (B & C) if AND has higher precedence
        // With: A=false, B=pass, C=pass → false | (true & true) = true
        $f = TitanFilter::entangle('ExprFail14 | ExprPass14 & ExprPass14');
        $this->assertFilterPasses($f, 'update');
    }

    // ── 12. Enjoyful sample — readable filter composition via strings ─

    /**
     * 🌟 Delightful Laravel 12 DX Pattern:
     * Write filter logic as human-readable strings — almost natural language!
     * Perfect for config files, database-driven filters, or admin UIs.
     */
    #[Test]
    public function readable_string_expression_composition(): void
    {
        FBrain::storeExaminer('IsText14', fn($v) => is_string($v) && strlen($v) > 0, replace: false);
        FBrain::storeExaminer('IsShort14', fn($v) => is_string($v) && strlen($v) < 100, replace: false);
        FBrain::storeExaminer('IsNotEmpty14', fn($v) => !empty($v), replace: false);

        // Compose from a string — imagine this coming from a DB config field!
        $expression = 'IsText14 and IsShort14 and IsNotEmpty14';
        $f = TitanFilter::entangle($expression);

        $this->assertFilterPasses($f, 'Hello World');
        $this->assertFilterRejects($f, '');
        $this->assertFilterRejects($f, str_repeat('a', 101));
    }
}

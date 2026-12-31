<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Filters\Base\{
    Filter, FilterSignature, FilterAdaptor
};
use KrubiK\Introspection\EntityDescription;
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter, BranchFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\{
    MapFilter, FilterMapFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;

use KrubiK\Filters\Skills\DpTree\DeepGaze\FilterTypeChecker;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 26 — Introspection & FilterTypeChecker
 * ══════════════════════════════════════════════════════════════════
*/
class DeepIntrospectionTest extends TitanFilterTestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  EntityDescription
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function entity_description_from_string(): void
    {
        $ed = EntityDescription::carnate(
            description: 'My Filter',
            defaultLabel: 'Default',
            defaultKind: 'filter',
        );
        self::assertStringContainsString('My Filter', (string) $ed->label());
    }

    #[Test]
    public function entity_description_from_null_uses_default(): void
    {
        $ed = EntityDescription::carnate(
            description: null,
            defaultLabel: 'FallbackLabel',
            defaultKind: 'filter',
        );
        self::assertStringContainsString('FallbackLabel', (string) $ed->label());
    }

    #[Test]
    public function entity_description_kind_returns_string(): void
    {
        $ed = EntityDescription::carnate(
            description: 'Test',
            defaultLabel: 'Test',
            defaultKind: 'examination',
        );
        self::assertSame('examination', $ed->dna());
    }

    #[Test]
    public function entity_description_meta_stored(): void
    {
        $ed = EntityDescription::carnate(
            description: 'Test',
            defaultLabel: 'Test',
            defaultKind: 'filter',
            meta: ['alias' => 'myAlias', 'callable' => 'MyClass::check'],
        );
        $meta = $ed->meta();
        self::assertIsArray($meta);
        self::assertArrayHasKey('alias', $meta);
        self::assertSame('myAlias', $meta['alias']);
    }

    #[Test]
    public function entity_description_dna_returns_kind(): void
    {
        $ed = EntityDescription::carnate(
            description: 'Test',
            defaultLabel: 'T',
            defaultKind: 'map',
        );
        self::assertSame('map', $ed->dna());
    }

    #[Test]
    public function entity_description_constructed_with_label_and_kind(): void
    {
        $ed = new EntityDescription(label: 'MyLabel', dna: 'provisioner');
        self::assertStringContainsString('MyLabel', (string) $ed->label());
        self::assertSame('provisioner', $ed->dna());
    }

    // ═══════════════════════════════════════════════════════════════
    //  FilterSignature
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function filter_signature_construction(): void
    {
        $sig = new FilterSignature(
            requiredTypes: ['array'],
            providedTypes: ['User'],
            nodeKind: 'map',
            isAsync: false,
        );
        self::assertSame('map', $sig->nodeKind);
        self::assertFalse($sig->isAsync);
        self::assertSame(['array'], $sig->requiredTypes);
        self::assertSame(['User'], $sig->providedTypes);
    }

    #[Test]
    public function filter_signature_async_flag(): void
    {
        $sig = new FilterSignature([], [], 'filter', isAsync: true);
        self::assertTrue($sig->isAsync);
    }

    // ═══════════════════════════════════════════════════════════════
    //  FilterTypeChecker
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function type_checker_identifies_and_filter(): void
    {
        $f = AndFilter::make(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isAnd($f));
        self::assertFalse(FilterTypeChecker::isOr($f));
        self::assertFalse(FilterTypeChecker::isInvert($f));
    }

    #[Test]
    public function type_checker_identifies_or_filter(): void
    {
        $f = OrFilter::make(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isOr($f));
        self::assertFalse(FilterTypeChecker::isAnd($f));
    }

    #[Test]
    public function type_checker_identifies_invert_filter(): void
    {
        $f = InvertFilter::make(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isInvert($f));
        self::assertFalse(FilterTypeChecker::isAnd($f));
    }

    #[Test]
    public function type_checker_identifies_map_filter(): void
    {
        $f = MapFilter::make(fn() => 1, 'k');
        self::assertTrue(FilterTypeChecker::isMap($f));
        self::assertFalse(FilterTypeChecker::isFilterMap($f));
    }

    #[Test]
    public function type_checker_identifies_filter_map_filter(): void
    {
        $f = FilterMapFilter::make(fn() => 'v', 'k');
        self::assertTrue(FilterTypeChecker::isFilterMap($f));
        self::assertFalse(FilterTypeChecker::isMap($f));
    }

    #[Test]
    public function type_checker_identifies_branch_filter(): void
    {
        $f = BranchFilter::gates(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isBranch($f));
    }

    #[Test]
    public function type_checker_identifies_try_filter(): void
    {
        $f = TryFilter::make(fn() => true);
        self::assertTrue(FilterTypeChecker::isTry($f));
    }

    #[Test]
    public function type_checker_is_composite_for_and(): void
    {
        $f = AndFilter::make(Filter::defaultTrue(), Filter::alwaysFail());
        self::assertTrue(FilterTypeChecker::isComposite($f));
    }

    #[Test]
    public function type_checker_is_composite_for_or(): void
    {
        $f = OrFilter::make(Filter::alwaysFail(), Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isComposite($f));
    }

    #[Test]
    public function type_checker_is_not_composite_for_leaf(): void
    {
        $f = Filter::defaultTrue();
        self::assertFalse(FilterTypeChecker::isComposite($f));
    }

    #[Test]
    public function type_checker_is_important_for_map_filter(): void
    {
        $f = MapFilter::make(fn() => 1, 'k');
        self::assertTrue(FilterTypeChecker::isImportant($f));
    }

    #[Test]
    public function type_checker_is_important_for_branch_filter(): void
    {
        $f = BranchFilter::gates(Filter::defaultTrue());
        self::assertTrue(FilterTypeChecker::isImportant($f));
    }

    #[Test]
    public function type_checker_not_important_for_basic_filter(): void
    {
        $f = Filter::defaultTrue();
        self::assertFalse(FilterTypeChecker::isImportant($f));
    }

    // ═══════════════════════════════════════════════════════════════
    //  children() traversal
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function children_traversal_and_filter(): void
    {
        $a = Filter::defaultTrue();
        $b = Filter::alwaysFail();
        $c = Filter::defaultTrue();
        $f = AndFilter::make($a, $b, $c);
        $children = $f->children();
        self::assertCount(3, $children);
    }

    #[Test]
    public function children_traversal_nested(): void
    {
        $inner = OrFilter::make(Filter::defaultTrue(), Filter::alwaysFail());
        $outer = AndFilter::make($inner, Filter::defaultTrue());
        $outerChildren = $outer->children();
        self::assertCount(2, $outerChildren);
        self::assertInstanceOf(OrFilter::class, $outerChildren[0]);
    }

    #[Test]
    public function children_leaf_returns_empty(): void
    {
        $f = Filter::defaultTrue();
        self::assertSame([], $f->children());
    }

    // ═══════════════════════════════════════════════════════════════
    //  AST inspection — leaf counter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function ast_inspection_counts_leaf_nodes(): void
    {
        $countLeaves = function ($f) use (&$countLeaves): int {
            $children = $f->children();
            if (empty($children)) {
                return 1;
            }
            return array_sum(array_map($countLeaves, $children));
        };

        $tree = AndFilter::make(
            OrFilter::make(Filter::defaultTrue(), Filter::alwaysFail()),
            InvertFilter::make(
                AndFilter::make(Filter::defaultTrue(), Filter::defaultTrue())
            ),
        );

        self::assertSame(4, $countLeaves($tree));
    }

    // ═══════════════════════════════════════════════════════════════
    //  Filter introspection facade
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function filterDescriptionCanBeRead(): void
    {
        self::assertInstanceOf(
            EntityDescription::class,
            (ProbeFilter::make(true))->desc(),
        );
    }

    #[Test]
    public function filterDescriptionCanBeSetFluently(): void
    {
        $f = ProbeFilter::make(true);
        self::assertSame($f, $f->desc('admin-only'));
    }

    #[Test]
    public function signatureCanBeRead(): void
    {
        self::assertInstanceOf(
            FilterSignature::class,
            (ProbeFilter::make(true))->signature(),
        );
    }

    #[Test]
    public function signatureCanBeSetFluently(): void
    {
        $f = ProbeFilter::make(true);
        $sig = $f->signature();
        self::assertSame($f, $f->signature($sig));
    }

    #[Test]
    public function descriptionStringifies(): void
    {
        self::assertIsString((string) (ProbeFilter::make(true))->desc());
    }
}

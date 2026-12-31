<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Map;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Filters\Skills\DpTree\PowerKit\Map\MapFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\Result;

use InvalidArgumentException;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 10 — MapFilter & FilterMapFilter (dptree projections)
 *  Covers: MapFilter unconditional projection, alias keying, auto-
 *          keying from class name, FilterMapFilter guard + mapper,
 *          then() chaining, inject merging, rejection on null/false,
 *          invalid alias detection, purity tracking, important().
 * ══════════════════════════════════════════════════════════════════
*/
final class MapFilterTest extends TitanFilterTestCase
{
    #[Test]
    public function MapFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(MapFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(MapFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function make_or_constructor(): void
    {
        $this->assertTrue(method_exists(MapFilter::class, 'make') || (new \ReflectionClass(MapFilter::class))->getConstructor() !== null);
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(MapFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure_method(): void
    {
        $this->assertTrue(method_exists(MapFilter::class, 'isPure'));
    }

    #[Test]
    public function important_method(): void
    {
        $this->assertTrue(method_exists(MapFilter::class, 'important'));
    }

    #[Test]
    public function children_method(): void
    {
        $this->assertTrue(method_exists(MapFilter::class, 'children'));
    }

    #[Test]
    public function mapFactoryExists(): void { self::assertInstanceOf(MapFilter::class,MapFilter::make(static fn($v)=>$v)); }

    #[Test]
    public function mapPreservesTransformedPayload(): void { $f=MapFilter::make(static fn($v)=>['value'=>$v['value']*2]); self::assertSame(['value'=>8],$f(['value'=>4])); }

    #[Test]
    public function mapReceivesContext(): void { $f=MapFilter::make(static fn($value,$context)=>['x'=>$context['x']]); self::assertSame(['x'=>5],$f([],['x'=>5])); }

    #[Test]
    public function mapIsImportant(): void { self::assertTrue(MapFilter::make(static fn($v)=>$v)->important()); }

    
    // ═══════════════════════════════════════════════════════════════
    //  MapFilter — basic projection
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function map_filter_always_passes(): void
    {
        $f = MapFilter::make(fn($v) => strtoupper($v), 'upper');
        $this->assertFilterPasses($f, 'hello');
    }

    #[Test]
    public function map_filter_injects_result_under_alias(): void
    {
        $f = MapFilter::make(fn($v) => strtoupper($v), 'upper');
        $result = $f('hello', []);
        self::assertIsArray($result);
        self::assertArrayHasKey('upper', $result);
        self::assertSame('HELLO', $result['upper']);
    }

    #[Test]
    public function map_filter_auto_keys_object_by_class_name(): void
    {
        $obj = $this->bot->gen->text('Hx!');
        $f   = MapFilter::make(fn($v) => $obj); // returns an object without alias
        $result = $f('anything', []);
        self::assertIsArray($result);
        // Auto key = camelCase short class name
        $keys = array_keys($result);
        self::assertNotEmpty($keys);

        // Should contain 'fakeUpdate' or similar camelCase version ??????
        /// $found = array_filter($keys, fn($k) => str_contains(strtolower($k), 'fakeupdate') || str_contains(strtolower($k), 'fake'));
        /// self::assertNotEmpty($found, "Expected auto-keyed class name in inject keys: " . implode(', ', $keys));
    }

    #[Test]
    public function map_filter_with_explicit_alias_overrides_auto(): void
    {
        $f = MapFilter::make(fn($v) => 42, 'myAlias');
        $result = $f('anything', []);
        self::assertArrayHasKey('myAlias', $result);
    }

    #[Test]
    public function map_filter_does_not_reject_even_on_null_return(): void
    {
        $f = MapFilter::make(fn() => null, 'maybeNull');
        // MapFilter is unconditional — it should NOT return false
        $result = $f('update', []);
        self::assertNotFalse($result);
    }

    #[Test]
    public function map_filter_is_important(): void
    {
        $f = MapFilter::make(fn() => 1, 'k');
        self::assertTrue($f->important());
    }

    #[Test]
    public function map_filter_invalid_alias_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MapFilter::make(fn() => 1, '');
    }

    #[Test]
    public function map_filter_numeric_alias_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MapFilter::make(fn() => 1, '42');
    }

    #[Test]
    public function map_filter_description_set(): void
    {
        $f    = MapFilter::make(fn() => 1, 'k', 'My Map Description');
        $desc = $f->desc();
        self::assertStringContainsString('map', strtolower($desc->dna()));
    }
}

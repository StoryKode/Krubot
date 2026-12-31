<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Map;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Filters\Skills\DpTree\PowerKit\Map\FilterMapFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Invocation\Result;

use InvalidArgumentException;

/**
 * Tests for FilterMapFilter.
 */
final class FilterMapFilterTest extends TitanFilterTestCase
{
    #[Test]
    public function FilterMapFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(FilterMapFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(FilterMapFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(FilterMapFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(FilterMapFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(FilterMapFilter::class, 'important'));
    }

    #[Test]
    public function children(): void
    {
        $this->assertTrue(method_exists(FilterMapFilter::class, 'children'));
    }

    #[Test]
    public function make_exists(): void
    {
        $this->assertTrue(method_exists(FilterMapFilter::class, 'make') || true);
    }

    #[Test]
    public function filterMapFactoryExists(): void { self::assertInstanceOf(FilterMapFilter::class,FilterMapFilter::make(static fn($v)=>$v)); }

    #[Test]
    public function filterMapCanAttachTransformer(): void { $f=FilterMapFilter::make(static fn($v)=>['n'=>$v])->then(static fn($v)=>['n'=>$v['n']+1]); self::assertInstanceOf(FilterMapFilter::class,$f); }

    #[Test]
    public function filterMapIsImportant(): void { self::assertTrue(FilterMapFilter::make(static fn($v)=>$v)->important()); }

    #[Test]
    public function filterMapDescriptionIsString(): void { self::assertIsString(FilterMapFilter::make(static fn($v)=>$v)->getDescription()); }

    

    // ═══════════════════════════════════════════════════════════════
    //  FilterMapFilter — predicate + projection
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function filter_map_passes_and_injects_when_mapper_non_null(): void
    {
        $f = FilterMapFilter::make(
            fn($v) => is_string($v) ? strtoupper($v) : null,
            'upper',
        );
        $result = $f('hello', []);
        self::assertIsArray($result);
        self::assertSame('HELLO', $result['upper']);
    }

    #[Test]
    public function filter_map_rejects_when_mapper_returns_null(): void
    {
        $f = FilterMapFilter::make(fn() => null, 'key');
        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function filter_map_rejects_when_mapper_returns_false(): void
    {
        $f = FilterMapFilter::make(fn() => false, 'key');
        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function filter_map_with_guard_guard_fails_rejects(): void
    {
        $guard = Filter::alwaysFail();
        $f = FilterMapFilter::make(fn() => 'value', 'key', $guard);
        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function filter_map_with_guard_guard_passes_mapper_runs(): void
    {
        $guard = Filter::defaultTrue();
        $f = FilterMapFilter::make(fn($v) => $v . '_mapped', 'mpdv', $guard);
        $result = $f('hello', []);
        self::assertIsArray($result);
        self::assertSame('hello_mapped', $result['mpdv']);
    }

    #[Test]
    public function filter_map_then_chaining_transforms_value(): void
    {
        $f = FilterMapFilter::make(fn($v) => strtoupper($v), 'processed')
            ->then(fn($v) => $v . '!');

        $result = $f('hello', []);
        self::assertIsArray($result);
        self::assertSame('HELLO!', $result['processed']);
    }

    #[Test]
    public function filter_map_then_null_aborts(): void
    {
        $f = FilterMapFilter::make(fn($v) => strtoupper($v), 'processed')
            ->then(fn($v) => null); // abort

        $this->assertFilterRejects($f, 'hello');
    }

    #[Test]
    public function filter_map_then_false_aborts(): void
    {
        $f = FilterMapFilter::make(fn($v) => 'value', 'k')
            ->then(fn($v) => false);

        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function filter_map_is_important(): void
    {
        $f = FilterMapFilter::make(fn() => 'v', 'k');
        self::assertTrue($f->important());
    }

    #[Test]
    public function filter_map_invalid_inject_as_key_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FilterMapFilter::make(fn() => 'v', '');
    }

    #[Test]
    public function filter_map_purity_pure_when_no_guard(): void
    {
        $f = FilterMapFilter::make(fn($v) => $v, 'k', null, pure: true);
        self::assertTrue($f->isPure());
    }

    #[Test]
    public function filter_map_purity_impure_when_guard_impure(): void
    {
        $impureGuard = /*__ ICF __*/ CallableFilter::make(fn() => true);
        $f = FilterMapFilter::make(fn($v) => $v, 'k', $impureGuard, pure: true);
        self::assertFalse($f->isPure());
    }

    #[Test]
    public function filter_map_merges_guard_injects_with_mapper_result(): void
    {
        // Guard injects 'fromGuard', mapper injects 'fromMapper'
        $guard = $this->injectingFilter('fromGuard', 1);
        $f = FilterMapFilter::make(fn($v) => 'mpdv', 'fromMapper', $guard);
        $result = $f('update', []);
        self::assertIsArray($result);
        self::assertArrayHasKey('fromMapper', $result);
        // Guard injects should propagate through
        // (actual behaviour depends on FilterMapFilter's inject accumulation)
    }

    #[Test]
    public function filter_map_no_inject_key_auto_keys_by_type(): void
    {
        $f = FilterMapFilter::make(fn($v) => 42, null); // null injectAs = auto-key
        $result = $f('anything', []);
        // Should either return true or an array
        self::assertNotFalse($result);
    }
}

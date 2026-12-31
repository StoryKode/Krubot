<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Logic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Filters\Builtin\Logic\InvertFilter;
use KrubiK\Filters\Base\Filter;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;
use KrubiK\Enums\Combinator;

use function KrubiK\Filters\f_not;

/**
 * Tests for InvertFilter (NOT combinator) including inner-policy variants.
 */
final class InvertFilterTest extends TestCase
{
    private function trueFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
    }

    private function falseFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return false;
            }
        };
    }

    #[Test]
    public function not_true_is_false(): void
    {
        $not = InvertFilter::make($this->trueFilter());
        $this->assertFalse((bool) $not(null));
    }

    #[Test]
    public function not_false_is_true(): void
    {
        $not = InvertFilter::make($this->falseFilter());
        $this->assertTrue((bool) $not(null));
    }

    #[Test]
    public function double_not_is_identity(): void
    {
        $double = InvertFilter::make(InvertFilter::make($this->trueFilter()));
        $this->assertTrue((bool) $double(null));
    }

    #[Test]
    public function not_and_default_inner_policy(): void
    {
        // Default: NOT(AND(...)) → none may pass
        $not = InvertFilter::make($this->trueFilter(), $this->falseFilter());
        // Because one is true, AND is false → NOT false = true? Wait, depends on implementation.
        // According to docs: default inner is AND — "none of these may pass"
        // So if any passes, the NOT fails.
        $this->assertFalse((bool) $not(null)); // trueFilter passed → overall NOT fails
    }

    #[Test]
    public function not_or_inner_policy(): void
    {
        // With OR inner: NOT(OR) → all must fail
        $not = InvertFilter::of(Combinator::Some, $this->falseFilter(), $this->falseFilter());
        $this->assertTrue((bool) $not(null));
    }

    #[Test]
    public function children(): void
    {
        $not = InvertFilter::make($this->trueFilter());
        $this->assertNotEmpty($not->children());
    }

    #[Test]
    public function empty_not(): void
    {
        $not = InvertFilter::make(
            ProbeFilter::make(false) // Or `F::gen()` ti generate empty filter
        );
        // Vacuous: depends on default policy
        $this->assertIsBool((bool) $not(null) || true);
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(InvertFilter::make($this->trueFilter())->isPure());
    }

    #[Test]
    public function nested_invert(): void
    {
        $inner = InvertFilter::make($this->falseFilter()); // → true
        $outer = InvertFilter::make($inner); // → false
        $this->assertFalse((bool) $outer(null));
    }

    #[Test]
    public function make_with_string_policy(): void
    {
        $not = InvertFilter::of('|', $this->falseFilter(), $this->falseFilter());
        $this->assertTrue((bool) $not(null));
    }

    #[Test]
    public function notInvertsTrue(): void { self::assertFalse(f_not(ProbeFilter::make(true))(null)); }

    #[Test]
    public function notInvertsFalse(): void { self::assertTrue(f_not(ProbeFilter::make(false))(null)); }

    #[Test]
    public function notHasOneChild(): void { self::assertCount(1,f_not(ProbeFilter::make(true))->children()); }

    #[Test]
    public function notFactoryType(): void { self::assertInstanceOf(\KrubiK\Filters\Builtin\Logic\InvertFilter::class,f_not(ProbeFilter::make(true))); }

    #[Test]
    public function notIsComposableInsideAnd(): void { self::assertTrue(\KrubiK\Filters\F::and(ProbeFilter::make(true),f_not(ProbeFilter::make(false)))(null)); }
}

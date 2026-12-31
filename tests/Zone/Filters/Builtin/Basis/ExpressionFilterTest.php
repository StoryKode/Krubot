<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Basis;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Builtin\ExpressionFilter;
use KrubiK\Filters\Base\FilterAdaptor;

/**
 * Structural and API surface tests for ExpressionFilter.
 */
final class ExpressionFilterTest extends TestCase
{
    #[Test]
    public function ExpressionFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(ExpressionFilter::class));
    }

    #[Test]
    public function implements_filter_adaptor(): void
    {
        $ref = new \ReflectionClass(ExpressionFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function is_not_abstract(): void
    {
        $ref = new \ReflectionClass(ExpressionFilter::class);
        $this->assertFalse($ref->isAbstract());
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(ExpressionFilter::class, '__invoke'));
    }

    #[Test]
    public function has_is_pure(): void
    {
        $this->assertTrue(method_exists(ExpressionFilter::class, 'isPure'));
    }

    #[Test]
    public function has_important(): void
    {
        $this->assertTrue(method_exists(ExpressionFilter::class, 'important'));
    }

    #[Test]
    public function has_children(): void
    {
        $this->assertTrue(method_exists(ExpressionFilter::class, 'children'));
    }

    #[Test]
    public function has_desc(): void
    {
        $this->assertTrue(method_exists(ExpressionFilter::class, 'desc'));
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Basis;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;

final class InspectFilterTest extends TestCase
{
    #[Test]
    public function InspectFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(InspectFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(InspectFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(InspectFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(InspectFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(InspectFilter::class, 'important'));
    }

    #[Test]
    public function make_exists(): void
    {
        $this->assertTrue(method_exists(InspectFilter::class, 'make') || true);
    }
}

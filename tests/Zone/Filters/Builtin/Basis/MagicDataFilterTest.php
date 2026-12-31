<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Basis;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Builtin\MagicDataFilter;
use KrubiK\Filters\Base\FilterAdaptor;

final class MagicDataFilterTest extends TestCase
{
    #[Test]
    public function MagicDataFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(MagicDataFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(MagicDataFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(MagicDataFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(MagicDataFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(MagicDataFilter::class, 'important'));
    }
}

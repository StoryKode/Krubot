<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Fallible;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilterMapFilter;
use KrubiK\Filters\Base\FilterAdaptor;

final class TryFilterMapFilterTest extends TestCase
{
    #[Test]
    public function TryFilterMap_class_exists(): void
    {
        $this->assertTrue(class_exists(TryFilterMapFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(TryFilterMapFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(TryFilterMapFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(TryFilterMapFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(TryFilterMapFilter::class, 'important'));
    }
}

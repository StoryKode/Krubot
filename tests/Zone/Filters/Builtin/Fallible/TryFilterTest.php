<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Fallible;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;
use KrubiK\Filters\Base\FilterAdaptor;

/**
 * Tests for TryFilter — fallible recovery filter.
 */
final class TryFilterTest extends TestCase
{
    #[Test]
    public function class_exists(): void
    {
        $this->assertTrue(class_exists(TryFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(TryFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(TryFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(TryFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(TryFilter::class, 'important'));
    }

    #[Test]
    public function children(): void
    {
        $this->assertTrue(method_exists(TryFilter::class, 'children'));
    }
}

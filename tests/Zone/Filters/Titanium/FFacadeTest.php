<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\MagicFilter;
use ReflectionClass;

/**
 * Tests for the static F DSL facade.
 */
final class FFacadeTest extends TestCase
{
    #[Test]
    public function f_class_exists(): void
    {
        $this->assertTrue(class_exists(F::class));
    }

    #[Test]
    public function is_final(): void
    {
        $ref = new ReflectionClass(F::class);
        $this->assertTrue($ref->isFinal());
    }

    #[Test]
    public function root_returns_magic_filter(): void
    {
        $root = F::root();
        $this->assertInstanceOf(MagicFilter::class, $root);
    }

    #[Test]
    public function attribute_returns_magic_filter(): void
    {
        $attr = F::attr('foo');
        $this->assertInstanceOf(MagicFilter::class, $attr);
    }

    #[Test]
    public function path_returns_magic_filter(): void
    {
        $path = F::path('user.name');
        $this->assertInstanceOf(MagicFilter::class, $path);
    }

    #[Test]
    public function gen_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'gen'));
    }

    #[Test]
    public function and_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'and'));
    }

    #[Test]
    public function or_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'or'));
    }

    #[Test]
    public function not_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'not'));
    }

    #[Test]
    public function branch_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'branch'));
    }

    #[Test]
    public function melt_mode_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'meltMode'));
    }

    #[Test]
    public function filter_map_method_exists(): void
    {
        $this->assertTrue(method_exists(F::class, 'filterMap'));
    }

    #[Test]
    public function constructor_is_private(): void
    {
        $ref = new ReflectionClass(F::class);
        $ctor = $ref->getConstructor();
        $this->assertTrue($ctor === null || $ctor->isPrivate());
    }
}

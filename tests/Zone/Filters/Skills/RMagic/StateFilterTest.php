<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\RMagic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Skills\Provisioners\RMagic\StateFilter;
use KrubiK\Filters\Base\FilterAdaptor;

final class StateFilterTest extends TestCase
{
    #[Test]
    public function StateFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(StateFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(StateFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(StateFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(StateFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(StateFilter::class, 'important'));
    }

    #[Test]
    public function stateFilterCanBeConstructed(): void { self::assertInstanceOf(StateFilter::class,StateFilter::make('checkout')); }

    #[Test]
    public function stateFilterFactoryMake(): void { self::assertInstanceOf(StateFilter::class,StateFilter::make('checkout')); }

    #[Test]
    public function stateFilterFactoryOf(): void { self::assertInstanceOf(StateFilter::class,StateFilter::of('checkout')); }

    #[Test]
    public function anyFactory(): void { self::assertInstanceOf(StateFilter::class,StateFilter::any()); }

    #[Test]
    public function noneFactory(): void { self::assertInstanceOf(StateFilter::class,StateFilter::none()); }

    #[Test]
    public function stateFilterIsImpure(): void { self::assertFalse((StateFilter::make('checkout'))->isPure()); }

    #[Test]
    public function missingContextRejects(): void { self::assertFalse((StateFilter::make('checkout'))(null,[])); }
}

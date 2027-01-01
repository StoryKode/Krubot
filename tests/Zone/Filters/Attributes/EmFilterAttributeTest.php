<?php
declare(strict_types=1);
namespace KrubiK\Tests;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use ReflectionClass;
use KrubiK\Attributes\{
    EmFilter, NitroAttr, AttrBouchef
};

final class EmFilterAttributeTest extends TestCase {

    #[Test]
    public function class_or_attribute_exists(): void
    {
        $this->assertTrue(
            class_exists(EmFilter::class) ||
            class_exists('KrubiK\\Filters\\Attributes\\EmFilter') ||
            attribute_exists('KrubiK\\Attributes\\EmFilter') ||
            file_exists('/src/Attributes/EmFilter.php')
        );
    }

    public function testAttributeIsRepeatable(): void {
        $r = new ReflectionClass(EmFilter::class);
        $a = $r->getAttributes(\Attribute::class)[0]->newInstance();  // builtin Attribute, not EmFilter
        self::assertTrue(($a->flags & \Attribute::IS_REPEATABLE) !== 0);
    }

    public function testAttributeStoresNamedDescriptor(): void {
        $a = AttrBouchef::chopEmFilter('NamedFactory');
        self::assertInstanceOf(NitroAttr::class, $a);
        self::assertSame(['NamedFactory'], $a->descriptors);
    }

    public function testAttributeStoresDotMethodDescriptor(): void {
        $a = AttrBouchef::chopEmFilter('.isAllowed');
        self::assertInstanceOf(NitroAttr::class, $a);
        self::assertSame(['.isAllowed'], $a->descriptors);
    }

    public function testAttributeStoresMultipleDescriptorsInOrder(): void {
        $a = AttrBouchef::chopEmFilter('.first', 'NamedFactory', '.third');
        self::assertInstanceOf(NitroAttr::class, $a);
        self::assertSame(['.first', 'NamedFactory', '.third'], $a->descriptors);
    }

    public function testAttributeAllowsZeroDescriptors(): void {
        $a = AttrBouchef::chopEmFilter();
        self::assertInstanceOf(NitroAttr::class, $a);
        self::assertSame([], $a->descriptors);
    }

    public function testChopEmFilterTypeIsEmFilterFqcn(): void {
        $a = AttrBouchef::chopEmFilter('NamedFactory');
        self::assertSame(EmFilter::class, $a->type);
    }
}

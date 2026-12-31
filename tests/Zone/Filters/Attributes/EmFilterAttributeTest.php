<?php
declare(strict_types=1);
namespace KrubiK\Tests;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use ReflectionClass;
use KrubiK\Attributes\EmFilter;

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

 public function testAttributeIsRepeatable(): void { $r=new ReflectionClass(EmFilter::class); $a=$r->getAttributes(\Attribute::class)[0]->newInstance(); self::assertTrue(($a->flags & \Attribute::IS_REPEATABLE)!==0); }
 public function testAttributeStoresNamedDescriptor(): void { $a=new EmFilter('NamedFactory'); self::assertSame(['NamedFactory'],$a->descriptors); }
 public function testAttributeStoresDotMethodDescriptor(): void { $a=new EmFilter('.isAllowed'); self::assertSame(['.isAllowed'],$a->descriptors); }
 public function testAttributeStoresMultipleDescriptorsInOrder(): void { $a=new EmFilter('.first','NamedFactory','.third'); self::assertSame(['.first','NamedFactory','.third'],$a->descriptors); }
 public function testAttributeAllowsZeroDescriptors(): void { self::assertSame([], (new EmFilter())->descriptors); }
}

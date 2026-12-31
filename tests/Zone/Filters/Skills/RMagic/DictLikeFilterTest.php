<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\RMagic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Skills\Provisioners\RMagic\DictLikeFilter;
use KrubiK\Filters\Base\FilterAdaptor;

final class DictLikeFilterTest extends TestCase
{
    #[Test]
    public function class_exists(): void
    {
        $this->assertTrue(class_exists(DictLikeFilter::class));
    }

    #[Test]
    public function implements_interface(): void
    {
        $ref = new \ReflectionClass(DictLikeFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(DictLikeFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(DictLikeFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(DictLikeFilter::class, 'important'));
    }    

    #[Test]
    public function keyExtractsTopLevelValue(): void { self::assertSame(['id'=>42],DictLikeFilter::key('id')(['id'=>42])); }

    #[Test]
    public function keyExtractsNestedValue(): void { self::assertSame(['token'=>'abc'],DictLikeFilter::key('token')(['meta'=>['token'=>'abc']])); }

    #[Test]
    public function keyUsesDefaultWhenMissing(): void { self::assertSame(['name'=>'guest'],DictLikeFilter::key('name','guest')([])); }

    #[Test]
    public function keyWithoutDefaultRejectsMissing(): void { self::assertFalse(DictLikeFilter::key('missing', DictLikeFilter::MODE_REJECT_ON_MISSING)(['a' => 1, 'b' => 2, 'c' => 4])); }

    #[Test]
    public function existsPassesForPresentKey(): void { self::assertTrue(DictLikeFilter::exists('id')(['id'=>12345])); }

    #[Test]
    public function existsRejectsMissingKey(): void { self::assertFalse(DictLikeFilter::exists('id')([])); }

    #[Test]
    public function objectPropertyIsFound(): void { $o=(object)['profile'=>(object)['name'=>'Ada']]; self::assertSame(['name'=>'Ada'],DictLikeFilter::key('name')($o)); }
}

<?php
declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Fallible;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\{
    TryFilter, TryFilterMapFilter
};

final class FallibleFiltersTest extends TestCase {
 public function testTryFilterCanWrapCallable(): void { self::assertInstanceOf(TryFilter::class,TryFilter::make(static fn()=>true)); }
 public function testTryFilterMarksImportant(): void { self::assertTrue(TryFilter::make(static fn()=>true, important: true)->important()); }
 public function testTryFilterIsImpureByDefault(): void { self::assertFalse(TryFilter::make(static fn()=>true)->isPure()); }
 public function testTryFilterMapForMapFactory(): void { self::assertInstanceOf(TryFilterMapFilter::class,TryFilterMapFilter::forMap(static fn($v)=>$v)); }
 public function testTryFilterMapForFilterMapFactory(): void { self::assertInstanceOf(TryFilterMapFilter::class,TryFilterMapFilter::forFilterMap(static fn($v)=>$v)); }
 public function testTryFilterMapMarksImportant(): void { self::assertTrue(TryFilterMapFilter::forMap(static fn($v)=>$v, important: true)->important()); }
}

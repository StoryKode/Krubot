<?php
declare(strict_types=1);
namespace Krubot\Tests\Zone\Enums;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Enums\Combinator;
use ValueError;
final class LanguageAndEnumTest extends TestCase {
 public function testDefaultCombinatorIsOr(): void { self::assertSame(Combinator::Any, Combinator::default()); }
 public function testEnumValues(): void { self::assertSame('and', Combinator::All->value); self::assertSame('or', Combinator::Any->value); self::assertSame('not', Combinator::Invert->value); }
 public function testResolveCanonicalNames(): void { self::assertSame(Combinator::All, Combinator::resolve('and')); self::assertSame(Combinator::Any, Combinator::resolve('or')); self::assertSame(Combinator::Invert, Combinator::resolve('not')); }
 public function testResolveSymbolAliases(): void { self::assertTrue(Combinator::resolve('&&')->isAnd()); self::assertTrue(Combinator::resolve('||')->isOr()); self::assertTrue(Combinator::resolve('!')->isNot()); self::assertTrue(Combinator::resolve('~')->isNot()); }
 public function testTryResolveUnknownReturnsNull(): void { self::assertNull(Combinator::tryResolve('definitely-unknown')); }
 public function testResolveUnknownThrowsValueError(): void { $this->expectException(ValueError::class); Combinator::resolve('definitely-unknown'); }
 public function testResolveAcceptsExistingEnum(): void { self::assertSame(Combinator::All, Combinator::resolve(Combinator::All)); }
 public function testBranchFamily(): void { self::assertSame('branch', Combinator::resolve('branch')->value); }
}

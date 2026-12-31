<?php
declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Base;

use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

final class FilterContractsTest extends TestCase {
 public function testProbeImplementsFilterAdaptor(): void { self::assertInstanceOf(FilterAdaptor::class,ProbeFilter::make(true)); }
 public function testProbePassesTrue(): void { self::assertTrue((ProbeFilter::make(true))(null)); }
 public function testProbeRejectsFalse(): void { self::assertFalse((ProbeFilter::make(false))(null)); }
 public function testProbePreservesInjectionArray(): void { self::assertSame(['role'=>'admin'],(ProbeFilter::make(['role'=>'admin']))(null)); }
 public function testProbeTracksCalls(): void { $f=ProbeFilter::make(true); $f(null); $f(null); self::assertSame(2,$f->calls); }
 public function testProbePurityCanBeDeclared(): void { self::assertFalse((ProbeFilter::make(true,false))->isPure()); }
 public function testDefaultTrueFactory(): void { self::assertTrue(\KrubiK\Filters\Base\Filter::defaultTrue()(null)); }
}

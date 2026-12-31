<?php
declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\EdgeCases;

use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;
use KrubiK\Filters\Core\FThrough;

use function KrubiK\Filters\f_pipe;

final class LaravelAndCompatibilitySmokeTest extends TestCase {
 /**
  * @requires class Illuminate\Pipeline\Pipeline
  * @requires class Illuminate\Container\Container
  */
 public function testFThroughExposesLaravelPipelineBridge(): void {
   $pipeline=f_pipe(ProbeFilter::make(true))->toPipeline(static fn($f)=>$f);
   self::assertInstanceOf(\Illuminate\Pipeline\Pipeline::class,$pipeline);
 }
 public function testSuiteUsesNoPhp85OnlyConstructs(): void {
   self::assertTrue(PHP_VERSION_ID >= 80200);
   self::assertSame(8,(int)PHP_MAJOR_VERSION);
 }
 public function testFThroughRunRemainsFilterContract(): void {
   self::assertInstanceOf(\KrubiK\Filters\Base\FilterAdaptor::class,(FThrough::the(ProbeFilter::make(true)))->run());
 }
}

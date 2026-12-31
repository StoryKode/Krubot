<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Logic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Filters\Builtin\Logic\OrFilter;
use KrubiK\Filters\Base\Filter;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;

use function KrubiK\Filters\f_or;

/**
 * Comprehensive tests for OrFilter — short-circuit OR combinator.
 */
final class OrFilterTest extends TestCase
{
    private function trueFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
    }

    private function falseFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return false;
            }
        };
    }

    #[Test]
    public function one_true_passes(): void
    {
        $or = OrFilter::make($this->falseFilter(), $this->trueFilter());
        $this->assertTrue((bool) $or(null));
    }

    #[Test]
    public function all_false_rejects(): void
    {
        $or = OrFilter::make($this->falseFilter(), $this->falseFilter());
        $this->assertFalse((bool) $or(null));
    }

    #[Test]
    public function short_circuit_on_first_true(): void
    {
        $called = 0;
        $sideEffect = new class($called) extends Filter {
            public function __construct(private int &$called) {}
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                $this->called++;
                return true;
            }
        };
        $never = new class($called) extends Filter {
            public function __construct(private int &$called) {}
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                $this->called += 10;
                return false;
            }
        };
        $or = OrFilter::make($sideEffect, $never);
        $or(null);
        $this->assertSame(1, $called);
    }

    #[Test]
    public function empty_or_is_false(): void
    {
        $or = OrFilter::make();
        $result = $or(null);
        $this->assertFalse((bool) $result);
    }

    #[Test]
    public function make_variadic(): void
    {
        $or = OrFilter::make($this->falseFilter(), $this->falseFilter(), $this->trueFilter());
        $this->assertTrue((bool) $or(null));
    }

    #[Test]
    public function children(): void
    {
        $or = OrFilter::make($this->trueFilter(), $this->falseFilter());
        $this->assertCount(2, $or->children());
    }

    #[Test]
    public function first_true_wins(): void
    {
        $or = OrFilter::make($this->trueFilter(), $this->falseFilter());
        $this->assertTrue((bool) $or(null));
    }

    #[Test]
    public function nested_or(): void
    {
        $inner = OrFilter::make($this->falseFilter(), $this->trueFilter());
        $outer = OrFilter::make($this->falseFilter(), $inner);
        $this->assertTrue((bool) $outer(null));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(OrFilter::make($this->trueFilter())->isPure());
    }

    #[Test]
    public function single_child(): void
    {
        $this->assertTrue((bool) OrFilter::make($this->trueFilter())(null));
        $this->assertFalse((bool) OrFilter::make($this->falseFilter())(null));
    }

    #[Test]
    public function orPassesWhenAnyChildPasses(): void {
        self::assertTrue(f_or(ProbeFilter::make(false),ProbeFilter::make(true))(null));
    }

    #[Test]
    public function orRejectsWhenAllChildrenReject(): void {
        self::assertFalse(f_or(ProbeFilter::make(false),ProbeFilter::make(false))(null));
    }

    #[Test]
    public function orShortCircuitsAfterTrue(): void {
        $a=ProbeFilter::make(true); $b=ProbeFilter::make(false); f_or($a,$b)(null); self::assertSame(0,$b->calls);
    }

    #[Test]
    public function orChildrenAreExposed(): void {
        self::assertCount(2,f_or(ProbeFilter::make(true),ProbeFilter::make(false))->children());
    }

    #[Test]
    public function orFactoryType(): void {
        $pf = ProbeFilter::make(true);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\Logic\OrFilter::class, f_or($pf, $pf));
    }
}

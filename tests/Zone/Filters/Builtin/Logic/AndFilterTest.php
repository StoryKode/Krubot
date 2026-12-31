<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Logic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Testability\ToolBox\Filters\ProbeFilter;

use KrubiK\Filters\Builtin\Logic\AndFilter;
use KrubiK\Filters\Base\Filter;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Invocation\Result;

use function KrubiK\Filters\f_and;

/**
 * Deep tests for AndFilter — short-circuit AND combinator.
 * Covers pure bool, inject-array, Result monad, and edge cases.
*/
final class AndFilterTest extends TestCase
{
    private function trueFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                return true;
            }
        };
    }

    private function falseFilter(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                return false;
            }
        };
    }

    private function injectFilter(array $data): FilterAdaptor
    {
        return new class($data) extends Filter {
            public function __construct(private array $data) {}
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                return $this->data;
            }
        };
    }

    #[Test]
    public function all_true_passes(): void
    {
        $and = AndFilter::make($this->trueFilter(), $this->trueFilter());
        $this->assertTrue((bool) $and(null));
    }

    #[Test]
    public function one_false_rejects(): void
    {
        $and = AndFilter::make($this->trueFilter(), $this->falseFilter());
        $this->assertFalse((bool) $and(null));
    }

    #[Test]
    public function short_circuit_on_first_false(): void
    {
        $called = 0;
        $sideEffect = new class($called) extends Filter {
            public function __construct(private int &$called) {}
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                $this->called++;
                return false;
            }
        };
        $never = new class($called) extends Filter {
            public function __construct(private int &$called) {}
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                $this->called += 10;
                return true;
            }
        };
        $and = AndFilter::make($sideEffect, $never);
        $and(null);
        $this->assertSame(1, $called, 'Should short-circuit and never call second filter');
    }

    #[Test]
    public function empty_and_is_true(): void
    {
        $and = AndFilter::make();
        // Empty AND is vacuously true (mathematical identity)
        $result = $and(null);
        $this->assertTrue((bool) $result || $result === [] || $result === true);
    }

    #[Test]
    public function injects_are_merged(): void
    {
        $and = AndFilter::make(
            $this->injectFilter(['a' => 1]),
            $this->injectFilter(['b' => 2]),
        );
        $result = $and(null);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('a', $result);
        $this->assertArrayHasKey('b', $result);
    }

    #[Test]
    public function make_accepts_variadic(): void
    {
        $and = AndFilter::make($this->trueFilter(), $this->trueFilter(), $this->trueFilter());
        $this->assertInstanceOf(AndFilter::class, $and);
        $this->assertTrue((bool) $and(null));
    }

    #[Test]
    public function children_returns_filters(): void
    {
        $f1 = $this->trueFilter();
        $f2 = $this->falseFilter();
        $and = AndFilter::make($f1, $f2);
        $children = $and->children();
        $this->assertCount(2, $children);
    }

    #[Test]
    public function is_pure_propagates(): void
    {
        $and = AndFilter::make($this->trueFilter());
        $this->assertTrue($and->isPure());
    }

    #[Test]
    public function single_child_and(): void
    {
        $and = AndFilter::make($this->trueFilter());
        $this->assertTrue((bool) $and(null));
    }

    #[Test]
    public function nested_and_structure(): void
    {
        $inner = AndFilter::make($this->trueFilter(), $this->trueFilter());
        $outer = AndFilter::make($inner, $this->trueFilter());
        $this->assertTrue((bool) $outer(null));
    }

    #[Test]
    public function andPassesWhenEveryChildPasses(): void { self::assertTrue(f_and(ProbeFilter::make(true),ProbeFilter::make(true))(null)); }

    #[Test]
    public function andRejectsWhenAnyChildRejects(): void { self::assertFalse(f_and(ProbeFilter::make(true),ProbeFilter::make(false))(null)); }

    #[Test]
    public function andIsShortCircuitedAfterFalse(): void { $a=ProbeFilter::make(false); $b=ProbeFilter::make(true); f_and($a,$b)(null); self::assertSame(0,$b->calls); }

    #[Test]
    public function andChildrenAreExposed(): void { $a=ProbeFilter::make(true); $b=ProbeFilter::make(true); self::assertCount(2,f_and($a,$b)->children()); }

    #[Test]
    public function andEmptyInputSemanticsAreStable(): void { self::assertInstanceOf(\KrubiK\Filters\Builtin\Logic\AndFilter::class,f_and()); }

    #[Test]
    public function andAcceptsContext(): void { self::assertTrue(f_and(ProbeFilter::make(static fn($u,$c)=>$c['ok']??false))(null,['ok'=>true])); }

}

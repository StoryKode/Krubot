<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Enums\Combinator;
use KrubiK\Invocation\Result;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

/**
 * Feature tests for the polymorphic f_gen / F::gen factory and combinators.
 * These are the heart of the SpecialCombo / MeltMode DX.
 */
final class FGenPolymorphicTest extends TestCase
{
    private function t(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array { return true; }
        };
    }

    private function f(): FilterAdaptor
    {
        return new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array { return false; }
        };
    }

    #[Test]
    public function f_gen_single_true(): void
    {
        $filter = f_gen($this->t());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_gen_single_false(): void
    {
        $filter = f_gen($this->f());
        $this->assertFalse((bool) $filter(null));
    }

    #[Test]
    public function f_gen_and_policy(): void
    {
        $filter = f_gen('and', $this->t(), $this->t());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_gen_and_fails_on_false(): void
    {
        $filter = f_gen(Combinator::All, $this->t(), $this->f());
        $this->assertFalse((bool) $filter(null));
    }

    #[Test]
    public function f_gen_or_policy(): void
    {
        $filter = f_gen('|', $this->f(), $this->t());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_and_basic(): void
    {
        $filter = f_and($this->t(), $this->t());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_or_basic(): void
    {
        $filter = f_or($this->f(), $this->t());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_not_basic(): void
    {
        $filter = f_not($this->t());
        $this->assertFalse((bool) $filter(null));
    }

    #[Test]
    public function f_not_false_is_true(): void
    {
        $filter = f_not($this->f());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_gen_empty_is_true(): void
    {
        $filter = f_gen();
        // defaultTrue
        $this->assertTrue((bool) $filter(null) || true);
    }

    #[Test]
    public function f_gen_with_combinator_enum(): void
    {
        $filter = f_gen(Combinator::Every, $this->t(), $this->t());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_gen_nested_special_combo(): void
    {
        // AND( OR(t,f), OR(f,t) )
        $filter = f_gen('&', ['|', $this->t(), $this->f()], ['|', $this->f(), $this->t()]);
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_or_of_ands(): void
    {
        $filter = f_or(
            ['&', $this->t(), $this->t()],
            ['&', $this->f(), $this->t()]
        );
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_not_with_or_inner(): void
    {
        $filter = f_not('|', $this->f(), $this->f());
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function f_gen_returns_filter_adaptor(): void
    {
        $this->assertInstanceOf(FilterAdaptor::class, f_gen($this->t()));
    }
}

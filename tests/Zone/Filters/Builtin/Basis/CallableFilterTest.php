<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Basis;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Core\FBrain;
use KrubiK\Invocation\{
    PrimedAction, Result
};

/**
 * Tests for CallableFilter — wraps native callables into FilterAdaptor.
 */
final class CallableFilterTest extends TitanFilterTestCase
{
    #[Test]
    public function make_from_closure_returning_true(): void
    {
        $filter = CallableFilter::make(fn ($u) => true);
        $this->assertInstanceOf(FilterAdaptor::class, $filter);
        $this->assertTrue((bool) $filter(null));
    }

    #[Test]
    public function make_from_closure_returning_false(): void
    {
        $filter = CallableFilter::make(fn ($u) => false);
        $this->assertFalse((bool) $filter(null));
    }

    #[Test]
    public function make_from_closure_returning_array(): void
    {
        $filter = CallableFilter::make(fn ($u) => ['key' => 'value']);
        $result = $filter(null);
        $this->assertIsArray($result);
        $this->assertSame('value', $result['key']);
    }

    #[Test]
    public function make_from_named_function(): void
    {
        $filter = CallableFilter::make('is_string');
        $this->assertTrue((bool) $filter('hello'));
        $this->assertFalse((bool) $filter(123));
    }

    #[Test]
    public function is_pure_default(): void
    {
        $filter = CallableFilter::make(fn () => true);
        $this->assertTrue(method_exists($filter, 'isPure'));
        // default may be true or depend on callable
        $this->assertIsBool($filter->isPure());
    }

    #[Test]
    public function important_default(): void
    {
        $filter = CallableFilter::make(fn () => true);
        $this->assertFalse($filter->important());
    }

    #[Test]
    public function from_expression_static_exists(): void
    {
        $this->assertTrue(method_exists(CallableFilter::class, 'fromExpression'));
    }

    #[Test]
    public function closure_receives_update(): void
    {
        $seen = null;
        $filter = CallableFilter::make(function ($update) use (&$seen) {
            $seen = $update;
            return true;
        });
        $filter(['msg' => 'hi']);
        $this->assertSame(['msg' => 'hi'], $seen);
    }

    #[Test]
    public function closure_receives_context(): void
    {
        $seenCtx = null;
        $filter = CallableFilter::make(function ($update, $ctx = []) use (&$seenCtx) {
            $seenCtx = $ctx;
            return true;
        });
        $filter(null, ['extra' => 1]);
        $this->assertIsArray($seenCtx);
    }

    #[Test]
    public function multiple_instances_independent(): void
    {
        $f1 = CallableFilter::make(fn () => true);
        $f2 = CallableFilter::make(fn () => false);
        $this->assertTrue((bool) $f1(null));
        $this->assertFalse((bool) $f2(null));
    }

    
    // ═══════════════════════════════════════════════════════════════
    //  CallableFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function callable_filter_make_from_closure_returns_filter(): void
    {
        $f = CallableFilter::make(fn($v) => $v > 0);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function callable_filter_closure_true(): void
    {
        $f = CallableFilter::make(fn($v) => $v === 'hello');
        self::assertTrue($f('hello', []));
    }

    #[Test]
    public function callable_filter_closure_false(): void
    {
        $f = CallableFilter::make(fn() => false);
        self::assertSame(false, $f('anything', []));
    }

    #[Test]
    public function callable_filter_closure_returns_null_means_false(): void
    {
        $f = CallableFilter::make(fn() => null);
        self::assertFalse((bool) $f('update', []));
    }

    #[Test]
    public function callable_filter_with_static_method_string(): void
    {
        $f = CallableFilter::make(StaticHelperFor09::class . '::check');
        $this->assertFilterPasses($f, 'pass');
        $this->assertFilterRejects($f, 'fail');
    }

    #[Test]
    public function callable_filter_with_callable_array(): void
    {
        $f = CallableFilter::make([StaticHelperFor09::class, 'check']);
        $this->assertFilterPasses($f, 'pass');
        $this->assertFilterRejects($f, 'other');
    }

    #[Test]
    public function callable_filter_is_always_impure(): void
    {
        $f = CallableFilter::make(fn() => true);
        self::assertFalse($f->isPure());
    }

    #[Test]
    public function callable_filter_important_is_false(): void
    {
        $f = CallableFilter::make(fn() => true);
        self::assertFalse($f->important());
    }

    #[Test]
    public function callable_filter_passthrough_result_ok(): void
    {
        $f = CallableFilter::make(fn() => Result::ok('injected'));
        $result = $f('update', []);
        // Result::ok is truthy — should not return false
        self::assertNotFalse($result);
    }

    #[Test]
    public function callable_filter_passthrough_result_err_rejects(): void
    {
        $f = CallableFilter::make(fn() => Result::err('error'));
        $result = $f('update', []);
        self::assertFalse($result);
    }

    #[Test]
    public function callable_filter_from_expression_uses_titan_filter(): void
    {
        FBrain::storeExaminer('PassAll09', fn($v) => true);
        $f = CallableFilter::fromExpression('PassAll09');
        self::assertInstanceOf(FilterAdaptor::class, $f);
        $this->assertFilterPasses($f, 'any');
    }

    // ═══════════════════════════════════════════════════════════════
    //  Enjoyful Laravel 12 DX sample — 🌟 Delightful usage pattern 🌟
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function callable_filter_with_first_class_callable_syntax(): void
    {
        // PHP 8.2+ first-class callable syntax — crispy clean!
        $isUpperCase = static fn(string $v): bool => strtoupper($v) === $v;

        $f = CallableFilter::make($isUpperCase);
        $this->assertFilterPasses($f, 'HELLO');
        $this->assertFilterRejects($f, 'hello');
        $this->assertFilterRejects($f, 'Hello');
    }
}

// ── Static helper for callable tests ─────────────────────────────────────
final class StaticHelperFor09
{
    public static function check(mixed $update): bool
    {
        return $update === 'pass';
    }
}

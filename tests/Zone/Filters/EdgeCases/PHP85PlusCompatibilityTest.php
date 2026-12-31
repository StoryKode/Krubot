<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\EdgeCases;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Filters\Core\{FBrain, MagicFilter, TitanFilter};
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Enums\Combinator;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\CallableFilter;
use Fiber;
use KrubiK\Invocation\Result;

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 25 — PHP 8.5+ Compatibility & Edge Cases
 *  Covers: readonly classes, first-class callable syntax,
 *          fibers (async-aware), intersection types, never return,
 *          enum in constant expressions (8.5+ closures in attrs),
 *          property hooks, null-safe + match, asymmetric visibility,
 *          edge cases: empty string, null update, object update.
 * ══════════════════════════════════════════════════════════════════
 */
final class PHP85PlusCompatibilityTest extends TitanFilterTestCase
{
    // ── 1. First-class callable syntax (8.1+ but widely used in 8.2+) ─

    #[Test]
    public function first_class_callable_as_filter(): void
    {
        $fn = static fn(string $v): bool => strlen($v) > 3;

        $f = CallableFilter::make($fn(...));
        $this->assertFilterPasses($f, 'Hello');
        $this->assertFilterRejects($f, 'Hi');
    }

    #[Test]
    public function first_class_callable_named_function_as_filter(): void
    {
        $f = CallableFilter::make(strlen(...));
        // strlen returns int, which is truthy for non-empty strings
        $result = $f('hello', []);
        self::assertNotFalse($result);
    }

    #[Test]
    public function static_method_first_class_callable(): void
    {
        $f = CallableFilter::make(PHP85Helper::check(...));
        $this->assertFilterPasses($f, ['valid' => true]);
        $this->assertFilterRejects($f, ['valid' => false]);
    }

    // ── 2. Named arguments in filter constructors (PHP 8.0+) ──────────

    #[Test]
    public function named_arguments_in_fbrain_registration(): void
    {
        FBrain::uplinkSource(
            name: 'NamedArgSrc25',
            resolver: fn() => 'named_value',
            replace: false,
            pure: true,
            persist: true,
        );
        self::assertTrue(FBrain::hasSource('NamedArgSrc25'));
        self::assertTrue(FBrain::willPersist('NamedArgSrc25'));
    }

    #[Test]
    public function named_arguments_in_titan_filter_make(): void
    {
        $tf = TitanFilter::create(kind: MagicDNA::Examination, target: 'SomeTarget25');
        self::assertSame(MagicDNA::Examination, $tf->dna);
        self::assertSame('SomeTarget25', $tf->target);
    }

    // ── 3. Readonly properties (PHP 8.1+) ─────────────────────────────

    #[Test]
    public function titan_filter_readonly_properties_cannot_be_mutated(): void
    {
        $tf = TitanFilter::create(MagicDNA::Source, 'Target');
        $this->expectException(\Error::class);
        /** @phpstan-ignore-next-line */
        $tf->kind = 'mutation'; // readonly — should throw
    }

    #[Test]
    public function result_readonly_properties(): void
    {
        $r = Result::ok('value', ['key' => 'val']);
        $this->expectException(\Error::class);
        /** @phpstan-ignore-next-line */
        $r->isOk = false;
    }

    // ── 4. Enum in constant expression (PHP 8.1+) ─────────────────────

    #[Test]
    public function enum_as_default_parameter(): void
    {
        $fn = static function(MagicDNA $dna = MagicDNA::Examination): string {
            return $dna->value;
        };
        self::assertSame('examination', $fn());
        self::assertSame('source', $fn(MagicDNA::Source));
    }

    #[Test]
    public function combinator_enum_in_match(): void
    {
        $f = static function(Combinator $c): string {
            return match (true) {
                $c->value === 'and' => 'AND',
                $c->value === 'or'  => 'OR',
                $c->value === 'not' => 'NOT',
                default             => 'OTHER',
            };
        };

        self::assertSame('AND', $f(Combinator::All));
        self::assertSame('OR', $f(Combinator::Any));
        self::assertSame('NOT', $f(Combinator::_NOT));
    }

    // ── 5. Intersection types in filter composition ────────────────────

    #[Test]
    public function filter_and_filter_adaptor_intersection(): void
    {
        // A callable that accepts Filter&FilterAdaptor
        $fn = static function(Filter&FilterAdaptor $f): bool {
            return ( $f instanceof CallableFilter );
        };

        $filter = CallableFilter::make(static fn() => true);
        self::assertTrue($fn($filter));
    }

    // ── 6. Fibre-safety: filters don't hold mutable shared state ──────

    #[Test]
    public function filters_are_fibre_safe_stateless(): void
    {
        if (!class_exists(Fiber::class)) {
            $this->markTestSkipped('PHP Fibers not available');
        }

        $results = [];
        $f = CallableFilter::make(fn($v) => $v * 2 > 10);

        $fiber1 = new Fiber(function() use ($f, &$results) {
            $results['f1'] = $f(6, []);
            Fiber::suspend();
            $results['f1b'] = $f(4, []);
        });

        $fiber2 = new Fiber(function() use ($f, &$results) {
            $results['f2'] = $f(3, []);
            Fiber::suspend();
            $results['f2b'] = $f(8, []);
        });

        $fiber1->start();
        $fiber2->start();
        $fiber1->resume();
        $fiber2->resume();

        // 6*2=12>10 → true, 4*2=8>10 → false
        self::assertTrue($results['f1']);
        self::assertFalse($results['f1b']);
        // 3*2=6>10 → false, 8*2=16>10 → true
        self::assertFalse($results['f2']);
        self::assertTrue($results['f2b']);
    }

    // ── 7. null update edge case ──────────────────────────────────────

    #[Test]
    public function filter_handles_null_update_gracefully(): void
    {
        $f = CallableFilter::make(fn($v) => $v !== null);
        $this->assertFilterRejects($f, null);
    }

    #[Test]
    public function filter_handles_null_update_pass_case(): void
    {
        $f = Filter::defaultTrue();
        $this->assertFilterPasses($f, null);
    }

    // ── 8. empty string update ────────────────────────────────────────

    #[Test]
    public function filter_handles_empty_string_update(): void
    {
        $f = CallableFilter::make(fn($v) => $v !== '');
        $this->assertFilterRejects($f, '');
        $this->assertFilterPasses($f, 'x');
    }

    // ── 9. Object update ─────────────────────────────────────────────

    /***#[Test]
    public function filter_handles_object_update(): void
    {
        $f = CallableFilter::make(fn($v) => $v instanceof FakeUpdate && $v->type === 'message');
        $this->assertFilterPasses($f, new FakeUpdate(type: 'message'));
        $this->assertFilterRejects($f, new FakeUpdate(type: 'photo'));
    }***/

    // ── 10. PHP 8.5+ property hooks simulation (via magic methods) ────

    #[Test]
    public function magic_filter_property_access_hook(): void
    {
        // MagicFilter uses __get to intercept property access —
        // simulates PHP 8.5+ property hooks behaviour on older PHP
        $magic = MagicFilter::forge();

        // __get should not throw for any property name
        $chain = $magic->someArbitraryProperty;
        self::assertInstanceOf(MagicFilter::class, $chain);
    }

    // ── 11. Never-return: FalliblePanicException as control flow ──────

    #[Test]
    public function panic_exception_propagates_through_and_filter(): void
    {
        $panicFilter = CallableFilter::make(
            fn() => throw new \KrubiK\Filters\Core\Exceptions\FalliblePanicException('abort!')
        );
        $afterPanic  = Filter::defaultTrue();

        $f = \KrubiK\Filters\Builtin\Logic\AndFilter::make($panicFilter, $afterPanic);

        $this->expectException(\KrubiK\Filters\Core\Exceptions\FalliblePanicException::class);
        $f('update', []);
    }

    // ── 12. PHP 8.5+ asymmetric visibility (readonly property test) ───

    #[Test]
    public function titan_filter_target_is_accessible_readonly(): void
    {
        $tf = TitanFilter::create(MagicDNA::Mutation, 'TargetMutation25');
        // Public readonly: readable from outside
        self::assertSame('TargetMutation25', $tf->target);
        self::assertSame('TargetMutation25', $tf->target); // idempotent
    }

    // ── 13. Deeply chained SpecialCombo array (5 levels) ─────────────

    #[Test]
    public function five_level_nested_special_combo(): void
    {
        // AND( OR( AND( OR(pass, fail), NOT(fail) ), pass ), pass )
        $f = f_gen('&&',
            ['|',
                ['&&',
                    ['|', Filter::defaultTrue(), Filter::alwaysFail()],
                    ['~', Filter::alwaysFail()],
                ],
                Filter::defaultTrue(),
            ],
            Filter::defaultTrue(),
        );
        $this->assertFilterPasses($f, 'update');
    }

    // ── 14. Zero-arg closure in constant expression (PHP 8.5 🎉) ──────

    #[Test]
    public function zero_arg_closures_as_filter_factories(): void
    {
        // PHP 8.5 allows closures in constant expressions (e.g., in attributes)
        // We test the equivalent: a static fn used as a filter factory
        $factory = static fn(): FilterAdaptor => CallableFilter::make(fn() => true);
        $f = $factory();
        self::assertInstanceOf(FilterAdaptor::class, $f);
        $this->assertFilterPasses($f, 'update');
    }
}

// ── PHP 8.5-ready helper ─────────────────────────────────────────────────
final class PHP85Helper
{
    public static function check(mixed $update): bool
    {
        return is_array($update) && ($update['valid'] ?? false) === true;
    }
}

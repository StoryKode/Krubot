<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Base;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Base\{Filter, FilterAdaptor, FilterSignature};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Introspection\EntityDescription;
use KrubiK\Invocation\Result;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 08 — Filter Abstract Base Class
 *  Covers: abstract __invoke contract, defaultTrue(), isPure(),
 *          important(), desc() get/set, signature() get/set,
 *          children(), FilterSignature construction.
 * ══════════════════════════════════════════════════════════════════
 */
final class FilterBaseClassTest extends TestCase
{
    // ── 1. defaultTrue() factory ──────────────────────────────────────

    #[Test]
    public function default_true_always_passes(): void
    {
        $f = Filter::defaultTrue();
        self::assertTrue($f('any update'));
        self::assertTrue($f(42));
        self::assertTrue($f(null));
        self::assertTrue($f([]));
    }

    #[Test]
    public function default_true_has_description_set(): void
    {
        $f = Filter::defaultTrue();
        $desc = $f->desc();
        self::assertInstanceOf(EntityDescription::class, $desc);
        self::assertStringContainsString('defaultTrue', (string) $desc->label());
    }

    #[Test]
    public function default_true_is_pure(): void
    {
        $f = Filter::defaultTrue();
        self::assertTrue($f->isPure());
    }

    // ── 2. ClosureFilter concrete subclass ────────────────────────────

    #[Test]
    public function closure_filter_invokes_closure(): void
    {
        $f = CallableFilter::make(fn($v) => $v === 'pass');
        self::assertTrue($f('pass'));
        self::assertFalse($f('fail'));
    }

    #[Test]
    public function closure_filter_can_return_array(): void
    {
        $f = CallableFilter::make(fn($v) => ['key' => 'injected']);
        $result = $f('anything');
        self::assertIsArray($result);
        self::assertSame('injected', $result['key']);
    }

    #[Test]
    public function closure_filter_can_return_result_if_monadic(): void
    {
        $f1 = CallableFilter::make(fn() => Result::ok('x478value'));
        $result1 = $f1('update');
        self::assertIsArray($result1);
        self::assertArrayHasKey('_result', $result1);
        self::assertSame('x478value', $result1['_result']);

        $f2 = CallableFilter::makeMonadic(fn() => Result::ok('x455value'));
        $result2 = $f2('update');
        self::assertInstanceOf(Result::class, $result2);
        self::assertTrue($result2->isOk);
        self::assertSame('x455value', $result2->unwrap());
    }

    #[Test]
    public function closure_filter_important_is_false_by_default(): void
    {
        $f = CallableFilter::make(fn() => true);
        self::assertFalse($f->important());
    }

    // ── 4. desc() — getter ────────────────────────────────────────────

    #[Test]
    public function desc_getter_with_no_args_returns_entity_description(): void
    {
        $f = CallableFilter::make(fn() => true);
        $desc = $f->desc();
        self::assertInstanceOf(EntityDescription::class, $desc);
    }

    #[Test]
    public function desc_getter_lazy_initializes_with_short_class_name(): void
    {
        $f    = CallableFilter::make(fn() => true);
        $desc = $f->desc();
        $label = $desc->label();
        self::assertStringContainsString('CallableFilter', (string) $label);
    }

    // ── 5. desc() — setter ────────────────────────────────────────────

    #[Test]
    public function desc_setter_with_string_returns_filter(): void
    {
        $f    = CallableFilter::make(fn() => true);
        $same = $f->desc('My Custom Description');
        self::assertSame($f, $same);
    }

    #[Test]
    public function desc_setter_then_getter_returns_updated(): void
    {
        $f = CallableFilter::make(fn() => true);
        $f->desc('Updated Label');
        $desc = $f->desc();
        self::assertInstanceOf(EntityDescription::class, $desc);
        self::assertStringContainsString('Updated Label', (string) $desc->label());
    }

    #[Test]
    public function desc_setter_with_entity_description_object(): void
    {
        $f    = CallableFilter::make(fn() => true);
        $ed   = EntityDescription::carnate('Description via object', defaultLabel: 'CallableFilter', defaultKind: 'filter');
        $same = $f->desc($ed);
        self::assertSame($f, $same);
    }

    #[Test]
    public function desc_setter_with_null_resets_to_default(): void
    {
        $f = CallableFilter::make(fn() => true);
        $f->desc('Custom');
        $f->desc(null); // reset
        $desc = $f->desc();
        self::assertInstanceOf(EntityDescription::class, $desc);
    }

    // ── 6. signature() — getter ───────────────────────────────────────

    #[Test]
    public function signature_getter_lazy_initializes(): void
    {
        $f   = CallableFilter::make(fn() => true);
        $sig = $f->signature();
        self::assertInstanceOf(FilterSignature::class, $sig);
    }

    #[Test]
    public function signature_getter_returns_same_instance_on_second_call(): void
    {
        $f    = CallableFilter::make(fn() => true);
        $sig1 = $f->signature();
        $sig2 = $f->signature();
        self::assertSame($sig1, $sig2);
    }

    // ── 7. signature() — setter ───────────────────────────────────────

    #[Test]
    public function signature_setter_returns_filter_for_chaining(): void
    {
        $f   = CallableFilter::make(fn() => true);
        $sig = new FilterSignature(
            requiredTypes: [],
            providedTypes: [],
            nodeKind: 'filter',
            isAsync: false,
        );
        $same = $f->signature($sig);
        self::assertSame($f, $same);
    }

    #[Test]
    public function signature_setter_then_getter_returns_set_value(): void
    {
        $f   = CallableFilter::make(fn() => true);
        $sig = new FilterSignature(
            requiredTypes: ['int'],
            providedTypes: ['string'],
            nodeKind: 'map',
            isAsync: false,
        );
        $f->signature($sig);
        self::assertSame($sig, $f->signature());
    }

    // ── 8. children() — leaf returns empty ───────────────────────────

    #[Test]
    public function children_on_leaf_filter_returns_empty_array(): void
    {
        $f = CallableFilter::make(fn() => true);
        self::assertSame([], $f->children());
    }

    // ── 9. FilterAdaptor contract ──────────────────────────────────

    #[Test]
    public function filter_implements_filter_adaptor(): void
    {
        $f = CallableFilter::make(fn() => true);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    // ── 10. FilterSignature construction ─────────────────────────────

    #[Test]
    public function filter_signature_stores_node_kind(): void
    {
        $sig = new FilterSignature(
            requiredTypes: ['string'],
            providedTypes: ['bool'],
            nodeKind: 'examination',
            isAsync: false,
        );
        self::assertSame('examination', $sig->nodeKind);
    }

    #[Test]
    public function filter_signature_stores_async_flag(): void
    {
        $sig = new FilterSignature(
            requiredTypes: [],
            providedTypes: [],
            nodeKind: 'filter',
            isAsync: true,
        );
        self::assertTrue($sig->isAsync);
    }

    // ── 11. default important() = false ──────────────────────────────

    #[Test]
    public function default_true_filter_important_is_false(): void
    {
        $f = Filter::defaultTrue();
        self::assertFalse($f->important());
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Tests;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use Attribute;
use ReflectionMethod;
use KrubiK\Attributes\{AttrBouchef, EmFilter, NitroAttr};
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 19 — EmFilter PHP Attribute & InspectFilter
 *  Covers: EmFilter construction, descriptors array, Attribute
 *          target validation, multiple descriptors, IS_REPEATABLE,
 *          InspectFilter side-effect execution, passthrough behaviour,
 *          InspectFilter with context, impurity flag.
 * ══════════════════════════════════════════════════════════════════
 */
final class EmFilterInspectionTest extends TitanFilterTestCase
{
    // ── 1. EmFilter via AttrBouchef → NitroAttr ─────────────────────

    #[Test]
    public function em_filter_constructs_with_single_descriptor(): void
    {
        $attr = AttrBouchef::chopEmFilter('MyRouter');
        self::assertSame(['MyRouter'], $attr->descriptors);
    }

    #[Test]
    public function em_filter_constructs_with_multiple_descriptors(): void
    {
        $attr = AttrBouchef::chopEmFilter('RouterA', 'RouterB', '.dotMethod');
        self::assertSame(['RouterA', 'RouterB', '.dotMethod'], $attr->descriptors);
    }

    #[Test]
    public function em_filter_constructs_with_closure_descriptor(): void
    {
        $closure = static fn(): FilterAdaptor => Filter::defaultTrue();
        $attr    = AttrBouchef::chopEmFilter($closure);
        self::assertCount(1, $attr->descriptors);
        self::assertSame($closure, $attr->descriptors[0]);
    }

    #[Test]
    public function em_filter_constructs_with_no_descriptors(): void
    {
        $attr = AttrBouchef::chopEmFilter();
        self::assertSame([], $attr->descriptors);
    }

    #[Test]
    public function em_filter_descriptors_are_indexed_array(): void
    {
        $attr = AttrBouchef::chopEmFilter('a', 'b', 'c');
        self::assertSame([0, 1, 2], array_keys($attr->descriptors));
    }

    #[Test]
    public function em_filter_chop_returns_nitro_attr_with_correct_type(): void
    {
        $attr = AttrBouchef::chopEmFilter('MyRouter');
        self::assertInstanceOf(NitroAttr::class, $attr);
        self::assertSame(EmFilter::class, $attr->type);
    }

    // ── 2. EmFilter PHP Attribute metadata (unchanged — inspects the
    //       `#[Attribute]` builtin on the class, not EmFilter instances) ──

    #[Test]
    public function em_filter_has_attribute_attribute(): void
    {
        $ref   = new \ReflectionClass(EmFilter::class);
        $attrs = $ref->getAttributes(Attribute::class);
        self::assertCount(1, $attrs);
    }

    #[Test]
    public function em_filter_targets_method_and_class(): void
    {
        $ref   = new \ReflectionClass(EmFilter::class);
        $attrs = $ref->getAttributes(Attribute::class);
        $flags = $attrs[0]->newInstance()->flags;  // Attribute (builtin), not EmFilter
        self::assertTrue((bool)($flags & Attribute::TARGET_METHOD));
        self::assertTrue((bool)($flags & Attribute::TARGET_CLASS));
    }

    #[Test]
    public function em_filter_is_repeatable(): void
    {
        $ref   = new \ReflectionClass(EmFilter::class);
        $attrs = $ref->getAttributes(Attribute::class);
        $flags = $attrs[0]->newInstance()->flags;
        self::assertTrue((bool)($flags & Attribute::IS_REPEATABLE));
    }

    // ── 3. EmFilter on a real class method via Reflection → NitroAttr ─

    #[Test]
    public function em_filter_read_from_method_via_reflection(): void
    {
        $ref   = new ReflectionMethod(NexusForEmFilterTest19::class, 'handleMessage');
        $attrs = $ref->getAttributes(EmFilter::class);
        self::assertCount(1, $attrs);
        $em = AttrBouchef::serve($attrs[0]);
        self::assertInstanceOf(NitroAttr::class, $em);
        self::assertSame(['IsMessageType19'], $em->descriptors);
    }

    #[Test]
    public function em_filter_multiple_attributes_on_same_method(): void
    {
        $ref   = new ReflectionMethod(NexusForEmFilterTest19::class, 'handleAdmin');
        $attrs = $ref->getAttributes(EmFilter::class);
        self::assertCount(2, $attrs);
    }

    #[Test]
    public function em_filter_dot_prefix_descriptor(): void
    {
        $ref   = new ReflectionMethod(NexusForEmFilterTest19::class, 'handleWithDot');
        $attrs = $ref->getAttributes(EmFilter::class);
        self::assertCount(1, $attrs);
        $em = AttrBouchef::serve($attrs[0]);
        self::assertStringStartsWith('.', $em->descriptors[0]);
    }

    #[Test]
    public function em_filter_serve_and_chop_produce_equivalent_nitro_attrs(): void
    {
        $ref   = new ReflectionMethod(NexusForEmFilterTest19::class, 'handleMessage');
        $attrs = $ref->getAttributes(EmFilter::class);

        $fromServe = AttrBouchef::serve($attrs[0]);
        $fromChop  = AttrBouchef::chopEmFilter('IsMessageType19');

        self::assertSame($fromServe->descriptors, $fromChop->descriptors);
        self::assertSame($fromServe->type, $fromChop->type);
    }

    // ── 4. InspectFilter — side-effect execution ─────────────────────

    #[Test]
    public function inspect_filter_always_passes(): void
    {
        $f = InspectFilter::make(fn($v) => null); // side-effect only
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function inspect_filter_executes_side_effect(): void
    {
        $log = [];
        $f   = InspectFilter::make(function($v) use (&$log) {
            $log[] = $v;
        });
        $f('update_value', []);
        self::assertSame(['update_value'], $log);
    }

    #[Test]
    public function inspect_filter_does_not_alter_pipeline_on_false_return(): void
    {
        $f = InspectFilter::make(fn($v) => false); // inspector returns false
        // Should still pass (inspect is observe-only)
        $this->assertFilterPasses($f, 'anything');
    }

    #[Test]
    public function inspect_filter_executes_before_next_in_chain(): void
    {
        $order = [];
        $inspect = InspectFilter::make(function() use (&$order) { $order[] = 'inspect'; });
        $second  = CallableFilter::make(function() use (&$order) { $order[] = 'second'; return true; });

        $chain = \KrubiK\Filters\Builtin\Logic\AndFilter::make($inspect, $second);
        $chain('update', []);

        self::assertSame(['inspect', 'second'], $order);
    }

    #[Test]
    public function inspect_filter_is_impure(): void
    {
        $f = InspectFilter::make(fn() => null);
        self::assertFalse($f->isPure());
    }

    #[Test]
    public function inspect_filter_important_is_true(): void
    {
        $f = InspectFilter::make(
            runWhenRejected: true, // sets isImportant to true
            inspector: fn() => null
        );
        self::assertTrue($f->important());
    }

    #[Test]
    public function inspect_filter_receives_context(): void
    {
        $capturedCtx = null;
        $f = InspectFilter::make(function($v, array $ctx) use (&$capturedCtx) {
            $capturedCtx = $ctx;
        });
        $ctx = ['meta' => 'data'];
        $f('update', $ctx);
        self::assertArrayHasKey('meta', $capturedCtx ?? []);
    }
}

// ── Nexus stub for attribute reflection tests ─────────────────────────────

final class NexusForEmFilterTest19
{
    #[EmFilter('IsMessageType19')]
    public function handleMessage(): void {}

    #[EmFilter('IsAdmin19')]
    #[EmFilter('IsVerified19')]
    public function handleAdmin(): void {}

    #[EmFilter('.myFilterMethod')]
    public function handleWithDot(): void {}

    public function myFilterMethod(): FilterAdaptor
    {
        return CallableFilter::make(fn() => true);
    }
}

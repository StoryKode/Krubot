<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\MagicFilter;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use LogicException;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Enums\Combinator;

use KrubiK\DTOs\{
    UniversalInboundUpdate, Message
};

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\{
    FBrain, MagicFilter, TitanFilter
};
use KrubiK\Filters\Builtin\CallableFilter;

use function KrubiK\Filters\{f_gen, f_and, f_or};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 17 — MagicFilter Chain Builder
 *  Covers: root(), attr()/prop()/path(), source(), mutator(),
 *          __get magic, __call magic, MeltMode get/set,
 *          and()/or()/not() chain combinators,
 *          gen() root-only, selector(), value()/ref() DynamicRef,
 *          isRoot(), resolve().
 * ══════════════════════════════════════════════════════════════════
*/
final class MagicFilterFullTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);

        $cortex = JackPoint::F();
        $cortex->source('MagicFilterUser17', fn() => ['name' => 'Alice', 'age' => 30, 'active' => true, 'profile' => ['nick'=> '  GreatiX!  ', 'score' => 88]], replace: true);
        $cortex->examine('IsActiveTest17', fn($v) => is_array($v) && ($v['active'] ?? false), replace: true, pure: true);
        $cortex->mutator('TrimMFxT17', fn(string $v) => trim($v), replace: true, pure: true);
        $cortex->mutator('Sharprepend_M17', fn(string $v) => '#' . $v, replace: true, pure: true);
        $cortex->mutator('Multiplexr_17', fn(int $v, int $mBy) => $v * $mBy, replace: true, pure: true);
        $cortex->mutator('TriMultiplexr_17', fn(int $v, int $v1, int $v2 = 0, int $v3 = 0) => (($v + $v1) * $v2) + $v3, replace: true, pure: true);
    }

    // ── 1. root() factory ────────────────────────────────────────────

    #[Test]
    public function MagicFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(MagicFilter::class));
    }

    #[Test]
    public function fConst_returns_magic_filter(): void
    {
        self::assertInstanceOf(MagicFilter::class, F);
    }

    #[Test]
    public function fConst_is_root(): void
    {
        $f = F;
        self::assertTrue($f->isRoot());
    }

    #[Test]
    public function new_is_root(): void
    {
        $f = new MagicFilter();
        self::assertTrue($f->isRoot());
    }

    #[Test]
    public function forge_is_root(): void
    {
        $f = MagicFilter::forge();
        self::assertTrue($f->isRoot());
    }

    #[Test]
    public function root_is_root(): void
    {
        $f = MagicFilter::root();
        self::assertTrue($f->isRoot());
    }

    #[Test]
    public function forge_static_returns_instance(): void
    {
        $root = MagicFilter::forge();
        $this->assertInstanceOf(MagicFilter::class, $root);
    }

    #[Test]
    public function implements_filter_adaptor(): void
    {
        $root = MagicFilter::forge();
        $this->assertInstanceOf(FilterAdaptor::class, $root);
    }

    #[Test]
    public function is_pure_default(): void
    {
        $root = MagicFilter::forge();
        $this->assertTrue($root->isPure());
    }

    #[Test]
    public function important_default(): void
    {
        $root = MagicFilter::forge();
        $this->assertFalse($root->important());
    }

    #[Test]
    public function children_default_empty_or_array(): void
    {
        $root = MagicFilter::forge();
        $this->assertIsArray($root->children());
    }

    #[Test]
    public function attr_returns_magic_filter(): void
    {
        $m = MagicFilter::forge()->attr('text');
        $this->assertInstanceOf(MagicFilter::class, $m);
    }

    #[Test]
    public function path_returns_magic_filter(): void
    {
        $m = MagicFilter::forge()->path('user.id');
        $this->assertInstanceOf(MagicFilter::class, $m);
    }

    #[Test]
    public function and_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'and'));
    }

    #[Test]
    public function or_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'or'));
    }

    #[Test]
    public function not_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'not'));
    }

    #[Test]
    public function gen_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'gen'));
    }

    #[Test]
    public function selector_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'selector'));
    }

    #[Test]
    public function value_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'value'));
    }

    #[Test]
    public function ref_method_exists(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'ref'));
    }

    #[Test]
    public function melt_mode_static(): void
    {
        $this->assertTrue(method_exists(MagicFilter::class, 'meltMode'));
    }

    #[Test]
    public function immutable_chain(): void
    {
        $root = MagicFilter::forge();
        $next = $root->attr('foo');
        $this->assertNotSame($root, $next);
    }

    #[Test]
    public function immutable_fc_chain(): void
    {
        $root = F;
        $next = $root->attr('foo');
        $this->assertNotSame($root, $next);
    }

    #[Test]
    public function consecutive_props_do_not_double_access(): void
    {
        $magic = MagicFilter::forge()->path('xtstnUser')->attr('firstName');

        // $ctx   = InvocationContext::make(injected: ['xtstnUser' => ['firstName' => 'Alice']]);
        self::assertSame('Alice', $magic->resolve(
            InvocationContext::ignite(['xtstnUser' => ['firstName' => 'Alice']])
        ));
    }

    #[Test]
    public function rootReturnsMagicFilter(): void { self::assertInstanceOf(MagicFilter::class, MagicFilter::forge()); }

    #[Test]
    public function facadeRootReturnsMagicFilter(): void { self::assertInstanceOf(MagicFilter::class, F::root()); }

    #[Test]
    public function attributeCreatesLazyChain(): void { self::assertInstanceOf(MagicFilter::class, F::attr('message')); }

    #[Test]
    public function pathCreatesLazyChain(): void { self::assertInstanceOf(MagicFilter::class, F::path('message.text')); }

    #[Test]
    public function magicPropertyCreatesChain(): void { self::assertInstanceOf(MagicFilter::class, MagicFilter::forge()->message->text); }

    #[Test]
    public function attrAndPropRemainChainable(): void { self::assertInstanceOf(MagicFilter::class, MagicFilter::forge()->attr('text')->prop('length')); }

    #[Test]
    public function root_resolve_returns_null_without_walking_segments(): void
    {
        self::assertNull(MagicFilter::forge()->resolve(InvocationContext::make()));
    }

    // ── 2. attr() / prop() ───────────────────────────────────────────

    #[Test]
    public function attr_builds_property_segment(): void
    {
        $f = F->attr('name');
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertFalse($f->isRoot());
    }

    #[Test]
    public function prop_is_alias_of_attr(): void
    {
        $a = F->attr('name');
        $b = F->prop('name');
        // Both produce equivalent chains
        self::assertInstanceOf(MagicFilter::class, $a);
        self::assertInstanceOf(MagicFilter::class, $b);
    }

    // ── 3. __get magic builds attr chain ─────────────────────────────

    #[Test]
    public function magic_get_builds_attr_chain(): void
    {
        $f = F->name;
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    #[Test]
    public function magic_get_resolves_mutation_if_registered(): void
    {
        $f = F->source('MagicFilterUser17')->attr('name')->TrimMFxT17;
        // If TrimMFxT17 is registered as mutation, __get picks it up
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    // ── 4. path() ────────────────────────────────────────────────────

    #[Test]
    public function path_splits_dotted_string(): void
    {
        $f = F->path('user.name.first');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    #[Test]
    public function path_ignores_empty_parts(): void
    {
        $f = F->path('a..b');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    // ── 5. source() ──────────────────────────────────────────────────

    #[Test]
    public function source_at_root_adds_source_segment(): void
    {
        $f = F->source('MagicFilterUser17');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    #[Test]
    public function source_on_non_root_throws(): void
    {
        $this->expectException(LogicException::class);
        F->attr('x')->source('MagicFilterUser17');
    }

    #[Test]
    public function src_alias_works(): void
    {
        $f = F->src('MagicFilterUser17');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    // ── 6. mutator() / transmute() ───────────────────────────────────

    #[Test]
    public function mutator_adds_mutation_segment(): void
    {
        $f = F->source('MagicFilterUser17')->mutator('TrimMFxT17');
        self::assertInstanceOf(MagicFilter::class, $f);
    }

    #[Test]
    public function mutator_throws_for_unregistered_name(): void
    {
        $this->expectException(LogicException::class);
        F->mutator('NonExistentMutation_XYZ');
    }

    #[Test]
    public function mutator_works_on_nested_segment(): void
    {
        $f = MagicFilter::forge()->source('MagicFilterUser17')->attr('profile')->attr('nick')->mutator('TrimMFxT17');
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertSame('GreatiX!', $f->resolve($ctx = InvocationContext::ignite()));

        $f2 = F->MagicFilterUser17->profile->nick->TrimMFxT17();
        self::assertInstanceOf(MagicFilter::class, $f2);
        self::assertSame('GreatiX!', $f2->resolve($ctx));
    }

    #[Test]
    public function mutator_passes_pos_arguments(): void
    {
        $f = MagicFilter::forge()->source('MagicFilterUser17')->attr('age')->mutator('Multiplexr_17', 2);
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertSame(60, $f->resolve($ctx = InvocationContext::ignite()));

        $f2 = F->MagicFilterUser17->age->Multiplexr_17(2);
        self::assertInstanceOf(MagicFilter::class, $f2);
        self::assertSame(60, $f2->resolve($ctx));
    }

    #[Test]
    public function mutator_passes_named_arguments(): void
    {

        /// [...'age' => 30,...]
        /// fn TriMultiplexr_17($v, $v1, $v2, $v3) => `(($v + $v1) * $v2) + $v3`

        $f = MagicFilter::forge()->source('MagicFilterUser17')->attr('age')->mutator('TriMultiplexr_17', v2: 10, v1: 20);
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertSame(500, $f->resolve($ctx = InvocationContext::ignite()));

        $f2 = F->MagicFilterUser17->age->TriMultiplexr_17(v2: 10, v1: 20);
        self::assertInstanceOf(MagicFilter::class, $f2);
        self::assertSame(500, $f2->resolve($ctx));

        $f3 = F->MagicFilterUser17->age->TriMultiplexr_17(10, 20);
        self::assertInstanceOf(MagicFilter::class, $f3);
        self::assertSame(800, $f3->resolve($ctx));

        $f4 = MagicFilter::forge()->source('MagicFilterUser17')->attr('age')->mutator('TriMultiplexr_17', 10, v3: 20);
        self::assertInstanceOf(MagicFilter::class, $f4);
        self::assertSame(20, $f4->resolve($ctx));
    }

    #[Test]
    public function mutator_works_on_direct_source(): void
    {
        
        $ctx = InvocationContext::make(update: UniversalInboundUpdate::forge([
            'update_id' => 1001,
            'message' => [
                'message_id' => 100,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice', 'username' => 'alice_u'],
                'chat' => ['id' => 5005, 'type' => 'private', 'title' => null],
                'date' => 1700000000,
                'text' => ' e-xtra     spaces_Around       ',
            ],
        ], 'telegram'));

        $textChain    = F->src('text'); /// , 33, 448
        $trimmerChain = $textChain->mutator('TrimMFxT17');
        
        self::assertInstanceOf(MagicFilter::class, $textChain);
        self::assertInstanceOf(MagicFilter::class, $trimmerChain);
        $this->assertNotSame($textChain, $trimmerChain);

        self::assertSame(' e-xtra     spaces_Around       ', $textChain->resolve($ctx));
        self::assertSame('e-xtra     spaces_Around',         $trimmerChain->resolve($ctx));
    }
    
    #[Test]
    public function mutator_multiple_stages(): void
    {
        $ctx = InvocationContext::ignite();

        $f = MagicFilter::forge()->source('MagicFilterUser17')->attr('name');
        self::assertInstanceOf(MagicFilter::class, $f);

        $trimmerChain = $f->mutator('TrimMFxT17');
        $sharprependerChain1 = $trimmerChain->mutator('Sharprepend_M17');
        $sharprependerChain2 = $sharprependerChain1->mutator('Sharprepend_M17');

        self::assertInstanceOf(MagicFilter::class, $trimmerChain);
        self::assertInstanceOf(MagicFilter::class, $sharprependerChain1);
        self::assertInstanceOf(MagicFilter::class, $sharprependerChain2);

        $this->assertNotSame($trimmerChain, $sharprependerChain1);
        $this->assertNotSame($sharprependerChain1, $sharprependerChain2);
        
        self::assertSame('Alice', $trimmerChain->resolve($ctx));
        self::assertSame('#Alice', $sharprependerChain1->resolve($ctx));
        self::assertSame('##Alice', $sharprependerChain2->resolve($ctx));
        
        $f2 = F->MagicFilterUser17->name;
        self::assertInstanceOf(MagicFilter::class, $f2);

        $trimmerChain_viaFConst         = $f2->TrimMFxT17;
        $sharprependerChain1_viaFConst  = $trimmerChain_viaFConst->Sharprepend_M17;
        $sharprependerChain2_viaFConst  = $sharprependerChain1_viaFConst->Sharprepend_M17;

        self::assertInstanceOf(MagicFilter::class, $trimmerChain_viaFConst);
        self::assertInstanceOf(MagicFilter::class, $sharprependerChain1_viaFConst);
        self::assertInstanceOf(MagicFilter::class, $sharprependerChain2_viaFConst);

        $this->assertNotSame($trimmerChain_viaFConst, $sharprependerChain1_viaFConst);
        $this->assertNotSame($sharprependerChain1_viaFConst, $sharprependerChain2_viaFConst);

        self::assertSame('Alice',   $trimmerChain_viaFConst->resolve($ctx));
        self::assertSame('#Alice',  $sharprependerChain1_viaFConst->resolve($ctx));
        self::assertSame('##Alice', $sharprependerChain2_viaFConst->resolve($ctx));

        self::assertSame('###Alice', F->MagicFilterUser17->name
                ->Sharprepend_M17
                ->Sharprepend_M17
                ->Sharprepend_M17
            ->resolve($ctx)
        );
    }

    // ── 7. MeltMode ──────────────────────────────────────────────────

    #[Test]
    public function melt_mode_getter_returns_string(): void
    {
        $mode = MagicFilter::meltMode();
        self::assertIsString($mode);
        self::assertContains($mode, ['and', 'or']);
    }

    #[Test]
    public function melt_mode_setter_changes_mode(): void
    {
        $original = MagicFilter::meltMode();
        try {
            MagicFilter::meltMode('and');
            self::assertSame('and', MagicFilter::meltMode());

            MagicFilter::meltMode('or');
            self::assertSame('or', MagicFilter::meltMode());
        } finally {
            MagicFilter::meltMode($original);
        }
    }

    #[Test]
    public function melt_mode_setter_accepts_combinator(): void
    {
        $original = MagicFilter::meltMode();
        try {
            MagicFilter::meltMode(Combinator::All);
            self::assertSame('and', MagicFilter::meltMode());
        } finally {
            MagicFilter::meltMode($original);
        }
    }

    #[Test]
    public function melt_mode_setter_accepts_symbol(): void
    {
        $original = MagicFilter::meltMode();
        try {
            MagicFilter::meltMode('&&');
            self::assertSame('and', MagicFilter::meltMode());
        } finally {
            MagicFilter::meltMode($original);
        }
    }

    // ── 8. and() / or() / not() on instance ──────────────────────────

    #[Test]
    public function and_combinator_on_instance(): void
    {
        $a = CallableFilter::make(fn() => true);
        $b = CallableFilter::make(fn() => true);
        // This creates a combined filter
        $f = F->and($a, $b);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function or_combinator_on_instance(): void
    {
        $a = CallableFilter::make(fn() => false);
        $b = CallableFilter::make(fn() => true);
        $f = F->or($a, $b);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function not_combinator_on_instance(): void
    {
        $a = CallableFilter::make(fn() => true);
        $f = F->not($a);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    // ── 9. gen() — root-only factory ────────────────────────────────

    #[Test]
    public function gen_on_root_works(): void
    {
        $f = F->gen(Filter::defaultTrue(), Filter::alwaysFail());
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function gen_on_non_root_throws(): void
    {
        $this->expectException(LogicException::class);
        F->attr('x')->gen(Filter::defaultTrue());
    }

    // ── 10. ref() / value() — DynamicRef ─────────────────────────────

    #[Test]
    public function ref_returns_dynamic_ref_on_non_root(): void
    {
        $f = F->attr('name')->ref();
        self::assertNotNull($f);
        // Should be a DynamicRef instance
        self::assertInstanceOf(\KrubiK\Filters\Core\Context\DynamicRef::class, $f);
    }

    #[Test]
    public function value_no_args_returns_dynamic_ref(): void
    {
        $f = F->attr('x')->value();
        self::assertInstanceOf(\KrubiK\Filters\Core\Context\DynamicRef::class, $f);
    }

    // ── 11. isRoot() ─────────────────────────────────────────────────

    #[Test]
    public function is_root_false_after_one_step(): void
    {
        $f = F->attr('step');

        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertFalse($f->isRoot());
    }

    // ── 12. isPure() ─────────────────────────────────────────────────

    #[Test]
    public function magic_filter_pure_with_pure_segments(): void
    {
        $f = F->source('MagicFilterUser17')->attr('name');
        // source is registered as impure (pure: false default)
        self::assertFalse($f->isPure());
    }

    // ── 13. Enjoyful Laravel 12 DX — 🌊 Fluent chain expressions 🌊

    /**
     * 🌟 Express domain logic as elegant property access chains —
     * like ORM query scopes but for filter trees!
     */
    #[Test]
    public function fluent_chain_access_deep_property(): void
    {
        $ctx = InvocationContext::ignite();
        self::assertInstanceOf(InvocationContext::class, $ctx);

        $f = F->src('MagicFilterUser17')->prop('profile')->attr('score');
        self::assertInstanceOf(MagicFilter::class, $f);
    
        // Resolve the chain data
        self::assertSame(88, $f->resolve($ctx));

        $f2 = F->MagicFilterUser17->profile->score;
        self::assertInstanceOf(MagicFilter::class, $f2);
    
        // Resolve the chain data
        self::assertSame(88, $f2->resolve($ctx));
    }

    // Enjoyful ....?! eh ;)

    /**
     * 🌟 Express domain logic as elegant property access chains —
     * like ORM query scopes but for filter trees!
     */
    #[Test]
    public function xfluent_chain_access_deep_property(): void
    {
        $data = ['xtstnUser' => ['profile' => ['score' => 95]]];

        $f = F->xtstnUser->profile->score;
        self::assertInstanceOf(MagicFilter::class, $f);

        // resolve() walks Prop segments against an InvocationContext.
        // ignite() builds a synthetic context where $data lands in 'injected',
        // so resolve('xtstnUser') → ['profile' => ['score' => 95]] → ... → 95.
        $ctx = InvocationContext::ignite($data);
    
        // Resolve the chain against the data
        self::assertSame(95, $f->resolve($ctx));
    }    

    /**
     * 🌟 Express domain logic as elegant property access chains —
     * like ORM query scopes but for filter trees!
     */
    #[Test]
    public function zfluent_chain_access_deep_property(): void
    {
        $data = ['xtstnUser' => ['profile' => ['score' => 95]]];

        // resolve() walks Prop segments against an InvocationContext.
        // ignite() builds a synthetic context where $data lands in 'injected',
        // so resolve('xtstnUser') → ['profile' => ['score' => 95]] → ... → 95.
        $ctx = InvocationContext::ignite($data);

        $f = F->xtstnUser->profile->score->gte(93);
        self::assertInstanceOf(MagicFilter::class, $f);
    
        // Resolve the chain against the data
        self::assertTrue($f([], ['fc'=>$ctx]));
        self::assertFalse($f([])); // Seek for `xtstnUser.profile.score` on default-ctx, yields => null -> false...

        // و یا....
        
        $f2 = F->xtstnUser->profile->score->examiner('>=', 94);
        self::assertInstanceOf(MagicFilter::class, $f2);
        self::assertFalse($f2->isRoot()); // I Even Swear !
    
        // Resolve the chain against the data
        self::assertTrue($f2(null, ['fc'=>$ctx]));
        self::assertFalse($f2(null)); // default-ctx, yields null if no-any sources support filling the `xtstnUser.profile.score`.
    }

    #[Test]
    public function magic_filter_with_registered_examiner_as_terminator(): void
    {
        // When an examiner is called on the chain it terminates as a filter
        $f = F->source('MagicFilterUser17')->IsActiveTest17();
        self::assertInstanceOf(MagicFilter::class, $f);
    }

//// MagicFilterOperatorsTest

    #[Test]
    public function dynamicMethodBuildsChain(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->text->startsWith('hi')); }

    #[Test]
    public function dynamicComparisonBuildsChain(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->age->gte(18)); }

    #[Test]
    public function dynamicLengthOperationBuildsChain(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->text->len->lt(8)); }

    #[Test]
    public function operatorArgumentsAreInspectable(): void { $f=MagicFilter::forge()->age->gte(18); self::assertNotEmpty($f->getOperatorArguments()); }

    #[Test]
    public function operatorNameIsInspectable(): void { $f=MagicFilter::forge()->age->gte(18); self::assertNotNull($f->getExaminer()); }

//// MagicFilterSegmentsTest

    #[Test]
    public function getSegmentsReturnsArray(): void { self::assertIsArray(MagicFilter::forge()->message->text->getSegments()); }

    #[Test]
    public function pathCanRepresentNestedAttributes(): void { self::assertNotEmpty(MagicFilter::forge()->path('message.text')->getSegments()); }

    #[Test]
    public function sourceSegmentIsChainable(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->source('update')); }

    #[Test]
    public function srcAliasIsChainable(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->src('update')); }

    #[Test]
    public function mutatorSegmentIsChainable(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->mutator('trim')); }

    #[Test]
    public function examinerSegmentIsChainable(): void { self::assertInstanceOf(MagicFilter::class,MagicFilter::forge()->examiner('equals','x')); }

    #[Test]
    public function stringRepresentationIsAvailable(): void { self::assertIsString((string)MagicFilter::forge()->message->text); }

//// MagicFilterEvaluationTest
    #[Test]
    public function magicFilterRejectsWhenDispatcherContextIsMissing(): void { self::assertFalse(MagicFilter::forge()->text->equals('hello')(['text'=>'hello'])); }

    #[Test]
    public function magicChainApprovesOnSources_1(): void
    {
        // ── One inbound, two consumers ──
        //   $inboundPayload  → passed raw to __invoke (what a real dispatcher does)
        //   $ctx      → synthesized from the same $inboundPayload (what fromValue() does in __invoke)
        // No duplication. No filter_context assembly by hand. No second payload.
        $ctx = InvocationContext::make(update: UniversalInboundUpdate::forge([
            'message' => [
                'text' => 'hello33446678999',
            ],
        ], 'telegram'));
    
        self::assertTrue(
            F->text->equals('hello33446678999')(null, ['fc' => $ctx])
        );
    }

    #[Test]
    public function magicFcdApprovesOnSources_2(): void
    {
        $ctx = InvocationContext::make(update: UniversalInboundUpdate::forge([
            'message' => [
                'text' => 'he55499xEllo!',
            ],
        ], 'telegram'));

        self::assertTrue(
            F::text()->equals('he55499xEllo!')(null, ['fc' => $ctx])
        );
    }

    #[Test]
    public function magicFilterRejectsDifferentInputWithoutDispatcherContext(): void { self::assertFalse(MagicFilter::forge()->text->equals('hello')(['text'=>'bye'])); }

    #[Test]
    public function magicFilterEvaluationRequiresInvocationContext(): void { self::assertFalse(MagicFilter::forge()->text->equals('hello')(['text'=>'hello'],[])); }

    #[Test]
    public function magicFilterReportsPurity(): void { self::assertIsBool(MagicFilter::forge()->text->equals('x')->isPure()); }

    #[Test]
    public function magicFilterStringificationDoesNotRequireContext(): void { self::assertIsString((string)MagicFilter::forge()->text->equals('hello')); }
}

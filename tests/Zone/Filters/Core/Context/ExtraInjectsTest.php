<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Context;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Filters\Builtin\CallableFilter;

final class ExtraInjectsTest extends TestCase
{
    // ExtraInjectsBasicsTest
    #[Test]
    public function ExtraInjects_class_exists(): void
    {
        $this->assertTrue(class_exists(ExtraInjects::class));
    }

    #[Test]
    public function fromArrayProvidesArrayAccess(): void { $b=ExtraInjects::fromArray(['role'=>'admin']); self::assertSame('admin',$b['role']); }

    #[Test]
    public function magicPropertyReadsValue(): void { $b=ExtraInjects::fromArray(['role'=>'admin']); self::assertSame('admin',$b->role); }

    #[Test]
    public function magicPropertyCanBeWritten(): void { $b=ExtraInjects::fromArray([]); $b->role='editor'; self::assertSame('editor',$b->role); }

    #[Test]
    public function countReflectsBag(): void { $b=ExtraInjects::fromArray(['a'=>1,'b'=>2]); self::assertGreaterThanOrEqual(2,count($b)); }

    #[Test]
    public function toArrayReturnsArray(): void { self::assertIsArray(ExtraInjects::fromArray(['x'=>1])->toArray()); }

    #[Test]
    public function forkReturnsDistinctBag(): void { $b=ExtraInjects::fromArray(['x'=>1]); self::assertNotSame($b,$b->fork()); }
   
    #[Test]
    public function insertIsChainable(): void {
        $b = ExtraInjects::fromArray([]);
        self::assertSame($b, $b->insertAsParam(9,'rank'));
    }    
   
    /// ExtraInjectsMergeTest
    #[Test]
    public function mergeAddsNewKeys(): void { self::assertSame(['a'=>1,'b'=>2],ExtraInjects::merge(['a'=>1],['b'=>2])); }
   
    #[Test]
    public function mergeIncomingOverridesExisting(): void { self::assertSame(['a'=>2],ExtraInjects::merge(['a'=>1],['a'=>2])); }

    #[Test]
    public function withContextAddsExtras(): void
    {
        
        /// self::assertSame(['event' => 'x', 'user' => 7], ExtraInjects::withContext(['event' => 'x'], ['user' => 7]));

        $result = ExtraInjects::withContext(['event' => 'x'], ['user' => 7]);

        self::assertSame('x', $result['event']);
        self::assertSame(['user' => 7], $result[ExtraInjects::CONTEXT_KEY]);
    }
   
    #[Test]
    public function fromContextAsArrayReturnsArray(): void { self::assertIsArray(ExtraInjects::fromContextAsArray(['role'=>'admin'])); }
   
    #[Test]
    public function registeredTypesReturnsArray(): void {

        $user = new \stdClass(); /// (object)[]
        $result = ExtraInjects::registeredTypes(['user' => $user]);
    
        self::assertIsArray($result);
        self::assertContains('$user', $result);
        self::assertContains('stdClass', $result);
    }
   
    #[Test]
    public function forkAndInsertReturnsContextArray(): void { self::assertIsArray(ExtraInjects::forkAndInsert(['extra_injects'=>[]],['score'=>3])); }

        // ═══════════════════════════════════════════════════════════════
    //  fromContextAsArray — edge cases
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function fromContextAsArray_returns_empty_when_missing(): void
    {
        self::assertSame([], ExtraInjects::fromContextAsArray(['other' => 'x']));
    }

    #[Test]
    public function fromContextAsArray_returns_empty_when_null(): void
    {
        self::assertSame(
            [],
            ExtraInjects::fromContextAsArray([ExtraInjects::CONTEXT_KEY => null]),
        );
    }

    #[Test]
    public function fromContextAsArray_throws_on_invalid_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtraInjects::fromContextAsArray([ExtraInjects::CONTEXT_KEY => 'not_array']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  withContext — override semantics
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function withContext_overrides_existing_extras(): void
    {
        $ctx = [ExtraInjects::CONTEXT_KEY => ['a' => 1]];
        $result = ExtraInjects::withContext($ctx, ['a' => 2, 'b' => 3]);

        self::assertSame(['a' => 2, 'b' => 3], $result[ExtraInjects::CONTEXT_KEY]);
    }

    // ═══════════════════════════════════════════════════════════════
    //  forkAndInsert — aliased dual-channel
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function forkAndInsert_with_alias_writes_to_both_channels(): void
    {
        $ctx = ExtraInjects::forkAndInsert(
            [ExtraInjects::CONTEXT_KEY => []],
            'payload',
            'cmd',
        );

        self::assertSame('payload', $ctx['cmd']);
        self::assertSame('payload', $ctx[ExtraInjects::CONTEXT_KEY]['cmd']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  merge — strict-key enforcement
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function merge_rejects_numeric_keys(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtraInjects::merge([], [0 => 'value']);
    }

    #[Test]
    public function merge_rejects_empty_string_key(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtraInjects::merge([], ['' => 'value']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  buildInjectionPayload — type-only & dual channel
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function buildInjectionPayload_type_only_channel(): void
    {
        $user = new \stdClass();
        $payload = ExtraInjects::buildInjectionPayload($user, null, 'App\\UserContract');

        self::assertSame($user, $payload['App\\UserContract']);
        self::assertSame($user, $payload['stdClass']);
    }

    #[Test]
    public function buildInjectionPayload_name_and_type_dual(): void
    {
        $user = new \stdClass();
        $payload = ExtraInjects::buildInjectionPayload($user, 'current', 'App\\UserContract');

        self::assertSame($user, $payload['current']);
        self::assertSame($user, $payload['App\\UserContract']);
        self::assertSame($user, $payload['stdClass']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  insertAsParam — type-only spec
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function insertAsParam_type_only_spec(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray([]);
        $bag->insertAsParam($user, [null, 'App\\UserContract']);

        self::assertSame($user, $bag['App\\UserContract']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  lookupTyped — flat priority
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function lookupTyped_flat_wins_over_nested(): void
    {
        $flat = new \stdClass();
        $nested = new \stdClass();
        $ctx = [
            'stdClass' => $flat,
            ExtraInjects::CONTEXT_KEY => ['stdClass' => $nested],
        ];

        self::assertSame($flat, ExtraInjects::lookupTyped($ctx, 'stdClass'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  ArrayAccess — edge cases
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function offsetSet_rejects_empty_key(): void
    {
        $bag = ExtraInjects::fromArray([]);
        $this->expectException(\InvalidArgumentException::class);
        $bag[''] = 'value';
    }

    #[Test]
    public function offsetUnset_removes_key(): void
    {
        $bag = ExtraInjects::fromArray(['a' => 1]);
        unset($bag['a']);

        self::assertNull($bag['a']);
    }

    #[Test]
    public function offsetExists_returns_false_for_numeric(): void
    {
        $bag = ExtraInjects::fromArray([]);
        self::assertFalse(isset($bag[0]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  IteratorAggregate — full key yield
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function iterator_yields_all_keys(): void
    {
        $bag = ExtraInjects::fromArray(['a' => 1, 'b' => 2]);
        $seen = [];

        foreach ($bag as $key => $value) {
            $seen[$key] = $value;
        }

        self::assertSame(1, $seen['a']);
        self::assertSame(2, $seen['b']);
        self::assertArrayHasKey(ExtraInjects::class, $seen);
    }

    // ═══════════════════════════════════════════════════════════════
    //  mergePayload — mixed payload shapes
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function mergePayload_handles_mixed_payload(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray([]);
        $bag->mergePayload([
            'scalar' => 42,
            'array'  => ['nested' => true],
            'object' => $user,
        ]);

        self::assertSame(42, $bag['scalar']);
        self::assertSame(['nested' => true], $bag['array']);
        self::assertSame($user, $bag['object']);
        self::assertSame($user, $bag['stdClass']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  collect() — static pipeline
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function collect_accumulates_array_returns(): void
    {
        $filters = [
            CallableFilter::make(fn() => ['a' => 1]),
            CallableFilter::make(fn() => ['b' => 2]),
        ];

        $result = ExtraInjects::collect($filters, 'event');

        self::assertIsArray($result);
        self::assertSame(1, $result['a']);
        self::assertSame(2, $result['b']);
    }

    #[Test]
    public function collect_returns_false_on_rejection(): void
    {
        $filters = [
            CallableFilter::make(fn() => ['a' => 1]),
            CallableFilter::make(fn() => false),
            CallableFilter::make(fn() => ['b' => 2]),
        ];

        self::assertFalse(ExtraInjects::collect($filters, 'event'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  neonAccumulate / lazyCollect / streamInjections — generator engine
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function neonAccumulate_yields_progressive_mutations(): void
    {
        $filters = [
            CallableFilter::make(fn() => ['a' => 1]),
            CallableFilter::make(fn() => ['b' => 2]),
        ];

        $yields = [];
        foreach (ExtraInjects::neonAccumulate($filters, 'event') as $mutation) {
            $yields[] = $mutation;
        }

        self::assertCount(2, $yields);
        self::assertSame(['a' => 1], $yields[0]);
        self::assertSame(['b' => 2], $yields[1]);
    }

    #[Test]
    public function lazyCollect_alias_matches_neonAccumulate(): void
    {
        $filters = [CallableFilter::make(fn() => ['a' => 1])];

        $viaLazy = iterator_to_array(ExtraInjects::lazyCollect($filters, 'e'));
        $viaNeon = iterator_to_array(ExtraInjects::neonAccumulate($filters, 'e'));

        self::assertSame($viaNeon, $viaLazy);
    }

    #[Test]
    public function streamInjections_alias_matches_neonAccumulate(): void
    {
        $filters = [CallableFilter::make(fn() => ['a' => 1])];

        $viaStream = iterator_to_array(ExtraInjects::streamInjections($filters, 'e'));
        $viaNeon = iterator_to_array(ExtraInjects::neonAccumulate($filters, 'e'));

        self::assertSame($viaNeon, $viaStream);
    }

    // ═══════════════════════════════════════════════════════════════
    //  neuralFlow — lazy dictionary stream
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function neuralFlow_streams_all_entries(): void
    {
        $bag = ExtraInjects::fromArray(['a' => 1, 'b' => 2]);
        $collected = iterator_to_array($bag->neuralFlow());

        self::assertSame(1, $collected['a']);
        self::assertSame(2, $collected['b']);
        self::assertArrayHasKey(ExtraInjects::class, $collected);
    }

    // ═══════════════════════════════════════════════════════════════
    //  quantumCascade — forked snapshot stream
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function quantumCascade_forks_snapshot_per_filter(): void
    {
        $bag = ExtraInjects::fromArray([]);
        $filters = [
            CallableFilter::make(fn() => ['a' => 1]),
            CallableFilter::make(fn() => ['b' => 2]),
        ];

        $snapshots = [];
        foreach ($bag->quantumCascade($filters, 'event') as $snapshot) {
            $snapshots[] = $snapshot;
        }

        self::assertCount(2, $snapshots);
        self::assertInstanceOf(ExtraInjects::class, $snapshots[0]);
        self::assertNotSame($bag, $snapshots[0]);
    }

    // ═══════════════════════════════════════════════════════════════
    //  __isset — magic chain
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function isset_returns_true_for_stored_key(): void
    {
        $bag = ExtraInjects::fromArray(['a' => 1]);
        self::assertTrue(isset($bag->a));
        self::assertFalse(isset($bag->missing));
    }

    // ═══════════════════════════════════════════════════════════════
    //  decodeInjectionCommand — all accepted shapes
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function decodeInjectionCommand_accepts_string_name(): void
    {
        self::assertSame(
            ['name' => 'orders', 'type' => null],
            ExtraInjects::decodeInjectionCommand('orders'),
        );
    }

    #[Test]
    public function decodeInjectionCommand_accepts_positional_pair(): void
    {
        self::assertSame(
            ['name' => 'orders', 'type' => 'App\\DTO\\OrderList'],
            ExtraInjects::decodeInjectionCommand(['orders', 'App\\DTO\\OrderList']),
        );
    }

    #[Test]
    public function decodeInjectionCommand_accepts_named_keys(): void
    {
        self::assertSame(
            ['name' => 'orders', 'type' => 'App\\DTO\\OrderList'],
            ExtraInjects::decodeInjectionCommand([
                'name' => 'orders',
                'type' => 'App\\DTO\\OrderList',
            ]),
        );
    }

    #[Test]
    public function decodeInjectionCommand_accepts_type_only(): void
    {
        self::assertSame(
            ['name' => null, 'type' => 'App\\DTO\\OrderList'],
            ExtraInjects::decodeInjectionCommand([null, 'App\\DTO\\OrderList']),
        );
    }

    #[Test]
    public function decodeInjectionCommand_null_returns_empty_spec(): void
    {
        self::assertSame(
            ['name' => null, 'type' => null],
            ExtraInjects::decodeInjectionCommand(null),
        );
    }

    #[Test]
    public function decodeInjectionCommand_rejects_empty_array(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtraInjects::decodeInjectionCommand([]);
    }

    #[Test]
    public function decodeInjectionCommand_rejects_numeric_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ExtraInjects::decodeInjectionCommand('123');
    }

    // ═══════════════════════════════════════════════════════════════
    //  buildInjectionPayload — dual-channel
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function buildInjectionPayload_scalar_with_name_only(): void
    {
        self::assertSame(
            ['score' => 42],
            ExtraInjects::buildInjectionPayload(42, 'score'),
        );
    }

    #[Test]
    public function buildInjectionPayload_object_gets_fqcn_channel(): void
    {
        $user = new \stdClass();
        $payload = ExtraInjects::buildInjectionPayload($user, 'foundUser');

        self::assertSame($user, $payload['foundUser']);
        self::assertSame($user, $payload[\stdClass::class]);
    }

    #[Test]
    public function buildInjectionPayload_aliased_array_does_not_flatten(): void
    {
        $payload = ExtraInjects::buildInjectionPayload(['a' => 1, 'b' => 2], 'pair');

        self::assertSame(['a' => 1, 'b' => 2], $payload['pair']);
        self::assertArrayNotHasKey('a', $payload);
        self::assertArrayNotHasKey('b', $payload);
    }

    #[Test]
    public function buildInjectionPayload_unaliased_array_flattens(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => 2],
            ExtraInjects::buildInjectionPayload(['a' => 1, 'b' => 2]),
        );
    }

    // ═══════════════════════════════════════════════════════════════
    //  lookupTyped — O(1) typed-channel
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function lookupTyped_finds_flat_fqcn_key(): void
    {
        $user = new \stdClass();
        self::assertSame($user, ExtraInjects::lookupTyped(['stdClass' => $user], 'stdClass'));
    }

    #[Test]
    public function lookupTyped_finds_nested_bag_key(): void
    {
        $user = new \stdClass();
        $ctx = ['extra_injects' => ['stdClass' => $user]];
        self::assertSame($user, ExtraInjects::lookupTyped($ctx, 'stdClass'));
    }

    #[Test]
    public function lookupTyped_returns_null_for_missing(): void
    {
        self::assertNull(ExtraInjects::lookupTyped([], 'App\\NonExistent'));
    }

    #[Test]
    public function lookupTyped_rejects_wrong_class_object(): void
    {
        $notAUser = new \ArrayObject();
        self::assertNull(ExtraInjects::lookupTyped(['App\\User' => $notAUser], 'App\\User'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  mergePayload — bulk merge fast-path
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function mergePayload_writes_all_explicit_keys(): void
    {
        $bag = ExtraInjects::fromArray([]);
        $bag->mergePayload(['a' => 1, 'b' => 2, 0 => 'ignored']);

        self::assertSame(1, $bag['a']);
        self::assertSame(2, $bag['b']);
        self::assertNull($bag[0]);
    }

    #[Test]
    public function mergePayload_backfills_fqcn_once(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray([]);
        $bag->mergePayload(['foundUser' => $user]);

        self::assertSame($user, $bag['foundUser']);
        self::assertSame($user, $bag['stdClass']);
    }

    #[Test]
    public function mergePayload_does_not_overwrite_existing_fqcn(): void
    {
        $first = new \stdClass();
        $second = new \stdClass();

        $bag = ExtraInjects::fromArray(['stdClass' => $first]);
        $bag->mergePayload(['second' => $second]);

        self::assertSame($first, $bag['stdClass']);
        self::assertSame($second, $bag['second']);
    }

    #[Test]
    public function mergePayload_is_chainable(): void
    {
        $bag = ExtraInjects::fromArray([]);
        self::assertSame($bag, $bag->mergePayload(['a' => 1]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  insertAsParam — all insertion paths
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function insertAsParam_with_alias_and_object(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray([]);
        $bag->insertAsParam($user, 'foundUser');

        self::assertSame($user, $bag['foundUser']);
        self::assertSame($user, $bag['stdClass']);
    }

    #[Test]
    public function insertAsParam_with_array_spec(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray([]);
        $bag->insertAsParam($user, ['foundUser', 'App\\User']);

        self::assertSame($user, $bag['foundUser']);
        self::assertSame($user, $bag['App\\User']);
    }

    #[Test]
    public function insertAsParam_unaliased_array_flattens(): void
    {
        $bag = ExtraInjects::fromArray([]);
        $bag->insertAsParam(['a' => 1, 'b' => 2]);

        self::assertSame(1, $bag['a']);
        self::assertSame(2, $bag['b']);
    }

    #[Test]
    public function insert_alias_delegates_to_insertAsParam(): void
    {
        $bag = ExtraInjects::fromArray([]);
        self::assertSame($bag, $bag->insert(42, 'answer'));
        self::assertSame(42, $bag['answer']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  fork isolation
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function fork_isolates_writes(): void
    {
        $original = ExtraInjects::fromArray(['x' => 1]);
        $forked = $original->fork();
        $forked->insertAsParam('new', 'y');

        self::assertNull($original['y']);
        self::assertSame('new', $forked['y']);
    }

    #[Test]
    public function fork_updates_self_reference(): void
    {
        $original = ExtraInjects::fromArray([]);
        $forked = $original->fork();

        self::assertSame($forked, $forked[ExtraInjects::class]);
        self::assertNotSame($original, $forked);
    }

    // ═══════════════════════════════════════════════════════════════
    //  registeredTypes — static & instance BC
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function registeredTypes_static_with_array(): void
    {
        $user = new \stdClass();
        $types = ExtraInjects::registeredTypes(['user' => $user]);

        self::assertContains('$user', $types);
        self::assertContains('stdClass', $types);
    }

    #[Test]
    public function registeredTypes_static_with_bag(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray(['user' => $user]);
        $types = ExtraInjects::registeredTypes($bag);

        self::assertContains('$user', $types);
        self::assertContains('stdClass', $types);
    }

    #[Test]
    public function registeredTypes_instance_call_preserved(): void
    {
        $user = new \stdClass();
        $bag = ExtraInjects::fromArray(['user' => $user]);

        self::assertSame(
            $bag->getRegisteredTypes(),
            $bag->registeredTypes(),
        );
    }

    // ═══════════════════════════════════════════════════════════════
    //  toArray includes self-reference
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function toArray_includes_self_reference(): void
    {
        $bag = ExtraInjects::fromArray(['role' => 'admin']);
        $arr = $bag->toArray();

        self::assertArrayHasKey(ExtraInjects::class, $arr);
        self::assertSame($bag, $arr[ExtraInjects::class]);
    }
}

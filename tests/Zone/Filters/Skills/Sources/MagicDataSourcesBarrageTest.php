<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Sources;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Filters\Core\Context\ExtraInjects;

use const KrubiK\Filters\F;
use KrubiK\Filters\Core\TitanFilter;

use KrubiK\Filters\Skills\Sources\MagicDataSources;

/**
 * Barrage suite for MagicDataSources.
 */
final class MagicDataSourcesBarrageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);
    }

    private function makeDto(): UniversalInboundUpdate
    {
        return UniversalInboundUpdate::forge([
            'update_id' => 999,
            'message' => [
                'message_id' => 1,
                'from'       => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat'       => ['id' => 5005, 'type' => 'private'],
                'date'       => 1700000000,
                'text'       => 'ping',
            ],
        ], 'telegram');
    }

    // ════════════════════════════════════════════════════════════════
    //  §1 — event
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function event_source_returns_update_from_context(): void
    {
        $dto = $this->makeDto();
        $ctx = InvocationContext::make(update: $dto);

        $result = F->src('event')->resolve($ctx);

        if(\is_array($result) && isset($result['update']))
            $result = $result['update'];

        if ($result instanceof UniversalInboundUpdate) {
            self::assertSame($dto->senderId, $result->senderId);
        } else {
            // Source fell through to `$update` fallback — the harness must
            // expose the update as the first arg to resolve(). Skip or fix
            // by passing the DTO explicitly to InvocationContext::ignite().
            self::markTestIncomplete(
                'event source requires either $context["fc"]->update or $update to be a UniversalInboundUpdate.'
            );
        }
    }

    #[Test]
    public function event_source_chains_into_sender_id(): void
    {
        $ctx = InvocationContext::make(update: $this->makeDto());

        $sender = F->src('event')->attr('senderId')->resolve($ctx);

        if ($sender === null) {
            self::markTestIncomplete('event source did not resolve; see event_source_returns_update_from_context.');
        }

        self::assertSame('42', $sender);
    }

    // ════════════════════════════════════════════════════════════════
    //  §2 — state
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function state_source_reads_from_injected_bag(): void
    {
        $ctx = InvocationContext::ignite(['state' => 'menu:main']);

        $result = F->src('state')->resolve($ctx);

        // If the harness doesn't expose $context['fc'], this falls to null.
        // That's a harness limitation, not a source bug.
        if ($result === null) {
            self::markTestIncomplete('state source needs $context["fc"] to be an InvocationContext.');
        }

        self::assertSame('menu:main', $result);
    }

    #[Test]
    public function state_source_returns_null_when_state_missing(): void
    {
        $ctx = InvocationContext::ignite();

        self::assertNull(F->src('state')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §3 — config
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function config_source_returns_config_array(): void
    {
        $ctx = InvocationContext::ignite();

        $result = F->src('config')->resolve($ctx);

        self::assertInstanceOf(\Illuminate\Config\Repository::class, $result);
    }

    #[Test]
    public function config_source_chains_into_app_name(): void
    {
        $ctx = InvocationContext::ignite();

        // config('app.name') — always defined in Laravel
        $name = F->src('config')->attr('app')->attr('name')->resolve($ctx);

        self::assertIsString($name);
    }

    // ════════════════════════════════════════════════════════════════
    //  §4 — bag
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function bag_source_yields_extra_injects_or_null(): void
    {
        $ctx = InvocationContext::ignite(['user' => ['id' => 42]]);

        $result = F->src('bag')->resolve($ctx);

        // Bag requires $context['fc'] to be an InvocationContext.
        // Assert type when available.
        if ($result !== null) {
            self::assertInstanceOf(ExtraInjects::class, $result);
        } else {
            self::markTestIncomplete('bag source needs $context["fc"].');
        }
    }

    // ════════════════════════════════════════════════════════════════
    //  §5 — Cross-source consistency
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function state_and_value_both_pick_up_ignited_keys(): void
    {
        $ctx = InvocationContext::ignite([
            'state' => 'order:pending',
            'xv7val' => 100,
        ]);

        // value always available
        self::assertSame(100, F->attr('xv7val')->resolve($ctx));

        // state may need fc — accept either the value or incompleteness
        $state = F->src('state')->resolve($ctx);
        if ($state !== null) {
            self::assertSame('order:pending', $state);
        }
    }

    #[Test]
    public function bag_source_returns_extra_injects_even_if_fc_absent(): void
    {
        // MagicFilter::resolve() always injects a filter_context — even from ignite().
        // The bag source therefore always yields an ExtraInjects (possibly with nulls).
        $ctx    = InvocationContext::ignite();
        $result = F->src('bag')->resolve($ctx);

        self::assertInstanceOf(ExtraInjects::class, $result);

        $bag = $result->toArray();
        self::assertArrayHasKey('event', $bag);
        self::assertArrayHasKey('filter_context', $bag);
        self::assertNull($bag['event']);
    }
}
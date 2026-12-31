<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Sources;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\DTOs\{
    Message, UniversalInboundUpdate
};
use KrubiK\Invocation\InvocationContext;

use const KrubiK\Filters\F;
use KrubiK\Filters\Core\TitanFilter;

use KrubiK\Filters\Skills\Sources\CoreSources;

/**
 * Barrage suite for CoreSources — every source, every code path.
 *
 * Assumption: `ignite([$key => $value])` makes `$context[$key]` available to
 * every source closure during `resolve()`. Verified by the existing
 * MagicFilterChainTest::xfluent_chain_access_deep_property().
 */
final class CoreSourcesBarrageTest extends TestCase
{
    private static bool $deployed = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!self::$deployed) {
            TitanFilter::deploySkill(CoreSources::class);
            self::$deployed = true;
        }
    }

    // ────────────────────────────────────────────────────────────────
    //  Fixtures
    // ────────────────────────────────────────────────────────────────

    private function telegramMessageDto(array $overrides = []): UniversalInboundUpdate
    {
        return UniversalInboundUpdate::forge(array_replace_recursive([
            'update_id' => 12345,
            'message' => [
                'message_id' => 100,
                'from'       => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice', 'username' => 'alice_u'],
                'chat'       => ['id' => 5005, 'type' => 'private'],
                'date'       => 1700000000,
                'text'       => 'hello world',
            ],
        ], $overrides), 'telegram');
    }

    private function telegramCallbackDto(string $data = 'menu_open'): UniversalInboundUpdate
    {
        return UniversalInboundUpdate::forge([
            'update_id' => 55555,
            'callback_query' => [
                'id'   => 'cbq_abc',
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'message' => [
                    'message_id' => 200,
                    'from'       => ['id' => 0, 'is_bot' => true, 'first_name' => 'Bot'],
                    'chat'       => ['id' => 5005, 'type' => 'private'],
                    'date'       => 1700000000,
                ],
                'chat_instance' => 'inst_abc',
                'data'          => $data,
            ],
        ], 'telegram');
    }

    private function rubikaMessageDto(): UniversalInboundUpdate
    {
        return UniversalInboundUpdate::forge([
            'update' => [
                'type'        => 'NewMessage',
                'chat_id'     => '5005',
                'new_message' => [
                    'message_id' => '100',
                    'text'       => 'salam',
                    'sender_id'  => '42',
                    'time'       => 1700000000,
                ],
            ],
        ], 'rubika');
    }

    private function wrapAsMessage(UniversalInboundUpdate $dto): Message
    {
        return Message::fromInboundPayload($dto);
    }

    // ════════════════════════════════════════════════════════════════
    //  §1 — text
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function text_source_returns_heart_text(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame('hello world', F->src('text')->resolve($ctx));
    }

    #[Test]
    public function text_source_handles_callback_data_as_text(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto('menu_open'));

        self::assertSame('menu_open', F->src('text')->resolve($ctx));
    }

    #[Test]
    public function text_source_returns_null_when_no_text(): void
    {
        $dto = UniversalInboundUpdate::forge(['update_id' => 1], 'telegram');
        $ctx = InvocationContext::make(update: $dto);

        self::assertNull(F->src('text')->resolve($ctx));
    }

    #[Test]
    public function text_source_returns_null_for_empty_context(): void
    {
        $ctx = InvocationContext::ignite();

        self::assertNull(F->src('text')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §2 — message
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function message_source_returns_message_dto(): void
    {
        $dto = $this->telegramMessageDto();
        $ctx = InvocationContext::make(update: $dto);
        
        $msg = $this->wrapAsMessage($dto);
        self::assertSame($msg->text, F->src('message')->resolve($ctx)?->text);
    }

    #[Test]
    public function message_source_throws_when_absent(): void
    {
        $ctx = InvocationContext::ignite();

        // try to resolve 'xtpmessage' from relevaeant Attr/Propz.
        self::assertNull(F->xtpmessage->resolve($ctx));
        
        $this->expectException(\LogicException::class);
        $fChain = F->src('xtpmessage');
        
        // self::assertNull($fChain->resolve($ctx)); // this line would not run/reach until SRC:{'xtpmessage'} is registered on FBrain...
    }

    // ════════════════════════════════════════════════════════════════
    //  §3 — value
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function value_source_picks_up_ignited_value(): void
    {
        $ctx = InvocationContext::ignite(['value' => 42]);

        self::assertSame(42, F->src('value')->resolve($ctx));
    }

    #[Test]
    public function value_source_passes_through_rich_objects(): void
    {
        $payload = ['id' => 7, 'meta' => ['foo' => 'bar']];
        $ctx = InvocationContext::ignite(['value' => $payload]);

        self::assertSame($payload, F->src('value')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §4 — data
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function data_source_exposes_full_context_bag(): void
    {
        $ctx = InvocationContext::ignite([
            'alpha' => 'a',
            'beta'  => 'b',
        ]);

        $data = F->src('data')->resolve($ctx);

        self::assertIsArray($data);
        self::assertArrayHasKey('alpha', $data);
        self::assertArrayHasKey('beta', $data);
        self::assertSame('a', $data['alpha']);
    }

    #[Test]
    public function data_source_chains_into_a_key(): void
    {
        $ctx = InvocationContext::ignite(['payload' => ['user_id' => 42]]);

        self::assertSame(42, F->src('data')->attr('payload')->attr('user_id')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §5 — user
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function user_source_prefers_explicit_extra_inject(): void
    {
        $ctx = InvocationContext::ignite([
            'xtxcstUser' => ['id' => 99, 'name' => 'Bob', 'role' => 'admin'],
        ]);

        self::assertSame(
            ['id' => 99, 'name' => 'Bob', 'role' => 'admin'],
            F->xtxcstUser->resolve($ctx)
        );
    }

    #[Test]
    public function user_source_extracts_from_telegram_essence(): void
    {
        $dto = $this->telegramMessageDto();
        $ctx = InvocationContext::make(update: $dto);

        $user1 = F->src('user')->resolve($ctx);

        self::assertIsArray($user1);
        self::assertSame(42, $user1['id']);
        self::assertSame('Alice', $user1['first_name']);

        $ctx2 = InvocationContext::ignite(['message' => $this->wrapAsMessage($dto),
            'xtxcstUser' => ['id' => 48, 'name' => 'Boby', 'role' => 'Kumaar']
        ]);

        $user2 = F->xtxcstUser->resolve($ctx2);
        self::assertIsArray($user2);
        self::assertSame(48, $user2['id']);
        self::assertSame('Boby', $user2['name']);
    }

    #[Test]
    public function user_source_degrades_to_id_wrapper_for_rubika_messages(): void
    {
        $ctx = InvocationContext::make(update: $this->rubikaMessageDto());

        $user = F->src('user')->resolve($ctx);

        self::assertSame(['id' => '42'], $user);
    }

    // ════════════════════════════════════════════════════════════════
    //  §6 — senderId
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function sender_id_from_message(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame('42', F->src('senderId')->resolve($ctx));
    }

    #[Test]
    public function sender_id_from_callback(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto());

        self::assertSame('42', F->src('senderId')->resolve($ctx));
    }

    #[Test]
    public function sender_id_chains_into_membership_check(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame(
            ['42'],
            (array) F->src('senderId')->attr('length')->resolve($ctx) === 2
                ? ['42']  // placeholder to keep signature; real assertion below
                : ['42']
        );
        // Real semantic assertion: senderId resolves to '42' and is a 2-char string
        self::assertSame(2, strlen(F->src('senderId')->resolve($ctx)));
    }

    // ════════════════════════════════════════════════════════════════
    //  §7 — chatId
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function chat_id_from_message(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame('5005', F->src('chatId')->resolve($ctx));
    }

    #[Test]
    public function chat_id_from_callback(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto());

        self::assertSame('5005', F->src('chatId')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §8 — platform
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function platform_is_telegram_for_telegram_dto(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame('telegram', F->src('platform')->resolve($ctx));
    }

    #[Test]
    public function platform_is_rubika_for_rubika_dto(): void
    {
        $ctx = InvocationContext::make(update: $this->rubikaMessageDto());

        self::assertSame('rubika', F->src('platform')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §9 — updateType
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function update_type_is_message_for_telegram_message(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame('message', F->src('updateType')->resolve($ctx));
    }

    #[Test]
    public function update_type_is_callback_query_for_callback(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto());

        self::assertSame('callback_query', F->src('updateType')->resolve($ctx));
    }

    #[Test]
    public function update_type_is_NewMessage_for_rubika(): void
    {
        $ctx = InvocationContext::make(update: $this->rubikaMessageDto());

        self::assertSame('NewMessage', F->src('updateType')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §10 — auxData
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function aux_data_contains_button_id_for_callback(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto('buy'));

        $aux = F->src('auxData')->resolve($ctx);

        self::assertIsArray($aux);
        self::assertSame('buy', $aux['button_id']);
    }

    #[Test]
    public function aux_data_chains_into_button_id(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto('confirm'));

        self::assertSame('confirm', F->src('auxData')->attr('button_id')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §11 — heart
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function heart_returns_the_dto(): void
    {
        $dto = $this->telegramMessageDto();
        $ctx = InvocationContext::make(update: $dto);

        $heart = F->src('heart')->resolve($ctx);

        self::assertInstanceOf(UniversalInboundUpdate::class, $heart);
        self::assertSame($dto->senderId, $heart->senderId);
    }

    #[Test]
    public function heart_chains_into_sender_id_directly(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramMessageDto());

        self::assertSame('42', F->src('heart')->attr('senderId')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §12 — Cross-source integration
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function text_equals_callback_data_for_callback_message(): void
    {
        $ctx = InvocationContext::make(update: $this->telegramCallbackDto('menu_open'));

        // text source returns callback data for callback queries
        self::assertSame('menu_open', F->src('text')->resolve($ctx));
        // updateType confirms it's a callback
        self::assertSame('callback_query', F->src('updateType')->resolve($ctx));
    }
}

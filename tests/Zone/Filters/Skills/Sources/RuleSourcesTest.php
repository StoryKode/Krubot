<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Sources;

use PHPUnit\Framework\Attributes\{
    DataProvider, Test
};

use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Testability\KIllusionist;
use Illuminate\Foundation\Application;

use KrubiK\Invocation\InvocationContext;
use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\DTOs\Message;

use KrubiK\Helpers\JackPoint;
use const KrubiK\Filters\F;
use KrubiK\Filters\Core\TitanFilter;
use KrubiK\Filters\Skills\SkillTools;

/**
 * Barrage suite for RuleSources — the honest source registry.
 *
 * Ultra-performant:
 *   • Fixtures cached in static slots (single DTO construction across the suite)
 *   • Data providers for parameterized predicates (no per-case setup)
 *   • Direct helper testing where possible (no context, no invoke)
 */
final class RuleSourcesTest extends TestCase
{
    private static bool $deployed = false;
    private static ?UniversalInboundUpdate $tgMessageDto = null;
    private static ?UniversalInboundUpdate $tgCallbackDto = null;
    private static ?UniversalInboundUpdate $rubikaMessageDto = null;
    private static ?UniversalInboundUpdate $tgPhotoDto = null;
    private static ?UniversalInboundUpdate $rubikaInlineDto = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (!self::$deployed) {

            TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
            TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
            TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);
    
            TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
            TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);

            self::$deployed = true;

            $this->bot = KIllusionist::makeVision(
                app: app(Application::class),
                platform: 'telegram',
            );
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  Fixtures — cached, deterministic
    // ═══════════════════════════════════════════════════════════════

    private static function tgMessage(): UniversalInboundUpdate
    {
        return self::$tgMessageDto ??= UniversalInboundUpdate::forge([
            'update_id' => 1001,
            'message' => [
                'message_id' => 100,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice', 'username' => 'alice_u'],
                'chat' => ['id' => 5005, 'type' => 'private', 'title' => null],
                'date' => 1700000000,
                'text' => 'tg. hello world :: from msg',
            ],
        ], 'telegram');
    }

    private static function tgCallback(): UniversalInboundUpdate
    {
        return self::$tgCallbackDto ??= UniversalInboundUpdate::forge([
            'update_id' => 1002,
            'callback_query' => [
                'id' => 'cbq_abc',
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'message' => [
                    'message_id' => 200,
                    'from' => ['id' => 0, 'is_bot' => true, 'first_name' => 'Bot'],
                    'chat' => ['id' => 5005, 'type' => 'private'],
                    'date' => 1700000000,
                ],
                'chat_instance' => 'inst_abc',
                'data' => 'menu_open',
            ],
        ], 'telegram');
    }

    private static function rubikaMessage(): UniversalInboundUpdate
    {
        return self::$rubikaMessageDto ??= UniversalInboundUpdate::forge([
            'update' => [
                'type' => 'NewMessage',
                'chat_id' => '5005',
                'new_message' => [
                    'message_id' => '100',
                    'text' => 'rb. salam jahan :: from msg',
                    'sender_id' => '42',
                    'time' => 1700000000,
                    'aux_data' => ['button_id' => 'confirm'],
                ],
            ],
        ], 'rubika');
    }

    private static function tgPhoto(): UniversalInboundUpdate
    {
        return self::$tgPhotoDto ??= UniversalInboundUpdate::forge([
            'update_id' => 1003,
            'message' => [
                'message_id' => 300,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'photo' => [
                    ['file_id' => 'ph_small', 'width' => 90, 'height' => 90],
                    ['file_id' => 'ph_big', 'width' => 1280, 'height' => 720],
                ],
                'caption' => 'Nice PiCaptio',
            ],
        ], 'telegram');
    }

    private static function rubikaInline(): UniversalInboundUpdate
    {
        return self::$rubikaInlineDto ??= UniversalInboundUpdate::forge([
            'inline_message' => [
                'message_id' => 'inline_123',
                'chat_id' => '5005',
                'text' => 'inline hello',
                'sender_id' => '42',
            ],
        ], 'rubika');
    }

    private static function wrap(UniversalInboundUpdate $dto): Message
    {
        return Message::fromInboundPayload($dto);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §1 — Pure static helpers
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function parse_go_float_positive(): void
    {
        self::assertSame(42.5, SkillTools::parseGoFloat('42.5'));
    }

    #[Test]
    public function parse_go_float_negative(): void
    {
        self::assertSame(-3.14, SkillTools::parseGoFloat('-3.14'));
    }

    #[Test]
    public function parse_go_float_garbage_suffix(): void
    {
        self::assertSame(7.5, SkillTools::parseGoFloat('7.5abc'));
    }

    #[Test]
    public function parse_go_float_empty(): void
    {
        self::assertSame(0.0, SkillTools::parseGoFloat(''));
    }

    #[Test]
    public function flatten_nested(): void
    {
        self::assertSame([1, 2, 3, 4, 5], SkillTools::flatten([1, [2, [3, 4]], 5]));
    }

    #[Test]
    public function flatten_empty(): void
    {
        self::assertSame([], SkillTools::flatten([]));
    }

    #[Test]
    public function string_coerces_int(): void
    {
        self::assertSame('42', InvocationContext::str(42));
    }

    #[Test]
    public function string_returns_null_for_array(): void
    {
        self::assertNull(InvocationContext::str(['x']));
    }

    #[Test]
    public function string_coerces_stringable(): void
    {
        $obj = new class { public function __toString(): string { return 'str'; } };
        self::assertSame('str', InvocationContext::str($obj));
    }

    #[Test]
    public function array_value_wraps_traversable(): void
    {
        $it = new \ArrayIterator(['a' => 1, 'b' => 2]);
        self::assertSame(['a' => 1, 'b' => 2], InvocationContext::arrayValue($it));
    }

    #[Test]
    public function array_value_null_for_scalar(): void
    {
        self::assertNull(InvocationContext::arrayValue('not-array'));
    }

    #[Test]
    public function first_non_null_skips_nulls(): void
    {
        self::assertSame('x', InvocationContext::firstNonNull(null, null, 'x', 'y'));
    }

    #[Test]
    public function first_non_null_all_null(): void
    {
        self::assertNull(InvocationContext::firstNonNull(null, null));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §2 — get() — key normalization
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function get_exact_key(): void
    {
        self::assertSame('x', InvocationContext::get(['foo' => 'x'], 'foo'));
    }

    #[Test]
    public function get_snake_from_camel(): void
    {
        self::assertSame('x', InvocationContext::get(['first_name' => 'x'], 'firstName'));
    }

    #[Test]
    public function get_camel_from_snake(): void
    {
        self::assertSame('x', InvocationContext::get(['firstName' => 'x'], 'first_name'));
    }

    #[Test]
    public function get_dotted_path(): void
    {
        self::assertSame(42, InvocationContext::get(['user' => ['id' => 42]], 'user.id'));
    }

    #[Test]
    public function get_dotted_path_missing(): void
    {
        self::assertNull(InvocationContext::get(['user' => ['name' => 'x']], 'user.id'));
    }

    #[Test]
    public function get_from_object(): void
    {
        self::assertSame('bar', InvocationContext::get((object) ['foo' => 'bar'], 'foo'));
    }

    #[Test]
    public function get_null_target(): void
    {
        self::assertNull(InvocationContext::get(null, 'x'));
    }

    #[Test]
    public function get_empty_path(): void
    {
        self::assertNull(InvocationContext::get(['x' => 1], ''));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §3 — first / firstAcross
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function first_returns_earliest_non_null(): void
    {
        self::assertSame('first', InvocationContext::first(['a' => 'first', 'b' => 'second'], 'a', 'b'));
    }

    #[Test]
    public function first_skips_nulls(): void
    {
        self::assertSame('second', InvocationContext::first(['a' => null, 'b' => 'second'], 'a', 'b'));
    }

    #[Test]
    public function first_all_missing(): void
    {
        self::assertNull(InvocationContext::first(['x' => 1], 'a', 'b'));
    }

    #[Test]
    public function first_across_searches_each_root(): void
    {
        self::assertSame('hit', InvocationContext::firstAcross([['a' => null], ['a' => 'hit']], 'a'));
    }

    #[Test]
    public function first_across_empty(): void
    {
        self::assertNull(InvocationContext::firstAcross([], 'a'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §4 — Type predicates
    // ═══════════════════════════════════════════════════════════════

    /** @return array<string, array{string|null, bool}> */
    public static function newTypeProvider(): array
    {
        return [
            'NewMessage'           => ['NewMessage', true],
            'new_message'          => ['new_message', true],
            'UpdateTypeNewMessage' => ['UpdateTypeNewMessage', true],
            'message'              => ['message', true],
            'channel_post'         => ['channel_post', true],
            'NewChannelPost'       => ['NewChannelPost', true],
            'UpdatedMessage'       => ['UpdatedMessage', false],
            'edited_message'       => ['edited_message', false],
            'callback_query'       => ['callback_query', false],
            'null'                 => [null, false],
            'empty'                => ['', false],
        ];
    }

    #[DataProvider('newTypeProvider')]
    #[Test]
    public function is_new_type(?string $type, bool $expected): void
    {
        self::assertSame($expected, SkillTools::isNewType($type));
    }

    /** @return array<string, array{string|null, bool}> */
    public static function updatedTypeProvider(): array
    {
        return [
            'UpdatedMessage'           => ['UpdatedMessage', true],
            'updated_message'          => ['updated_message', true],
            'UpdateTypeUpdatedMessage' => ['UpdateTypeUpdatedMessage', true],
            'edited_message'           => ['edited_message', true],
            'edited_channel_post'      => ['edited_channel_post', true],
            'EditedMessage'            => ['EditedMessage', true],
            'EditedChannelPost'        => ['EditedChannelPost', true],
            'NewMessage'               => ['NewMessage', false],
            'message'                  => ['message', false],
            'null'                     => [null, false],
            'empty'                    => ['', false],
        ];
    }

    #[DataProvider('updatedTypeProvider')]
    #[Test]
    public function is_updated_type(?string $type, bool $expected): void
    {
        if($expected !== SkillTools::isUpdatedType($type))
            dump(func_get_args());
        self::assertSame($expected, SkillTools::isUpdatedType($type));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §5 — canonicalUpdate / rootUpdate / roots
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function canonical_update_returns_dto_directly(): void
    {
        $dto = self::tgMessage();
        self::assertSame($dto, SkillTools::canonicalUpdate($dto, []));
    }

    #[Test]
    public function canonical_update_unwraps_message_heart(): void
    {
        $dto = self::tgMessage();
        self::assertSame($dto, SkillTools::canonicalUpdate(null, ['message' => self::wrap($dto)]));
    }

    #[Test]
    public function canonical_update_from_filter_context(): void
    {
        $dto = self::tgMessage();
        self::assertSame($dto, SkillTools::canonicalUpdate(null, ['filter_context' => InvocationContext::make(update: $dto)]));
    }

    #[Test]
    public function roots_returns_non_empty_for_dto(): void
    {
        $roots = SkillTools::roots(self::tgMessage(), []);
        self::assertNotEmpty($roots);
    }

    /**** #[Test]
    public function roots_deduplicates_objects(): void
    {
        $dto = self::tgMessage();
        $roots = SkillTools::roots($dto, ['message' => self::wrap($dto)]);
        // Same DTO cannot appear twice
        self::assertLessThanOrEqual(2, count($roots));
    } ****/

    #[Test]
    public function roots_deduplicates_same_object_instance(): void
    {
        $dto = self::tgMessage();
        $roots = SkillTools::roots($dto, ['message' => self::wrap($dto), 'event' => $dto]);

        $occurrences = 0;
        foreach ($roots as $r) {
            if ($r === $dto) { $occurrences++; }
        }
        self::assertSame(1, $occurrences, 'Same DTO instance must appear at most once.');
    }

    // ═══════════════════════════════════════════════════════════════
    //  §6 — messagePart
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function message_part_for_telegram_message(): void
    {
        $part = SkillTools::messagePart(self::tgMessage(), []);
        self::assertNotNull($part);
        self::assertSame('tg. hello world :: from msg', InvocationContext::get($part, 'text'));
    }

    #[Test]
    public function message_part_for_callback_returns_nested_message(): void
    {
        $part = SkillTools::messagePart(self::tgCallback(), []);
        self::assertNotNull($part);
        self::assertSame(200, InvocationContext::get($part, 'message.message_id'));
    }

    #[Test]
    public function message_part_for_rubika_returns_effective_data(): void
    {
        $part = SkillTools::messagePart(self::rubikaMessage(), []);
        self::assertNotNull($part);
        self::assertSame('rb. salam jahan :: from msg', InvocationContext::get($part, 'text'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §7 — Core text / identity sources
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function text_resolves_telegram_message(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('tg. hello world :: from msg', F->src('text')->resolve($ctx));
    }

    #[Test]
    public function text_resolves_callback_data(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        self::assertSame('menu_open', F->src('text')->resolve($ctx));
    }

    #[Test]
    public function text_resolves_rubika_message(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('rb. salam jahan :: from msg', F->src('text')->resolve($ctx));
    }

    #[Test]
    public function caption_resolves_photo_caption(): void
    {
        $ctx = InvocationContext::make(update: self::tgPhoto());
        self::assertSame('Nice PiCaptio', F->src('caption')->resolve($ctx));
    }

    #[Test]
    public function text_resolves_to_media_caption_for_photos_without_text(): void
    {
        $ctx = InvocationContext::make(update: self::tgPhoto());
        self::assertSame('Nice PiCaptio', F->src('text')->resolve($ctx));
    }

    #[Test]
    public function sender_id_telegram(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('42', F->src('senderId')->resolve($ctx));
    }

    #[Test]
    public function sender_id_callback(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        self::assertSame('42', F->src('senderId')->resolve($ctx));
    }

    #[Test]
    public function sender_id_rubika(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('42', F->src('senderId')->resolve($ctx));
    }

    #[Test]
    public function chat_id_telegram(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('5005', F->src('chatId')->resolve($ctx));
    }

    #[Test]
    public function chat_id_callback(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        self::assertSame('5005', F->src('chatId')->resolve($ctx));
    }

    #[Test]
    public function platform_telegram(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('telegram', F->src('platform')->resolve($ctx));
    }

    #[Test]
    public function platform_rubika(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('rubika', F->src('platform')->resolve($ctx));
    }

    #[Test]
    public function update_type_message(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('message', F->src('updateType')->resolve($ctx));
    }

    #[Test]
    public function update_type_callback(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        self::assertSame('callback_query', F->src('updateType')->resolve($ctx));
    }

    #[Test]
    public function update_type_rubika(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('NewMessage', F->src('updateType')->resolve($ctx));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §8 — Button / aux / sender
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function button_id_from_callback(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        self::assertSame('menu_open', F->src('buttonId')->resolve($ctx));
    }

    #[Test]
    public function button_id_from_rubika_aux(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('confirm', F->src('buttonId')->resolve($ctx));
    }

    #[Test]
    public function user_prefers_injected(): void
    {
        $injected = ['id' => 99, 'name' => 'Injected'];
        $ctx = InvocationContext::ignite(['user' => $injected]);
        self::assertSame($injected, F->src('user')->resolve($ctx));
    }

    #[Test]
    public function user_degrades_to_id_for_telegram(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        $user = F->src('user')->resolve($ctx);

        self::assertIsArray($user);
        self::assertSame(42, $user['id']);
    }

    #[Test]
    public function sender_returns_callback_from(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        $sender = F->src('sender')->resolve($ctx);

        self::assertNotNull($sender);
        self::assertSame(42, InvocationContext::get($sender, 'id'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §9 — Message ID sources
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function message_id_telegram(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('100', F->src('messageId')->resolve($ctx));
    }

    #[Test]
    public function message_id_callback(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());
        self::assertSame('200', F->src('messageId')->resolve($ctx));
    }

    #[Test]
    public function message_id_rubika(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('100', F->src('messageId')->resolve($ctx));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §10 — Media
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function media_type_photo(): void
    {
        $ctx = InvocationContext::make(update: self::tgPhoto());
        self::assertSame('photo', F->src('mediaType')->resolve($ctx));
    }

    #[Test]
    public function media_returns_all_keys(): void
    {
        $ctx = InvocationContext::make(update: self::tgPhoto());
        $media = F->src('media')->resolve($ctx);

        self::assertIsArray($media);
        foreach (['photo', 'video', 'audio', 'voice', 'document', 'animation', 'sticker', 'contact', 'location', 'poll'] as $key) {
            self::assertArrayHasKey($key, $media);
        }
        self::assertNotNull($media['photo']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §11 — value / data / context
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function value_returns_ignited(): void
    {
        $ctx = InvocationContext::ignite(['value' => 42]);
        self::assertSame(42, F->attr('value')->resolve($ctx));
    }

    #[Test]
    public function data_returns_context_bag(): void
    {
        $ctx = InvocationContext::ignite(['data' => ['foo' => 'bar']]);
        $data = F->attr('data')->resolve($ctx);
        self::assertIsArray($data);
        self::assertArrayHasKey('foo', $data);
    }

    #[Test]
    public function context_returns_full_context(): void
    {
        $ctx = InvocationContext::ignite(['foo' => 'bar']);
        self::assertIsArray(F->src('context')->resolve($ctx));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §12 — Inline message
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function inline_message_source_present(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaInline());
        self::assertNotNull(F->src('inlineMessage')->resolve($ctx));
    }

    #[Test]
    public function inline_text(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaInline());
        self::assertSame('inline hello', F->src('inlineText')->resolve($ctx));
    }

    #[Test]
    public function inline_sender_id(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaInline());
        self::assertSame('42', F->src('inlineSenderId')->resolve($ctx));
    }

    #[Test]
    public function inline_message_id(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaInline());
        self::assertSame('inline_123', F->src('inlineMessageId')->resolve($ctx));
    }

    #[Test]
    public function inline_chat_id(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaInline());
        self::assertSame('5005', F->src('inlineChatId')->resolve($ctx));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §13 — Location coordinates
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function location_coords_from_telegram(): void
    {
        $dto = UniversalInboundUpdate::forge([
            'update_id' => 9999,
            'message' => [
                'message_id' => 400,
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'location' => ['latitude' => 35.6892, 'longitude' => 51.3890],
            ],
        ], 'telegram');

        $ctx = InvocationContext::make(update: $dto);
        $coords = F->src('locationCoords')->resolve($ctx);

        self::assertIsArray($coords);
        self::assertSame(35.6892, $coords['lat']);
        self::assertSame(51.3890, $coords['lng']);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §14 — findKeyValue dispatcher
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function find_key_value_text(): void
    {
        self::assertSame('tg. hello world :: from msg', SkillTools::findKeyValue(self::tgMessage(), [], 'text'));
    }

    #[Test]
    public function find_key_value_message_id(): void
    {
        self::assertSame('100', SkillTools::findKeyValue(self::tgMessage(), [], 'messageId'));
    }

    #[Test]
    public function find_key_value_sender_id(): void
    {
        self::assertSame('42', SkillTools::findKeyValue(self::tgMessage(), [], 'senderId'));
    }

    #[Test]
    public function find_key_value_unknown_key(): void
    {
        self::assertNull(SkillTools::findKeyValue(self::tgMessage(), [], 'no_such_field'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §15 — type source
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function type_source_telegram(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());
        self::assertSame('message', F->src('type')->resolve($ctx));
    }

    #[Test]
    public function type_source_rubika(): void
    {
        $ctx = InvocationContext::make(update: self::rubikaMessage());
        self::assertSame('NewMessage', F->src('type')->resolve($ctx));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §16 — Cross-source consistency
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function text_and_update_type_agree_on_callback(): void
    {
        $ctx = InvocationContext::make(update: self::tgCallback());

        self::assertSame('menu_open', F->src('text')->resolve($ctx));
        self::assertSame('callback_query', F->src('updateType')->resolve($ctx));
        self::assertSame('callback_query', F->src('type')->resolve($ctx));
    }

    #[Test]
    public function sender_and_sender_id_point_to_same_actor(): void
    {
        $ctx = InvocationContext::make(update: self::tgMessage());

        self::assertSame('42', F->src('senderId')->resolve($ctx));
        self::assertSame(42, InvocationContext::get(F->src('sender')->resolve($ctx), 'id'));
    }

    #[Test]
    public function diagnostic_what_does_resolve_pass(): void
    {

        JackPoint::F()->source('__diag_probe', static function ($update, $context = []) {
            dump([
                'update_type' => get_debug_type($update),
                'update_class' => is_object($update) ? $update::class : null,
                'context_keys' => array_keys($context),
            ]);
        }, replace: true);

        F->src('__diag_probe')->resolve(
            InvocationContext::make(update: self::tgMessage())
        );
        $this->assertTrue(true);
    }
}

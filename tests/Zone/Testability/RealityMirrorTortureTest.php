<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Testability;

use KrubiK\Testability\IllusionMetallurgy\RealityMirror;
use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use PHPUnit\Framework\Attributes\{
    DataProvider, Test, CoversClass
};

use UnitEnum;
use ReflectionClass;
use LogicException;

/**
 * RealityMirror Torture Test Suite
 * Aligned with Telegram Bot API 10.5 (November 22, 2026)
 *
 * Designed to be paranoid, skeptical, strict and merciless. Every public method
 * is exercised in both `cook` and `raw` mode; every known invariant is checked;
 * every cache/guard/re-entrancy hazard is hunted.
 *
 * Ultra-DX / Ultra-Performant principles applied:
 *  - single `$this->gen` (default config) reused across tests;
 *  - DataProviders for combinatorial coverage with O(1) test-count growth;
 *  - frozen payloads verified at the exact nesting level they belong to;
 *  - no container boot (platform hint is always explicit).
*/
#[CoversClass(RealityMirror::class)]
final class RealityMirrorTortureTest extends TestCase
{
    private RealityMirror $gen;

    protected function setUp(): void
    {
        parent::setUp();
        // One shared instance per test. All builders default to chat 777001 / user 888002.
        $this->gen = RealityMirror::gen(chatId: 777001, userId: 888002);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. FACTORY & COOK SEMANTICS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function gen_returns_reality_mirror_instance(): void
    {
        self::assertInstanceOf(RealityMirror::class, $this->gen);
    }

    #[Test]
    public function cooker_defaults_to_false(): void
    {
        self::assertFalse($this->gen->cooker());
    }

    #[Test]
    public function emcooker_changes_cooking_state(): void
    {
        $oldVal = $this->gen->cooker();

        $this->gen->emcooker(true);
        self::assertTrue($this->gen->cooker());

        $this->gen->emcooker(false);
        self::assertFalse($this->gen->cooker());

        $this->gen->emcooker($oldVal);
        self::assertSame($oldVal, $this->gen->cooker());
    }

    #[Test]
    public function text_returns_array_by_default(): void
    {
        $result = $this->gen->text('hello');

        self::assertIsArray($result);
        self::assertArrayHasKey('update_id', $result);
        self::assertArrayHasKey('message', $result);
        self::assertSame('hello', $result['message']['text']);
        self::assertSame(777001, $result['message']['chat']['id']);
        self::assertSame(888002, $result['message']['from']['id']);
    }

    #[Test]
    public function cook_true_returns_universal_dto(): void
    {
        $result = $this->gen->text('hello', cook: true);

        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
        self::assertSame('telegram', $result->platform);
        self::assertSame('message', $result->type);
        self::assertSame('hello', $result->text);
        self::assertSame('777001', $result->chatId);
        self::assertSame('888002', $result->senderId);
    }

    #[Test]
    public function instance_cook_really_cooks_methods(): void
    {
        $gen = RealityMirror::gen(cook: true);
        self::assertTrue($gen->cooker());

        $result = $gen->text('hi');
        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
    }

    #[Test]
    public function explicit_cook_false_overrides_instance_true(): void
    {
        $gen = RealityMirror::gen(cook: true);
        $result = $gen->text('hi', cook: false);

        self::assertIsArray($result);
    }

    #[Test]
    public function explicit_cook_true_overrides_instance_false(): void
    {
        $result = $this->gen->text('hi', cook: true);
        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
    }

    #[Test]
    public function cook_null_falls_back_to_instance_state(): void
    {
        $gen = RealityMirror::gen(cook: true);
        // Passing null explicitly must still resolve to instance state, not raw.
        $result = $gen->text('hi', cook: null);
        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
    }

    #[Test]
    public function cook_does_not_leak_between_calls(): void
    {
        $first = $this->gen->text('a', cook: true);
        self::assertInstanceOf(UniversalInboundUpdate::class, $first);

        $second = $this->gen->text('b');
        self::assertIsArray($second);

        self::assertFalse($this->gen->cooker(), 'Instance state must be untouched');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. withDefaults / reFate MUTATION DISCIPLINE
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function with_defaults_returns_clone_not_same_instance(): void
    {
        $original = RealityMirror::gen(chatId: 111, userId: 222);
        $clone = $original->withDefaults(chatId: 333, userId: 444);

        self::assertNotSame($original, $clone);
    }

    #[Test]
    public function with_defaults_isolates_configuration(): void
    {
        $original = RealityMirror::gen(chatId: 111, userId: 222);
        $clone = $original->withDefaults(chatId: 333, userId: 444);

        self::assertSame(111, $original->text('hi')['message']['chat']['id']);
        self::assertSame(333, $clone->text('hi')['message']['chat']['id']);
    }

    #[Test]
    public function with_defaults_preserves_cook_when_omitted(): void
    {
        $gen = RealityMirror::gen(cook: true);
        $clone = $gen->withDefaults(chatId: 100, userId: 200);

        self::assertTrue($clone->cooker());
    }

    #[Test]
    public function with_defaults_overrides_cook_when_provided(): void
    {
        $gen = RealityMirror::gen(cook: false);
        $clone = $gen->withDefaults(chatId: 100, userId: 200, cook: true);

        self::assertFalse($gen->cooker());
        self::assertTrue($clone->cooker());
    }

    #[Test]
    public function re_fate_mutates_in_place_and_returns_self(): void
    {
        $gen = RealityMirror::gen(chatId: 100, userId: 200);
        $returned = $gen->reFate(chatId: 500, userId: 600);

        self::assertSame($gen, $returned);
        self::assertSame(500, $gen->text('hi')['message']['chat']['id']);
        self::assertSame(600, $gen->text('hi')['message']['from']['id']);
    }

    #[Test]
    public function re_fate_with_null_resets_to_hardcoded_defaults(): void
    {
        $gen = RealityMirror::gen(chatId: 500, userId: 600);
        $gen->reFate(chatId: null, userId: null);

        $result = $gen->text('hi');
        self::assertSame(1001, $result['message']['chat']['id']);
        self::assertSame(2002, $result['message']['from']['id']);
    }

    #[Test]
    public function re_fate_updates_cook(): void
    {
        $gen = RealityMirror::gen(cook: false);
        $gen->reFate(cook: true);

        self::assertTrue($gen->cooker());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. TEXT / COMMAND / REGEX
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function command_prepends_slash_when_missing(): void
    {
        $result = $this->gen->command('start');
        self::assertSame('/start', $result['message']['text']);
    }

    #[Test]
    public function command_preserves_existing_slash(): void
    {
        $result = $this->gen->command('/start');
        self::assertSame('/start', $result['message']['text']);
    }

    #[Test]
    public function command_with_just_slash(): void
    {
        $result = $this->gen->command('/');
        self::assertSame('/', $result['message']['text']);
    }

    #[Test]
    public function regex_passes_text_verbatim(): void
    {
        $result = $this->gen->regex('foo123bar');
        self::assertSame('foo123bar', $result['message']['text']);
    }

    #[Test]
    public function text_accepts_empty_string(): void
    {
        $result = $this->gen->text('');
        self::assertSame('', $result['message']['text']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  4. CALLBACK & INLINE QUERY
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function callback_without_inline_message_embeds_message(): void
    {
        $result = $this->gen->callback('btn:confirm');

        self::assertArrayHasKey('callback_query', $result);
        self::assertSame('btn:confirm', $result['callback_query']['data']);
        self::assertArrayHasKey('message', $result['callback_query']);
        self::assertArrayNotHasKey('inline_message_id', $result['callback_query']);
    }

    #[Test]
    public function callback_with_inline_message_omits_message(): void
    {
        $result = $this->gen->callback('btn:confirm', inlineMessageId: 'INLINE_42');

        self::assertSame('INLINE_42', $result['callback_query']['inline_message_id']);
        self::assertArrayNotHasKey('message', $result['callback_query']);
    }

    #[Test]
    public function callback_cook_produces_dto(): void
    {
        $result = $this->gen->callback('data', cook: true);

        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
        self::assertSame('callback_query', $result->type);
    }

    #[Test]
    public function inline_query_structure(): void
    {
        $result = $this->gen->inlineQuery('search term');

        self::assertArrayHasKey('inline_query', $result);
        self::assertSame('search term', $result['inline_query']['query']);
        self::assertSame('', $result['inline_query']['offset']);
        self::assertSame(888002, $result['inline_query']['from']['id']);
    }

    #[Test]
    public function inline_query_cook(): void
    {
        $result = $this->gen->inlineQuery('term', cook: true);

        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
        self::assertSame('inline_query', $result->type);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. SIGNAL DISPATCH TORTURE
    // ═══════════════════════════════════════════════════════════════════

    #[DataProvider('topLevelSignalProvider')]
    #[Test]
    public function signal_produces_top_level_envelope(string $signal, string $expectedKey): void
    {
        $result = $this->gen->signal($signal);

        self::assertIsArray($result);
        self::assertArrayHasKey($expectedKey, $result, "Signal '{$signal}' did not yield top-level '{$expectedKey}'");
    }

    public static function topLevelSignalProvider(): array
    {
        return [
            'callback_query'   => ['callback_query', 'callback_query'],
            'inline_query'     => ['inline_query', 'inline_query'],
            'chat_join_request'=> ['chat_join_request', 'chat_join_request'],
        ];
    }

    #[DataProvider('mediaSignalProvider')]
    #[Test]
    public function signal_wraps_media_in_message(string $signal, string $expectedField): void
    {
        $result = $this->gen->signal($signal);

        self::assertIsArray($result);
        self::assertArrayHasKey('message', $result);
        self::assertArrayHasKey($expectedField, $result['message']);
    }

    public static function mediaSignalProvider(): array
    {
        return [
            ['photo', 'photo'],
            ['video', 'video'],
            ['voice', 'voice'],
            ['audio', 'audio'],
            ['sticker', 'sticker'],
            ['location', 'location'],
            ['contact', 'contact'],
            ['dice', 'dice'],
            ['document', 'document'],
        ];
    }

    #[Test]
    public function signal_accepts_backed_enum(): void
    {
        $result = $this->gen->signal(TestSignalEnum::Photo);

        self::assertIsArray($result);
        self::assertArrayHasKey('message', $result);
        self::assertArrayHasKey('photo', $result['message']);
    }

    #[Test]
    public function signal_unknown_falls_into_media_or_event(): void
    {
        $result = $this->gen->signal('totally_unknown_signal');

        self::assertIsArray($result);
        self::assertArrayHasKey('message', $result);
    }

    #[Test]
    public function signal_callback_extracts_data_without_duplicating(): void
    {
        $result = $this->gen->signal('callback_query', ['data' => 'my_callback']);

        self::assertSame('my_callback', $result['callback_query']['data']);
        self::assertArrayNotHasKey('data', $result, 'data leaked to update level');
    }

    #[Test]
    public function signal_callback_with_inline_message_id(): void
    {
        $result = $this->gen->signal('callback_query', [
            'data'              => 'btn',
            'inline_message_id' => 'INLINE_99',
        ]);

        self::assertSame('INLINE_99', $result['callback_query']['inline_message_id']);
        self::assertArrayNotHasKey('message', $result['callback_query']);
    }

    #[Test]
    public function signal_callback_extra_merges_at_update_level(): void
    {
        $result = $this->gen->signal('callback_query', [
            'data'       => 'btn',
            'custom_key' => 'value',
        ]);

        self::assertSame('value', $result['custom_key']);
        self::assertSame('btn', $result['callback_query']['data']);
    }

    #[Test]
    public function signal_photo_preserves_extra_in_message_body(): void
    {
        $result = $this->gen->signal('photo', ['custom_key' => 'value']);

        self::assertSame('value', $result['message']['custom_key']);
    }

    #[Test]
    public function signal_cook_propagates_to_dispatch(): void
    {
        $result = $this->gen->signal('photo', cook: true);

        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. MEDIA BUILDERS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function photo_contains_two_sizes(): void
    {
        $result = $this->gen->photo();
        $photos = $result['message']['photo'];

        self::assertCount(2, $photos);
        self::assertSame(90, $photos[0]['width']);
        self::assertSame(1280, $photos[1]['width']);
        self::assertArrayHasKey('file_unique_id', $photos[0]);
    }

    #[Test]
    public function document_file_id_derives_from_filename(): void
    {
        $a = $this->gen->document('one.pdf');
        $b = $this->gen->document('two.pdf');

        self::assertNotSame(
            $a['message']['document']['file_id'],
            $b['message']['document']['file_id']
        );
        self::assertSame('one.pdf', $a['message']['document']['file_name']);
    }

    #[Test]
    public function location_preserves_coordinates(): void
    {
        $result = $this->gen->location(35.6892, 51.3890);

        self::assertSame(35.6892, $result['message']['location']['latitude']);
        self::assertSame(51.3890, $result['message']['location']['longitude']);
    }

    #[Test]
    public function dice_value_range_depends_on_emoji(): void
    {
        $dice = $this->gen->dice('🎲');
        $value = $dice['message']['dice']['value'];
        self::assertGreaterThanOrEqual(1, $value);
        self::assertLessThanOrEqual(6, $value);

        $slot = $this->gen->dice('🎰');
        $slotValue = $slot['message']['dice']['value'];
        self::assertGreaterThanOrEqual(1, $slotValue);
        self::assertLessThanOrEqual(64, $slotValue);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. JOIN REQUEST / NEW MEMBERS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function join_request_is_root_level(): void
    {
        $result = $this->gen->joinRequest();

        self::assertArrayHasKey('chat_join_request', $result);
        self::assertArrayNotHasKey('message', $result);
        self::assertSame('supergroup', $result['chat_join_request']['chat']['type']);
    }

    #[Test]
    public function new_members_generates_one_random_member_by_default(): void
    {
        $result = $this->gen->newMembers();
        $members = $result['message']['new_chat_members'];

        self::assertCount(1, $members);
        $id = $members[0]['id'];
        self::assertGreaterThanOrEqual(3000, $id);
        self::assertLessThanOrEqual(4000, $id);
    }

    #[Test]
    public function new_members_with_explicit_ids(): void
    {
        $result = $this->gen->newMembers([111, 222, 333]);
        $members = $result['message']['new_chat_members'];

        self::assertCount(3, $members);
        self::assertSame(111, $members[0]['id']);
        self::assertSame(222, $members[1]['id']);
        self::assertSame(333, $members[2]['id']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. $extra MERGE-LEVEL DISCIPLINE
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function text_extra_merges_at_update_level(): void
    {
        $result = $this->gen->text('hi', extra: ['custom_flag' => true]);

        self::assertTrue($result['custom_flag']);
        self::assertArrayNotHasKey('custom_flag', $result['message']);
    }

    #[Test]
    public function widget_query_extra_merges_into_body(): void
    {
        $result = $this->gen->widgetQuery('data', extra: ['custom_flag' => true]);

        self::assertTrue($result['widget_query']['custom_flag']);
        self::assertArrayNotHasKey('custom_flag', $result);
    }

    #[Test]
    public function subscription_extra_merges_into_body(): void
    {
        $result = $this->gen->subscription(extra: ['custom_flag' => true]);

        self::assertTrue($result['subscription']['custom_flag']);
        self::assertArrayNotHasKey('custom_flag', $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. PLATFORM PROPAGATION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function as_update_uses_instance_platform(): void
    {
        $bale = RealityMirror::gen(platform: 'bale');
        $result = $bale->text('hi', cook: true);

        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
        self::assertSame('bale', $result->platform);
    }

    #[Test]
    public function as_update_explicit_platform_overrides_instance(): void
    {
        $raw = ['update_id' => 1, 'message' => ['message_id' => 1, 'date' => 1, 'chat' => ['id' => 1, 'type' => 'private']]];
        $result = $this->gen->asUpdate($raw, platform: 'rubika');

        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
        self::assertSame(
            (string) \KrubiK\Enums\Platform::Rubika(),
            $result->platform
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. ID CASTING
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function numeric_string_ids_cast_to_int(): void
    {
        $gen = RealityMirror::gen(chatId: '500', userId: '600');
        $result = $gen->text('hi');

        self::assertSame(500, $result['message']['chat']['id']);
        self::assertSame(600, $result['message']['from']['id']);
    }

    #[Test]
    public function non_numeric_string_ids_preserved(): void
    {
        $gen = RealityMirror::gen(chatId: 'chat_abc', userId: 'user_xyz');
        $result = $gen->text('hi');

        self::assertSame('chat_abc', $result['message']['chat']['id']);
        self::assertSame('user_xyz', $result['message']['from']['id']);
    }

    #[Test]
    public function leading_zero_ids_preserved(): void
    {
        $gen = RealityMirror::gen(chatId: '0123', userId: '0456');
        $result = $gen->text('hi');

        self::assertSame('0123', $result['message']['chat']['id']);
        self::assertSame('0456', $result['message']['from']['id']);
    }

    #[Test]
    public function overflow_numeric_strings_preserved(): void
    {
        // Intentionally Chosen Larger than PHP_INT_MAX — , so must not silently truncate...
        $big = '9999999999999999999';
        $gen = RealityMirror::gen(chatId: $big, userId: $big);
        $result = $gen->text('hi');

        self::assertSame($big, $result['message']['chat']['id']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. DTO SYNTHESIS — makeA / getA
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function make_a_returns_null_for_private_constructor(): void
    {
        self::assertNull(RealityMirror::makeA(PrivateCtorDTO::class));
    }

    #[Test]
    public function make_a_returns_null_for_no_constructor(): void
    {
        self::assertNull(RealityMirror::makeA(NoCtorDTO::class));
    }

    #[Test]
    public function make_a_creates_dto_with_defaults(): void
    {
        $dto = RealityMirror::makeA(SimpleDTO::class);

        self::assertInstanceOf(SimpleDTO::class, $dto);
        self::assertIsInt($dto->id);
        self::assertIsString($dto->name);
        self::assertNull($dto->flag);
    }

    #[Test]
    public function make_a_with_partial_override(): void
    {
        $dto = RealityMirror::makeA(SimpleDTO::class, ['id' => 42, 'name' => 'test']);

        self::assertSame(42, $dto->id);
        self::assertSame('test', $dto->name);
    }

    #[Test]
    public function get_a_throws_for_uninstantiable(): void
    {
        $this->expectException(LogicException::class);
        $this->gen->getA(PrivateCtorDTO::class);
    }

    #[Test]
    public function constructor_schema_cache_populates(): void
    {
        RealityMirror::makeA(SimpleDTO::class);

        $reflection = new ReflectionClass(RealityMirror::class);
        $cache = $reflection->getProperty('constructorSchemaCache')->getValue();

        self::assertArrayHasKey(SimpleDTO::class, $cache);
        self::assertIsArray($cache[SimpleDTO::class]);
    }

    #[Test]
    public function make_a_caches_null_for_uninstantiable(): void
    {
        RealityMirror::makeA(PrivateCtorDTO::class);

        $reflection = new ReflectionClass(RealityMirror::class);
        $cache = $reflection->getProperty('constructorSchemaCache')->getValue();

        self::assertArrayHasKey(PrivateCtorDTO::class, $cache);
        self::assertNull($cache[PrivateCtorDTO::class]);
    }

    #[Test]
    public function make_a_handles_variadic_without_partial(): void
    {
        $dto = RealityMirror::makeA(VariadicDTO::class);

        self::assertInstanceOf(VariadicDTO::class, $dto);
        self::assertCount(1, $dto->items);
        self::assertIsString($dto->items[0]);
    }

    #[Test]
    public function make_a_handles_variadic_with_partial(): void
    {
        $dto = RealityMirror::makeA(VariadicDTO::class, ['items' => ['a', 'b', 'c']]);

        self::assertSame(['a', 'b', 'c'], $dto->items);
    }

    #[Test]
    public function make_a_handles_iterable_union_as_array(): void
    {
        $dto = RealityMirror::makeA(IterableDTO::class);

        self::assertInstanceOf(IterableDTO::class, $dto);
        self::assertIsArray($dto->items);
    }

    #[Test]
    public function make_a_handles_union_type(): void
    {
        $dto = RealityMirror::makeA(UnionDTO::class);

        self::assertInstanceOf(UnionDTO::class, $dto);
        self::assertTrue(is_int($dto->value) || is_string($dto->value));
    }

    #[Test]
    public function make_a_guards_against_recursion_with_fill_nullable(): void
    {
        // Without the guard this would stack-overflow. Terminating IS the test.
        $dto = RealityMirror::makeA(SelfRefDTO::class, [], fillNullable: true);

        self::assertInstanceOf(SelfRefDTO::class, $dto);
        self::assertNull($dto->child);
    }

    #[Test]
    public function make_a_synthesizes_first_enum_case(): void
    {
        $dto = RealityMirror::makeA(EnumDTO::class);

        self::assertSame(TestEnum::Alpha, $dto->e);
    }

    #[Test]
    public function make_a_synthesizes_datetime_immutable(): void
    {
        $dto = RealityMirror::makeA(DtDTO::class);

        self::assertInstanceOf(\DateTimeImmutable::class, $dto->at);
    }

    #[Test]
    public function make_a_synthesizes_closure(): void
    {
        $dto = RealityMirror::makeA(CallableDTO::class);

        self::assertInstanceOf(\Closure::class, $dto->fn);
    }

    #[Test]
    public function make_a_synthesizes_std_object(): void
    {
        $dto = RealityMirror::makeA(ObjectDTO::class);

        self::assertIsObject($dto->obj);
    }

    #[Test]
    public function make_a_nullable_without_default_is_null_by_default(): void
    {
        $dto = RealityMirror::makeA(NullableNoDefaultDTO::class);

        self::assertNull($dto->maybe);
        self::assertSame(1, $dto->required);
    }

    #[Test]
    public function make_a_nullable_without_default_is_filled_when_requested(): void
    {
        $dto = RealityMirror::makeA(NullableNoDefaultDTO::class, [], fillNullable: true);

        self::assertIsString($dto->maybe);
        self::assertStringStartsWith('mirror_', $dto->maybe);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  12. STATIC HELPERS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function default_payload_structure(): void
    {
        $payload = RealityMirror::defaultPayload();

        self::assertArrayHasKey('message_id', $payload);
        self::assertArrayHasKey('date', $payload);
        self::assertArrayHasKey('chat', $payload);
        self::assertArrayHasKey('from', $payload);
        self::assertArrayHasKey('text', $payload);
        self::assertTrue($payload['from']['is_bot']);
    }

    #[Test]
    public function fake_update_generates_correct_envelope(): void
    {
        $update = RealityMirror::fakeUpdate('message', ['text' => 'custom text']);

        self::assertArrayHasKey('update_id', $update);
        self::assertArrayHasKey('message', $update);
        self::assertSame('custom text', $update['message']['text']);
        self::assertArrayHasKey('message_id', $update['message']);
        self::assertArrayHasKey('chat', $update['message']);
    }

    #[Test]
    public function fake_update_fill_nullable_adds_caption(): void
    {
        $update = RealityMirror::fakeUpdate('message', [], fillNullable: true);

        self::assertArrayHasKey('caption', $update['message']);
        self::assertSame('Generated nullable caption', $update['message']['caption']);
    }

    #[Test]
    public function fake_update_partial_caption_wins_over_fill(): void
    {
        $update = RealityMirror::fakeUpdate('message', ['caption' => 'custom'], fillNullable: true);

        self::assertSame('custom', $update['message']['caption']);
    }

    #[Test]
    public function fake_update_unknown_type_produces_fallback(): void
    {
        $update = RealityMirror::fakeUpdate('totally_unknown');

        self::assertArrayHasKey('update_id', $update);
        self::assertArrayHasKey('totally_unknown', $update);
        self::assertArrayHasKey('chat', $update['totally_unknown']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  13. RICH BLOCKS (static builders)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function rich_paragraph(): void
    {
        $block = RealityMirror::richParagraph('hello');
        self::assertSame('paragraph', $block['type']);
        self::assertSame('hello', $block['text']);
    }

    #[Test]
    public function rich_heading_default_size(): void
    {
        $block = RealityMirror::richHeading('title');
        self::assertSame('heading', $block['type']);
        self::assertSame(1, $block['size']);
    }

    #[Test]
    public function rich_code_with_and_without_language(): void
    {
        $withLang = RealityMirror::richCode('echo 1;', 'php');
        self::assertSame('php', $withLang['language']);

        $without = RealityMirror::richCode('echo 1;');
        self::assertArrayNotHasKey('language', $without);
    }

    #[Test]
    public function rich_list(): void
    {
        $block = RealityMirror::richList(['a', 'b']);
        self::assertSame('list', $block['type']);
        self::assertCount(2, $block['items']);
    }

    #[Test]
    public function rich_table_default_header(): void
    {
        $table = RealityMirror::richTable([['A', 'B'], ['1', '2']]);
        self::assertTrue($table['cells'][0][0]['is_header']);
        self::assertArrayNotHasKey('is_header', $table['cells'][1][0]);
    }

    #[Test]
    public function rich_table_compact_flag(): void
    {
        $table = RealityMirror::richTable([['A', 'B']], isCompact: true);
        self::assertTrue($table['is_compact']);
    }

    #[Test]
    public function rich_details_closed_by_default(): void
    {
        $details = RealityMirror::richDetails('Summary', []);
        self::assertSame('details', $details['type']);
        self::assertArrayNotHasKey('is_open', $details);
    }

    #[Test]
    public function rich_details_open_flag(): void
    {
        $details = RealityMirror::richDetails('Summary', [], isOpen: true);
        self::assertTrue($details['is_open']);
    }

    #[Test]
    public function rich_button_with_style(): void
    {
        $btn = RealityMirror::richButton('Go', 'go:1', style: 'danger');
        self::assertSame('danger', $btn['style']);
        self::assertSame('go:1', $btn['callback_data']);
    }

    #[Test]
    public function rich_buttons_align(): void
    {
        $btns = RealityMirror::richButtons([['text' => 'A']], align: 'center');
        self::assertSame('center', $btns['align']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  14. BOT API 10.1 — RICH MESSAGES & JOIN REQUEST QUERIES
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function rich_message_wraps_string_into_paragraph(): void
    {
        $result = $this->gen->richMessage('Hello rich');
        $rm = $result['message']['rich_message'];

        self::assertArrayHasKey('blocks', $rm);
        self::assertCount(1, $rm['blocks']);
        self::assertSame('paragraph', $rm['blocks'][0]['type']);
    }

    #[Test]
    public function rich_message_rtl_flag(): void
    {
        $result = $this->gen->richMessage('Hello', isRtl: true);
        self::assertTrue($result['message']['rich_message']['is_rtl']);
    }

    #[Test]
    public function rich_callback_swaps_text_for_rich_message(): void
    {
        $result = $this->gen->richCallback('btn:1', 'Rich content');
        $msg = $result['callback_query']['message'];

        self::assertArrayNotHasKey('text', $msg);
        self::assertArrayHasKey('rich_message', $msg);
        self::assertSame('btn:1', $result['callback_query']['data']);
    }

    #[Test]
    public function join_request_query_auto_generates_query_id(): void
    {
        $result = $this->gen->joinRequestQuery();
        self::assertStringStartsWith('jrq_', $result['chat_join_request']['query_id']);
    }

    #[Test]
    public function join_request_query_preserves_custom_id(): void
    {
        $result = $this->gen->joinRequestQuery('MY_QUERY_ID');
        self::assertSame('MY_QUERY_ID', $result['chat_join_request']['query_id']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  15. BOT API 10.2 — EPHEMERAL MESSAGES & COMMUNITIES
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function ephemeral_message_has_zero_message_id(): void
    {
        $result = $this->gen->ephemeral('/secret');
        $msg = $result['message'];

        self::assertSame(0, $msg['message_id']);
        self::assertArrayHasKey('ephemeral_message_id', $msg);
        self::assertArrayHasKey('receiver_user', $msg);
        self::assertSame('supergroup', $msg['chat']['type']);
    }

    #[Test]
    public function ephemeral_command_has_bot_command_entity(): void
    {
        $result = $this->gen->ephemeral('/start arg');
        $entities = $result['message']['entities'];

        self::assertCount(1, $entities);
        self::assertSame('bot_command', $entities[0]['type']);
        self::assertSame(0, $entities[0]['offset']);
        self::assertSame(6, $entities[0]['length']);
    }

    #[Test]
    public function ephemeral_non_command_has_no_entities(): void
    {
        $result = $this->gen->ephemeral('just text');
        self::assertArrayNotHasKey('entities', $result['message']);
    }

    #[Test]
    public function ephemeral_callback_includes_ephemeral_fields(): void
    {
        $result = $this->gen->ephemeralCallback('btn:1');
        $msg = $result['callback_query']['message'];

        self::assertSame(0, $msg['message_id']);
        self::assertArrayHasKey('ephemeral_message_id', $msg);
        self::assertArrayHasKey('receiver_user', $msg);
    }

    #[Test]
    public function community_added(): void
    {
        $result = $this->gen->communityAdded(communityId: 42, name: 'My Community');
        $body = $result['message']['community_chat_added'];

        self::assertSame(42, $body['community']['id']);
        self::assertSame('My Community', $body['community']['name']);
    }

    #[Test]
    public function community_joined(): void
    {
        $result = $this->gen->communityJoined();
        self::assertArrayHasKey('community_chat_joined', $result['message']);
    }

    #[Test]
    public function community_removed_empty_body(): void
    {
        $result = $this->gen->communityRemoved();
        self::assertSame([], $result['message']['community_chat_removed']);
    }

    #[DataProvider('subscriptionStateProvider')]
    #[Test]
    public function subscription_states(string $state): void
    {
        $result = $this->gen->subscription(state: $state);

        self::assertArrayHasKey('subscription', $result);
        self::assertSame($state, $result['subscription']['state']);
    }

    public static function subscriptionStateProvider(): array
    {
        return [
            ['active'],
            ['canceled'],
            ['failed'],
        ];
    }

    // ═══════════════════════════════════════════════════════════════════
    //  16. BOT API 10.3 — STOPPED GENERATION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function stopped_generation(): void
    {
        $result = $this->gen->stoppedGeneration(draftId: 42);
        self::assertSame(42, $result['stopped_message_generation']['draft_id']);
    }

    #[Test]
    public function stopped_generation_with_thread(): void
    {
        $result = $this->gen->stoppedGeneration(draftId: 1, messageThreadId: 99);
        self::assertSame(99, $result['stopped_message_generation']['message_thread_id']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  17. BOT API 10.4 — WIDGETS & TON
    // ═══════════════════════════════════════════════════════════════════

    #[DataProvider('widgetTypeProvider')]
    #[Test]
    public function widget_query_type_variants(string $type): void
    {
        $result = $this->gen->widgetQuery('payload', type: $type);
        $wq = $result['widget_query'];

        self::assertSame($type, $wq['type']['type']);
        self::assertSame('payload', $wq['data']);
    }

    public static function widgetTypeProvider(): array
    {
        return [
            ['data'],
            ['sign_data'],
            ['sent_transaction'],
        ];
    }

    #[Test]
    public function widget_query_sign_data_payload_shape(): void
    {
        $result = $this->gen->widgetQuery('p', type: 'sign_data');
        $wt = $result['widget_query']['type'];

        self::assertArrayHasKey('wallet', $wt);
        self::assertArrayHasKey('sign_data', $wt);
    }

    #[Test]
    public function widget_query_sent_transaction_payload_shape(): void
    {
        $result = $this->gen->widgetQuery('p', type: 'sent_transaction');
        $wt = $result['widget_query']['type'];

        self::assertArrayHasKey('msg_hash', $wt);
    }

    #[Test]
    public function widget_query_inline_message_mode(): void
    {
        $result = $this->gen->widgetQuery('data', inlineMessageId: 'INLINE_1');
        $wq = $result['widget_query'];

        self::assertSame('INLINE_1', $wq['inline_message_id']);
        self::assertSame('sender', $wq['chat_type']);
        self::assertArrayNotHasKey('chat', $wq);
        self::assertArrayNotHasKey('message_id', $wq);
    }

    #[Test]
    public function shared_widget_query(): void
    {
        $result = $this->gen->sharedWidgetQuery('data', widgetId: 'wdg_custom');
        $swq = $result['shared_widget_query'];

        self::assertSame('wdg_custom', $swq['widget_id']);
        self::assertSame('data', $swq['data']);
    }

    #[Test]
    public function widget_message(): void
    {
        $result = $this->gen->widgetMessage('<b>Hello</b>', publicData: 'pub');
        $widget = $result['message']['widget'];

        self::assertSame('<b>Hello</b>', $widget['html']);
        self::assertSame('pub', $widget['public_data']);
    }

    #[Test]
    public function ton_transfer_amount_is_string(): void
    {
        $big = '9999999999999999999';
        $result = $this->gen->tonTransfer(amount: $big);
        $ton = $result['message']['ton_wallet_transfer'];

        self::assertSame($big, $ton['amount']);
        self::assertIsString($ton['amount']);
    }

    #[Test]
    public function ton_transfer_comment(): void
    {
        $result = $this->gen->tonTransfer(comment: 'thanks');
        self::assertSame('thanks', $result['message']['ton_wallet_transfer']['comment']);
    }

    #[Test]
    public function paid_messages_waived_empty_body(): void
    {
        $result = $this->gen->paidMessagesWaived();
        self::assertSame([], $result['message']['paid_messages_waived']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  18. BOT API 10.5 — CALLBACK INLINE / BOT INVITE / BOT FULL INFO
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function callback_inline_structure(): void
    {
        $result = $this->gen->callbackInline('confirm', 'AQADAgAD');
        $cb = $result['callback_query'];

        self::assertSame('AQADAgAD', $cb['inline_message_id']);
        self::assertArrayNotHasKey('message', $cb);
        self::assertSame('confirm', $cb['data']);
    }

    #[Test]
    public function callback_inline_cook(): void
    {
        $result = $this->gen->callbackInline('confirm', 'AQADAgAD', cook: true);
        self::assertInstanceOf(UniversalInboundUpdate::class, $result);
    }

    #[Test]
    public function bot_invite_service(): void
    {
        $result = $this->gen->botInviteService(inviterId: 42, userId: 9001);
        $msg = $result['message'];

        self::assertArrayHasKey('write_access_allowed', $msg);
        self::assertSame(42, $msg['write_access_allowed']['inviter']['id']);
        self::assertSame(9001, $msg['from']['id']);
    }

    #[Test]
    public function bot_full_info_has_tg_10_5_fields(): void
    {
        $info = $this->gen->botFullInfo();

        self::assertArrayHasKey('active_usernames', $info);
        self::assertArrayHasKey('inline_query_placeholder', $info);
        self::assertArrayHasKey('needs_inline_query_location', $info);
        self::assertArrayHasKey('has_topic_sidebar', $info);
        self::assertTrue($info['is_bot']);
    }

    #[Test]
    public function bot_full_info_partial_merge(): void
    {
        $info = $this->gen->botFullInfo(['has_topic_sidebar' => true, 'username' => 'custom_bot']);

        self::assertTrue($info['has_topic_sidebar']);
        self::assertSame('custom_bot', $info['username']);
    }

    #[Test]
    public function expandable_quote_expanded(): void
    {
        $quote = $this->gen->expandableQuote([['type' => 'paragraph', 'text' => 'hi']]);

        self::assertSame('expandable_blockquote', $quote['type']);
        self::assertCount(1, $quote['blocks']);
    }

    #[Test]
    public function expandable_quote_plain(): void
    {
        $quote = $this->gen->expandableQuote([['type' => 'paragraph', 'text' => 'hi']], isExpandable: false);
        self::assertSame('blockquote', $quote['type']);
    }

    #[Test]
    public function expandable_quote_with_credit(): void
    {
        $quote = $this->gen->expandableQuote([], credit: 'someone');
        self::assertSame('someone', $quote['credit']);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  19. COOK EXHAUSTIVE TORTURE — every cookable builder must honor instance state
    // ═══════════════════════════════════════════════════════════════════

    #[DataProvider('cookableMethodProvider')]
    #[Test]
    public function all_cookable_methods_honor_instance_cook(string $method, array $args = []): void
    {
        $gen = RealityMirror::gen(cook: true);
        $result = $gen->$method(...$args);

        self::assertInstanceOf(
            UniversalInboundUpdate::class,
            $result,
            "Method {$method}() did not honor instance cook=true"
        );
    }

    #[DataProvider('cookableMethodProvider')]
    #[Test]
    public function all_cookable_methods_honor_explicit_cook_false(string $method, array $args = []): void
    {
        $gen = RealityMirror::gen(cook: true);
        // Append cook:false as last named-arg style via array packing? Instead, call with positional -1 = cook.
        // We call with the same args and pass cook:false explicitly using named arg spread.
        $result = $gen->$method(...$args, cook: false);

        self::assertIsArray(
            $result,
            "Method {$method}() with explicit cook:false must return array"
        );
    }

    public static function cookableMethodProvider(): array
    {
        return [
            'text'              => ['text', ['hi']],
            'command'           => ['command', ['start']],
            'regex'             => ['regex', ['abc']],
            'callback'          => ['callback', ['data']],
            'inlineQuery'       => ['inlineQuery', ['term']],
            'signal'            => ['signal', ['photo']],
            'photo'             => ['photo', []],
            'document'          => ['document', []],
            'video'             => ['video', []],
            'voice'             => ['voice', []],
            'audio'             => ['audio', []],
            'sticker'           => ['sticker', []],
            'location'          => ['location', []],
            'contact'           => ['contact', []],
            'dice'              => ['dice', []],
            'joinRequest'       => ['joinRequest', []],
            'newMembers'        => ['newMembers', []],
            'callbackInline'    => ['callbackInline', ['data', 'INLINE']],
            'botInviteService'  => ['botInviteService', []],
            'richMessage'       => ['richMessage', []],
            'richCallback'      => ['richCallback', ['data']],
            'joinRequestQuery'  => ['joinRequestQuery', []],
            'ephemeral'         => ['ephemeral', []],
            'ephemeralCallback' => ['ephemeralCallback', ['data']],
            'communityAdded'    => ['communityAdded', []],
            'communityJoined'   => ['communityJoined', []],
            'communityRemoved'  => ['communityRemoved', []],
            'subscription'      => ['subscription', []],
            'stoppedGeneration' => ['stoppedGeneration', []],
            'widgetQuery'       => ['widgetQuery', []],
            'sharedWidgetQuery' => ['sharedWidgetQuery', []],
            'widgetMessage'     => ['widgetMessage', []],
            'tonTransfer'       => ['tonTransfer', []],
            'paidMessagesWaived'=> ['paidMessagesWaived', []],
        ];
    }
}

// ═══════════════════════════════════════════════════════════════════════
//  Test fixtures
// ═══════════════════════════════════════════════════════════════════════

enum TestSignalEnum: string
{
    case Photo = 'photo';
    case Video = 'video';
}

enum TestEnum: string
{
    case Alpha = 'alpha';
    case Beta  = 'beta';
}

class SimpleDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public ?bool $flag = null,
    ) {}
}

class PrivateCtorDTO
{
    private function __construct(public int $id) {}

    public static function make(): self
    {
        return new self(1);
    }
}

class NoCtorDTO
{
    public int $x = 5;
}

class VariadicDTO
{
    /** @var array<int, string> */
    public array $items;

    public function __construct(string ...$items)
    {
        $this->items = $items;
    }
}

class EnumDTO
{
    public function __construct(public TestEnum $e) {}
}

class SelfRefDTO
{
    public function __construct(
        public string $name,
        public ?self $child,
    ) {}
}

class DtDTO
{
    public function __construct(public \DateTimeImmutable $at) {}
}

class CallableDTO
{
    public function __construct(public \Closure $fn) {}
}

class ObjectDTO
{
    public function __construct(public object $obj) {}
}

class IterableDTO
{
    public function __construct(public iterable $items) {}
}

class UnionDTO
{
    public function __construct(public int|string $value) {}
}

class NullableNoDefaultDTO
{
    public function __construct(
        public ?string $maybe,
        public int $required = 1,
    ) {}
}
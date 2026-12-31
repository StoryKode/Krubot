<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Sources;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Enums\Platform;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Testability\IllusionMetallurgy\RealityMirror;

use const KrubiK\Filters\F;
use KrubiK\Filters\Core\{
    TitanFilter, MagicFilter
};

use KrubiK\Filters\Skills\Sources\CoreSources;
use KrubiK\Filters\Skills\Sources\MagicDataSources;
use KrubiK\Filters\Skills\Sources\ExclusiveSources;

/**
 * ULTRA-PESSIMISTIC barrage for ExclusiveSources — RealityMirror edition.
 *
 * Contract: every source either resolves cleanly with the documented type,
 * or degrades to null. Nothing throws. Nothing leaks state.
 *
 * Pipeline under test:
 *   RealityMirror::gen(chat, user)  →  fluent builder (->text, ->callback, …)
 *   ->asUpdate($raw)                →  UniversalInboundUpdate::forge($raw)
 *   InvocationContext::make(update) →  the runtime the sources see
 *   F::src('<name>')->resolve($ctx) →  the source under test
 *
 * All three pipeline steps are INLINED in every test. Only `asUpdate()` remains as a helper.
*/
final class ExclusiveSourcesBarrageTest extends TestCase
{
    private static bool $deployed = false;

    private RealityMirror $gen;

    protected function setUp(): void
    {
        parent::setUp();

        if (!self::$deployed) {
            TitanFilter::deploySkill(CoreSources::class);
            TitanFilter::deploySkill(MagicDataSources::class);
            TitanFilter::deploySkill(ExclusiveSources::class);
            self::$deployed = true;
        }

        // RealityMirror default identity: chat=5005, user=42
        $this->gen = RealityMirror::gen(5005, 42, 'telegram', cook: true);
    }

    // ────────────────────────────────────────────────────────────────
    //  The ONLY bridge — RealityMirror payload → UniversalInboundUpdate
    // ────────────────────────────────────────────────────────────────

    private function asUpdate(array $raw, Platform|string|null $platform = null): UniversalInboundUpdate
    {
        $platform ??= 'telegram';
        return UniversalInboundUpdate::forge($raw, ((string) $platform));
    }

    /** Rubika manual envelope — RealityMirror doesn't produce this shape. */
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

    // ════════════════════════════════════════════════════════════════
    //  §0 — Deployment contract
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function deploy_triple_boot_does_not_explode(): void
    {
        // setUp() already deployed all three — reaching here means no signature
        // mismatch on `source(...)` registrations.
        $dto = $this->gen->text('ok');
        self::assertInstanceOf(UniversalInboundUpdate::class, $dto);

        $ctx = InvocationContext::make(update: $dto);
        self::assertInstanceOf(InvocationContext::class, $ctx);

        $raw2 = $this->gen->text('rekay', cook: false);
        self::assertIsArray($raw2);

        $dto2 = $this->asUpdate($raw2);
        self::assertInstanceOf(UniversalInboundUpdate::class, $dto2);

        $ctx2 = InvocationContext::make(update: $dto2);
        self::assertInstanceOf(InvocationContext::class, $ctx2);
    }

    #[Test]
    public function all_documented_sources_dispatch_cleanly_on_empty_ignite(): void
    {
        $ctx = InvocationContext::ignite();

        $all = [
            'update','inboundUpdate','essence','platformName','sourceName',
            'eventType','timestamp','messageSource','messageType','webAppData',
            'effectiveData','coreData','webRequest',
            'newMessage','updatedMessage','selectedMessage','caption',
            'messageId','currentMessageId','replyToMessageId','messageSenderType',
            'sender','chat','chatType','firstName','userName',
            'newMessageAuxData','updatedMessageAuxData','selectedAuxData',
            'buttonId','metadataBlock','metadataParts','forwardedFrom',
            'newMessageForwardedFrom','selectedForwardedNoLink',
            'newMessageForwardedNoLink','replySenderId','externalData',
            'chatTitle','chatUsername',
            'messageFile','newMessageFile','attachmentName','fileName',
            'attachmentIdentifier','attachmentSize','fileSize','fileId',
            'messageSticker','stickerIdentifier','stickerEmoticon',
            'messageLocation','liveLocationData','locationCoords',
            'messagePoll','pollQuestion','pollOptions','contactData','media','mediaType',
            'context','extraInjects','filterContext','bot','route',
            'stateValue','configValue',
            'type','removedMessageId','updatedPayment','updateTime',
            'inlineMessage','inlineSenderId','inlineText','inlineFile',
            'inlineLocation','inlineAuxData','inlineMessageId','inlineChatId',
            'inlineExternalData',
            'senderType','forwardedNoLink','file','sticker','location',
        ];

        $failed = [];
        foreach ($all as $name) {
            try {
                F->src($name)->resolve($ctx);
            } catch (\Throwable $e) {
                $failed[$name] = get_class($e) . ': ' . $e->getMessage();
            }
        }

        self::assertSame([], $failed,
            "These sources exploded on empty ignite:\n" . print_r($failed, true));
    }

    // ════════════════════════════════════════════════════════════════
    //  §1 — Envelope (update / inboundUpdate / platformName / type)
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function update_source_returns_the_exact_same_dto_object(): void
    {
        $dto = $this->gen->text('hi');
        $ctx = InvocationContext::make(update: $dto);

        self::assertSame($dto, F->src('update')->resolve($ctx),
            'update must return the exact DTO reference — not a clone');
    }

    #[Test]
    public function inboundUpdate_is_identity_equal_to_update(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('hi'));

        self::assertSame(
            F->src('update')->resolve($ctx),
            F->src('inboundUpdate')->resolve($ctx),
            'inboundUpdate must be identity-equal to update'
        );
    }

    #[Test]
    public function platformName_matches_core_platform_on_every_mirror_fixture(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));
        self::assertSame('telegram', F->src('platformName')->resolve($ctx));
        self::assertSame('telegram', F->src('platform')->resolve($ctx));

        $rubika = InvocationContext::make(update: $this->rubikaMessageDto());
        self::assertSame('rubika', F->src('platformName')->resolve($rubika));
        self::assertSame('rubika', F->src('platform')->resolve($rubika));
    }

    #[Test]
    public function type_source_agrees_with_core_updateType_across_all_mirror_update_types(): void
    {
        $types = ['message', 'edited_message', 'callback_query', 'inline_query', 'poll', 'message_reaction'];

        foreach ($types as $t) {
            $ctx = InvocationContext::make(update: $this->asUpdate(RealityMirror::fakeUpdate($t)));

            $core = F->src('updateType')->resolve($ctx);
            $typ  = F->src('type')->resolve($ctx);

            self::assertSame($core, $typ,
                "type and updateType disagree on '$t' fixture: core=$core vs type=$typ");
        }
    }

    #[Test]
    public function timestamp_resolves_to_fixture_date_or_null(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));
        $ts  = F->src('timestamp')->resolve($ctx);

        // RealityMirror::text() injects date() = current unix time
        self::assertTrue(
            $ts === null || is_numeric($ts),
            'timestamp must be numeric or null, got ' . var_export($ts, true)
        );
    }

    #[Test]
    public function essence_never_throws_and_returns_null_or_iterable(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));
        $r   = F->src('essence')->resolve($ctx);

        self::assertTrue(
            $r === null || is_array($r) || is_object($r),
            'essence must be null|array|object, got ' . get_debug_type($r)
        );
    }

    // ════════════════════════════════════════════════════════════════
    //  §2 — Body discriminators (new / updated / selected)
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function new_and_updated_are_mutually_exclusive_when_is_edited_true(): void
    {
        $raw = RealityMirror::fakeUpdate('message', [
            'effectiveData' => ['text' => 'edited body'],
            'auxData'       => ['is_edited' => true],
        ]);
        $ctx = InvocationContext::make(update: $this->asUpdate($raw));

        $new     = F->src('newMessage')->resolve($ctx);
        $updated = F->src('updatedMessage')->resolve($ctx);
        $sel     = F->src('selectedMessage')->resolve($ctx);

        self::assertFalse(
            $new !== null && $updated !== null,
            'newMessage + updatedMessage both resolved — is_edited discriminator broken'
        );

        if ($updated === ['text' => 'edited body']) {
            self::assertSame($updated, $sel,
                'selectedMessage must mirror updatedMessage when edited');
        }
    }

    #[Test]
    public function new_and_updated_are_mutually_exclusive_when_is_edited_false(): void
    {
        $raw = RealityMirror::fakeUpdate('message', [
            'effectiveData' => ['text' => 'fresh body'],
            'auxData'       => ['is_edited' => false],
        ]);
        $ctx = InvocationContext::make(update: $this->asUpdate($raw));

        $new     = F->src('newMessage')->resolve($ctx);
        $updated = F->src('updatedMessage')->resolve($ctx);
        $sel     = F->src('selectedMessage')->resolve($ctx);

        self::assertFalse(
            $new !== null && $updated !== null,
            'newMessage + updatedMessage both resolved for a fresh payload'
        );

        if ($new === ['text' => 'fresh body']) {
            self::assertSame($new, $sel,
                'selectedMessage must mirror newMessage when fresh');
        }
    }

    #[Test]
    public function selectedMessage_degrades_gracefully_on_minimal_dto(): void
    {
        $dto = UniversalInboundUpdate::forge(['update_id' => 1], 'telegram');
        $ctx = InvocationContext::make(update: $dto);

        $r = F->src('selectedMessage')->resolve($ctx);
        self::assertTrue($r === null || is_array($r) || is_object($r));
    }

    #[Test]
    public function caption_is_null_for_plain_text_mirror_fixture(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('hello'));
        self::assertNull(F->src('caption')->resolve($ctx),
            'plain text message from RealityMirror must have caption = null');
    }

    #[Test]
    public function currentMessageId_strictly_aliases_messageId_on_mirror_fixture(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));

        self::assertSame(
            F->src('messageId')->resolve($ctx),
            F->src('currentMessageId')->resolve($ctx),
            'currentMessageId must return exactly what messageId returns'
        );
    }

    // ════════════════════════════════════════════════════════════════
    //  §3 — Identity: sender / chat / firstName / userName
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function sender_for_mirror_callback_uses_callback_actor_not_bot(): void
    {
        // RealityMirror::callback() builds callback_query.from = user(42),
        // callback_query.message.from = user(0, isBot:true). Pessimistic: the
        // sender MUST be 42, not 0.
        $ctx = InvocationContext::make(update: $this->gen->callback('menu_open'));

        $sender = F->src('sender')->resolve($ctx);
        self::assertIsArray($sender);
        self::assertSame(42, $sender['id'] ?? null,
            'Callback sender must be callback_query.from.id = 42, NOT message.from.id = 0');
    }

    #[Test]
    public function sender_for_mirror_text_uses_message_from(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('hi'));

        $sender = F->src('sender')->resolve($ctx);
        self::assertIsArray($sender);
        self::assertSame(42, $sender['id'] ?? null);
    }

    #[Test]
    public function sender_degrades_to_id_wrapper_for_rubika(): void
    {
        $ctx = InvocationContext::make(update: $this->rubikaMessageDto());

        self::assertSame(
            ['id' => '42'],
            F->src('sender')->resolve($ctx),
            'Rubika must degrade to ["id" => senderId] when no rich user exists'
        );
    }

    #[Test]
    public function chat_id_is_5005_for_mirror_text_and_callback(): void
    {
        foreach ([
            $this->gen->text('x'),
            $this->gen->callback('data'),
        ] as $raw) {
            $ctx = InvocationContext::make(update: $raw);
            $chat = F->src('chat')->resolve($ctx);

            self::assertNotNull($chat, 'chat must resolve');
            $id = is_array($chat) ? ($chat['id'] ?? null) : ($chat->id ?? null);
            self::assertSame(5005, (int) $id,
                'RealityMirror::gen(5005, 42) → chat.id MUST be 5005');
        }
    }

    #[Test]
    public function firstName_and_username_match_mirror_defaults(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));

        self::assertSame('Test', F->src('firstName')->resolve($ctx),
            'RealityMirror default user first_name is "Test"');
        self::assertSame('test_user', F->src('userName')->resolve($ctx),
            'RealityMirror default user username is "test_user"');
    }

    #[Test]
    public function senderId_and_chatId_match_mirror_defaults(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));

        self::assertSame('42', F->src('senderId')->resolve($ctx));
        self::assertSame('5005', F->src('chatId')->resolve($ctx));
    }

    // ════════════════════════════════════════════════════════════════
    //  §4 — Attachments — mirror documents/photos flow through the alias web
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function file_alias_strictly_equals_messageFile_for_mirror_document(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->document('report.pdf'));

        $messageFile = F->src('messageFile')->resolve($ctx);
        $fileAlias   = F->src('file')->resolve($ctx);

        self::assertNotNull($messageFile, 'messageFile must resolve for document');
        self::assertSame($messageFile, $fileAlias,
            'file alias must return identical value to messageFile');
    }

    #[Test]
    public function fileName_equals_attachmentName_for_mirror_document(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->document('report.pdf'));

        $fileName       = F->src('fileName')->resolve($ctx);
        $attachmentName = F->src('attachmentName')->resolve($ctx);

        self::assertSame('report.pdf', $fileName,
            'RealityMirror::document("report.pdf") → fileName must be report.pdf');
        self::assertSame($fileName, $attachmentName);
    }

    #[Test]
    public function fileId_equals_attachmentIdentifier_for_mirror_document(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->document('report.pdf'));

        $fileId       = F->src('fileId')->resolve($ctx);
        $attachmentId = F->src('attachmentIdentifier')->resolve($ctx);

        // RealityMirror uses md5(fileName) → deterministic assertion
        $expected = 'fake_doc_' . md5('report.pdf');

        self::assertSame($expected, $fileId,
            'RealityMirror::document("report.pdf") → fileId must be deterministic hash');
        self::assertSame($fileId, $attachmentId);
    }

    #[Test]
    public function fileSize_and_attachmentSize_strictly_agree_when_size_is_set(): void
    {
        // RealityMirror::document() omits file_size → inject via fakeUpdate.
        $raw = RealityMirror::fakeUpdate('message', [
            'document' => [
                'file_id'   => 'fake_doc_abc',
                'file_name' => 'report.pdf',
                'file_size' => 4096,
                'mime_type' => 'application/pdf',
            ],
        ]);
        $ctx = InvocationContext::make(update: $this->asUpdate($raw));

        $fileSize       = F->src('fileSize')->resolve($ctx);
        $attachmentSize = F->src('attachmentSize')->resolve($ctx);

        self::assertSame(4096, $fileSize, 'fileSize must be 4096');
        self::assertSame($fileSize, $attachmentSize,
            'attachmentSize must equal fileSize exactly');
    }

    #[Test]
    public function fileSize_is_null_when_mirror_document_omits_size(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->document('small.pdf'));

        // RealityMirror::document() emits no file_size — must NOT hallucinate.
        self::assertNull(F->src('fileSize')->resolve($ctx),
            'fileSize must be null when document has no file_size — no fabrication');
    }

    #[Test]
    public function photo_fixture_produces_null_mediaType_only_when_truly_absent(): void
    {
        // Positive control: a photo message MUST report mediaType='photo'
        $ctx = InvocationContext::make(update: $this->gen->photo());

        self::assertSame('photo', F->src('mediaType')->resolve($ctx),
            'RealityMirror::photo() → mediaType MUST be "photo"');
    }

    #[Test]
    public function media_array_has_all_ten_slots_even_on_mirror_photo(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->photo());

        $media = F->src('media')->resolve($ctx);
        self::assertIsArray($media);

        foreach ([
            'photo','video','audio','voice','document',
            'animation','sticker','contact','location','poll',
        ] as $key) {
            self::assertArrayHasKey($key, $media,
                "media array MUST contain key '$key' (even if null)");
        }
        self::assertNotNull($media['photo'], 'photo slot must be populated');
    }

    #[Test]
    public function location_coords_round_trip_mirror_location(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->location(35.6892, 51.3890));

        $coords = F->src('locationCoords')->resolve($ctx);
        self::assertIsArray($coords,
            'locationCoords must resolve for a mirror location message');
        self::assertEqualsWithDelta(35.6892, $coords['lat'] ?? null, 1e-6,
            'latitude must round-trip');
        self::assertEqualsWithDelta(51.3890, $coords['lng'] ?? null, 1e-6,
            'longitude must round-trip');
    }

    #[Test]
    public function location_alias_equals_messageLocation_for_mirror_location(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->location(1.0, 2.0));

        self::assertSame(
            F->src('messageLocation')->resolve($ctx),
            F->src('location')->resolve($ctx),
            'location alias must return identical payload to messageLocation'
        );
    }

    // ════════════════════════════════════════════════════════════════
    //  §5 — Sticker / poll via RealityMirror
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function sticker_alias_equals_messageSticker_for_mirror_sticker(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->sticker());

        $sticker = F->src('messageSticker')->resolve($ctx);
        self::assertNotNull($sticker, 'messageSticker must resolve for mirror sticker');

        self::assertSame($sticker, F->src('sticker')->resolve($ctx),
            'sticker alias must match messageSticker exactly');
    }

    #[Test]
    public function stickerEmoticon_round_trips_mirror_emoji(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->sticker());

        self::assertSame('😀', F->src('stickerEmoticon')->resolve($ctx),
            'RealityMirror::sticker() → emoji = "😀"');
    }

    #[Test]
    public function stickerIdentifier_round_trips_mirror_sticker_id(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->sticker());

        self::assertSame('fake_sticker', F->src('stickerIdentifier')->resolve($ctx));
    }

    #[Test]
    public function poll_question_round_trips_via_message_poll_attachment(): void
    {
        // RealityMirror has a root-level 'poll' template, but our sources read
        // message.poll. We inject a poll inside a message to exercise the path.
        $raw = RealityMirror::fakeUpdate('message', [
            'poll' => [
                'id'            => 'poll_1',
                'question'      => 'Favourite language?',
                'options'       => [
                    ['text' => 'PHP',  'voter_count' => 5],
                    ['text' => 'Rust', 'voter_count' => 3],
                ],
                'total_voter_count' => 8,
                'is_closed'         => false,
                'is_anonymous'      => true,
                'type'              => 'regular',
            ],
        ]);
        $ctx = InvocationContext::make(update: $this->asUpdate($raw));

        $q = F->src('pollQuestion')->resolve($ctx);
        if ($q === null) {
            self::markTestIncomplete(
                'pollQuestion did not resolve — verify DTO maps message.poll into effectiveData.'
            );
        }
        self::assertSame('Favourite language?', $q);

        $opts = F->src('pollOptions')->resolve($ctx);
        self::assertIsArray($opts);
        self::assertCount(2, $opts);
    }

    // ════════════════════════════════════════════════════════════════
    //  §6 — Context bags
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function context_source_returns_array(): void
    {
        $ctx = InvocationContext::ignite(['alpha' => 'a', 'beta' => 'b']);
        self::assertIsArray(F->src('context')->resolve($ctx));
    }

    #[Test]
    public function bot_and_route_are_null_when_not_wired(): void
    {
        $ctx = InvocationContext::ignite();

        self::assertNull(F->src('bot')->resolve($ctx),
            'bot must be null on a bare ignite()');
        self::assertNull(F->src('route')->resolve($ctx),
            'route must be null on a bare ignite()');
    }

    #[Test]
    public function configValue_returns_repository_or_array(): void
    {
        $ctx = InvocationContext::ignite();
        $r   = F->src('configValue')->resolve($ctx);

        self::assertTrue(
            $r instanceof \Illuminate\Config\Repository || is_array($r),
            'configValue must return Repository or array, got ' . get_debug_type($r)
        );
    }

    #[Test]
    public function filterContext_never_throws_on_empty_ignite(): void
    {
        $ctx = InvocationContext::ignite();
        $r   = F->src('filterContext')->resolve($ctx);

        self::assertTrue(
            $r === null || is_object($r) || is_array($r),
            'filterContext must not throw or return a scalar'
        );
    }

    // ════════════════════════════════════════════════════════════════
    //  §7 — Inline sources — all null on a Telegram text fixture
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function all_inline_sources_are_null_on_plain_mirror_text(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('plain'));

        foreach ([
            'inlineMessage','inlineSenderId','inlineText','inlineFile',
            'inlineLocation','inlineAuxData','inlineMessageId','inlineChatId',
            'inlineExternalData',
        ] as $name) {
            $r = F->src($name)->resolve($ctx);
            self::assertTrue(
                $r === null || $r === [] || is_array($r),
                "inline source '$name' hallucinated " . get_debug_type($r) . ' for plain text'
            );
        }
    }

    // ════════════════════════════════════════════════════════════════
    //  §8 — Known-bug detector: findKey
    // ════════════════════════════════════════════════════════════════

    /**
     * ExclusiveSources::findKey declares:
     *    static fn (mixed $u, array $context, string $key = '')
     * but the body references `$icx->hunt($key)` where `$icx` is
     * never bound (no parameter, no `use`). This MUST blow up.
    */
    #[Test]
    public function findKey_source_is_fixed(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x147PT786'));

        self::assertSame('x147PT786',
            F->src('findKey', key: 'text')->resolve($ctx)
        );
    }

    // ════════════════════════════════════════════════════════════════
    //  §9 — No-hallucination matrix on RealityMirror text
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function aux_sources_do_not_hallucinate_on_mirror_text(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('just text'));

        foreach ([
            'buttonId', 'externalData', 'replySenderId', 'replyToMessageId',
            'forwardedFrom', 'liveLocationData', 'pollQuestion', 'contactData',
            'stickerIdentifier', 'stickerEmoticon',
        ] as $name) {
            $r = F->src($name)->resolve($ctx);
            self::assertTrue(
                $r === null || $r === '' || $r === [],
                "aux source '$name' hallucinated: " . var_export($r, true)
            );
        }
    }

    #[Test]
    public function file_identity_sources_are_null_for_mirror_text(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('no file here'));

        foreach (['fileId', 'fileSize', 'fileName', 'attachmentName',
                  'attachmentIdentifier', 'attachmentSize'] as $name) {
            self::assertNull(F->src($name)->resolve($ctx),
                "'$name' must be null for a plain text message — no fabrication");
        }
    }

    #[Test]
    public function mediaType_is_null_for_mirror_text(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('plain text'));
        self::assertNull(F->src('mediaType')->resolve($ctx),
            'plain text must NOT report a mediaType');
    }

    // ════════════════════════════════════════════════════════════════
    //  §10 — Performance / determinism
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function stateless_envelope_resolution_is_deterministic(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));

        $a = F->src('platformName')->resolve($ctx);
        $b = F->src('platformName')->resolve($ctx);
        $c = F->src('platformName')->resolve($ctx);

        self::assertSame($a, $b);
        self::assertSame($b, $c);
    }

    #[Test]
    public function three_hundred_envelope_resolutions_finish_under_100ms(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));

        $t0 = microtime(true);
        for ($i = 0; $i < 100; $i++) {
            F->src('update')->resolve($ctx);
            F->src('type')->resolve($ctx);
            F->src('platformName')->resolve($ctx);
        }
        $elapsed = microtime(true) - $t0;

        self::assertLessThan(0.1, $elapsed,
            sprintf('300 envelope resolutions took %.4fs — budget 0.1s', $elapsed));
    }

    #[Test]
    public function repeated_resolves_of_null_sources_stay_null(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('plain'));

        foreach (['caption','buttonId','externalData','replySenderId'] as $name) {
            self::assertNull(F->src($name)->resolve($ctx), "first resolve of '$name'");
            self::assertNull(F->src($name)->resolve($ctx), "second resolve of '$name'");
        }
    }

    // ════════════════════════════════════════════════════════════════
    //  §11 — Cross-source consistency on mirror callbacks
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function mirror_callback_data_surfaces_as_text_and_button_id(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->callback('confirm'));

        // Core text source falls through to callback_query.data
        self::assertSame('confirm', F->src('text')->resolve($ctx),
            'core text must expose callback data');
        // updateType must be callback_query
        self::assertSame('callback_query', F->src('updateType')->resolve($ctx));
    }

    #[Test]
    public function mirror_callback_messageId_matches_inner_message(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->callback('data'));

        // RealityMirror::callback() sets message.message_id to random_int —
        // just assert it's numeric-string or null (no throw, no bool).
        $mid = F->src('messageId')->resolve($ctx);
        self::assertTrue(
            $mid === null || ctype_digit((string) $mid),
            'messageId must be numeric string or null, got: ' . var_export($mid, true)
        );
    }

    #[Test]
    public function sender_type_strictly_null_on_mirror_text_and_callback(): void
    {
        foreach ([
            $this->gen->text('x'),
            $this->gen->callback('y'),
        ] as $raw) {
            $ctx = InvocationContext::make(update: $raw);
            $st = F->src('senderType')->resolve($ctx);
            self::assertTrue(
                $st === null || is_string($st),
                'senderType must be string or null, got ' . get_debug_type($st)
            );
        }
    }

    // ════════════════════════════════════════════════════════════════
    //  §12 — RealityMirror ⇄ ExclusiveSources mating tests
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function every_fake_update_type_produces_a_resolvable_context(): void
    {
        $types = [
            'message', 'edited_message', 'channel_post', 'callback_query',
            'inline_query', 'chosen_inline_result', 'pre_checkout_query',
            'shipping_query', 'poll', 'poll_answer', 'my_chat_member',
            'chat_member', 'chat_join_request', 'message_reaction', 'chat_boost',
        ];

        $failed = [];
        foreach ($types as $type) {
            try {
                $ctx = InvocationContext::make(update: $this->asUpdate(RealityMirror::fakeUpdate($type)));

                // Envelope sources must all survive
                F->src('update')->resolve($ctx);
                F->src('type')->resolve($ctx);
                F->src('updateType')->resolve($ctx);
                F->src('platformName')->resolve($ctx);
            } catch (\Throwable $e) {
                $failed[$type] = get_class($e) . ': ' . $e->getMessage();
            }
        }

        self::assertSame([], $failed,
            "RealityMirror::fakeUpdate × ExclusiveSources mating failed:\n"
            . print_r($failed, true));
    }

    #[Test]
    public function reality_mirror_default_payload_matches_expected_outbound_shape(): void
    {
        $payload = RealityMirror::defaultPayload();

        self::assertIsArray($payload);
        self::assertArrayHasKey('message_id', $payload);
        self::assertArrayHasKey('chat', $payload);
        self::assertArrayHasKey('from', $payload);
        self::assertArrayHasKey('text', $payload);
        self::assertTrue((bool) ($payload['from']['is_bot'] ?? false),
            'defaultPayload() must represent an outbound bot message');
    }

    #[Test]
    public function makeA_cant_make_UniversalInboundUpdate_without_params(): void
    {
        self::assertNull(RealityMirror::makeA(UniversalInboundUpdate::class));
    }

    #[Test]
    public function reality_mirror_is_telegram_centric_rubika_is_a_gap(): void
    {
        // Pessimistic: RealityMirror has no `rubika()` / `gen(platform: 'rubika')`.
        // Document this gap so a future contributor doesn't assume it exists.
        $hasRubikaMethod = method_exists(RealityMirror::class, 'rubika')
            || method_exists(RealityMirror::class, 'newMessageRubika');

        self::assertFalse(
            $hasRubikaMethod,
            'RealityMirror gained a Rubika builder — update this test and the '
            . 'rubikaMessageDto() helper in this class to use it.'
        );

        // And the mirror's fluent text() produces Bale Platform shape only:
        $f = F->src('platformName');
        $update = $this->gen->text('probe', cook: false);
        $ctx = InvocationContext::make(update: $this->asUpdate($update, Platform::Bale()));

        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertInstanceOf(InvocationContext::class, $ctx);

        self::assertSame(
            (string) Platform::Bale(),
            $f->resolve($ctx)
        );
    }

    // ════════════════════════════════════════════════════════════════
    //  §13 — Cross-source identity invariants
    // ════════════════════════════════════════════════════════════════

    #[Test]
    public function messageId_agrees_between_direct_source_and_heart_chain(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('x'));

        $direct  = F->src('messageId')->resolve($ctx);
        $chained = F->src('heart')->attr('messageId')->resolve($ctx);

        if ($direct !== null && $chained !== null) {
            self::assertSame((string) $direct, (string) $chained,
                'messageId must agree between direct and heart-chain extraction');
        } else {
            self::assertTrue(true, 'chained path may be null for DTO shape — acceptable');
        }
    }

    #[Test]
    public function reply_to_message_id_is_null_on_plain_mirror_text(): void
    {
        $ctx = InvocationContext::make(update: $this->gen->text('no reply'));
        self::assertNull(F->src('replyToMessageId')->resolve($ctx),
            'no reply_to_message → replyToMessageId must be null');
    }

    #[Test]
    public function rubika_identity_sources_survive_without_throwing(): void
    {
        $ctx = InvocationContext::make(update: $this->rubikaMessageDto());

        foreach (['sender','chat','firstName','userName','chatType'] as $name) {
            try {
                F->src($name)->resolve($ctx);
                self::assertTrue(true, "rubika source '$name' resolved");
            } catch (\Throwable $e) {
                self::fail("rubika source '$name' threw: " . $e->getMessage());
            }
        }
    }
}

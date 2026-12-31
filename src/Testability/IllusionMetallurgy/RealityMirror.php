<?php

declare(strict_types=1);

namespace KrubiK\Testability\IllusionMetallurgy;
/*
|--------------------------------------------------------------------------
| A Message to the Future Architect of Rebellion... 🚀🌌
|--------------------------------------------------------------------------
|
| Greetings, seeker of knowledge. You have just opened a blueprint
| from the Krubot BotEngine. What you see before you is more
| than just lines of code—it's a pattern for building scalable dreams.
|
| **This is a laboratory of creation.** We are experimenting with the
| very fabric of code here. Use this project as your ultimate training
| ground, a masterclass in *Software Dev Artistry.* It's a powerful template
| for learning, but not yet forged for the final battles of production.
|
| Behold the core principle:
| We Are **Rebuilding The Rebellion** Within S.N.P. *(The Foundation of Pure Power & Revel)*
| This entire library is being reconstructed with intense power,
| on a foundation of pure power **Far Stronger Than Anything That Came Before.**
| Starting with Laravel 12 Capabilities.
|
| What you see here is the **×ReleaseCandiate v0.9×** release. Why release it now?
| Because keeping this evolution a secret any longer would be a
| betrayal to the very community it was born to serve.
| 
| Consider this The Foundational Codex for Engineering a New Reality.
| The knowledge is free under the MIT License. Deconstruct its logic and schematics.
| Learn its secrets. Master its power. Command its potential. You are The Architect Now!
|
| * Go build something revolutionary! * 💜⚡️
|
| Let's Shape the Future. 🛠️⚡️🚀
|
*/


use KrubiK\Enums\Signal;
use KrubiK\DTOs\UniversalInboundUpdate;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use LogicException;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;
use stdClass;
use UnitEnum;

/**
 * RealityMirror (formerly UpdateFactory | TypeFaker) — builds realistic inbound payloads for every Krubot Attribute / Signal.
 *
 * Covers:
 *   #[OnCommand]  #[OnText]  #[OnRegEx]  #[OnInlineQuery]
 *   #[Receive(Signal::…)]  #[Receive('photo'|…)]
 *   callback / media / system events
 *   Bot API 10.1 → 10.5: rich messages, join-request queries, ephemeral messages,
 *   communities, subscriptions, stopped generation, widgets, TON transfers
 *
 * `$extra` convention:
 *   - original builders keep their original merge level;
 *   - builders for new update types (widgetQuery, subscription, …) merge it into the update BODY.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class RealityMirror
{
    protected const DEF_PLATFORM = 'telegram';
    /**
     * Static Reflection metadata cache keyed by FQCN to eliminate repeated reflection overhead.
     *
     * @var array<class-string, array<int, array{
     *     name: string,
     *     type: ?ReflectionType,
     *     hasDefault: bool,
     *     default: mixed,
     *     allowsNull: bool
     * }>>
    */
    private static array $constructorSchemaCache = [];

    /** @var array<string, string> resolved Signal name → raw payload key */
    private static array $signalCache = [];

    /** @var array<class-string, true> DTOs currently being synthesized (recursion guard) */
    private static array $building = [];

    /** Conceptual Signal names; used when the Signal constant is absent or carries no string value. */
    private const SIGNAL_ALIASES = [
        'Visual' => 'photo',      'Movie' => 'video',            'File' => 'document',
        'Sonar' => 'audio',       'Speech' => 'voice',           'Callback' => 'callback_query',
        'Query' => 'inline_query','Request' => 'chat_join_request', 'Arrival' => 'new_chat_members',
        'Geo' => 'location',      'Identity' => 'contact',       'Chance' => 'dice',
        'Sticker' => 'sticker',
    ];

    private function __construct(
        private int|string $defaultChatId,
        private int|string $defaultUserId,
        private string     $defaultPlatform,
        private bool       $cookToDto
    ) {}

    public static function gen(
        int|string $chatId = 1001,
        int|string $userId = 2002,
        ?string $platform = null,
        ?bool $cook = null
    ) {
        return new self(
            defaultChatId: $chatId,
            defaultUserId: $userId,
            defaultPlatform: $platform ?? self::DEF_PLATFORM,
            cookToDto: $cook ?? false
        );
    }

    public function withDefaults(int|string $chatId, int|string $userId, ?string $platform = null, ?bool $cook = null): self
    {
        $clone = clone $this;
        $clone->defaultChatId = $chatId;
        $clone->defaultUserId = $userId;
        $clone->defaultPlatform = $platform ?? self::DEF_PLATFORM;
        if ($cook !== null) {
            $clone->cookToDto = $cook;
        }
        return $clone;
    }

    public function reFate(int|string|null $chatId = null, int|string|null $userId = null, ?string $platform = null, ?bool $cook = null): self
    {
        $this->defaultChatId = $chatId ?? 1001;
        $this->defaultUserId = $userId ?? 2002;
        $this->defaultPlatform = $platform ?? self::DEF_PLATFORM;
        if ($cook !== null) {
            $this->cookToDto = $cook;
        }
        return $this;
    }

    public function cooker(): bool
    {
        return $this->cookToDto;
    }

    public function emcooker(bool $state): self
    {
        $this->cookToDto = $state;
        return $this;
    }

    // ── Core text / command (OnCommand, OnText, OnRegEx) ─────────────

    public function text(string $text, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $chatId ??= $this->defaultChatId;
        $userId ??= $this->defaultUserId;
        $cook ??= $this->cookToDto;

        return $this->wrapMessage([
            'message_id' => random_int(1, 99999),
            'from'       => $this->user($userId),
            'chat'       => $this->chat($chatId),
            'date'       => time(),
            'text'       => $text,
        ], $extra, $cook);
    }

    public function command(string $command, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $cmd = str_starts_with($command, '/') ? $command : '/' . $command;
        return $this->text($cmd, $chatId, $userId, $extra, $cook);
    }

    /** For #[OnRegEx('/pattern/')] — just send matching text */
    public function regex(string $matchingText, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->text($matchingText, $chatId, $userId, $extra, $cook);
    }

    // ── Callback (inline buttons) ────────────────────────────────────

    public function callback(string $data, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?string $inlineMessageId = null, ?bool $cook = null): array|UniversalInboundUpdate
    {
        $chatId ??= $this->defaultChatId;
        $userId ??= $this->defaultUserId;

        $payload = [
            'update_id' => random_int(1, 999999),
            'callback_query' => [
                'id'   => (string) random_int(100000, 999999),
                'from' => $this->user($userId),
                'chat_instance' => (string) random_int(1, 999999),
                'data' => $data,
            ],
        ];
    
        if ($inlineMessageId !== null) {
            // 10.5 mode: no `message`, only `inline_message_id`
            $payload['callback_query']['inline_message_id'] = $inlineMessageId;
        } else {
            $payload['callback_query']['message'] = [
                'message_id' => random_int(1, 99999),
                'from'       => $this->user(0, true),
                'chat'       => $this->chat($chatId),
                'date'       => time(),
                'text'       => '…',
            ];
        }
    
        return $this->deliver(array_merge($payload, $extra), $cook);
    }

    // ── Inline query (OnInlineQuery / Signal::Query) ─────────────────

    public function inlineQuery(string $query, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $userId ??= $this->defaultUserId;

        $payload = array_merge([
            'update_id' => random_int(1, 999999),
            'inline_query' => [
                'id'    => (string) random_int(100000, 999999),
                'from'  => $this->user($userId),
                'query' => $query,
                'offset'=> '',
            ],
        ], $extra);

        return $this->deliver($payload, $cook);
    }

    // ── Signal / Receive media & events ──────────────────────────────

    /**
     * Generic Signal builder.
     * Accepts Signal constants / enum cases or raw strings ('photo', 'callback_query', …).
     * Default fields of the matching builder are filled in; $payload overrides them.
     */
    public function signal(string|UnitEnum $signal, array $payload = [], int|string|null $chatId = null, int|string|null $userId = null, ?bool $cook = null): array|UniversalInboundUpdate
    {
        $chatId ??= $this->defaultChatId;
        $userId ??= $this->defaultUserId;
        $cook ??= $this->cookToDto;

        if ($signal instanceof UnitEnum) {
            $signal = $signal instanceof BackedEnum && is_string($signal->value) ? $signal->value : $signal->name;
        }
        $signal = $this->simulateSignal($signal);
        $rest = array_diff_key($payload, ['data' => 1, 'inline_message_id' => 1]);

        return match ($signal) {
            'callback_query'    => $this->callback($payload['data'] ?? 'test', $chatId, $userId, $rest, $payload['inline_message_id'] ?? null, $cook),
            'inline_query'      => $this->inlineQuery($payload['query'] ?? '', $userId, $payload, $cook),
            'message'           => $this->text($payload['text'] ?? '', $chatId, $userId, $payload, $cook),
            'photo'             => $this->photo($chatId, $userId, $payload, $cook),
            'video'             => $this->video($chatId, $userId, $payload, $cook),
            'voice', 'voicenote' => $this->voice($chatId, $userId, $payload, $cook),
            'audio'             => $this->audio($chatId, $userId, $payload, $cook),
            'sticker'           => $this->sticker($chatId, $userId, $payload, $cook),
            'document'          => $this->document($payload['document']['file_name'] ?? 'file.pdf', $chatId, $userId, $payload, $cook),
            'location'          => $this->location(0.0, 0.0, $chatId, $userId, $payload, $cook),
            'contact'           => $this->contact(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'dice'              => $this->dice(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'new_chat_members'     => $this->newMembers([], $chatId, $userId, $payload, $cook),
            'write_access_allowed' => $this->botInviteService(userId: $userId, chatId: $chatId, extra: $payload, cook: $cook),
            'chat_join_request'    => $this->envelope('chat_join_request', $this->joinRequest($chatId, $userId, cook: false)['chat_join_request'], $payload, $cook),
            'rich_message'           => $this->richMessage(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'widget'                 => $this->widgetMessage(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'ton_wallet_transfer'    => $this->tonTransfer(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'community_chat_added'   => $this->communityAdded(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'community_chat_joined'  => $this->communityJoined(chatId: $chatId, userId: $userId, extra: $payload, cook: $cook),
            'community_chat_removed' => $this->communityRemoved($chatId, $userId, $payload, $cook),
            'paid_messages_waived'   => $this->paidMessagesWaived($chatId, $userId, $payload, $cook),
            'widget_query'               => $this->widgetQuery($payload['data'] ?? 'ping', $chatId, $userId, extra: array_diff_key($payload, ['data' => 1]), cook: $cook),
            'shared_widget_query'        => $this->sharedWidgetQuery($payload['data'] ?? 'ping', $userId, extra: array_diff_key($payload, ['data' => 1]), cook: $cook),
            'subscription'               => $this->subscription(userId: $userId, extra: $payload, cook: $cook),
            'stopped_message_generation' => $this->stoppedGeneration(chatId: $chatId, extra: $payload, cook: $cook),

            'guest_message'              => $this->envelope(
                'guest_message',
                $this->text(
                    text:   'hi',
                    chatId: $chatId,
                    userId: $userId,
                    cook:   false
                )['message'] + [
                    'guest_query_id' => 'gq_1'
                ],
                $payload,
                $cook
            ),


            default => $this->mediaOrEvent($signal, $payload, $chatId, $userId, $cook),
        };
    }

    public function photo(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('photo', array_merge([
            'photo' => [
                ['file_id' => 'fake_photo_low', 'file_unique_id' => 'uq_photo_low', 'width' => 90, 'height' => 90],
                ['file_id' => 'fake_photo_high', 'file_unique_id' => 'uq_photo_high', 'width' => 1280, 'height' => 720],
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function document(string $fileName = 'file.pdf', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('document', array_merge([
            'document' => [
                'file_id'   => 'fake_doc_' . md5($fileName),
                'file_unique_id' => 'uq_doc_' . md5($fileName),
                'file_name' => $fileName,
                'mime_type' => 'application/pdf',
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function video(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('video', array_merge([
            'video' => [
                'file_id' => 'fake_video',
                'file_unique_id' => 'uq_video',
                'width'   => 1280,
                'height'  => 720,
                'duration'=> 10,
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function voice(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('voice', array_merge([
            'voice' => [
                'file_id'  => 'fake_voice',
                'file_unique_id' => 'uq_voice',
                'duration' => 5,
                'mime_type'=> 'audio/ogg',
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function audio(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('audio', array_merge([
            'audio' => [
                'file_id'  => 'fake_audio',
                'file_unique_id' => 'uq_audio',
                'duration' => 180,
                'title'    => 'Test Track',
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function sticker(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('sticker', array_merge([
            'sticker' => [
                'file_id' => 'fake_sticker',
                'file_unique_id' => 'uq_sticker',
                'type'    => 'regular',
                'is_animated' => false,
                'is_video'    => false,
                'width'   => 512,
                'height'  => 512,
                'emoji'   => '😀',
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function location(float $lat = 0.0, float $lng = 0.0, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('location', array_merge([
            'location' => ['latitude' => $lat, 'longitude' => $lng],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function contact(string $phone = '+989120000000', string $firstName = 'Test', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('contact', array_merge([
            'contact' => [
                'phone_number' => $phone,
                'first_name'   => $firstName,
                'user_id'      => self::castId($userId ?? $this->defaultUserId),
            ],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    public function dice(string $emoji = '🎲', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('dice', array_merge([
            'dice' => ['emoji' => $emoji, 'value' => random_int(1, match ($emoji) { '🎰' => 64, '🏀', '⚽' => 5, default => 6 })],
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    /** Signal::Request / chat_join_request */
    public function joinRequest(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $chatId ??= $this->defaultChatId;
        $userId ??= $this->defaultUserId;

        $payload = array_merge([
            'update_id' => random_int(1, 999999),
            'chat_join_request' => [
                'chat' => $this->chat($chatId, 'supergroup'),
                'from' => $this->user($userId),
                'user_chat_id' => $userId,
                'date' => time(),
            ],
        ], $extra);

        return $this->deliver($payload, $cook);
    }

    /** Signal::Arrival / new_chat_members */
    public function newMembers(array $memberIds = [], int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $chatId ??= $this->defaultChatId;
        $userId ??= $this->defaultUserId;

        $members = $memberIds === []
            ? [$this->user(random_int(3000, 4000))]
            : array_map(fn ($id) => $this->user($id), $memberIds);

        return $this->mediaOrEvent('new_chat_members', array_merge([
            'new_chat_members' => $members,
        ], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    // ── Internals ────────────────────────────────────────────────────

    private function mediaOrEvent(string $type, array $fields, int|string|null $chatId, int|string|null $userId, bool $deliverAsUpdate = false): array|object
    {
        $chatId ??= $this->defaultChatId;
        $userId ??= $this->defaultUserId;

        $message = array_merge([
            'message_id' => random_int(1, 99999),
            'from'       => $this->user($userId),
            'chat'       => $this->chat($chatId),
            'date'       => time(),
        ], $fields);

        // Some system events live at update root, not under message
        $rootEvents = [
            'chat_join_request', 'my_chat_member', 'chat_member',
            'chat_boost', 'removed_chat_boost', 'message_reaction',
            'poll', 'poll_answer', 'business_connection',
        ];

        if (in_array($type, $rootEvents, true)) {
            $payload = [
                'update_id' => random_int(1, 999999),
                $type       => $message,
            ];
            return $deliverAsUpdate ? $this->asUpdate($payload, $this->defaultPlatform) : $payload;
        }

        return $this->wrapMessage($message, [], $deliverAsUpdate);
    }

    private function wrapMessage(array $message, array $extra = [], bool $deliverAsUpdate = false): array|object
    {
        $payload = array_merge([
            'update_id' => random_int(1, 999999),
            'message'   => $message,
        ], $extra);

        return $deliverAsUpdate ? $this->asUpdate($payload, $this->defaultPlatform) : $payload;
    }

    // ── asUpdate: now inherits the instance platform by default ─────
    public function asUpdate(array $raw, ?string $platform = null): array|object
    {
        $platform ??= $this->defaultPlatform;
        return UniversalInboundUpdate::forge($raw, $platform);
    }

    private function deliver(array $payload, ?bool $cook): array|object
    {
        return ($cook ?? $this->cookToDto) ? $this->asUpdate($payload) : $payload;
    }

    /** Root-level update: {update_id, <type>: body}; $extra merges into the body. */
    private function envelope(string $type, array $body, array $extra, ?bool $cook): array|object
    {
        return $this->deliver(['update_id' => random_int(1, 999999), $type => array_merge($body, $extra)], $cook);
    }

    /** Numeric strings become ints; opaque string ids (other platforms) pass through untouched. */
    private static function castId(int|string $id): int|string
    {
        return is_string($id) && (string) (int) $id === $id ? (int) $id : $id;
    }

    private function user(int|string $id, bool $isBot = false): array
    {
        return [
            'id'         => self::castId($id),
            'is_bot'     => $isBot,
            'first_name' => $isBot ? 'FakeBot' : 'Test',
            'username'   => $isBot ? 'FakeBot' : 'test_user',
        ];
    }

    private function chat(int|string $id, string $type = 'private'): array
    {
        return [
            'id'   => self::castId($id),
            'type' => $type,
            'title'=> $type === 'private' ? null : 'Test Group',
        ];
    }

    private function simulateSignal(string $signal): string
    {
        return self::$signalCache[$signal] ??= self::resolveSignal($signal);
    }

    private static function resolveSignal(string $signal): string
    {
        $fixed = ['InlineCallback' => 'callback_query', 'BotFullInfo' => 'bot_full_info', 'BotInvite' => 'write_access_allowed'];
        if (isset($fixed[$signal])) {
            return $fixed[$signal];
        }

        // defined() first: `Signal::Missing ?? 'x'` throws "Undefined constant"
        $constant = Signal::class . '::' . $signal;
        if (preg_match('/^\w+$/', $signal) === 1 && defined($constant)) {
            $value = constant($constant);
            if ($value instanceof BackedEnum) {
                $value = $value->value;
            }
            if (is_string($value)) {
                return $value;
            }
        }

        return self::SIGNAL_ALIASES[$signal] ?? strtolower($signal);
    }

    // ── DTO synthesis (cached Reflection) ───────────────────────────

    public function getA(string $className, array $partial = [], bool $fillNullable = false): object
    {
        return static::makeA($className, $partial, $fillNullable)
            ?? throw new LogicException("RealityMirror cannot instantiate {$className} (no public constructor or not instantiable).");
    }

    /**
     * Synthesize any DTO or ValueObject instance using cached constructor schemas merged with partial overrides.
     *
     * @template T of object
     * @param class-string<T> $className
     * @param array<string, mixed> $partial
     * @return T
     */
    public static function makeA(string $className, array $partial = [], bool $fillNullable = false): object|null
    {
        // 1. Get schema. If constructor is private, we detect it inside resolveConstructorSchema
        // to avoid redundant Reflection calls.
        $schemaData = self::resolveConstructorSchema($className);
    
        // If the class cannot be instantiated by our engine (e.g., private constructor), 
        // resolveConstructorSchema will return a special flag or null.
        if ($schemaData === null) {
            return null;
        }

        $arguments = [];
        self::$building[$className] = true;

        try {
            foreach ($schemaData as $param) {
                $name = $param['name'];

                if (array_key_exists($name, $partial)) {
                    if ($param['variadic']) {
                        array_push($arguments, ...array_values((array) $partial[$name]));
                    } else {
                        $arguments[] = $partial[$name];
                    }
                    continue;
                }

                if ($param['allowsNull'] && !$fillNullable) {
                    $arguments[] = $param['hasDefault'] ? $param['default'] : null;
                    continue;
                }

                if ($param['hasDefault']) {
                    $arguments[] = $param['default'];
                    continue;
                }

                $arguments[] = self::synthesizeValueForType($param['type'], $fillNullable);
            }

            return new $className(...$arguments);
        } finally {
            unset(self::$building[$className]);
        }
    }

    /**
     * Build a canonical baseline outbound Message payload for partial response mocking.
     *
     * @return array<string, mixed>
     */
    public static function defaultPayload(): array
    {
        return [
            'message_id' => random_int(1000, 999999),
            'date' => time(),
            'chat' => [
                'id' => 1001,
                'type' => 'private',
                'first_name' => 'Krubot',
            ],
            'from' => [
                'id' => 1,
                'is_bot' => true,
                'first_name' => 'Krubot',
                'username' => 'krubot_test_bot',
            ],
            'text' => 'OK',
        ];
    }

    /**
     * Synthesize a complete, type-safe inbound update envelope for standard and rare update types.
     *
     * @param array<string, mixed> $partialAttributes
     * @return array<string, mixed>
     */
    public static function fakeUpdate(
        string $updateType,
        array $partialAttributes = [],
        bool $fillNullable = false,
    ): array {
        $baseChat = [
            'id' => 1001,
            'type' => 'private',
            'first_name' => 'Test',
        ];

        $baseUser = [
            'id' => 1001,
            'is_bot' => false,
            'first_name' => 'Test',
            'username' => 'krubot_tester',
        ];

        // match() builds only the requested template (the old array built all of them on every call)
        $body = match ($updateType) {
            'message' => [
                'message_id' => random_int(1, 99999),
                'date' => time(),
                'chat' => $baseChat,
                'from' => $baseUser,
                'text' => 'Hello Krubot',
            ],
            'edited_message' => [
                'message_id' => random_int(1, 99999),
                'date' => time() - 30,
                'edit_date' => time(),
                'chat' => $baseChat,
                'from' => $baseUser,
                'text' => 'Edited message',
            ],
            'channel_post' => [
                'message_id' => random_int(1, 99999),
                'date' => time(),
                'chat' => ['id' => -1001234567890, 'type' => 'channel', 'title' => 'Test Channel'],
                'text' => 'Channel broadcast',
            ],
            'callback_query' => [
                'id' => (string) random_int(100000, 999999),
                'from' => $baseUser,
                'chat_instance' => 'inst_' . random_int(1000, 9999),
                'data' => 'action:default',
            ],
            'inline_query' => [
                'id' => (string) random_int(100000, 999999),
                'from' => $baseUser,
                'query' => 'search term',
                'offset' => '',
            ],
            'chosen_inline_result' => [
                'result_id' => 'res_' . random_int(100, 999),
                'from' => $baseUser,
                'query' => 'search term',
            ],
            'pre_checkout_query' => [
                'id' => (string) random_int(100000, 999999),
                'from' => $baseUser,
                'currency' => 'USD',
                'total_amount' => 1000,
                'invoice_payload' => 'inv_1001',
            ],
            'shipping_query' => [
                'id' => (string) random_int(100000, 999999),
                'from' => $baseUser,
                'invoice_payload' => 'inv_1001',
                'shipping_address' => [
                    'country_code' => 'US',
                    'state' => 'CA',
                    'city' => 'San Francisco',
                    'street_line1' => '1 Market St',
                    'street_line2' => '',
                    'post_code' => '94105',
                ],
            ],
            'poll' => [
                'id' => (string) random_int(100000, 999999),
                'question' => 'Sample Poll?',
                'options' => [
                    ['persistent_id' => '1', 'text' => 'Yes', 'voter_count' => 1],
                    ['persistent_id' => '2', 'text' => 'No', 'voter_count' => 0],
                ],
                'total_voter_count' => 1,
                'is_closed' => false,
                'is_anonymous' => true,
                'type' => 'regular',
                'allows_multiple_answers' => false,
                'allows_revoting' => true,
                'members_only' => false,
            ],
            'poll_answer' => [
                'poll_id' => (string) random_int(100000, 999999),
                'user' => $baseUser,
                'option_ids' => [0],
                'option_persistent_ids' => ['1'],
            ],
            'my_chat_member' => [
                'chat' => ['id' => -1001234567890, 'type' => 'supergroup', 'title' => 'Test Group'],
                'from' => $baseUser,
                'date' => time(),
                'old_chat_member' => ['status' => 'left', 'user' => $baseUser],
                'new_chat_member' => ['status' => 'member', 'user' => $baseUser],
            ],
            'chat_member' => [
                'chat' => ['id' => -1001234567890, 'type' => 'supergroup', 'title' => 'Test Group'],
                'from' => $baseUser,
                'date' => time(),
                'old_chat_member' => ['status' => 'member', 'user' => $baseUser],
                'new_chat_member' => [
                    'status' => 'administrator',
                    'user' => $baseUser,
                    'can_be_edited' => false,
                    'is_anonymous' => false,
                    'can_manage_chat' => false,
                    'can_delete_messages' => false,
                    'can_manage_video_chats' => false,
                    'can_restrict_members' => false,
                    'can_promote_members' => false,
                    'can_change_info' => false,
                    'can_invite_users' => false,
                    'can_post_stories' => false,
                    'can_edit_stories' => false,
                    'can_delete_stories' => false,
                    'can_send_welcome_messages' => false,
                ],
            ],
            'chat_join_request' => [
                'chat' => ['id' => -1001234567890, 'type' => 'supergroup', 'title' => 'Test Group'],
                'from' => $baseUser,
                'user_chat_id' => 1001,
                'date' => time(),
            ],
            'message_reaction' => [
                'chat' => $baseChat,
                'message_id' => random_int(1, 99999),
                'user' => $baseUser,
                'date' => time(),
                'old_reaction' => [],
                'new_reaction' => [['type' => 'emoji', 'emoji' => '🔥']],
            ],
            'chat_boost' => [
                'chat' => ['id' => -1001234567890, 'type' => 'channel', 'title' => 'Test Channel'],
                'boost' => [
                    'boost_id' => 'boost_' . random_int(1000, 9999),
                    'add_date' => time(),
                    'expiration_date' => time() + 2592000,
                    'source' => ['source' => 'premium', 'user' => $baseUser],
                ],
            ],
            'widget_query' => [
                'id' => (string) random_int(100000, 999999),
                'from' => $baseUser,
                'chat' => $baseChat,
                'message_id' => random_int(1, 99999),
                'chat_instance' => 'inst_' . random_int(1000, 9999),
                'type' => ['type' => 'data'],
                'data' => 'ping',
            ],
            'shared_widget_query' => [
                'id' => (string) random_int(100000, 999999),
                'from' => $baseUser,
                'type' => ['type' => 'data'],
                'data' => 'ping',
                'widget_id' => 'wdg_' . random_int(1000, 9999),
            ],
            'subscription' => [
                'user' => $baseUser,
                'invoice_payload' => 'sub_1001',
                'state' => 'active',
            ],
            'stopped_message_generation' => [
                'chat' => $baseChat,
                'draft_id' => random_int(1, 99999),
            ],
            default => [
                'chat' => $baseChat,
                'from' => $baseUser,
                'date' => time(),
            ],
        };

        if ($fillNullable && $updateType === 'message' && !array_key_exists('caption', $partialAttributes)) {
            $body['caption'] = 'Generated nullable caption';
        }

        return [
            'update_id' => random_int(100000, 9999999),
            $updateType => array_replace_recursive($body, $partialAttributes),
        ];
    }

    /**
     * Inspect and cache constructor parameters for a target DTO class.
     *
     * @param class-string $className
     * @return array<int, array{
     *     name: string,
     *     type: ?ReflectionType,
     *     hasDefault: bool,
     *     default: mixed,
     *     allowsNull: bool
     * }>
    */
    private static function resolveConstructorSchema(string $className): ?array
    {
        // array_key_exists: isset() would miss cached nulls and re-reflect every time
        if (array_key_exists($className, self::$constructorSchemaCache)) {
            return self::$constructorSchemaCache[$className];
        }

        $reflection = new ReflectionClass($className);
        $constructor = $reflection->getConstructor();

        // If no constructor exists OR if constructor is not public, 
        // return null to satisfy the "return null if not instantiable" requirement.
        // Note: We use this to signal that RealityMirror cannot synthesize it via standard means.
        if ($constructor === null || !$constructor->isPublic() || !$reflection->isInstantiable()) {
            self::$constructorSchemaCache[$className] = null;
            return null;
        }

        $schema = [];
        foreach ($constructor->getParameters() as $param) {
            /** @var ReflectionParameter $param */
            $schema[] = [
                'name' => $param->getName(),
                'type' => $param->getType(),
                'hasDefault' => $param->isDefaultValueAvailable(),
                'default' => $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null,
                'allowsNull' => $param->allowsNull(),
                'variadic' => $param->isVariadic(),
            ];
        }

        return self::$constructorSchemaCache[$className] = $schema;
    }

    /**
     * Resolve a valid default value for PHP 8.2+ scalar, union, intersection, enum, or nested DTO types.
    */
    private static function synthesizeValueForType(?ReflectionType $type, bool $fillNullable): mixed
    {
        if ($type === null) {
            return null;
        }

        if ($type instanceof ReflectionUnionType) {
            // `iterable` compiles to Traversable|array, so keep trying until a member yields a value
            foreach ($type->getTypes() as $memberType) {
                if ($memberType instanceof ReflectionNamedType && $memberType->getName() !== 'null') {
                    $value = self::synthesizeValueForType($memberType, $fillNullable);
                    if ($value !== null) {
                        return $value;
                    }
                }
            }
            return null;
        }

        if ($type instanceof ReflectionIntersectionType) {
            return null;
        }

        if (!$type instanceof ReflectionNamedType) {
            return null;
        }

        return match ($type->getName()) {
            'int' => random_int(1, 10000),
            'float' => 1.0,
            'string' => 'mirror_' . random_int(100, 999),
            'bool', 'true' => true,
            'false' => false,
            'array', 'iterable' => [],
            'object' => new stdClass(),
            'callable', Closure::class => static fn () => null,
            DateTimeImmutable::class, DateTimeInterface::class => new DateTimeImmutable(),
            default => self::synthesizeObjectOrEnum($type->getName(), $fillNullable),
        };
    }

    /**
     * Synthesize an Enum case or recursively construct a nested DTO.
    */
    private static function synthesizeObjectOrEnum(string $name, bool $fillNullable): mixed
    {
        if (enum_exists($name)) {
            /** @var class-string<UnitEnum|BackedEnum> $name */
            $cases = $name::cases();
            return $cases[0] ?? null;
        }

        if (class_exists($name) && !isset(self::$building[$name])) {
            return self::makeA($name, [], $fillNullable);
        }

        return null;
    }

    /**
     * CallbackQuery with `inline_message_id` instead of `message` (Bot API 10.5).
     *
     * Fired when `callback_query_mode` in setMySettings makes the bot receive
     * callbacks from its own messages via inline_message_id (message inaccessible).
     *
     *   $geny->callbackInline('confirm', 'AQADAgAD...');
    */
    public function callbackInline(
        string $data,
        string $inlineMessageId,
        int|string|null $userId = null,
        array $extra = [],
        ?bool $cook = null
    ): array|UniversalInboundUpdate {
        $userId ??= $this->defaultUserId;

        return $this->deliver(array_merge([
            'update_id' => random_int(1, 999999),
            'callback_query' => [
                'id'                => (string) random_int(100000, 999999),
                'from'              => $this->user($userId),
                'inline_message_id' => $inlineMessageId,
                'chat_instance'     => (string) random_int(1, 999999),
                'data'              => $data,
            ],
        ], $extra), $cook);
    }

    /**
     * Service message: user invited to the bot's private chat by the bot owner
     * via https://t.me/botinvite/<bot_username> (Bot API 10.5).
     *
     *   $geny->botInviteService(inviterId: 42, userId: 9001);
    */
    public function botInviteService(
        int|string|null $inviterId = null,
        int|string|null $userId = null,
        int|string|null $chatId = null,
        array $extra = [],
        ?bool $cook = null
    ): array|UniversalInboundUpdate {
        $chatId    ??= $this->defaultChatId;
        $userId    ??= $this->defaultUserId;
        $inviterId ??= $this->defaultUserId;

        return $this->wrapMessage(array_merge([
            'message_id' => random_int(1, 99999),
            'from'       => $this->user($userId),
            'chat'       => $this->chat($chatId),
            'date'       => time(),
            'write_access_allowed' => [
                'inviter' => $this->user($inviterId),
            ],
        ], $extra), [], $cook ?? $this->cookToDto);
    }

    /**
     * BotFullInfo shape returned by getMe since Bot API 10.5.
     *
     * Covers the four new fields:
     *   active_usernames, inline_query_placeholder,
     *   needs_inline_query_location, has_topic_sidebar.
     *
     *   $geny->botFullInfo(['has_topic_sidebar' => true]);
    */
    public function botFullInfo(array $partial = []): array
    {
        return array_replace_recursive([
            'id'                          => $this->defaultUserId,
            'is_bot'                      => true,
            'first_name'                  => 'FakeBot',
            'username'                    => 'fake_bot',
            'can_join_groups'             => true,
            'can_read_all_group_messages' => false,
            'supports_inline_queries'     => true,
            'supports_guest_queries'      => false,
            'can_connect_to_business'     => false,
            'has_main_web_app'            => false,
            'has_topics_enabled'          => false,
            'allows_users_to_create_topics' => false,
            'can_manage_bots'             => false,
            'supports_join_request_queries' => false,
            // 10.5-only fields:
            'active_usernames'            => ['fake_bot', 'fake_bot_alt'],
            'inline_query_placeholder'    => 'Search…',
            'needs_inline_query_location' => false,
            'has_topic_sidebar'           => false,
        ], $partial);
    }

    /**
     * RichBlockExpandableBlockQuotation (Bot API 10.3; `blocks` since 10.5).
     * The API has no `is_expandable` flag: a non-expandable quote is a plain `blockquote` block.
     *
     *   $geny->expandableQuote([RealityMirror::richParagraph('…')]);
     */
    public function expandableQuote(array $blocks, bool $isExpandable = true, array|string|null $credit = null): array
    {
        return ['type' => $isExpandable ? 'expandable_blockquote' : 'blockquote', 'blocks' => $blocks]
            + ($credit === null ? [] : ['credit' => $credit]);
    }

    // ── Rich blocks (10.1+) ─────────────────────────────────────────

    public static function richParagraph(array|string $text): array
    {
        return ['type' => 'paragraph', 'text' => $text];
    }

    public static function richHeading(array|string $text, int $size = 1): array
    {
        return ['type' => 'heading', 'text' => $text, 'size' => $size];
    }

    public static function richCode(string $code, ?string $language = null): array
    {
        return ['type' => 'pre', 'text' => $code] + ($language === null ? [] : ['language' => $language]);
    }

    /** @param list<string|array> $items plain strings or RichText */
    public static function richList(array $items, string $label = '•'): array
    {
        return ['type' => 'list', 'items' => array_map(
            static fn ($item) => ['label' => $label, 'blocks' => [self::richParagraph($item)]],
            array_values($items),
        )];
    }

    /** @param list<list<string>> $rows */
    public static function richTable(array $rows, bool $hasHeader = true, bool $isCompact = false): array
    {
        $cells = [];
        foreach (array_values($rows) as $i => $row) {
            $cells[] = array_map(
                static fn ($text) => ['text' => $text, 'align' => 'left', 'valign' => 'middle']
                    + ($hasHeader && $i === 0 ? ['is_header' => true] : []),
                array_values($row),
            );
        }

        return ['type' => 'table', 'cells' => $cells] + ($isCompact ? ['is_compact' => true] : []);
    }

    public static function richDetails(array|string $summary, array $blocks, bool $isOpen = false): array
    {
        return ['type' => 'details', 'summary' => $summary, 'blocks' => $blocks] + ($isOpen ? ['is_open' => true] : []);
    }

    /** RichMessageButton (10.3). $style: danger | success | primary | link */
    public static function richButton(array|string $text, string $callbackData, ?string $style = null): array
    {
        return ['text' => $text, 'callback_data' => $callbackData] + ($style === null ? [] : ['style' => $style]);
    }

    /** RichBlockButtons (10.3). $align: left | center | right */
    public static function richButtons(array $buttons, ?string $align = null): array
    {
        return ['type' => 'buttons', 'buttons' => $buttons] + ($align === null ? [] : ['align' => $align]);
    }

    // ── 10.1: rich messages & join-request queries ──────────────────

    /** @param array|string $blocks list of RichBlock, or a plain string for one paragraph */
    public function richMessage(array|string $blocks = 'Rich hello', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], bool $isRtl = false, ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->mediaOrEvent('rich_message', array_merge(
            ['rich_message' => $this->rich($blocks, $isRtl)],
            $extra,
        ), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    /** Press on a button that belongs to a rich message. */
    public function richCallback(string $data, array|string $blocks = 'Rich hello', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $payload = $this->callback($data, $chatId, $userId, cook: false);
        unset($payload['callback_query']['message']['text']);
        $payload['callback_query']['message']['rich_message'] = $this->rich($blocks);

        return $this->deliver(array_merge($payload, $extra), $cook);
    }

    /** Join request with `query_id`: the bot has 10 seconds to answer it. */
    public function joinRequestQuery(?string $queryId = null, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $body = $this->joinRequest($chatId, $userId, cook: false)['chat_join_request'];
        $body['query_id'] = $queryId ?? 'jrq_' . random_int(100000, 999999);

        return $this->envelope('chat_join_request', $body, $extra, $cook);
    }

    // ── 10.2: ephemeral messages, communities, subscriptions ────────

    /** Ephemeral group message / command sent to the bot: `message_id` is 0. */
    public function ephemeral(string $text = '/secret', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?int $ephemeralMessageId = null, ?bool $cook = null): array|UniversalInboundUpdate
    {
        $fields = [
            'message_id'           => 0,
            'ephemeral_message_id' => $ephemeralMessageId ?? random_int(1, 99999),
            'receiver_user'        => $this->user(0, true),
            'chat'                 => $this->chat($chatId ?? $this->defaultChatId, 'supergroup'),
            'text'                 => $text,
        ];
        if (str_starts_with($text, '/')) {
            // command is ASCII, so byte length equals the UTF-16 length Telegram expects
            $fields['entities'] = [['type' => 'bot_command', 'offset' => 0, 'length' => strcspn($text, " \n")]];
        }

        return $this->mediaOrEvent('message', array_merge($fields, $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    /** Button press on an ephemeral message that the bot showed to this user. */
    public function ephemeralCallback(string $data, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?int $ephemeralMessageId = null, ?bool $cook = null): array|UniversalInboundUpdate
    {
        $payload = $this->callback($data, $chatId, $userId, cook: false);
        $payload['callback_query']['message'] = array_merge($payload['callback_query']['message'], [
            'message_id'           => 0,
            'ephemeral_message_id' => $ephemeralMessageId ?? random_int(1, 99999),
            'receiver_user'        => $this->user($userId ?? $this->defaultUserId),
            'chat'                 => $this->chat($chatId ?? $this->defaultChatId, 'supergroup'),
        ]);

        return $this->deliver(array_merge($payload, $extra), $cook);
    }

    public function communityAdded(int $communityId = 1, string $name = 'Test Community', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->serviceMessage('community_chat_added', ['community' => ['id' => $communityId, 'name' => $name]], $chatId, $userId, $extra, $cook);
    }

    /** 10.3 */
    public function communityJoined(int $communityId = 1, string $name = 'Test Community', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->serviceMessage('community_chat_joined', ['community' => ['id' => $communityId, 'name' => $name]], $chatId, $userId, $extra, $cook);
    }

    /**
     * Empty object on the wire: json_decode gives [], which is falsy.
     * Handlers must test it with isset() / array_key_exists().
     */
    public function communityRemoved(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->serviceMessage('community_chat_removed', [], $chatId, $userId, $extra, $cook);
    }

    /** $state: active | canceled | failed */
    public function subscription(string $state = 'active', string $invoicePayload = 'sub_1001', int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->envelope('subscription', [
            'user'            => $this->user($userId ?? $this->defaultUserId),
            'invoice_payload' => $invoicePayload,
            'state'           => $state,
        ], $extra, $cook);
    }

    // ── 10.3: user pressed "stop" on a streaming draft ──────────────

    public function stoppedGeneration(int $draftId = 1, int|string|null $chatId = null, ?int $messageThreadId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->envelope('stopped_message_generation', [
            'chat'     => $this->chat($chatId ?? $this->defaultChatId),
            'draft_id' => $draftId,
        ] + ($messageThreadId === null ? [] : ['message_thread_id' => $messageThreadId]), $extra, $cook);
    }

    // ── 10.4: widgets & TON ─────────────────────────────────────────

    /**
     * Query from a widget. $type: data | sign_data | sent_transaction.
     * Pass $inlineMessageId for a widget inside an inline message.
     */
    public function widgetQuery(string $data = 'ping', int|string|null $chatId = null, int|string|null $userId = null, string $type = 'data', ?string $inlineMessageId = null, ?string $widgetId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        $origin = $inlineMessageId === null
            ? ['chat' => $this->chat($chatId ?? $this->defaultChatId), 'message_id' => random_int(1, 99999)]
            : ['inline_message_id' => $inlineMessageId, 'chat_type' => 'sender'];

        return $this->envelope('widget_query', [
            'id'            => (string) random_int(100000, 999999),
            'from'          => $this->user($userId ?? $this->defaultUserId),
            ...$origin,
            'chat_instance' => (string) random_int(1, 999999),
            'type'          => $this->widgetQueryType($type),
            'data'          => $data,
        ] + ($widgetId === null ? [] : ['widget_id' => $widgetId]), $extra, $cook);
    }

    /** Query from a forwarded message with a shared widget. */
    public function sharedWidgetQuery(string $data = 'ping', int|string|null $userId = null, string $widgetId = 'wdg_shared_1', string $type = 'data', array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->envelope('shared_widget_query', [
            'id'        => (string) random_int(100000, 999999),
            'from'      => $this->user($userId ?? $this->defaultUserId),
            'type'      => $this->widgetQueryType($type),
            'data'      => $data,
            'widget_id' => $widgetId,
        ], $extra, $cook);
    }

    public function widgetMessage(string $html = '<b>Widget</b>', int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?string $publicData = null, ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->serviceMessage('widget', ['html' => $html] + ($publicData === null ? [] : ['public_data' => $publicData]), $chatId, $userId, $extra, $cook);
    }

    /** $amount is a string on purpose: smallest units, may exceed int precision elsewhere. */
    public function tonTransfer(string $amount = '1000000000', ?string $comment = null, int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->serviceMessage('ton_wallet_transfer', [
            'transaction_id' => 'tx_' . random_int(100000, 999999),
            'peer_address'   => 'UQ_fake_ton_address',
            'amount'         => $amount,
        ] + ($comment === null ? [] : ['comment' => $comment]), $chatId, $userId, $extra, $cook);
    }

    /** Empty object on the wire, see communityRemoved(). */
    public function paidMessagesWaived(int|string|null $chatId = null, int|string|null $userId = null, array $extra = [], ?bool $cook = null): array|UniversalInboundUpdate
    {
        return $this->serviceMessage('paid_messages_waived', [], $chatId, $userId, $extra, $cook);
    }

    // ── Helpers for the builders above ──────────────────────────────

    private function serviceMessage(string $key, array $value, int|string|null $chatId, int|string|null $userId, array $extra, ?bool $cook): array|object
    {
        return $this->mediaOrEvent($key, array_merge([$key => $value], $extra), $chatId, $userId, $cook ?? $this->cookToDto);
    }

    private function rich(array|string $blocks, bool $isRtl = false): array
    {
        return ['blocks' => is_string($blocks) ? [self::richParagraph($blocks)] : $blocks]
            + ($isRtl ? ['is_rtl' => true] : []);
    }

    private function widgetQueryType(string $type): array
    {
        $wallet = ['address' => 'UQ_fake_ton_address', 'amount' => '5000000000'];

        return match ($type) {
            'sign_data'        => ['type' => $type, 'wallet' => $wallet, 'sign_data' => 'fake_signed_data'],
            'sent_transaction' => ['type' => $type, 'wallet' => $wallet, 'msg_hash' => 'fake_msg_hash'],
            default            => ['type' => $type],
        };
    }
}

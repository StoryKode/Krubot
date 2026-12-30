<?php

namespace KrubiK\DTOs;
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
| What you see here is the **×ReleaseCandiate v0.8×** release. Why release it now?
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

use Illuminate\Support\Facades\App;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Str;
use KrubiK\Helpers\AmethystMatrix;
use KrubiK\Render\RenderAura; // The single source of truth for platform identity
use KrubiK\Enums\Signal;

/**
 * UniversalInboundUpdate (The Omega Toxic DTO v4.4.4) ☣️♎️
 * 
 * A strict, immutable, multi-platform data carrier optimized for PHP 8.2+.
 * It swallows chaos (raw JSON) and excretes order (Typed Objects).
 * 
 * It now relies on a container-resolved `RenderAura` to identify the source platform,
 * falling back to hints or safe defaults. It normalizes data into a common API while
 * preserving the original rich payload.
 *
 * HYPERDX INTEGRATION: Includes a `toHyperDxAttributes` method for advanced observability.
 * 
 * BACKWARD COMPATIBILITY: Fully replicates the public API of the original
 * `RubikaInboundPayload` and the previous Universal DTO. Any dependent code
 * will work seamlessly, regardless of the underlying platform.
 * 
 * This is **The Grand Unified DTO, Evolved**. It no longer guesses. It KNOWS.
 * By integrating with Laravel's service container and a request-scoped RenderContext,
 * it achieves unparalleled accuracy and architectural purity. It speaks Telegram,
 * Rubika, and Bale fluently, relying on a single source of truth for platform identity.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
readonly class UniversalInboundUpdate implements Arrayable
{
    //region [ B.C. Layer: RubikaInboundPayload Public API ]
    /*
    |--------------------------------------------------------------------------
    | Backward Compatibility Layer 📜
    |--------------------------------------------------------------------------
    | These properties mirror the EXACT public API of the original RubikaInboundPayload.
    | They are intelligently populated from Rubika, Telegram, or Bale data,
    | ensuring that legacy code continues to function without any changes.
    */
    public string $source;              // 'update', 'inline_message', 'inline', 'polling'
    public string $type;                // 'TextMessage', 'NewMessage', 'Event', etc.
    public ?string $chatId;             // object_guid / The arena (Object GUID)
    public ?string $messageId;          // message_id / The sacred ID
    public ?string $text;               // The Actual Content
    public ?string $senderId;           // Who triggered this? Who User sent it?
    public ?string $senderType;         // Type of Chat Where triggered Krubot. [private, group, supergroup, channel, null]
    public ?int $timestamp;             // When? Timestamp

    /**
     * ✨ NEW: Normalized chat type — always Telegram-compatible.
     * Telegram/Bale: 'private' | 'group' | 'supergroup' | 'channel'
     * Rubika: mapped from User/Bot/Group/Channel → private/group/channel
     * Website/Mini-App/CLI: whatever the auth context provides
    */
    public ?string $chatType;   // 'private' | 'group' | 'supergroup' | 'channel' | null

    /**
     * @var array{data: string, button_text?: string, _raw?: array}|null
    */
    public ?array $webAppData;          // ✨ NEW WEB_TOXIC PROP... The Optional Normalized Web App data. Guaranteed to be consistent.
    public array $effectiveData;        // The actual 'new_message' or 'inline' block (Cleaned)
    public array $auxData;              // Extra meta data
    //endregion

    /**
     * @var string The detected platform: 'telegram', 'rubika', 'bale', or 'unknown'
    */
    public string $platform;

    /**
     * @var object|null A container for the rich, structured, platform-specific payload.
     * For Telegram/Bale, this will hold a structure of nested standard objects (`stdClass`).
    */
    public ?object $essence;
    
    /**
     * @var array The original, untouched, raw payload for debugging or legacy access.
    */
    public array $coreData;

    /**
     * The Grand Constructor. Kept private to enforce factory method usage.
    */
    private function __construct(array $properties)
    {
        // 🛡 هر readonly باید initialized باشد
        if (!array_key_exists('senderType', $properties)) {
            $properties['senderType'] = null;
        }
        if (!array_key_exists('chatType', $properties)) {
            $properties['chatType'] = null;
        }

        foreach ($properties as $key => $value) {
            $this->{$key} = $value;
        }
    }

    /**
     * The Universal Alchemist Method ⚗️ (Improved with Precognition)
     * Transmutes raw JSON from ANY supported platform into pure, ordered Gold.
     * This is the single entry point for creating a UniversalInboundUpdate instance.
     *
     * It uses a precise, hierarchical strategy to determine the platform:
     * 1. **Forced Hint (`$platformHint`):** Highest priority. Ideal for testing and specific overrides.
     * 2. **RenderAura from Container:** She is The primary, most reliable source in a live application.
     * 3. **Fallback:** If all else fails, it creates a safe, 'unknown' DTO.
     *
     * @param array $payload The raw request body from any platform's webhook.
     * @param string|null $platformHint An optional, high-priority hint to force a specific platform mapper.
     * @return self
    */
    public static function forge(array $payload, ?string $platformHint = null): self
    {
        // Step 1: Determine the platform string using the hierarchical strategy.
        $platformName = $platformHint; // Priority 1: The explicit hint.

        if ($platformName === null) {
            // Priority 2: Ask the Laravel service container for the RenderContext.
            $platform = app(RenderAura::class)->platform;
            // RenderAura always holds a Smart-Platform object; we need its string value.
            $platformName = (string) $platform;
        }
        
        // Step 2: Dispatch the payload to the correct, specialized mapper.
        return match ($platformName) {
            'telegram' => self::mapFromTelegram($payload),
            'bale'     => self::mapFromBale($payload),
            'rubika'   => self::mapFromRubika($payload),
            default    => self::mapFromFallback($payload, $platformName ?? 'unknown'),
        };
    }
    
    //region [ Platform-Specific Mappers ]

    /**
     * Maps a Telegram payload to the Universal DTO structure.
     *
     * @param array $payload The raw Telegram update payload.
     * @return self
    */
    private static function mapFromTelegram(array $payload): self
    {
        return self::mapFromTelegramCompatiblePlatform($payload, 'telegram');
    }

    /**
     * Maps a Bale payload to the Universal DTO structure.
     *
     * @param array $payload The raw Bale update payload.
     * @return self
    */
    private static function mapFromBale(array $payload): self
    {
        // Bale's API is a mirror of Telegram's, so we reuse the same robust mapping logic.
        return self::mapFromTelegramCompatiblePlatform($payload, 'bale');
    }

    /**
     * A generic mapper for Telegram-like platforms (Telegram, Bale).
     * This DRYs up the code significantly.
     *
     * @param array $payload The raw update payload.
     * @param string $platformName The name of the platform ('telegram' or 'bale').
     * @return self
    */
    private static function mapFromTelegramCompatiblePlatform(array $payload, string $platformName): self
    {
        // ── ۱. کل payload را یکجا cast کن — تمام signal ها اتوماتیک پشتیبانی می‌شوند ──
        // Signal::detectEnvelope روی این object کار می‌کند و هر کلید جدیدی
        // که Telegram اضافه کند، بدون تغییر کد اینجا دیده می‌شود.
        $essence = (object) array_map(
            static fn($v) => ( is_array($v) ? (object) $v : $v ),
            $payload
        );

        // نوع صریح (event_type/update_type/type)
        // مقدم بر استنباط از message presence
        // چرا: payload های event محور (مثل Webhook های روبیکا یا Event-only updates)
        //       «message» ندارند، اما event_type='StartedBot' دارند. اگر message presence
        //       اول چک شود، type='message' میشود و تمام Equals('StartedBot')ها fail.
        //       نکته: '' (رشته خالی) را نادیده می‌گیریم تا تست _UpdateTypeIs('') سالم بماند.
        $explicitType = $payload['event_type']
            ?? $payload['eventType']
            ?? $payload['update_type']
            ?? $payload['type']
            ?? null;

        if ($explicitType !== null && $explicitType !== '') {
            $updateType = (string) $explicitType;
        } elseif (isset($payload['message'])) {          // fast path: اکثریت ترافیک
            $updateType = 'message';
        } else {
            $updateType = 'unknown';
            foreach ($payload as $key => $value) {
                // Determine the high-level update type via Signal::isEnvelopeFrequency() (matcher for Signal::ENVELOPE_FREQUENCIES array)
                if ($key !== 'update_id' && $value !== null && ($key === 'poll' || Signal::isEnvelopeFrequency($key))) {
                    $updateType = $key;
                    break;
                }
            }
        }

        // ── ۳. effectiveData: داده‌ی اصلی این update در کدام بخش از آرایه ارسالی از سمت تلگرام/بله/... است؟؟؟ ──
        $effectiveData = isset($payload[$updateType]) && is_array($payload[$updateType])
            ? $payload[$updateType]
            : [];

        // 4. Normalize data for the Backward Compatibility (B.C.) layer.
        // This ensures code written for Rubika can often work with Telegram/Bale/SPlus data.

        // ── فیلدهای normalized — با Laravel data_get(...) برای هر نوع update ──
        $chatId   = data_get($effectiveData, 'chat.id')
                ?? data_get($payload, 'callback_query.message.chat.id')
                ?? data_get($payload, 'chat_join_request.chat.id')
                ?? data_get($payload, 'my_chat_member.chat.id')
                ?? data_get($payload, 'chat_member.chat.id')
                ?? data_get($payload, 'chat_boost.chat.id')
                ?? null;

        // ✨ NEW: chatType — مستقیم از effectiveData.chat.type (hot path)
        $chatType = $effectiveData['chat']['type']
                ?? data_get($payload, 'callback_query.message.chat.type')
                ?? data_get($payload, 'chat_join_request.chat.type')
                ?? data_get($payload, 'my_chat_member.chat.type')
                ?? null;

        $senderId = data_get($effectiveData, 'from.id')
                ?? data_get($effectiveData, 'user.id')   // subscription, reaction, poll_answer
                ?? data_get($payload, 'callback_query.from.id')
                ?? data_get($payload, 'inline_query.from.id')
                ?? data_get($payload, 'chat_join_request.from.id')
                ?? data_get($payload, 'my_chat_member.from.id')
                ?? data_get($payload, 'chat_member.from.id')
                ?? null;

        // ✨ NEW: senderType — peak perf resolution، صفر data_get در hot path
        $senderType = self::resolveTelegramSenderType($effectiveData, $payload);

        $messageId = $effectiveData['message_id']
                ?? data_get($payload, 'callback_query.message.message_id')
                ?? null;

        $text = match ($updateType) {
            'callback_query', 'widget_query', 'shared_widget_query' => $effectiveData['data'] ?? null,
            'inline_query' => $effectiveData['query'] ?? null,
            default        => $effectiveData['text'] ?? null,
        };

        $timestamp = $effectiveData['date']
                ?? data_get($payload, 'callback_query.message.date')
                ?? time();

        $effectiveMessage = isset($payload['message']) ? (object)$payload['message'] : null;
        $webAppData = static::normalizeWebAppData($effectiveMessage);

        return new self([
            'platform'      => $platformName,  // Set the dynamic-platform.
            'essence'       => $essence,       // ← کل payload — هیچ چیز گم نمی‌شود
            'coreData'      => $payload,

            // Populate the Rubika B.C. Layer from Telegram/Bale data
            'source'        => 'webhook', // TG/Bale/SPlus are always webhook-based.
            'type'          => $updateType,
            'chatId'        => $chatId   ? (string)$chatId   : null,
            'chatType'      => $chatType,
            'messageId'     => $messageId ? (string)$messageId : null,
            'text'          => $text,
            'senderId'      => $senderId  ? (string)$senderId  : null,
            'senderType'    => $senderType,
            'timestamp'     => $timestamp,
            'webAppData'    => $webAppData,
            'effectiveData' => $effectiveData,
            'auxData'       => self::auxExtras($effectiveData, $updateType) + [
                'is_edited'          => in_array($updateType, ['edited_message', 'edited_channel_post'], true),
                'callback_query_id'  => data_get($payload, 'callback_query.id', null),
                'button_id'          => data_get($payload, 'callback_query.data', null),
            ],
        ]);
    }

    /** فقط کلیدهای موجود اضافه می‌شوند؛ با ?? null بخوانید */
    private static function auxExtras(array $data, string $type): array
    {
        if ($type === 'message' && !isset($data['ephemeral_message_id']) && !isset($data['guest_query_id'])) {
            return [];
        }

        $widget = $type === 'widget_query' || $type === 'shared_widget_query';

        return array_filter([
            'inline_message_id'     => $data['inline_message_id'] ?? null,
            'ephemeral_message_id'  => $data['ephemeral_message_id'] ?? $data['message']['ephemeral_message_id'] ?? null,
            'join_request_query_id' => $data['query_id'] ?? null,
            'guest_query_id'        => $data['guest_query_id'] ?? null,
            'widget_query_id'       => $widget ? ($data['id'] ?? null) : null,
            'widget_query_type'     => $widget ? ($data['type']['type'] ?? null) : null,
            'widget_id'             => $data['widget_id'] ?? null,
            'draft_id'              => $data['draft_id'] ?? null,
            'subscription_state'    => $type === 'subscription' ? ($data['state'] ?? null) : null,
        ], static fn ($v) => $v !== null);
    }

    /**
     * 🐉 rubikaChatTypeToTelegram — نگاشت ChatTypeEnum روبیکا به Telegram Chat.type
     *
     * Rubika official: User | Bot | Group | Channel
     * Telegram official: private | group | supergroup | channel
     *
     * - User / Bot  → private
     * - Channel     → channel
     * - Group       → group
     * - Supergroup  → supergroup (defensive؛ روبیکا فعلاً ندارد)
     * - unknown     → null
    */
    private static function rubikaChatTypeToTelegram(?string $chatType): ?string
    {
        
        return match ($chatType) {
            'User', 'Bot' => 'private',
            'Channel'     => 'channel',
            'Group'       => 'group',
            'Supergroup'  => 'supergroup',      // Future-proof — official RubikaAPI does not expose it yet
            default       => null,
        };
    }

    /**
     * 🐉 resolveRubikaSenderType — Peak-Perf (only 'user' | 'bot' | null)
     *
     * Rubika official: sender_type ∈ {'User', 'Bot'}
     * Output lowercase to match Telegram: 'user' | 'bot'
     *
     * ⚡ Zero strtolower on hot path — direct === via match hash table.
     * 🎯 Unknown values → null (honest; downstream should treat as anonymous).
    */
    private static function resolveRubikaSenderType(array $effectiveData, array $payload): ?string
    {
        $raw = $effectiveData['sender_type']
            ?? $payload['sender_type']
            ?? null;

        return match ($raw) {
            'User' => 'user',
            'Bot'  => 'bot',
            default => null,
        };
    }

    /**
     * 🐉 resolveTelegramSenderType — Peak-Perf (only 'user' | 'bot' | null)
     *
     * 🔥 Hot path: `from` covers ~90% of Telegram traffic.
     * ⚡ `empty($x['is_bot'])` = single ISSET_ISEMPTY_DIM opcode —
     *    faster than `($x['is_bot'] ?? false)` which emits an extra FETCH_DIM_R_QUIET.
     *
     * Strategy (ordered by likelihood & cheapness):
     *   1. effectiveData.from      → user vs bot via is_bot       [90% traffic]
     *   2. type of ['sender_chat']
     *   3. effectiveData.user      → poll_answer / message_reaction
     *   4. payload.callback_query.from → defensive nested
     *   5. effectiveData.sender_chat   → anonymous admin → 'user'
     *   6. null
    */
    private static function resolveTelegramSenderType(array $effectiveData, array $payload): ?string
    {
        // 1. Hot path — from
        // Priority 1: from (message, callback_query, inline_query, chosen_inline_result, chat_join_request, my_chat_member, chat_member) — HOT PATH
        if (isset($effectiveData['from'])) {
            return empty($effectiveData['from']['is_bot']) ? 'user' : 'bot';
        }

        // Priority 2: sender_chat (channel post, anonymous admin, group-as-sender)
        if (\is_string($effectiveData['sender_chat']['type'] ?? null)) {
            $type = \strtolower($effectiveData['sender_chat']['type']);
            if($type !== '' && \in_array($type, ['user', 'bot']))
                return $type;
        }

        // 3. user (poll_answer, message_reaction, subscription, ...)
        if (isset($effectiveData['user'])) {
            return empty($effectiveData['user']['is_bot']) ? 'user' : 'bot';
        }

        // 4. Defensive: nested callback_query (if updateType detection missed)
        if (isset($payload['callback_query']['from'])) {
            return empty($payload['callback_query']['from']['is_bot']) ? 'user' : 'bot';
        }

        // 5. Anonymous admin — sender_chat without from → human behind the chat
        if (isset($effectiveData['sender_chat'])) {
            return 'user';
        }

        return null;
    }

    /**
     * 🐉 resolveTelegramChatType — Peak-Perf (Telegram/Bale chat.type)
     * Hot path: effectiveData.chat.type
    */
    private static function resolveTelegramChatType(array $effectiveData, array $payload): ?string
    {
        if (isset($effectiveData['chat']['type'])) {
            return $effectiveData['chat']['type'];
        }
        if (isset($payload['callback_query']['message']['chat']['type'])) {
            return $payload['callback_query']['message']['chat']['type'];
        }
        if (isset($payload['chat_join_request']['chat']['type'])) {
            return $payload['chat_join_request']['chat']['type'];
        }
        if (isset($payload['my_chat_member']['chat']['type'])) {
            return $payload['my_chat_member']['chat']['type'];
        }
        if (isset($payload['chat_member']['chat']['type'])) {
            return $payload['chat_member']['chat']['type'];
        }
        if (isset($payload['chat_boost']['chat']['type'])) {
            return $payload['chat_boost']['chat']['type'];
        }
        return null;
    }

    /**
     * Maps a Rubika payload to the Universal DTO structure.
     * This logic is 100% UNTOUCHED from the original to guarantee absolute backward compatibility.
     *
     * @param array $payload The raw Rubika update payload.
     * @return self
    */
    private static function mapFromRubika(array $payload): self
    {
        // 1. Detect Source Strategy using match (PHP 8.0+) - Fast & Toxic
        // This is the original, battle-tested Rubika mapping strategy.
        $strategy = match (true) {
            isset($payload['update'])         => 'update',
            isset($payload['inline_message']) => 'inline',
            isset($payload['data']['updates']) => 'polling_wrapper',
            default                           => 'unknown',
        };

        // 2. Extract Core Data based on strategy
        $properties = self::getRubikaMappedProperties($payload, $strategy);

        // Inject the universal properties.
        $properties['platform'] = 'rubika';
        $properties['essence'] = null; // Rubika doesn't have a rich, object-based payload like Telegram.

        return new self($properties);
    }

    /**
     * Maps a completely unknown or unidentifiable payload.
     *
     * @param array $payload The raw, unidentified payload.
     * @param string $assumedPlatform The platform name we attempted to use.
     * @return self
    */
    private static function mapFromFallback(array $payload, string $assumedPlatform = 'unknown'): self
    {
        AmethystMatrix::warning('UniversalInboundUpdate: Could not map payload for assumed platform.', [
            'assumed_platform' => $assumedPlatform,
            'payload_keys'     => array_keys($payload),
        ]);

        // ── ۱. senderType: trusted external first (Website / MiniApps / CLI) ──
        $senderType = match (strtolower((string) ($payload['sender_type'] ?? $payload['senderType'] ?? ''))) {
            ''                                               => null,
            'bot', 'system', 'cron', 'service', 'automated' => 'bot',
            default                                         => 'user',
        };

        // ── ۲. senderType: Telegram/Bale salvage ──
        if ($senderType === null) {
            // ارجاع به مپ‌کنندهٔ اصلی تا منطق در یک جا بماند — DRY، بدون کپی
            // فقط اگر envelope تلگرامی قابل تشخیص بود، resolve را صدا بزن
            $tgData = $payload['message']
                ?? $payload['edited_message']
                ?? $payload['channel_post']
                ?? $payload['edited_channel_post']
                ?? $payload['callback_query']
                ?? $payload['inline_query']
                ?? null;

            if (\is_array($tgData)) {
                $senderType = self::resolveTelegramSenderType($tgData, $payload);
            }
        }

        // ── ۳. senderType: Rubika salvage ──
        if ($senderType === null) {
            $rbData = $payload['new_message']
                ?? $payload['update']['new_message']
                ?? $payload['inline_message']
                ?? $payload;

            if (\is_array($rbData)) {
                $senderType = self::resolveRubikaSenderType($rbData, $payload);
            }
        }

        // ── ۴. chatType: first, check trusted externals ──
        $chatType = isset($payload['chat_type'])
            ? \strtolower((string) $payload['chat_type'])
            : (isset($payload['chatType']) ? \strtolower((string) $payload['chatType']) : null);

        if ($chatType !== null && !in_array($chatType, ['private', 'group', 'supergroup', 'channel'], true)) {
            $chatType = null;
        }

        // ── ۵. chatType: Telegram-shape salvage ──
        if ($chatType === null) {
            $tgData = $payload['message']
                ?? $payload['edited_message']
                ?? $payload['channel_post']
                ?? $payload['callback_query']
                ?? null;

            if (is_array($tgData)) {
                $chatType = self::resolveTelegramChatType($tgData, $payload);
            }
        }

        // ── ۶. chatType: Rubika salvage ──
        if ($chatType === null) {
            $rbData = $payload['new_message']
                ?? $payload['update']['new_message']
                ?? $payload['inline_message']
                ?? $payload;

            if (is_array($rbData)) {
                $chatType = self::resolveRubikaChatType($rbData, $payload);
            }
        }

        return new self([
            'platform'      => $assumedPlatform,
            'essence'       => null,
            'coreData'      => $payload,
            'source'        => 'unknown',
            'type'          => 'RawDump',
            'senderId'      => null,
            'senderType'    => $senderType,
            'chatId'        => null,
            'chatType'      => $chatType,
            'messageId'     => 'TEMP_' . Str::random(8), // A temporary ID for logging.
            'text'          => null,
            'timestamp'     => time(),
            'webAppData'    => static::normalizeWebAppData($payload), // <-- ✨ REFACTORED ✨
            'effectiveData' => $payload,
            'auxData'       => [],
        ]);
    }
    //endregion

    //region [ Merged Rubika-Specific Private Logic ]

    // These methods are a 1:1 copy from the original RubikaInboundPayload class,
    // now serving as internal helpers for the `mapFromRubika` method.
    private static function getRubikaMappedProperties(array $payload, string $strategy): array
    {
        // Extract Core Data based on strategy, using match (PHP 8.0+)
        return match ($strategy) {
            'update' => self::mapRubikaUpdate($payload['update']),
            'inline' => self::mapRubikaInline($payload['inline_message']),
            'polling_wrapper' => self::mapRubikaPollingWrapper($payload),
            default  => self::mapRubikaFallback($payload),
        };
    }

    private static function mapRubikaUpdate(array $data): array
    {
        // Typically: $data['new_message'] contains the real juice
        $msg = $data['new_message'] ?? [];

        // ✨ NORMALIZE WEB APP DATA AT THE SOURCE ✨.
        $normalizedWebData = static::normalizeWebAppData($msg);

        // ✨ NEW: chatType — از chat_type روبیکا به معادل تلگرام
        $chatType = self::rubikaChatTypeToTelegram(
            $msg['chat_type'] ?? $data['chat_type'] ?? null
        );
        
        return [
            'source'        => 'update',
            'type'          => $data['type'] ?? 'GenericUpdate',
            'messageId'     => $msg['message_id'] ?? $data['message_id'] ?? 'N/A',
            'chatId'        => $data['chat_id'] ?? $data['object_guid'] ?? null,
            'chatType'      => $chatType,
            'text'          => $msg['text'] ?? null,
            'senderId'      => $msg['sender_id'] ?? null,
            'senderType'    => $msg['sender_type'] ?? $data['sender_type'] ?? null,
            'timestamp'     => $msg['time'] ?? time(),
            'webAppData'    => $normalizedWebData, // <-- ✨ PASS NORMALIZED DATA
            'auxData'       => [
                'sender_type' => $msg['sender_type'] ?? null,
                'is_edited'   => $msg['is_edited'] ?? false,
                'button_id' => $msg['aux_data']['button_id'] ?? $data['aux_data']['button_id'] ?? null,
            ],
            'effectiveData' => $msg,        // Pass the inner message block for processing
            'coreData'    => $data        // Pass the wrapper for legacy access
        ];
    }
    
    private static function mapRubikaInline(array $data): array
    {
        return [
            'source'        => 'inline',                        // Or: 'inline_message'
            'type'          => 'InlineInteraction',
            'messageId'     => $data['message_id'] ?? 'N/A',
            'chatId'        => $data['chat_id'] ?? null,
            'chatType'      => self::rubikaChatTypeToTelegram($data['chat_type'] ?? null),
            'text'          => $data['text'] ?? null,           // Often the payload value
            'senderId'      => $data['sender_id'] ?? null,
            'senderType'    => $data['sender_type'] ?? null,
            'timestamp'     => time(),                          // Inline messages/events often lack timestamp
            'webAppData'    => static::normalizeWebAppData($data), // <-- ✨ REFACTORED ✨
            'auxData'       => [
                'sender_type' => $data['sender_type'] ?? null,
                'is_edited'   => $data['is_edited'] ?? false,
                'button_id'   => $data['aux_data']['button_id'] ?? null,
            ],
            'effectiveData' => $data,
            'coreData'    => $data
        ];
    }

    private static function mapRubikaPollingWrapper(array $payload): array
    {
        $first = $payload['data']['updates'][0] ?? null;

        if (!is_array($first)) {
            return self::mapRubikaFallback($payload);
        }
        if (isset($first['update']) && is_array($first['update'])) {
            return self::mapRubikaUpdate($first['update']);
        }
        if (isset($first['inline_message']) && is_array($first['inline_message'])) {
            return self::mapRubikaInline($first['inline_message']);
        }
        return self::mapRubikaFallback($first);
    }

    private static function mapRubikaFallback(array $data): array
    {
        // ✨ RESCUE: hint='rubika' است ولی payload تلگرامی است.
        // این حالت وقتی رخ می‌دهد که KIllusionist::withRealEncoding('rubika')
        // پلتفرم را عوض کند ولی RealityMirror همچنان envelope تلگرامی بسازد.
        // داده‌های کلیدی را از هر دو شکل استخراج می‌کنیم.
        $cb  = $data['callback_query'] ?? null;
        $msg = $data['message']        ?? null;

        $buttonId = $data['aux_data']['button_id']
            ?? $cb['data']
            ?? null;

        $text = $data['text']
            ?? $cb['data']
            ?? $msg['text']
            ?? null;

        $messageId = $data['message_id']
            ?? $cb['message']['message_id']
            ?? $msg['message_id']
            ?? 'TEMP_' . Str::random(8);

        // اگر shape تلگرامی callback را دیدیم، type معنادار بده
        $type = $data['type']
            ?? ($cb !== null ? 'CallbackQuery' : 'Unknown');

        $chatId = $data['object_guid']
            ?? $data['chat_id']
            ?? $cb['message']['chat']['id']
            ?? $msg['chat']['id']
            ?? null;

        $senderId = $data['sender_id']
            ?? $cb['from']['id']
            ?? $msg['from']['id']
            ?? null;

        // ✨ NEW: senderType — rubika اول، بعد telegram salvage
        $senderType = self::resolveRubikaSenderType($data, $data);
        if ($senderType === null) {
            // Rescue: telegram-shape salvage
            $tgShape = $msg ?? $cb ?? null;
            if (is_array($tgShape)) {
                $senderType = self::resolveTelegramSenderType($tgShape, $data);
            }
        }

        $chatType = self::rubikaChatTypeToTelegram(         // ✨ NEW: chatType — rubika اول، بعد telegram salvage
            $data['chat_type'] ?? $msg['chat_type'] ?? null
        );
        if ($chatType === null) {
            // Rescue: telegram-shape salvage
            $tgChatType = $msg['chat']['type']
                ?? $cb['message']['chat']['type']
                ?? $data['chat']['type']
                ?? null;
            if ($tgChatType !== null) {
                $chatType = $tgChatType;
            }
        }

        // Try to salvage whatever we can from a polling update or unknown blob
        return [
            'source'        => 'polling_or_unknown',
            'type'          => $type,
            'messageId'     => $messageId,
            'chatId'        => $chatId   !== null ? (string) $chatId   : null,
            'chatType'      => $chatType,
            'text'          => $text,
            'senderId'      => $senderId !== null ? (string) $senderId : null,
            'senderType'    => $senderType,
            'timestamp'     => $data['time'] ?? $cb['message']['date'] ?? time(),
            'webAppData'    => static::normalizeWebAppData($data), // <-- ✨ REFACTORED ✨
            'auxData'       => [
                'sender_type' => $data['sender_type'] ?? null,
                'is_edited'   => $data['is_edited']   ?? false,
                'button_id'   => $buttonId,
            ],
            'effectiveData' => $data,
            'coreData'      => $data,
        ];

        /*
        // Fallback / Unknown / Polling Raw
        // اگر از Polling دیتا میاد، اینجا میشه هندلش کرد یا یک آبجکت Null Object Pattern داد
        return new self(
            source:     'unknown',
            type:       'UnknownRawDump',
            chatId:     $data['object_guid'] ?? $data['chat_id'] ?? null,
            messageId:  $data['message_id'] ?? 'TEMP_' . Str::random(8),
            text:       $data['text'] ?? null,
            senderId:   $data['sender_id'] ?? null,
            time:       $data['time'] ?? time(),
            auxData:    [],
            coreData:   $data
        );
       */
    }
    //endregion

    //region [ Universal Public API & Helpers ]

    /**
     * ✨ NORMALIZE WEB APP DATA AT THE SOURCE ✨
     * 
     * Normalize and sanitize Web App data from any source structure (array or stdClass).
     * Performs a deep normalization to guarantee schema integrity with $O(1)$ time complexity.
     * This is the single source of truth for Web App data processing.
     *
     * @param mixed $sourceData The source containing 'web_app_data' or the raw node itself.
     * @return array{data: string, button_text: string|null, _raw: array}|null A standardized array or null.
    */
    private static function normalizeWebAppData(mixed $sourceData): ?array
    {
        if ($sourceData === null) {
            return null;
        }

        // Convert object to array for a unified internal processing interface
        $data = is_object($sourceData) ? (array) $sourceData : $sourceData;

        if (!is_array($data)) {
            return null;
        }

        // We look for the 'web_app_data' key in the message payload.
        // If it exists and is an array, we normalize it to our standard format.
        // This ensures any downstream consumer gets a clean, predictable structure.

        // Extract the nested node if we are operating on the parent message structure
        $webAppNode = $data['web_app_data'] ?? null;

        if ($webAppNode === null) {
            // Fallback: Check if the current context is already the web_app_data block
            if (isset($data['data'])) {
                $webAppNode = $data;
            } else {
                return null;
            }
        }

        // Shallow cast the nested node if it remains an instance of stdClass
        $normalized = is_object($webAppNode) ? (array) $webAppNode : $webAppNode;

        if (!is_array($normalized)) {
            return null;
        }

        // Normalize the data into our strict, predictable format.
        return [
            'data' => (string)($normalized['data'] ?? ''),
            'button_text' => isset($normalized['button_text']) ? (string)$normalized['button_text'] : null,
            '_raw' => $normalized,
        ];
    }

    /**
     * Generates a Unique, Cross-Platform Cache Key for Idempotency Signature.
     * This signature can be used to prevent processing the same update twice.
    */
    public function signature(): string
    {
        return match($this->platform) {
            'telegram', 'bale' => "{$this->platform}_update:{$this->essence?->update_id}",
            'rubika' => $this->getRubikaSignature(),
            default => "unknown_event:" . md5(json_encode($this->coreData)),
        };
    }
    
    /**
     * Generates a Rubika-specific signature.
    */
    private function getRubikaSignature(): string
    {
        // Fallback for events without ID, if messageId is missing (like typing updates)
        // Generate a payload Hash to get a unique-enough key for events.
        if (!$this->messageId || $this->messageId === 'N/A') {
            return 'rb_event:' . md5(json_encode($this->coreData));
        }
        return "rb_msg:{$this->source}:{$this->chatId}:{$this->messageId}";
    }
    
    /**
     * Checks if this is a valid, processable update, regardless of the platform.
    */
    public function isValid(): bool
    {
        //|0|// return $this->chatId && $this->messageId;

        // Ignore internal events or incomplete payloads
        return match($this->platform) {
            'telegram', 'bale' => $this->type !== 'unknown' && isset($this->essence?->update_id),
            'rubika' => $this->messageId !== 'N/A' && $this->chatId !== null,
            default => false,
        };
    }
    
    /**
     * Laravel Arrayable Implementation. Provides a unified summary for logging.
     * Useful for Logging/Debugging: AmethystMatrix::info('Payload', $dto->toArray());
    */
    public function toArray(): array
    {
        return [
            'platform' => $this->platform,
            'sig' => $this->signature(),
            'is_valid' => $this->isValid(),
            'type' => $this->type,
            'chat_id' => $this->chatId,
            'chat_type' => $this->chatType,
            'sender_id' => $this->senderId,
            'sender_type' => $this->senderType,
            'msg_id' => $this->messageId,
        ];
    }
    
    /**
     * ✨ HYPERDX OBSERVABILITY LAYER ✨
     * Exports a structured key-value array perfect for observability platforms like HyperDX.
    */
    public function toHyperDxAttributes(): array
    {
        return [
            'platform' => $this->platform,
            'update.signature' => $this->signature(),
            'update.is_valid' => $this->isValid(),
            'chat.id' => $this->chatId,
            'chat.type' => $this->chatType,
            'user.id' => $this->senderId,
            'user.type' => $this->senderType,
            'message.id' => $this->messageId,
            'message.type' => $this->type,
            'message.text_length' => isset($this->text) ? mb_strlen($this->text) : 0,
            'platform.source' => $this->source,
            'platform.is_edited' => $this->auxData['is_edited'] ?? false,
            'platform.has_webapp_data' => !empty($this->webAppData),
        ];
    }

    //endregion
}

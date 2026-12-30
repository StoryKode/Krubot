<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Sources;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\DTOs\UniversalInboundUpdate;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  CoreSources  —  RC.9+  Dumb Delegator Edition                   ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * هر سورس فقط یک پوسته‌ی نازک است که InvocationContext را می‌گیرد و به
 * متد هوشمند آن delegate می‌کند. هیچ منطق استخراجی اینجا نیست.
 *
 * قرارداد provider: پارامتر `InvocationContext $icx` تزریق می‌شود.
 * اگر تزریق نشد → $context['filter_context'] ?? $context['fc'] → ساخت
 * یک InvocationContext حداقلی از $update.
 * 
 * 
 * ── Registered sources ───────────────────────────────────────────
 *
 *   text          — the message text (string|null)
 *   message       — the Message/KMessage entity (object|null)
 *   value         — the primary running value (most recent ExtraInject
 *                   named 'value', or the update itself as fallback)
 *   data          — the shared ExtraInjects bag for this phase
 *   user          — the sender user entity (from heart->essence or senderId)
 *   senderId      — raw sender identifier string
 *   chatId        — raw chat identifier string
 *   platform      — the platform name string (e.g. 'rubika', 'telegram')
 *   updateType    — the update type string (e.g. 'NewMessage')
 *   auxData       — the aux_data array from the message
 *   heart         — the UniversalInboundUpdate DTO (KMessage->heart)
 *
 * ── camelCase rule ───────────────────────────────────────────────
 *
 *   Sources stay camelCase per the project DX convention:
 *     F::text()  F::senderId()  F::chatId()  F::updateType()
 *   … NOT PascalCase (that's for ops/calcs/routes).
 *
 * ── Boot ─────────────────────────────────────────────────────────
 *
 *   TitanFilter::deploySkill(CoreSources::class);   // once, at application boot
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class CoreSources
{

    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();
        $needsPersist = false;

        /**
         * text  →  string|null
         *
         * The message text from KMessage / Message.
         * Reading from both KrubiK DTOs and legacy RubikaBot\Message.
         *
         *   F::text()                 // source at chain root
         *   F::text()->equals('ping') // chain continues
         *   F::text()->str_lower()->starts_with('hello')
         * 
         * messageText() خودش getText() → مسیرهای صریح → read() را می‌زند.
        */
        $cortex->source('text', static fn (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?string => (
            InvocationContext::messageText($icx)
        ), pure: true, persist: false);

        /**
         * message  →  object|null
         *
         * The full message entity. In KrubiK this is KrubiK\DTOs\Message.
         * Downstream calcs / ops can then navigate: F::message()->text, ->heart, etc.
         *
         *   F::message()->DeepFind('forwarded_from')
         *   F::message()->selector(F::text()->starts_with('/'))
        */
        $cortex->source('message', static fn (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): mixed => (
            $icx->message
                ?? $icx->hunt('message')
                ?? $update
        ), pure: true, persist: $needsPersist);

        /**
         * value  →  mixed   [Very Important!]
         *
         * The "primary value" for this filter invocation — the most recently
         * produced value from ExtraInjects named 'value', or the update itself
         * as a fallback.
         *
         * Use this when you want a filter to operate on whatever the preceding
         * phase produced, rather than a named property.
         *
         *   F::value()->between(1, 100)
         *   F::value()->is_not_empty()
         *   F::value()->and(F::value()->divisible_by(5))
         * 
         * value یک property روی icx است؛ resolve() هم به‌عنوان لایه‌ی دوم.
        */
        $cortex->source('value', static fn (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): mixed => (
            $icx->value
                ?? $icx->hunt('value')
                ?? $icx->rawUpdate
                ?? $icx->update
                ?? $update
        ), pure: true, persist: $needsPersist);

        /**
         * data  →  array   (the shared ExtraInjects bag)
         *
         * Refers to ALL shared named values accumulated during this filter phase
         * (ExtraInjects merged into the context).  Think of it as the "ambient
         * context object" available to every filter in the current AND-chain.
         *
         *   F::data()->is_array_val()
         *   F::data()->item('user_id')
        */
        $cortex->source('data', static fn (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): array => (
            $icx->runtimeContext
                ?: ($context['extra_injects'] ?? [])
                ?: $icx->injected
                ?: $context
        ), pure: true, persist: $needsPersist);

        // ── user ─────────────────────────────────────────────────────────
        // resolve('user')  → cascade: injected → update → message → bot → aura
        // برای پلتفرم‌های غیر روبیکا، essence.message.from ممکن است در resolve
        // نیاید؛ یک fallback نازک نگه می‌داریم.
        /**
         * user  →  object|array|null
         *
         * The sender "user" entity.  Resolves from (in priority order):
         *   1. ExtraInject named 'user'
         *   2. Telegram/Bale: $update->message->from
         *   3. KMessage->heart->senderId (as a raw ID — no full object)
         *   4. null
         *
         *   F::user()->age->between(18, 65)
         *   F::user()->tags->first()->equals('vip')
        */
        $cortex->source('user', static function (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): mixed {
            // 1) تزریق صریح
            if (isset($icx->injected['user'])) {
                return $icx->injected['user'];
            }

            // 2) cascade resolve
            $resolved = $icx->hunt('user');
            if ($resolved !== null) {
                return $resolved;
            }

            // 3) fallback essence (Telegram/Bale)
            $heart = $icx->message?->heart ?? $icx->update;
            if ($heart instanceof UniversalInboundUpdate) {
                if ($heart->platform !== 'rubika') {
                    $from = $heart->essence?->message?->from
                        ?? $heart->essence?->callback_query?->from
                        ?? null;
                    if ($from !== null) {
                        return $from;
                    }
                }
                // Rubika: only senderId available
                if ($heart->senderId !== null) {
                    return ['id' => $heart->senderId];
                }
            }

            return null;
        }, pure: true, persist: $needsPersist);

        /**
         * senderId  →  string|null
         *
         *   F::senderId()->among(['1001', '9999'])
         *   F::senderId()->equals('42')
         *
         * getSenderId() → resolve('senderId') → update->senderId() (O(1)).
        */
        $cortex->source('senderId', static function (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?string {
            $v = $icx->getSenderId();
            return $v !== null ? (string) $v : null;

            if ($v !== null) {
                return (string) $v;
            }

            $v = InvocationContext::senderId($update, $context);
            return $v !== null ? (string) $v : null;
        }, pure: true, persist: $needsPersist);

        /**
         * chatId  →  string|null
         *
         *   F::chatId()->equals('b0_admin')
         *   F::chatId()->starts_with('b0')
        */
        $cortex->source('chatId', static function (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?string {
            $v = $icx->getChatId();
            return $v !== null ? (string) $v : null;

            if ($v !== null) {
                return (string) $v;
            }

            $v = InvocationContext::chatId($update, $context);
            return $v !== null ? (string) $v : null;
        }, pure: true, persist: $needsPersist);

        /**
         * platform  →  string|null   (e.g. 'rubika', 'telegram', 'bale')
         *
         *   F::platform()->equals('telegram')
         *   F::platform()->among(['telegram', 'bale'])
         * 
         *  platform($icx) تمام مسیرها + enumString را خودش می‌زند.
        */
        $cortex->source('platform', static fn (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?string => (
            InvocationContext::platform($icx)
        ), pure: true, persist: $needsPersist);

        /**
         * updateType  →  string|null   (e.g. 'NewMessage', 'message', 'callback_query')
         *
         *   F::updateType()->equals('NewMessage')
         *   F::updateType()->in_list(['message', 'edited_message'])
         *
         *  resolve('type') → update->type() (کلید هسته‌ای، O(1)).
        */
        $cortex->source('updateType', static fn (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?string => (
            InvocationContext::enumString(
                $icx->hunt('type') ?? $icx->hunt('updateType')
            )
        ), pure: true, persist: $needsPersist);

        /**
         * auxData  →  array|null
         *
         *   F::auxData()->item_exists('button_id')
         *   F::auxData()->item('button_id')->equals('confirm')
         * 
         * resolve('auxData') → data_get($update, 'auxData') روی DTO.
        */
        $cortex->source('auxData', static function (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?array {
            $val = $icx->hunt('auxData') ?? $icx->hunt('aux_data');
            return is_array($val) && $val !== [] ? $val : null;
        }, pure: true, persist: $needsPersist);

        /**
         * heart  →  UniversalInboundUpdate|null
         *
         * The raw DTO — useful for deep inspection.
         *
         *   F::heart()->find_key_exists('web_app_data')
         * 
         * heart روی DTO است نه update؛ پس resolve() مناسب نیست و مستقیم
         * فلذا از message->heart یا خود update استفاده می‌کنیم.
        */
        $cortex->source('heart', static function (
            mixed $update,
            array $context = [],
            InvocationContext $icx,
        ): ?UniversalInboundUpdate {
            if ($icx->message?->heart instanceof UniversalInboundUpdate) {
                return $icx->message->heart;
            }
            if ($icx->update instanceof UniversalInboundUpdate) {
                return $icx->update;
            }

            return $update instanceof UniversalInboundUpdate ? $update : null;
        }, pure: true, persist: $needsPersist);
    }
}
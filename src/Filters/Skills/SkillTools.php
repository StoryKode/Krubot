<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills;

use KrubiK\Helpers\JackPoint;
use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\DTOs\Message;
use KrubiK\Krubot;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Filters\Core\{FBrain, FCortex};
use ArrayAccess;
use Throwable;

/**
 * SkillTools — RC.9+ DSL utilities.
 *
 * DI invariant: SkillTools depends on InvocationContext + DTOs.
 * It NEVER duplicates data primitives — every `get`/`first`/`string`/`snake`
 * call goes to InvocationContext directly.  What lives here is DSL-specific:
 *
 *   • Filter registration (source/transmute/examine/provisioner)
 *   • Canonical DTO resolution from raw mixed input (canonicalUpdate)
 *   • Message body/discriminant (messageBody / messagePart)
 *   • Field accessors accepting mixed input (messageId/chatId/…)
 *   • Inline payload helpers (inlineMessagePart / inlineValue)
 *   • findKey API (findKeyValue / updateValue)
 *   • DSL utilities (flatten / regexPattern / mimeCheck / parseGoFloat)
 *   • Deep search (deepFind / deepFindOrNull / deepSearch)
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class SkillTools
{
    private const ROOT_LIMIT = 32;

    public const NOT_FOUND = "\0__TF_NF__\0";

    // ═══ Registration ═══════════════════════════════════════════════

    public static function source(string $name, callable $resolver, bool $pure = true, ?bool $persist = null, ?FCortex $cortex = null): void
    {
        ($cortex ?? JackPoint::F())->source($name, $resolver, replace: true, pure: $pure, persist: $persist);
    }

    public static function transmute(string $name, callable $handler, bool $pure = true, ?FCortex $cortex = null): void
    {
        if (!FBrain::hasMutation($name)) {
            ($cortex ?? JackPoint::F())->mutator($name, $handler, pure: $pure);
        }
    }

    public static function examine(string $name, callable $handler, bool $pure = true, ?FCortex $cortex = null): void
    {
        if (!FBrain::hasExaminer($name)) {
            ($cortex ?? JackPoint::F())->examine($name, $handler, pure: $pure);
        }
    }

    public static function provisioner(string $name, callable $factory, ?FCortex $cortex = null): void
    {
        if (!FBrain::hasProvisioner($name)) {
            ($cortex ?? JackPoint::F())->def($name, $factory);
        }
    }

    // ═══ Canonical DTO resolution (DSL boundary) ════════════════════

    /**
     * Resolve the authoritative UniversalInboundUpdate from any input shape.
     * Priority: DTO → InvocationContext → Message->heart → context['fc'] → context[message|update|event].
    */
    public static function canonicalUpdate(mixed $update, array $context = []): ?UniversalInboundUpdate
    {
        if (\is_array($update) && !\array_is_list($update)) return UniversalInboundUpdate::forge($update, 'telegram');
        if ($update instanceof UniversalInboundUpdate) return $update;
        if ($update instanceof InvocationContext) return $update->update;
        if ($update instanceof Message && $update->heart instanceof UniversalInboundUpdate) {
            return $update->heart;
        }

        $fc = $context['filter_context'] ?? $context['fc'] ?? null;
        if ($fc instanceof InvocationContext) return $fc->update;

        foreach (['message', 'update', 'event'] as $key) {
            $candidate = $context[$key] ?? null;
            if ($candidate instanceof UniversalInboundUpdate) return $candidate;
            if ($candidate instanceof Message && $candidate->heart instanceof UniversalInboundUpdate) {
                return $candidate->heart;
            }
        }

        return null;
    }

    /** Thin wrapper for legacy callers — returns the raw input if canonical fails. */
    public static function rootUpdate(mixed $update, array $context = []): mixed
    {
        return self::canonicalUpdate($update, $context) ?? $update;
    }

    /**
     * Coerce an InvocationContext (or any context object) to its underlying
     * data array. Sources must be resilient to the calling convention of
     * MagicFilter::resolve(): sometimes the DTO arrives directly, sometimes
     * it lives inside an InvocationContext's ->data / ->toArray().
    */
    public static function unwrapContext(mixed $candidate): mixed
    {
        if ($candidate === null
            || is_array($candidate)
            || $candidate instanceof UniversalInboundUpdate) {
            return $candidate;
        }

        if (!is_object($candidate)) {
            return $candidate;
        }

        // ✨ InvocationContext: pull the underlying payload ✨
        if ($candidate instanceof InvocationContext) {
            return $candidate->rawUpdate
                ?? $candidate->value
                ?? $candidate->runtimeContext
                ?? $candidate->injected
                ?? $candidate;
        }

        if (method_exists($candidate, 'toArray')) {
            $arr = $candidate->toArray();
            if (is_array($arr) && $arr !== []) { return $arr; }
        }

        // ArrayAccess bag (e.g. Illuminate\Support\Collection or custom)
        if ($candidate instanceof ArrayAccess) {
            try {
                $out = [];
                foreach (['message', 'event', 'update', 'heart', 'filter_context', 'fc', 'extra_injects', 'bot', 'user'] as $k) {
                    if ($candidate->offsetExists($k)) {
                        $out[$k] = $candidate[$k];
                    }
                }
                if ($out !== []) { return $out; }
            } catch (Throwable) { /* fall through */ }
        }

        foreach (['data', 'bag', 'attributes', 'attributesBag'] as $prop) {
            if (property_exists($candidate, $prop)) {
                $v = $candidate->{$prop} ?? null;
                if (is_array($v) && $v !== []) { return $v; }
            }
        }

        // Last resort: object itself — sources may still read properties from it
        return $candidate;
    }

    /**
     * Return the reachable update/message graph in priority order.
     *
     * @return list<mixed>
     */
    public static function roots(mixed $update, array $context = []): array /// UniversalInboundUpdate|Update|array|null
    {
        $update = self::unwrapContext($update);                       // ← NEW
        $filterContext = self::unwrapContext(
            $context['filter_context'] ?? $context['fc'] ?? null      // ← NEW
        );
        $extra = self::unwrapContext($context['extra_injects'] ?? null); // ← NEW

        $seeds = [
            self::rootUpdate($update, $context),
            $update,
            InvocationContext::get($filterContext, 'update'),
            InvocationContext::get($filterContext, 'message'),
            $context['message'] ?? null,
            $context['event'] ?? null,
            InvocationContext::get($extra, 'event'),
            InvocationContext::get($extra, 'message'),
            InvocationContext::get($extra, 'update'),
        ];

        $roots = [];
        $seenObjects = [];
        $seenArrays = [];

        for ($i = 0, $count = count($seeds); $i < $count && count($roots) < self::ROOT_LIMIT; $i++) {
            $item = $seeds[$i];
            if (!is_array($item) && !is_object($item)) {
                continue;
            }

            if (is_object($item)) {
                $id = \spl_object_id($item);
                if (isset($seenObjects[$id])) {
                    continue;
                }
                $seenObjects[$id] = true;
            } else {
                // Arrays are value types; only suppress repeated identical seed slots,
                // not equal payloads that may represent distinct nested envelopes.
                $id = array_key_exists('__pr_root_id', $item) ? (string) $item['__pr_root_id'] : null;
                if ($id !== null && isset($seenArrays[$id])) {
                    continue;
                }
                if ($id !== null) {
                    $seenArrays[$id] = true;
                }
            }

            $roots[] = $item;
            foreach (['heart', 'essence', 'message', 'newMessage', 'new_message', 'updatedMessage', 'updated_message', 'effectiveData', 'coreData', 'update', 'event'] as $key) {
                $nested = InvocationContext::get($item, $key);
                if (is_array($nested) || is_object($nested)) {
                    $seeds[] = $nested;
                    $count++;
                }
            }
        }

        return $roots;
    }

    // ═══ Message Body ═══════════════════════════════════════════════    

    /** Candidate message-bearing roots, prioritizing the message payload. */
    public static function messageRoots(mixed $update, array $context = []): array
    {
        $roots = [];
        $new = self::messagePart($update, $context, false);
        $edited = self::messagePart($update, $context, true);
        if ($new !== null) {
            $roots[] = $new;
        }
        if ($edited !== null) {
            $roots[] = $edited;
        }
        foreach (self::roots($update, $context) as $root) {
            $roots[] = $root;
        }
        return $roots;
    }

    public static function messageBody(mixed $update, array $context = []): ?array
    {
        $u = self::canonicalUpdate($update, $context);
        $body = $u?->effectiveData;
        return is_array($body) && $body !== [] ? $body : null;
    }

    /** @param bool $updated  false → new message, true → edited message */
    public static function messagePart(mixed $update, array $context = [], bool $updated = false): mixed
    {
        $u = self::canonicalUpdate($update, $context);
        if ($u === null) return null;

        $isEdited = (bool) ($u->auxData['is_edited'] ?? false);
        if ($updated !== $isEdited) return null;

        $body = $u->effectiveData;
        return is_array($body) && $body !== [] ? $body : null;
    }

    // ═══ Field Accessors (DSL-friendly, mixed input) ════════════════

    public static function messageId(mixed $update, array $context = []): ?string
    {
        return self::canonicalUpdate($update, $context)?->messageId;
    }

    public static function chatId(mixed $update, array $context = []): string|int|null
    {
        return InvocationContext::chatId($update, $context);
    }

    public static function senderId(mixed $update, array $context = []): string|int|null
    {
        return InvocationContext::senderId($update, $context);
    }

    public static function updateType(mixed $update, array $context = []): ?string
    {
        return self::canonicalUpdate($update, $context)?->type;
    }

    public static function platform(mixed $update, array $context = []): ?string
    {
        $u = self::canonicalUpdate($update, $context);
        $message = $context['message'] ?? null;
        $bot = $context['bot'] ?? null;
        return InvocationContext::platformCore(
            $u,
            $message instanceof Message ? $message : null,
            $bot instanceof Krubot ? $bot : null,
        );
    }

    public static function text(mixed $update, array $context = []): ?string
    {
        return InvocationContext::messageTextCore(
            self::canonicalUpdate($update, $context),
            ($context['message'] ?? null) instanceof Message ? $context['message'] : null,
        );
    }

    public static function isEdited(mixed $update, array $context = []): bool
    {
        return (bool) (self::canonicalUpdate($update, $context)?->auxData['is_edited'] ?? false);
    }

    // ═══ Inline Messages (Rubika source === 'inline') ═══════════════

    public static function inlineMessagePart(mixed $update, array $context = []): mixed
    {
        $u = self::canonicalUpdate($update, $context);
        if ($u === null) return null;
        return $u->source === 'inline' ? ($u->effectiveData ?: null) : null;
    }

    public static function inlineValue(mixed $update, array $context, string ...$paths): mixed
    {
        $inline = self::inlineMessagePart($update, $context);
        return $inline !== null ? InvocationContext::first($inline, ...$paths) : null;
    }

    // ═══ Type Discriminants ═════════════════════════════════════════

    public static function isNewType(?string $type): bool
    {
        return $type !== null && in_array(strtolower($type), [
            'newmessage', 'new_message', 'message', 'channel_post', 'newchannelpost', 'updatetypenewmessage'
        ], true);

        return $type !== null && (strcasecmp($type, 'NewMessage') === 0 || strcasecmp($type, 'new_message') === 0 || strcasecmp($type, 'UpdateTypeNewMessage') === 0);
    }

    public static function isUpdatedType(?string $type): bool
    {
        return $type !== null && in_array(strtolower($type), [
            'updatedmessage', 'updated_message', 'edited_message',
            'edited_channel_post', 'editedmessage', 'editedchannelpost',
            'updatetypeupdatedmessage'
        ], true);

        return $type !== null && (
            strcasecmp($type, 'UpdatedMessage') === 0
            || strcasecmp($type, 'updated_message') === 0
            || strcasecmp($type, 'UpdateTypeUpdatedMessage') === 0
            || strcasecmp($type, 'edited_message') === 0
            || strcasecmp($type, 'edited_channel_post') === 0
            || strcasecmp($type, 'EditedMessage') === 0
            || strcasecmp($type, 'EditedChannelPost') === 0
        );
    }

    // ═══ Source Values ══════════════════════════════════════════════

    public static function sourceValue(string $name, mixed $update, array $context): mixed
    {
        $u = self::canonicalUpdate($update, $context);

        return match ($name) {
            'heart' => $u,
            'sender' => self::senderFromUpdate($u),
            'messageFile' => self::fileFromUpdate($u),
            'messageSticker' => InvocationContext::seekFor(self::messageBody($update, $context), 'sticker'),
            'messagePoll' => InvocationContext::seekFor(self::messageBody($update, $context), 'poll'),
            'metadataBlock' => InvocationContext::seekFor(self::messageBody($update, $context), 'metadata'),
            'auxData' => $u?->auxData,
            default => null,
        };
    }

    private static function senderFromUpdate(?UniversalInboundUpdate $u): mixed
    {
        if ($u === null) return null;
        return $u->essence?->callback_query?->from
            ?? $u->essence?->message?->from
            ?? ($u->senderId !== null ? ['id' => $u->senderId] : null);
    }

    private static function fileFromUpdate(?UniversalInboundUpdate $u): mixed
    {
        if ($u === null) return null;

        $body = $u->effectiveData;
        if(!is_array($body) || empty($body))
            $body = $u->coreData;

        if (!is_array($body) || $body === [])
            return null;

        $file = InvocationContext::first($body, 'file', 'document', 'media', 'message.file', 'message.document', 'message.media');
        if ($file !== null) return $file;
        return InvocationContext::first($body, 'file_name', 'file_id') !== null ? $body : null;
    }

    // ═══ Context Helpers ════════════════════════════════════════════

    public static function contextValue(array $context, string $key): mixed
    {
        if (array_key_exists($key, $context)) return $context[$key];
        $fc = $context['filter_context'] ?? $context['fc'] ?? null;
        if ($fc instanceof InvocationContext) return $fc->hunt($key);
        return null;
    }

    public static function isMessageEntity(mixed $value): bool
    {
        return $value instanceof Message
            || (is_object($value) && property_exists($value, 'heart'));
    }

    // ═══ Deep Search ════════════════════════════════════════════════

    public static function deepFind(mixed $node, string $key): mixed
    {
        if (is_array($node)) {
            if (array_key_exists($key, $node)) return $node[$key];
            foreach ($node as $child) {
                if (is_array($child) || is_object($child)) {
                    $r = self::deepFind($child, $key);
                    if ($r !== self::NOT_FOUND) return $r;
                }
            }
            return self::NOT_FOUND;
        }
        if (is_object($node)) {
            try {
                if (property_exists($node, $key)) return $node->{$key};
                if (isset($node->{$key})) return $node->{$key};
            } catch (Throwable) {}

            if ($node instanceof ArrayAccess) {
                try {
                    if ($node->offsetExists($key)) return $node->offsetGet($key);
                } catch (Throwable) {}
            }

            foreach ((array) $node as $child) {
                if (is_array($child) || is_object($child)) {
                    $r = self::deepFind($child, $key);
                    if ($r !== self::NOT_FOUND) return $r;
                }
            }
        }
        return self::NOT_FOUND;
    }

    public static function deepFindOrNull(mixed $node, string $key): mixed
    {
        $res = self::deepFind($node, $key);
        return $res === self::NOT_FOUND ? null : $res;
    }

    public static function deepSearch(mixed $node, string $key, mixed $default = null): mixed
    {
        $result = self::deepFind($node, $key);
        return $result !== self::NOT_FOUND ? $result : $default;
    }

    // ═══ findKey API ════════════════════════════════════════════════

    public static function findKeyValue(mixed $update, array $context, string $key): mixed
    {
        $u = self::canonicalUpdate($update, $context);
        if ($u === null) return null;

        $normalized = strtolower(str_replace('_', '', trim($key)));

        return match ($normalized) {
            'text' => $u->text,
            'messageid' => $u->messageId,
            'chatid' => $u->chatId,
            'type' => $u->type,
            'senderid' => $u->senderId,
            'sendertype' => InvocationContext::seekFor(self::messageBody($update, $context), 'sender_type', 'senderType'),
            'auxdata' => $u->auxData,
            'file' => self::fileFromUpdate($u),
            'sticker' => InvocationContext::seekFor(self::messageBody($update, $context), 'sticker'),
            'forwardednolink' => InvocationContext::seekFor(self::messageBody($update, $context), 'forwarded_no_link', 'forwardedNoLink'),
            'location' => InvocationContext::seekFor(self::messageBody($update, $context), 'location'),
            default => null,
        };
    }

    public static function updateValue(mixed $update, array $context = [], string ...$paths): mixed
    {
        return InvocationContext::seekFor(self::canonicalUpdate($update, $context), ...$paths);
    }

    // ═══ External Data + Location ═══════════════════════════════════

    public static function externalData(mixed $update, array $context = []): ?array
    {
        $u = self::canonicalUpdate($update, $context);
        if ($u === null) return null;

        $external = $u->coreData['external_data'] ?? null;
        if (is_array($external)) return $external;

        return InvocationContext::arrayValue($context['external_data'] ?? null);
    }

    public static function locationCoordinates(mixed $update, array $context = []): ?array
    {
        $body = self::messageBody($update, $context);
        $location = InvocationContext::first($body, 'location', 'live_location.current_location');
        if ($location === null) return null;

        $lat = InvocationContext::first($location, 'latitude', 'lat', 'y');
        $lng = InvocationContext::first($location, 'longitude', 'long', 'lng', 'lon', 'x');
        if ($lat === null || $lng === null) return null;

        return [
            'lat' => self::parseGoFloat((string) $lat),
            'lng' => self::parseGoFloat((string) $lng),
        ];
    }

    public static function parseGoFloat(string $value): float
    {
        $value = trim($value);
        $sign = '';
        if ($value !== '' && ($value[0] === '-' || $value[0] === '+')) {
            if ($value[0] === '-') $sign = '-';
            $value = substr($value, 1);
        }

        $intPart = '';
        $fracPart = '';
        $sawDot = false;
        $length = strlen($value);

        for ($i = 0; $i < $length; $i++) {
            $ch = $value[$i];
            if ($ch >= '0' && $ch <= '9') {
                if ($sawDot) $fracPart .= $ch;
                else $intPart .= $ch;
            } elseif ($ch === '.' && !$sawDot) {
                $sawDot = true;
            } else {
                break;
            }
        }

        if ($intPart === '' && $fracPart === '') return 0.0;
        if ($intPart === '') $intPart = '0';

        return (float) ($sign . $intPart . '.' . $fracPart);
    }

    // ═══ MIME Check ═════════════════════════════════════════════════

    public static function mimeCheck(mixed $update, string $startsWith, ?string $exact = null): bool
    {
        $testing = 'DXTV3' === $exact;

        $file = self::fileFromUpdate(self::canonicalUpdate($update));

        if ($file === null && ($update === null || $update === [])) return false;

        $fileName = is_object($file) ? ($file->file_name ?? null)
            : (is_array($file) ? ($file['file_name'] ?? null) : (string) $file);

            if($testing)
            dd(['$fileName', $file, $update]);

        if (!$fileName) return false;

        $mime = null;
        // try { $mime = (string) @mime_content_type($fileName); } catch (Throwable) {}
        if (!$mime) {
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg', 'png', 'webp' => 'image/jpeg',
                'gif' => 'image/gif',
                'mp4', 'avi' => 'video/mp4',
                'mp3' => 'audio/mpeg',
                'ogg', 'oga' => 'audio/ogg',
                default => '',
            };
        }

        return $exact !== null ? ($mime === $exact) : str_starts_with($mime, $startsWith);
    }

    // ═══ DSL Utilities ══════════════════════════════════════════════

    public static function flatten(array $values): array
    {
        $flat = [];
        $stack = [[array_values($values), 0]];
        while ($stack !== []) {
            $top = count($stack) - 1;
            if ($stack[$top][1] >= count($stack[$top][0])) {
                array_pop($stack);
                continue;
            }
            $value = $stack[$top][0][$stack[$top][1]++];
            if (is_array($value)) {
                $stack[] = [array_values($value), 0];
            } else {
                $flat[] = $value;
            }
        }
        return $flat;
    }

    public static function regexPattern(string $pattern): string
    {
        if ($pattern !== '' && !ctype_alnum($pattern[0]) && $pattern[0] !== '\\' && strrpos($pattern, $pattern[0]) > 0) {
            if (@preg_match($pattern, '') !== false) return $pattern;
        }
        return '~' . str_replace('~', '\\~', $pattern) . '~u';
    }

    public static function comparable(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }

    public static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    public static function upper(string $value): string
    {
        return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
    }

    public static function extractChatId(mixed $update): mixed
    {
        if ($update instanceof UniversalInboundUpdate) return $update->chatId;
        if (is_object($update) && isset($update->chat_id)) return $update->chat_id;
        if (is_array($update) && isset($update['chat_id'])) return $update['chat_id'];
        return self::deepFindOrNull($update, 'chat_id');
    }

    private function __construct() {}
}

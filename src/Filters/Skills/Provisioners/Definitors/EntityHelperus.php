<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\Definitors;

use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\InvocationContext;

final class EntityHelperus
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        // IsText — message has text/caption
        $cortex->def('_IsText', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                return InvocationContext::messageText($fc) !== null;
            }
        ));

        // IsFile — message contains any file type
        $cortex->def('_IsFile', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                static $keys = ['file', 'document', 'photo', 'video', 'audio', 'voice', 'sticker'];
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                for ($i = 0, $n = 7; $i < $n; $i++) {
                    try {
                        if ($fc->hunt($keys[$i]) !== null || $fc->hunt('message.' . $keys[$i]) !== null) { return true; }
                    } catch (\Throwable) {}
                }
                return false;
            }
        ));

        // IsVideo
        $cortex->def('_IsVideo', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                foreach (['video', 'message.video'] as $p) {
                    try { if ($fc->hunt($p) !== null) { return true; } } catch (\Throwable) {}
                }
                try {
                    $t = $fc->hunt('type_file');
                    return is_string($t) && strcasecmp($t, 'video') === 0;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsImage / IsPhoto
        $cortex->def('_IsImage', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                foreach (['photo', 'image', 'message.photo', 'message.image'] as $p) {
                    try { if ($fc->hunt($p) !== null) { return true; } } catch (\Throwable) {}
                }
                try {
                    $t = $fc->hunt('type_file');
                    return is_string($t) && (strcasecmp($t, 'photo') === 0 || strcasecmp($t, 'image') === 0);
                } catch (\Throwable) { return false; }
            }
        ));
        $cortex->def('_IsPhoto', $cortex->linkToProvisioner('_IsImage')); // alias

        // IsAudio
        $cortex->def('_IsAudio', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    if ($fc->hunt('audio') !== null || $fc->hunt('message.audio') !== null) { return true; }
                    $t = $fc->hunt('type_file');
                    return is_string($t) && strcasecmp($t, 'audio') === 0;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsVoice
        $cortex->def('_IsVoice', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    if ($fc->hunt('voice') !== null || $fc->hunt('message.voice') !== null) { return true; }
                    $t = $fc->hunt('type_file');
                    return is_string($t) && strcasecmp($t, 'voice') === 0;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsDocument
        $cortex->def('_IsDocument', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    if ($fc->hunt('document') !== null || $fc->hunt('message.document') !== null) { return true; }
                    $t = $fc->hunt('type_file');
                    return is_string($t) && strcasecmp($t, 'document') === 0;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsSticker
        $cortex->def('_IsSticker', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    return $fc->hunt('sticker') !== null
                        || $fc->hunt('message.sticker') !== null
                        || $fc->hunt('is_sticker') === true;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsContact
        $cortex->def('_IsContact', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    return $fc->hunt('contact') !== null
                        || $fc->hunt('message.contact') !== null
                        || $fc->hunt('is_contact') === true;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsForward
        $cortex->def('_IsForward', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    return $fc->hunt('is_forward') === true
                        || $fc->hunt('forward_from') !== null
                        || $fc->hunt('message.forward_from') !== null
                        || $fc->hunt('forward_origin') !== null;
                } catch (\Throwable) { return false; }
            }
        ));

        // IsReply
        $cortex->def('_IsReply', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    $id = $fc->hunt('reply_to_message_id')
                        ?? $fc->hunt('message.reply_to_message_id')
                        ?? $fc->hunt('reply_to_message');
                    return $id !== null;
                } catch (\Throwable) { return false; }
            }
        ));

        // ── File type predicates — static fn ────────────────────────────────

        $cortex->def('_IsWeb', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                static $prefixes = ['text/html', 'application/xhtml'];
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    $mime = $fc->hunt('document.mime_type') ?? $fc->hunt('message.document.mime_type') ?? '';
                    if (!is_string($mime)) { return false; }
                    for ($i = 0, $n = 2; $i < $n; $i++) {
                        if (str_starts_with($mime, $prefixes[$i])) { return true; }
                    }
                } catch (\Throwable) {}
                return false;
            }
        ));

        $cortex->def('_IsCode', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                static $exts = ['php','js','ts','py','rb','go','rs','c','cpp','h','java','cs','kt','swift','sh','bash','sql'];
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    $fn = $fc->hunt('document.file_name') ?? $fc->hunt('message.document.file_name') ?? '';
                    if (!is_string($fn)) { return false; }
                    $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
                    return in_array($ext, $exts, true);
                } catch (\Throwable) { return false; }
            }
        ));

        $cortex->def('_IsArchive', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                static $mimes = ['application/zip','application/x-rar','application/x-tar','application/gzip','application/x-7z'];
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    $mime = $fc->hunt('document.mime_type') ?? $fc->hunt('message.document.mime_type') ?? '';
                    if (!is_string($mime)) { return false; }
                    for ($i = 0, $n = 5; $i < $n; $i++) {
                        if (str_starts_with($mime, $mimes[$i])) { return true; }
                    }
                } catch (\Throwable) {}
                return false;
            }
        ));

        $cortex->def('_IsExecutable', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                static $mimes = ['application/x-executable','application/x-msdownload','application/vnd.microsoft.portable-executable'];
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                try {
                    $mime = $fc->hunt('document.mime_type') ?? $fc->hunt('message.document.mime_type') ?? '';
                    if (!is_string($mime)) { return false; }
                    for ($i = 0, $n = 3; $i < $n; $i++) {
                        if (str_starts_with($mime, $mimes[$i])) { return true; }
                    }
                } catch (\Throwable) {}
                return false;
            }
        ));

        // CrashProtection — no state, static fn
        $cortex->def('CrashProtection', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                static $zeroWidth = "\u{200B}\u{200C}\u{200D}\u{FEFF}\u{2060}\u{2061}\u{2062}\u{2063}\u{2064}";
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return true; }
                $text = InvocationContext::messageText($fc);
                if ($text === null || $text === '') { return true; }
                if (str_contains($text, "\0")) { return false; }
                $len = mb_strlen($text);
                $inv = 0;
                for ($i = 0; $i < $len; $i++) {
                    if (str_contains($zeroWidth, mb_substr($text, $i, 1))) { $inv++; }
                }
                if ($inv > 50) { return false; }
                if ($len > 100 && ($inv / $len) > 0.5) { return false; }
                return true;
            }
        ));

        // ── Entity shortcuts — static fn ──────────────────────────
        //
        // Pattern: F::src('entities') + transmute('entity_types') + examine('any_equals')
        // But for DX, direct static fn is cleaner and just as fast.

        // Individual entity shortcuts via static fn — zero allocation
        foreach ([
            'HasBold'      => 'bold',
            'HasItalic'    => 'italic',
            'HasUnderline' => 'underline',
            'HasStrike'    => 'strikethrough',
            'HasMono'      => 'code',
            'HasSpoiler'   => 'spoiler',
        ] as $routeName => $entityType) {
            $type = $entityType; // capture
            $cortex->def($routeName, static function () use ($type): FilterAdaptor {
                return F::gen(static function (mixed $update, array $context) use ($type): bool {
                    $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                    if (!$fc instanceof InvocationContext) { return false; }
                    foreach (['entities', 'caption_entities', 'message.entities', 'message.caption_entities'] as $p) {
                        try {
                            $entities = $fc->hunt($p);
                            if (!is_array($entities)) { continue; }
                            for ($i = 0, $n = count($entities); $i < $n; $i++) {
                                $t = InvocationContext::get($entities[$i], 'type');
                                if (is_string($t) && strcasecmp($t, $type) === 0) { return true; }
                            }
                        } catch (\Throwable) {}
                    }
                    return false;
                });
            });
        }

        // _HasLink — url OR text_link entity
        $cortex->def('_HasLink', static fn (): FilterAdaptor => F::gen(
            static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                foreach (['entities', 'caption_entities', 'message.entities', 'message.caption_entities'] as $p) {
                    try {
                        $entities = $fc->hunt($p);
                        if (!is_array($entities)) { continue; }
                        for ($i = 0, $n = count($entities); $i < $n; $i++) {
                            $t = InvocationContext::get($entities[$i], 'type');
                            if (is_string($t) && (strcasecmp($t, 'url') === 0 || strcasecmp($t, 'text_link') === 0)) { return true; }
                        }
                    } catch (\Throwable) {}
                }
                return false;
            }
        ));

        // IsXxx entity shortcuts (ALL entities must be of that type)
        foreach ([
            '_IsBold'      => 'bold',
            '_IsItalic'    => 'italic',
            '_IsUnderline' => 'underline',
            '_IsStrike'    => 'strikethrough',
            '_IsMono'      => 'code',
            '_IsSpoiler'   => 'spoiler',
            '_IsLink'      => 'url',
        ] as $routeName => $entityType) {
            $type = $entityType;
            $cortex->def($routeName, static function () use ($type): FilterAdaptor {
                return F::gen(static function (mixed $update, array $context) use ($type): bool {
                    $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                    if (!$fc instanceof InvocationContext) { return false; }
                    foreach (['entities', 'caption_entities', 'message.entities', 'message.caption_entities'] as $p) {
                        try {
                            $entities = $fc->hunt($p);
                            if (!is_array($entities) || count($entities) === 0) { continue; }
                            $all = true;
                            for ($i = 0, $n = count($entities); $i < $n; $i++) {
                                $t = InvocationContext::get($entities[$i], 'type');
                                if (!is_string($t) || strcasecmp($t, $type) !== 0) { $all = false; break; }
                            }
                            if ($all) { return true; }
                        } catch (\Throwable) {}
                    }
                    return false;
                });
            });
        }
    }

    private function __construct() {}
}

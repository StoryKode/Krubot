<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\MessageFilters {

use Closure;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\{
    InvocationContext, Result
};

use InvalidArgumentException;

/**
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/

    // ── Text & pattern ─────────────────────────────────────────────────────────

    final class TextFilter extends Filter
    {
        /** @var list<string> */
        private array $patterns;

        private function __construct(string|array $pattern, private readonly bool $ignoreCase = false)
        {
            $raw = is_string($pattern) ? [$pattern] : array_values($pattern);
            for ($i = 0, $n = count($raw); $i < $n; $i++) {
                if (!is_string($raw[$i])) {
                    throw new InvalidArgumentException('TextFilter patterns must be strings.');
                }
            }
            $this->patterns = $raw;
        }

        public static function make(string|array $pattern, bool $ignoreCase = false): self
        {
            return new self($pattern, $ignoreCase);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $actual = InvocationContext::messageText($fc);
            if ($actual === null) { return false; }
            $ic = $this->ignoreCase;
            for ($i = 0, $n = count($this->patterns); $i < $n; $i++) {
                if ($ic ? strcasecmp($actual, $this->patterns[$i]) === 0 : $actual === $this->patterns[$i]) {
                    return true;
                }
            }
            return false;
        }
    }

    final class RegexFilter extends Filter
    {
        private string $compiledPattern;

        private function __construct(string $pattern, int $flags = 0)
        {
            if (self::looksDelimited($pattern)) {
                $this->compiledPattern = $pattern;
            } else {
                $flagStr = ($flags & PREG_OFFSET_CAPTURE) ? 'i' : '';
                $this->compiledPattern = '~' . str_replace('~', '\\~', $pattern) . '~u' . $flagStr;
            }
            if (@preg_match($this->compiledPattern, '') === false) {
                throw new InvalidArgumentException('Invalid regex pattern: ' . preg_last_error_msg());
            }
        }

        public static function make(string $pattern, int $flags = 0): self
        {
            return new self($pattern, $flags);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $text = InvocationContext::messageText($fc);
            return $text !== null && preg_match($this->compiledPattern, $text) === 1;
        }

        private static function looksDelimited(string $p): bool
        {
            if (strlen($p) < 2) { return false; }
            $d = $p[0];
            if (ctype_alnum($d) || $d === '\\' || ctype_space($d)) { return false; }
            $last = strrpos($p, $d);
            return $last !== false && $last > 0;
        }
    }

    final class TextContainsFilter extends Filter
    {
        private function __construct(private readonly string $needle) {}

        public static function make(string $needle): self
        {
            return new self($needle);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $text = InvocationContext::messageText($fc);
            return $text !== null && str_contains($text, $this->needle);
        }
    }

    final class StartsWithFilter extends Filter
    {
        /** @var list<string> */
        private array $prefixes;

        private function __construct(string|array $prefix)
        {
            $this->prefixes = is_string($prefix) ? [$prefix] : array_values($prefix);
        }

        public static function make(string|array $prefix): self
        {
            return new self($prefix);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $text = InvocationContext::messageText($fc);
            if ($text === null) { return false; }
            for ($i = 0, $n = count($this->prefixes); $i < $n; $i++) {
                if (str_starts_with($text, $this->prefixes[$i])) { return true; }
            }
            return false;
        }
    }

    final class EndsWithFilter extends Filter
    {
        private function __construct(private readonly string $suffix) {}

        public static function make(string $suffix): self
        {
            return new self($suffix);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $text = InvocationContext::messageText($fc);
            return $text !== null && str_ends_with($text, $this->suffix);
        }
    }

    final class TextLengthFilter extends Filter
    {
        private function __construct(
            private readonly int $min = 0,
            private readonly float $max = INF,
        ) {}

        public static function make(int $min = 0, float $max = INF): self
        {
            return new self($min, $max);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }

            // FIX (باگ ۳): messageText('') → null (helper آن را «غایب» می‌بیند).
            // getText() اما '' را حفظ می‌کند. `??` ترکیب هر دو را می‌دهد:
            //   textCtx('hello')  → 'hello'  (messageText برنده)
            //   textCtx('')       → ''       (getText برنده)
            //   بدون متن         → null      (هر دو null)
            $text = InvocationContext::messageText($fc) ?? $fc->getText();
            if ($text === null) { return false; }
            $len = mb_strlen($text);
            return $len >= $this->min && $len <= $this->max;
        }
    }

    // ── Command ────────────────────────────────────────────────────────────────

    final class CommandFilter extends Filter
    {
        /** @var list<string> */
        private array $commands;

        private function __construct(string|array $commands, private readonly bool $ignoreCase = false)
        {
            $raw = is_string($commands) ? [$commands] : array_values($commands);
            for ($i = 0, $n = count($raw); $i < $n; $i++) {
                $raw[$i] = ltrim($raw[$i], '/');
            }
            $this->commands = $raw;
        }

        public static function make(string|array $commands, bool $ignoreCase = false): self
        {
            return new self($commands, $ignoreCase);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $text = InvocationContext::messageText($fc);
            if ($text === null || $text === '' || $text[0] !== '/') { return false; }
            if (preg_match('/\A\/([A-Za-z0-9_]+)(?:@[A-Za-z0-9_]+)?(?:\s|$)/u', $text, $m) !== 1) { return false; }
            $candidate = $m[1];
            $ic = $this->ignoreCase;
            for ($i = 0, $n = count($this->commands); $i < $n; $i++) {
                if ($ic ? strcasecmp($candidate, $this->commands[$i]) === 0 : $candidate === $this->commands[$i]) {
                    return true;
                }
            }
            return false;
        }
    }

    // ── Identity ───────────────────────────────────────────────────────────────

    final class SenderIdFilter extends Filter
    {
        /** @var list<string|int> */
        private array $ids;

        private function __construct(string|int|array $senderId)
        {
            $this->ids = is_array($senderId) ? array_values($senderId) : [$senderId];
        }

        public static function make(string|int|array $senderId): self
        {
            return new self($senderId);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $actual = InvocationContext::senderId($update, $context);
            if ($actual === null) { return false; }
            $s = (string) $actual;
            for ($i = 0, $n = count($this->ids); $i < $n; $i++) {
                if ($s === (string) $this->ids[$i]) { return true; }
            }
            return false;
        }
    }

    final class ChatIdFilter extends Filter
    {
        /** @var list<string|int> */
        private array $ids;

        private function __construct(string|int|array $chatIds)
        {
            $this->ids = is_array($chatIds) ? array_values($chatIds) : [$chatIds];
        }

        public static function make(string|int|array $chatIds): self
        {
            return new self($chatIds);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $actual = InvocationContext::chatId($update, $context);
            if ($actual === null) { return false; }
            $s = (string) $actual;
            for ($i = 0, $n = count($this->ids); $i < $n; $i++) {
                if ($s === (string) $this->ids[$i]) { return true; }
            }
            return false;
        }
    }

    // ── Button / callback ──────────────────────────────────────────────────────

    final class BtnIdFilter extends Filter
    {
        private const DATA_PATHS = ['button_id', 'callback_query.data', 'data', 'callback_data'];

        private function __construct(private readonly string $id) {}

        public static function make(string $id): self
        {
            return new self($id);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            for ($i = 0, $n = count(self::DATA_PATHS); $i < $n; $i++) {
                try {
                    $v = $fc->hunt(self::DATA_PATHS[$i]);
                    if (is_string($v) && $v === $this->id) { return true; }
                } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class BtnIdStartsWithFilter extends Filter
    {
        /** @var list<string> */
        private array $prefixes;
        private const DATA_PATHS = ['button_id', 'callback_query.data', 'data', 'callback_data'];

        private function __construct(string|array $prefix)
        {
            $this->prefixes = is_string($prefix) ? [$prefix] : array_values($prefix);
        }

        public static function make(string|array $prefix): self
        {
            return new self($prefix);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $val = null;
            for ($i = 0, $n = count(self::DATA_PATHS); $i < $n; $i++) {
                try { $val = $fc->hunt(self::DATA_PATHS[$i]); if (is_string($val)) { break; } } catch (\Throwable) {}
            }
            if (!is_string($val)) { return false; }
            for ($i = 0, $n = count($this->prefixes); $i < $n; $i++) {
                if (str_starts_with($val, $this->prefixes[$i])) { return true; }
            }
            return false;
        }
    }

    final class BtnIdEndsWithFilter extends Filter
    {
        /** @var list<string> */
        private array $prefixes;
        private const DATA_PATHS = ['button_id', 'callback_query.data', 'data', 'callback_data'];

        private function __construct(string|array $prefix)
        {
            $this->prefixes = is_string($prefix) ? [$prefix] : array_values($prefix);
        }

        public static function make(string|array $prefix): self
        {
            return new self($prefix);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $val = null;
            for ($i = 0, $n = count(self::DATA_PATHS); $i < $n; $i++) {
                try { $val = $fc->hunt(self::DATA_PATHS[$i]); if (is_string($val)) { break; } } catch (\Throwable) {}
            }
            if (!is_string($val)) { return false; }
            for ($i = 0, $n = count($this->prefixes); $i < $n; $i++) {
                if (str_ends_with($val, $this->prefixes[$i])) { return true; }
            }
            return false;
        }
    }

    // ── Contact / forward / sticker ────────────────────────────────────────────

    final class ForwardFromSenderIdFilter extends Filter
    {
        private function __construct(private readonly string|int $senderId) {}

        public static function make(string|int $senderId): self
        {
            return new self($senderId);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $s = (string) $this->senderId;
            foreach (['forward_from_sender_id', 'forward_from.id', 'message.forward_from.id', 'forward_origin.sender_user.id'] as $p) {
                try {
                    $v = $fc->hunt($p);
                    if ($v !== null && (string) $v === $s) { return true; }
                } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class ContactPhoneFilter extends Filter
    {
        private function __construct(private readonly string $phone) {}

        public static function make(string $phone): self
        {
            return new self($phone);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['contact_phone_number', 'contact.phone_number', 'message.contact.phone_number'] as $p) {
                try { $v = $fc->hunt($p); if (is_string($v) && $v === $this->phone) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class ContactFirstNameFilter extends Filter
    {
        private function __construct(private readonly string $name) {}

        public static function make(string $name): self
        {
            return new self($name);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['contact_first_name', 'contact.first_name', 'message.contact.first_name'] as $p) {
                try { $v = $fc->hunt($p); if (is_string($v) && $v === $this->name) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class ContactLastNameFilter extends Filter
    {
        private function __construct(private readonly string $name) {}

        public static function make(string $name): self
        {
            return new self($name);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['contact_last_name', 'contact.last_name', 'message.contact.last_name'] as $p) {
                try { $v = $fc->hunt($p); if (is_string($v) && $v === $this->name) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class StickerEmojiFilter extends Filter
    {
        private function __construct(private readonly string $emoji) {}

        public static function make(string $emoji): self
        {
            return new self($emoji);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['sticker_emoji_character', 'sticker.emoji', 'message.sticker.emoji'] as $p) {
                try { $v = $fc->hunt($p); if (is_string($v) && $v === $this->emoji) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class StickerIdFilter extends Filter
    {
        private function __construct(private readonly string $id) {}

        public static function make(string $id): self
        {
            return new self($id);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['sticker_sticker_id', 'sticker.file_id', 'message.sticker.file_id', 'sticker.file_unique_id'] as $p) {
                try { $v = $fc->hunt($p); if (is_string($v) && $v === $this->id) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class RemovedMessageIdFilter extends Filter
    {
        private function __construct(private readonly string|int $id) {}

        public static function make(string|int $id): self
        {
            return new self($id);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $s = (string) $this->id;
            foreach (['removed_message_id', 'message_id'] as $p) {
                try { $v = $fc->hunt($p); if ($v !== null && (string) $v === $s) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class UpdateTimeFilter extends Filter
    {
        private function __construct(private readonly int $time) {}

        public static function make(int $time): self
        {
            return new self($time);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['update_time', 'date', 'message.date', 'edit_date'] as $p) {
                try { $v = $fc->hunt($p); if ((int) $v === $this->time) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    // ── File meta ──────────────────────────────────────────────────────────────

    final class FileNameFilter extends Filter
    {
        private function __construct(private readonly string $name) {}

        public static function make(string $name): self
        {
            return new self($name);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['document.file_name', 'message.document.file_name', 'file_name'] as $p) {
                try { $v = $fc->hunt($p); if (is_string($v) && $v === $this->name) { return true; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    final class FileSizeFilter extends Filter
    {
        private function __construct(private readonly int $maxBytes) {}

        public static function make(int $maxBytes): self
        {
            return new self($maxBytes);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            foreach (['document.file_size', 'message.document.file_size', 'file_size'] as $p) {
                try { $v = $fc->hunt($p); if (is_int($v)) { return $v <= $this->maxBytes; } } catch (\Throwable) {}
            }
            return false;
        }
    }

    // ── Validation ────────────────────────────────────────────────────────────

    final class ValidateFilter extends Filter
    {
        private function __construct(
            private readonly bool $email = false,
            private readonly bool $isDigit = false,
            private readonly int $minLength = 0,
            private readonly int $maxLength = -1,
        ) {}

        public static function make(bool $email = false, bool $isDigit = false, int $minLength = 0, int $maxLength = -1): self
        {
            return new self($email, $isDigit, $minLength, $maxLength);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $text = InvocationContext::messageText($fc);
            if ($text === null || $text === '') { return false; }
            if ($this->email && !filter_var($text, FILTER_VALIDATE_EMAIL)) { return false; }
            if ($this->isDigit && !ctype_digit($text)) { return false; }
            $len = mb_strlen($text);
            if ($len < $this->minLength) { return false; }
            if ($this->maxLength >= 0 && $len > $this->maxLength) { return false; }
            return true;
        }
    }

};

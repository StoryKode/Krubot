<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\ActionFilters {

use Closure;
use Illuminate\Support\Facades\DB;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\{
    InvocationContext, Result
};

use InvalidArgumentException;

    /**
     * ╔══════════════════════════════════════════════════════════════════╗
     * ║  ActionFilters  —  RC.9+ Upgrade                                 ║
     * ╚══════════════════════════════════════════════════════════════════╝
     *
     * RC.9 change: every class extends KrubiK\Filters\Base\Filter instead of
     * directly implementing FilterAdaptor. isPure() is inherited as true
     * and only overridden for impure filters (time, where, db).
     *
     * @author DoKtor K.
     * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
     * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
     * @version 0.9.3-RC.9
     * @license MIT
    */

    // ─── Shared button-data resolver (static helper, not a filter) ────────────

    final class ActionBtnIdFilter extends Filter
    {
        private const DATA_PATHS = ['button_id', 'callback_query.data', 'data', 'callback_data', 'inline_data'];

        private function __construct(private readonly string $id) {}

        public static function make(string $id): self
        {
            return new self($id);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $val = self::buttonData($context);
            return is_string($val) && $val === $this->id;
        }

        public static function buttonData(array $context): ?string
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) {
                return null;
            }
            for ($i = 0, $n = count(self::DATA_PATHS); $i < $n; $i++) {
                try {
                    $v = $fc->hunt(self::DATA_PATHS[$i]);
                    if (is_string($v)) {
                        return $v;
                    }
                } catch (\Throwable) {}
            }
            return null;
        }
    }

    final class ActionBtnIdStartsWithFilter extends Filter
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
            $val = ActionBtnIdFilter::buttonData($context);
            if (!is_string($val)) {
                return false;
            }
            for ($i = 0, $n = count($this->prefixes); $i < $n; $i++) {
                if (str_starts_with($val, $this->prefixes[$i])) {
                    return true;
                }
            }
            return false;
        }
    }

    final class ActionBtnIdEndsWithFilter extends Filter
    {
        /** @var list<string> */
        private array $suffixes;

        private function __construct(string|array $suffix)
        {
            $this->suffixes = is_string($suffix) ? [$suffix] : array_values($suffix);
        }

        public static function make(string|array $suffix): self
        {
            return new self($suffix);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $val = ActionBtnIdFilter::buttonData($context);
            if (!is_string($val)) {
                return false;
            }
            for ($i = 0, $n = count($this->suffixes); $i < $n; $i++) {
                if (str_ends_with($val, $this->suffixes[$i])) {
                    return true;
                }
            }
            return false;
        }
    }

    final class ActionChatIdFilter extends Filter
    {
        /** @var list<string|int> */
        private array $ids;
        private const CHAT_PATHS = ['chat_id', 'callback_query.message.chat.id', 'message.chat.id', 'chat.id'];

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
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) {
                return false;
            }
            $actual = null;
            for ($i = 0, $n = count(self::CHAT_PATHS); $i < $n; $i++) {
                try {
                    $v = $fc->hunt(self::CHAT_PATHS[$i]);
                    if ($v !== null) { $actual = $v; break; }
                } catch (\Throwable) {}
            }
            if ($actual === null) { return false; }
            $s = (string) $actual;
            for ($i = 0, $n = count($this->ids); $i < $n; $i++) {
                if ($s === (string) $this->ids[$i]) { return true; }
            }
            return false;
        }
    }

    final class ActionSenderIdFilter extends Filter
    {
        /** @var list<string|int> */
        private array $ids;
        private const SENDER_PATHS = ['sender_id', 'callback_query.from.id', 'from.id', 'user.id'];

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
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
            $actual = null;
            for ($i = 0, $n = count(self::SENDER_PATHS); $i < $n; $i++) {
                try {
                    $v = $fc->hunt(self::SENDER_PATHS[$i]);
                    if ($v !== null) { $actual = $v; break; }
                } catch (\Throwable) {}
            }
            if ($actual === null) { return false; }
            $s = (string) $actual;
            for ($i = 0, $n = count($this->ids); $i < $n; $i++) {
                if ($s === (string) $this->ids[$i]) { return true; }
            }
            return false;
        }
    }

    final class ActionTextFilter extends Filter
    {
        private function __construct(private readonly string $text) {}

        public static function make(string $text): self
        {
            return new self($text);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }
        
            $val = ActionBtnIdFilter::buttonData($context)
                ?? InvocationContext::messageText($fc);
            return is_string($val) && $val === $this->text;
        }
    }

    final class ActionTextStartsWithFilter extends Filter
    {
        /** @var list<string> */
        private array $prefixes;

        private function __construct(string|array $text)
        {
            $this->prefixes = is_string($text) ? [$text] : array_values($text);
        }

        public static function make(string|array $text): self
        {
            return new self($text);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }

            $val = ActionBtnIdFilter::buttonData($context)
                ?? InvocationContext::messageText($fc);
            if (!is_string($val)) { return false; }
            for ($i = 0, $n = count($this->prefixes); $i < $n; $i++) {
                if (str_starts_with($val, $this->prefixes[$i])) { return true; }
            }
            return false;
        }
    }

    final class ActionTextEndsWithFilter extends Filter
    {
        /** @var list<string> */
        private array $suffixes;

        private function __construct(string|array $text)
        {
            $this->suffixes = is_string($text) ? [$text] : array_values($text);
        }

        public static function make(string|array $text): self
        {
            return new self($text);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) { return false; }

            $val = ActionBtnIdFilter::buttonData($context)
                ?? InvocationContext::messageText($fc);
            if (!is_string($val)) { return false; }
            for ($i = 0, $n = count($this->suffixes); $i < $n; $i++) {
                if (str_ends_with($val, $this->suffixes[$i])) { return true; }
            }
            return false;
        }
    }

    final class ActionTextContainsFilter extends Filter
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

            $val = ActionBtnIdFilter::buttonData($context)
                ?? InvocationContext::messageText($context['filter_context'] ?? $context['fc'] ?? null);
            return is_string($val) && str_contains($val, $this->needle);
        }
    }

    final class ActionTextLengthFilter extends Filter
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

            $val = ActionBtnIdFilter::buttonData($context)
                ?? InvocationContext::messageText($fc)
                ?? $fc->getText();

                if (!is_string($val)) { return false; }

            $len = mb_strlen($val);
            return $len >= $this->min && $len <= $this->max;
        }
    }
};

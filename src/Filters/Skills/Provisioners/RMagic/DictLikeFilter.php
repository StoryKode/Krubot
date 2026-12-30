<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\RMagic;

use ArrayAccess;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use KrubiK\Invocation\Result;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  DictLikeFilter  —  RC.9+  Recursive Key Lookup Filter          ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * PHP port of DictLike::find_key (rb_filters/dict_like.py).
 *
 * Recursively searches the update for a key and injects its value
 * into handler parameters.  Returns false when key is not found.
 *
 * Three modes, one per factory:
 *
 *   make($key)                  → inject if key exists AND value truthy
 *   make($key, $expectedValue)  → inject if value === expectedValue (strict)
 *   key($key, $default)         → inject if exists; else inject default
 *   exists($key)                → return bool (presence check only)
 *
 * Dot notation: `'user.name'` navigates from the root — no recursive
 * per-segment search. Simple keys (`'name'`) fall back to the original
 * recursive-any-depth search.
 *
 * ── Usage ──────────────────────────────────────────────────────────
 *
 *   // In EmFilter:
 *   #[EmFilter(static fn() => DictLikeFilter::key('forwarded_from'))]
 *   public function onForwarded(mixed $forwarded_from): void { ... }
 *
 *   // With default:
 *   #[EmFilter(static fn() => DictLikeFilter::key('text', ''))]
 *   public function onAnyText(string $text): void { ... }
 *
 *   // Assert presence only (no inject):
 *   #[EmFilter(static fn() => DictLikeFilter::exists('reply_to_message_id'))]
 *   public function onReply(): void { ... }
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class DictLikeFilter extends Filter
{
    public  const MODE_REJECT_ON_MISSING  = '-_=|mustKey|=_-';

    private const MODE_TRUTHY   = 'truthy';
    private const MODE_EXPECTED = 'expected';
    private const MODE_DEFAULT  = 'default';
    private const MODE_EXISTS   = 'exists';

    /** Private sentinel — distinct from any possible user value (reference identity). */
    private static ?\stdClass $notFoundSentinel = null;

    private static function sentinel(): \stdClass
    {
        return self::$notFoundSentinel ??= new \stdClass();
    }

    private function __construct(
        private readonly string $key,
        private readonly mixed  $expectedValue,
        private readonly mixed  $default,
        private readonly string $mode,
    ) {}

    /**
     * Inject or validate a key.
     *
     * @param  string  $key
     * @param  mixed   $expectedValue  Strict equality target (used only when passed).
     * @param  bool    $existsOnly     Backward-compat flag: equivalent to exists().
    */
    public static function make(string $key, mixed $expectedValue = null, bool $existsOnly = false): self
    {
        if ($existsOnly) {
            return new self($key, null, null, self::MODE_EXISTS);
        }
        if (\func_num_args() >= 2) {
            return new self($key, $expectedValue, null, self::MODE_EXPECTED);
        }
        return new self($key, null, null, self::MODE_TRUTHY);
    }

    /** Inject with a fallback default when the key is missing. */
    public static function key(string $key, mixed $default = null): self
    {
        if($default === self::MODE_REJECT_ON_MISSING)
            return new self($key, null, null, self::MODE_REJECT_ON_MISSING);

        return new self($key, null, $default, self::MODE_DEFAULT);
    }

    /** Presence check only — returns true/false. */
    public static function exists(string $key): self
    {
        return new self($key, null, null, self::MODE_EXISTS);
    }

    private function normalizeKey(?string $key = null): string
    {
        $key ??= $this->key;

        if(str_contains($key, '.'))
            $key = \str_replace('.', '_', $key);

        return $key;
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $found = $this->findBySpec($update);

        if ($found === self::sentinel()) {
            return match ($this->mode) {
                self::MODE_DEFAULT  => [$this->key => $this->default],
                self::MODE_REJECT_ON_MISSING,
                self::MODE_EXISTS,
                self::MODE_TRUTHY,
                self::MODE_EXPECTED => false
            };
        }

        return match ($this->mode) {
            self::MODE_EXISTS   => true,
            self::MODE_TRUTHY   => $found ? [$this->normalizeKey() => $found] : false,
            self::MODE_EXPECTED => $found === $this->expectedValue ? [$this->normalizeKey() => $found] : false,
            self::MODE_REJECT_ON_MISSING, self::MODE_DEFAULT
                    => [$this->key => $found],
        };
    }

    private function findBySpec(mixed $node): mixed
    {
        if (str_contains($this->key, '.')) {
            return $this->findPath($node, explode('.', $this->key));
        }
        return $this->findKey($node, $this->key);
    }

    /**
     * Dot-path traversal from the root. No recursive fallback — each segment
     * is a literal array key / ArrayAccess offset / public object property.
     *
     * @param  list<string> $segments
    */
    private function findPath(mixed $node, array $segments): mixed
    {
        $current = $node;
        foreach ($segments as $segment) {
            if (is_array($current)) {
                if (!array_key_exists($segment, $current)) {
                    return self::sentinel();
                }
                $current = $current[$segment];
                continue;
            }
            if ($current instanceof ArrayAccess) {
                if (!$current->offsetExists($segment)) {
                    return self::sentinel();
                }
                $current = $current->offsetGet($segment);
                continue;
            }
            if (is_object($current)) {
                if (!property_exists($current, $segment)) {
                    return self::sentinel();
                }
                try {
                    $current = $current->{$segment};
                } catch (\Throwable) {
                    return self::sentinel();
                }
                continue;
            }
            return self::sentinel();
        }
        return $current;
    }

    /**
     * Recursive any-depth search (original RC.9 behavior) for simple keys.
     * Returns the sentinel (not null) when not found, so `['k' => null]`
     * and "k missing" are now correctly distinguishable.
    */
    private function findKey(mixed $node, string $key): mixed
    {
        if (is_array($node)) {
            if (array_key_exists($key, $node)) {
                return $node[$key];
            }
            foreach ($node as $child) {
                if (is_array($child) || is_object($child)) {
                    $r = $this->findKey($child, $key);
                    if ($r !== self::sentinel()) {
                        return $r;
                    }
                }
            }
            return self::sentinel();
        }

        if (is_object($node)) {
            if (property_exists($node, $key)) {
                try {
                    return $node->{$key};
                } catch (\Throwable) {}
            }
            if ($node instanceof ArrayAccess && $node->offsetExists($key)) {
                return $node->offsetGet($key);
            }
            if (method_exists($node, 'find_key')) {
                try {
                    $v = $node->find_key($key);
                    if ($v !== null) {
                        return $v;
                    }
                } catch (\Throwable) {}
            }
            if (method_exists($node, 'get')) {
                $v = $node->get($key);
                if ($v !== null) {
                    return $v;
                }
            }
            foreach ((array) $node as $child) {
                if (is_array($child) || is_object($child)) {
                    $r = $this->findKey($child, $key);
                    if ($r !== self::sentinel()) {
                        return $r;
                    }
                }
            }
        }

        return self::sentinel();
    }
}

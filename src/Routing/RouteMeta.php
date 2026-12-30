<?php

declare(strict_types=1);

namespace KrubiK\Routing;

use Closure; 
use JsonSerializable;
use Stringable;

/**
 * Immutable, Zero-Dependency Value Object representing an extracted route seed from a Filter AST node.
 * Packed with 32 Ultra-DX, jQuery-flavored chaining primitives crafted for Laravel 12 & PHP 8.2+.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final readonly class RouteMeta implements JsonSerializable, Stringable
{
    // =========================================================================
    // ✨ ULTRA-DX UNIFIED TARGET & SIGNAL ROUTING TYPES (Farewell RT_*)
    // =========================================================================

    // Core Bot Inbound Event Types
    public const TYPE_COMMAND      = 'command';
    public const TYPE_TEXT         = 'text';
    public const TYPE_REGEX        = 'regex';
    public const TYPE_BUTTON       = 'button';
    public const TYPE_INLINE_QUERY = 'inline_query';
    public const TYPE_UPDATE_TYPE  = 'update_type';
    public const TYPE_FILTERED     = 'on_message';

    // Dispatched Actions, Reactive Signals & Fallthroughs (Replaced RT_*)
    public const TYPE_ACTION       = 'action';
    public const TYPE_SIGNAL       = 'signal';
    public const TYPE_INLINE       = 'inline_query';
    public const TYPE_FALLTHROUGH  = 'fallthrough';
    public const TYPE_NONE         = 'none';

    // Telegram Mini-Apps, Webhooks & Embedded Web Flow (Replaced RT_WEB_*)
    public const TYPE_WEB          = 'web';
    public const TYPE_WEB_APP      = 'web_app';
    public const TYPE_WEB_PAGE     = 'web_page';
    public const TYPE_WEB_ACTION   = 'web_action';

    /**
     * @param self::TYPE_*         $kind     The target KrubiK AST route dispatcher type
     * @param list<string>         $patterns Matchable tokens, regex expressions, commands, or update tags
     * @param array<string, mixed> $options  Rich contextual runtime metadata & compilation hints
    */
    public function __construct(
        public string $kind,
        public array $patterns = [],
        public array $options = [],
    ) {}

    // =========================================================================
    // 1. FACTORY & STATIC CREATORS ($.gen())
    // =========================================================================

    /**
     * Fluent static entry point.
     *
     * @param self::TYPE_* $kind
     * @param list<string>|string $patterns
     * @param array<string, mixed> $options
    */
    public static function gen(string $kind, array|string $patterns = [], array $options = []): self
    {
        return new self(
            kind: $kind,
            patterns: array_values((array) $patterns),
            options: $options,
        );
    }

    /**
     * Express factory for Command triggers.
    */
    public static function command(string ...$commands): self
    {
        return self::gen(self::TYPE_COMMAND, array_values($commands));
    }

    /**
     * Express factory for Exact/Fuzzy Text literals.
    */
    public static function text(string ...$literals): self
    {
        return self::gen(self::TYPE_TEXT, array_values($literals));
    }

    /**
     * Express factory for PCRE Regex patterns.
    */
    public static function regex(string ...$patterns): self
    {
        return self::gen(self::TYPE_REGEX, array_values($patterns));
    }

    /**
     * Express factory for Telegram WebApp / Mini App calls.
     *
     * @param array<string, mixed> $options
    */
    public static function webApp(string $action, array $options = []): self
    {
        return self::gen(self::TYPE_WEB_APP, [$action], $options);
    }

    /**
     * Express factory for Internal Reactive Signals.
     *
     * @param array<string, mixed> $payload
    */
    public static function signal(string $signalName, array $payload = []): self
    {
        return self::gen(self::TYPE_SIGNAL, [$signalName], ['payload' => $payload]);
    }

    // =========================================================================
    // 2. JQUERY-STYLE WITHERS & MUTATORS (attr, data, append, wrap)
    // =========================================================================

    /**
     * jQuery-like .data(): Attach or retrieve custom runtime payload without polluting top-level options.
    */
    public function data(string|array $key, mixed $val = null): mixed
    {
        if (is_array($key)) {
            $currentData = (array) ($this->options['_data'] ?? []);
            return $this->attr('_data', array_merge($currentData, $key));
        }

        if (func_num_args() === 1) {
            return $this->options['_data'][$key] ?? null;
        }

        $currentData = (array) ($this->options['_data'] ?? []);
        $currentData[$key] = $val;

        return $this->attr('_data', $currentData);
    }

    /**
     * jQuery-like .attr(): Dual Getter / Wither for route configuration options.
    */
    public function attr(string $key, mixed $value = null): mixed
    {
        if (func_num_args() === 1) {
            return $this->options[$key] ?? null;
        }

        $options = $this->options;
        $options[$key] = $value;

        return new self($this->kind, $this->patterns, $options);
    }

    /**
     * Remove one or more option keys immutably from the metadata payload.
    */
    public function withoutAttr(string ...$keys): self
    {
        $opts = $this->options;
        foreach ($keys as $key) {
            unset($opts[$key]);
        }

        return new self($this->kind, $this->patterns, $opts);
    }

    /**
     * jQuery-like .append(): Appends one or more pattern tokens ensuring uniqueness.
    */
    public function append(string ...$patterns): self
    {
        $merged = array_values(array_unique(array_merge($this->patterns, $patterns)));
        return new self($this->kind, $merged, $this->options);
    }

    /**
     * jQuery-like .prepend(): Prepends patterns with top evaluation priority.
    */
    public function prepend(string ...$patterns): self
    {
        $merged = array_values(array_unique(array_merge($patterns, $this->patterns)));
        return new self($this->kind, $merged, $this->options);
    }

    /**
     * jQuery-like .empty(): Wipes all registered patterns, keeping kind & options intact.
    */
    public function empty(): self
    {
        return new self($this->kind, [], $this->options);
    }

    /**
     * jQuery-like .addClass() / tag: Registers categorical flags/tags into options.
    */
    public function tag(string ...$tags): self
    {
        $existing = (array) ($this->options['tags'] ?? []);
        $updated = array_values(array_unique(array_merge($existing, $tags)));

        return $this->attr('tags', $updated);
    }

    /**
     * jQuery-like .removeClass() / untag: Removes specific tags from metadata.
    */
    public function untag(string ...$tags): self
    {
        $existing = (array) ($this->options['tags'] ?? []);
        $updated = array_values(array_diff($existing, $tags));

        return $this->attr('tags', $updated);
    }

    /**
     * Retrieve all semantic tags assigned to this route metadata.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return $this->options['tags'] ?? [];
    }

    /**
     * jQuery-like .hasClass(): Verifies if a specific tag is attached.
    */
    public function hasTag(string $tag): bool
    {
        $tags = (array) ($this->options['tags'] ?? []);
        return in_array($tag, $tags, true);
    }

    /**
     * jQuery-like .wrap(): Re-types current descriptor into a new routing type.
     *
     * @param self::TYPE_* $targetKind
    */
    public function wrapKind(string $targetKind): self
    {
        return new self($targetKind, $this->patterns, $this->options);
    }

    // =========================================================================
    // 3. JQUERY-STYLE TRAVERSAL & FILTERING (is, has, filter, not)
    // =========================================================================

    /**
     * jQuery-like .is(): Asserts descriptor matches a given kind or matches a truth-test.
    */
    public function is(string|Closure $kindOrChecker): bool
    {
        if ($kindOrChecker instanceof Closure) {
            return (bool) $kindOrChecker($this);
        }

        return $this->kind === $kindOrChecker;
    }

    /**
     * Inverted matcher check.
    */
    public function isNot(string $kind): bool
    {
        return !$this->is($kind);
    }

    /**
     * jQuery-like .has(): Checks if a pattern exists or an option key is registered.
    */
    public function has(string $needle): bool
    {
        return in_array($needle, $this->patterns, true) || array_key_exists($needle, $this->options);
    }

    /**
     * jQuery-like .filter(): Filter down pattern items using a predicate.
     *
     * @param callable(string): bool $predicate
    */
    public function filterPatterns(callable $predicate): self
    {
        $filtered = array_values(array_filter($this->patterns, $predicate));
        return new self($this->kind, $filtered, $this->options);
    }

    /**
     * Inverse of filterPatterns: retains patterns that do not satisfy condition.
     *
     * @param callable(string): bool $predicate
    */
    public function notPatterns(callable $predicate): self
    {
        return $this->filterPatterns(static fn(string $p): bool => !$predicate($p));
    }

    // =========================================================================
    // 4. BEHAVIORAL TOGGLES & DX MODIFIERS (toggleClass, toggle, css)
    // =========================================================================

    /**
     * jQuery-like .toggle(): Flips or forces a boolean configuration flag.
    */
    public function toggle(string $flag, ?bool $state = null): self
    {
        $current = (bool) ($this->options[$flag] ?? false);
        $next = $state ?? !$current;

        return $this->attr($flag, $next);
    }

    /**
     * Enable or disable case-insensitive pattern matching.
     * 
     * Sets regex or text matching to case-insensitive.
    */
    public function caseInsensitive(bool $enable = true): self
    {
        return $this->attr('case_insensitive', $enable);
    }

    /**
     * Set or get the route's compilation/matching priority score.
     * 
     * Sets priority score for router compilation sorting.
    */
    public function priority(int $level = 100): self
    {
        return $this->attr('priority', $level);
    }

    /**
     * Retrieve the priority score (defaults to 0).
    */
    public function getPriority(): int
    {
        return (int) ($this->options['priority'] ?? 0);
    }

    /**
     * Restrict metadata descriptor to specific Telegram/Bot Update types (e.g. 'message', 'callback_query').
    */
    public function onUpdate(string ...$types): self
    {
        return $this->attr('updates', array_values(array_unique($types)));
    }

    /**
     * Assign or read the canonical route identity name within metadata.
    */
    public function name(?string $name = null): self|string|null
    {
        if ($name === null) {
            return $this->options['name'] ?? null;
        }

        return $this->attr('name', $name);
    }

    /**
     * Attach human-readable documentation/description to the route identity.
    */
    public function describe(?string $description = null): self|string|null
    {
        if (func_num_args() === 0) {
            return $this->options['description'] ?? null;
        }

        return $this->attr('description', $description);
    }

    /**
     * Define target platform identifiers in the route identity descriptor.
     *
     * @param string ...$platforms
    */
    public function platforms(string ...$platforms): self
    {
        $normalized = array_values(array_unique(array_map('strtolower', $platforms)));
        return $this->attr('platforms', $normalized);
    }

    /**
     * Mark the route identity as deprecated with an optional replacement hint.
    */
    public function deprecated(bool $state = true, ?string $replacement = null): self
    {
        $meta = $this->attr('deprecated', $state);
        return $replacement !== null ? $meta->attr('deprecated_replacement', $replacement) : $meta;
    }

    /**
     * Check whether this route identity is marked as deprecated.
    */
    public function isDeprecated(): bool
    {
        return (bool) ($this->options['deprecated'] ?? false);
    }

    // =========================================================================
    // 5. INTROSPECTION & UTILITY GETTERS (first, last, size, isEmpty)
    // =========================================================================

    /**
     * jQuery-like .first(): Retrieves first pattern or null.
    */
    public function first(): ?string
    {
        return $this->patterns[0] ?? null;
    }

    /**
     * jQuery-like .last(): Retrieves last pattern or null.
    */
    public function last(): ?string
    {
        $count = count($this->patterns);
        return $count > 0 ? $this->patterns[$count - 1] : null;
    }

    /**
     * jQuery-like .size() / length: Returns the number of defined patterns.
    */
    public function size(): int
    {
        return count($this->patterns);
    }

    /**
     * Checks if patterns array is empty.
    */
    public function isEmpty(): bool
    {
        return empty($this->patterns);
    }

    /**
     * Checks if at least one pattern is defined.
    */
    public function isNotEmpty(): bool
    {
        return !empty($this->patterns);
    }

    /**
     * jQuery-like .clone(): Explicit clone helper (returns clean immutable copy).
    */
    public function clone(): self
    {
        return new self($this->kind, $this->patterns, $this->options);
    }

    // =========================================================================
    // 7. HIGH-PERFORMANCE HASHING & ZERO-DEPENDENCY EXPORT
    // =========================================================================

    /**
     * Convert descriptor to array payload.
     *
     * @return array{kind: string, patterns: list<string>, options: array<string, mixed>, signature: string}
    */
    public function toArray(): array
    {
        return [
            'kind'      => $this->kind,
            'patterns'  => $this->patterns,
            'options'   => $this->options,
            'signature' => $this->signature(),
        ];
    }

    /**
     * Native JsonSerializable support.
    */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Deterministic serialization of the RouteMeta options array.
     * Ultra-fast deterministic signature using xxh128 engine (3-5x faster than md5).
     * 
     * Compute a fast deterministic signature for a RouteMeta instance.
    */
    public function signature(): string
    {
        return $this->kind . ':' . \hash(
            algo: 'xxh128',
            data: \json_encode([$this->patterns, $this->options], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)
        );

        /*return $this->kind
            . "\x1F"
            . \implode("\x1E", $this->patterns)
            . "\x1F"
            . self::serializeOptions($this->options);*/
    }

    /**
     * @param  array<string|int, mixed>  $options
    */
    public static function serializeOptions(array $options): string
    {
        if ($options === []) {
            return '';
        }

        \ksort($options);

        return \json_encode($options, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: '';
    }

    /**
     * Stringable representation yielding deterministic identity signature.
    */
    public function __toString(): string
    {
        return $this->signature();
    }
}

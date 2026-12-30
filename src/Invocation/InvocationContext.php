<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

use KrubiK\Krubot;
use KrubiK\DTOs\Message;
use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Render\RenderAura;
use KrubiK\Invocation\FlowDNA;
use KrubiK\Filters\Core\Enums\MagicDNA;

use ArrayAccess;
use BackedEnum;
use Stringable;
use Throwable;
use UnitEnum;

/**
 * Unified ContextData & InvocationContext — RC.9+ Final Edition.
 * Immutable snapshot of runtime facts available to every registered extension callback.
 * The single, bounded, immutable source of truth for all MagicFilter resolutions.
 *
 * Two roles, one allocation:
 *   1. Bounded, immutable ContextData — the authoritative invocation snapshot.
 *   2. Data/Context authority — every "what is X in this invocation?" question lives here.
 *
 * Zero-allocation merged architecture for PHP 8.2+ / PHP 8.5+ with O(1) property resolution.
 *
 * SkillTools cooperates but owns only the DSL.  Any data primitive (get,
 * first, string, snake, camel, …) lives HERE.  Any *Core accessor (platform,
 * messageText) has a non-allocating Core variant so SkillTools can delegate
 * without building an InvocationContext.
 *
 * DI invariant: InvocationContext depends only on DTOs (UniversalInboundUpdate,
 * Message, Krubot, RenderAura).  It NEVER imports anything from Filters.
 * 
 * RC.9+: `$era` accepts either a plain lowercase string OR a MagicDNA enum.
 * Both produce an identical `$kind` string so legacy comparisons are unbroken.
 * 
 * RC.9+: `gen($era)` accepts string|MagicDNA.
 * `$kind` stores the lowercase string value for full BC.
 * New typed accessor `dna()` returns the MagicDNA enum.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class InvocationContext
{
    /**
     * Fast lookup table for always-resolvable update keys (short-circuit cascade &| O(1) isset check instead of in_array).
     *
     * @var array<string, true>
    */
    private const UPDATE_CORE_KEYS = [
        'text' => true, 'chatId' => true, 'chat_id' => true,
        'senderId' => true, 'from.id' => true, 'user.id' => true,
        'messageId' => true, 'platform' => true, 'type' => true,
        'timestamp' => true, 'webAppData' => true,
        'source' => true, 'auxData' => true, 'coreData' => true,
        'effectiveData' => true, 'essence' => true,
    ];

    public readonly bool $hasPrimaryValue;
    public readonly string $era;

    // Laravel data_get(...) will return null if no matches has been found, if we want to distinguish a `null` val and a -missing-key entry we need ::
    private const MIS_VAL_FALLBACK = '__KRUBIK_xMISFOUND__';

    /**
     * Construct a InvocationContext instance (or unified Invocation snapshot).
     *
     * Note: `$update` remains nullable exclusively when instantiated via `InvocationContext::gen()`
     * where an arbitrary `$update` payload may be passed in `$rawUpdate`.
     *
     * @param array<string, mixed> $injected
     * @param array<string, mixed> $runtimeContext
     * @param array<string, mixed> $extras
    */
    private function __construct(
        public readonly ?UniversalInboundUpdate $update = null,
        public readonly ?Message $message = null,
        public readonly ?Krubot $bot = null,
        public readonly array $injected = [],    // data injected by previous filters
        public readonly ?RenderAura $aura = null,
        public readonly string $kind = '',
        public readonly mixed $value = null,
        public readonly mixed $initialValue = null,
        public readonly mixed $rawUpdate = null,
        public readonly ?self $filterContext = null,
        public readonly array $runtimeContext = [],
        public readonly array $extras = [],
        public readonly bool $primaryValue = true,
    ) {
        $this->hasPrimaryValue = $primaryValue;
        $this->era = $kind;
    }

    // =========================================================================
    // ═══ Factories ═══════════════════════════════════════════════════
    // SECTION 1: InvocationContext API (Factory, DNA Enum & Parameter Bag)
    // =========================================================================

    /**
     * @param array<string, mixed> $runtimeContext
     * @param array<string, mixed> $extras
    */
    public static function make(
        ?UniversalInboundUpdate $update = null,
        ?Message $message = null,
        ?Krubot $bot = null,
        array $injected = [],
        ?RenderAura $aura = null,
        string $kind = '',
        mixed $value = null,
        mixed $initialValue = null,
        mixed $rawUpdate = null,
        ?self $filterContext = null,
        array $runtimeContext = [],
        array $extras = [],
        bool $primaryValue = true,
    ): self {
        return new self(
            update: $update, message: $message, bot: $bot,
            injected: $injected, aura: $aura,
            kind: $kind, value: $value, initialValue: $initialValue,
            rawUpdate: $rawUpdate, filterContext: $filterContext,
            runtimeContext: $runtimeContext, extras: $extras,
            primaryValue: $primaryValue,
        );
    }

    /**
     * Named constructor for runtime invocation snapshots.
     * Accepts either a raw lowercase era string OR a `FlowDNA` / `MagicDNA` enum case.
     *
     * @param string|MagicDNA $era   Plain lowercase kind/era string OR MagicDNA case.
     *                               All are normalised to the same lowercase string
     *                               so all existing code comparing $ctx->kind === 'operator'
     *                               continues to work without any changes.
    */
    public static function gen(
        string|FlowDNA|BackedEnum $dna,
        mixed $value = null,
        mixed $initialValue = null,
        mixed $update = null,
        ?self $filterContext = null,
        array $runtimeContext = [],
        array $extras = [],
        bool $primaryValue = true,
    ): self {

        // Normalise once at construction; zero runtime overhead thereafter.
        $dnaStr = $dna instanceof BackedEnum ? (string) $dna->value : strtolower((string) $dna);
        $typedUpdate = $update instanceof UniversalInboundUpdate ? $update : $filterContext?->update;

        return new self(
            update: $typedUpdate,
            message: $filterContext?->message,
            bot: $filterContext?->bot,
            injected: $filterContext?->injected ?? [],
            aura: $filterContext?->aura,
            kind: $dnaStr,
            value: $value,
            initialValue: $initialValue,
            rawUpdate: $typedUpdate?->coreData ?? $update,
            filterContext: $filterContext,
            runtimeContext: $runtimeContext,
            extras: $extras,
            primaryValue: $primaryValue,
        );
    }

    public static function ignite(mixed $input = null): self
    {
        if (\is_array($input)) {
            return new self(
                injected: $input, kind: 'value',
                value: $input, initialValue: $input, rawUpdate: $input,
                runtimeContext: $input, primaryValue: true,
            );
        }
        return new self(
            kind: 'value', value: $input, initialValue: $input,
            rawUpdate: $input, primaryValue: true,
        );
    }

    public static function fromValue(mixed $input): self
    {
        return self::ignite($input);
    }

    // ═══ DNA ════════════════════════════════════════════════════════

    /**
     * Typed enum accessor — returns the MagicDNA enum case for $this->kind.
     * Throws when the stored string is not a valid MagicDNA value
     * (which can only happen if legacy code passed an unrecognised string).
     *
     * @throws \ValueError When `$this->kind` is not a valid FlowDNA backing value.
    */
    public function dna(): FlowDNA&BackedEnum
    {
        return MagicDNA::from($this->kind);
    }

    /**
     * Null-safe variant of `dna()` for unrecognised legacy strings && callers that accept custom/adhoc era strings.
     * +
     * Resilient null-safe resolver guarding against uninitialized or non-string state.
    */
    public function tryDna(): (FlowDNA&BackedEnum)|null
    {
        return is_string($this->kind) ? MagicDNA::tryFrom($this->kind) : null;
    }

    // ═══ Parameter Bag ══════════════════════════════════════════════

    /**
     * Build the flat parameter dictionary used for reflection/callable injection.
     * Preserves 100% of legacy InvocationContext aliases.
     *
     * @param array<string, mixed> $explicit
     * @return array<string, mixed>
    */
    public function parameterBag(array $explicit = []): array
    {
        $resolvedUpdate = $this->rawUpdate ?? $this->update ?? ($this->runtimeContext['update'] ?? $this->runtimeContext['event'] ?? null);
        $resolvedCtx    = $this->filterContext ?? ($this->update !== null ? $this : ($this->runtimeContext['filter_context'] ?? $this->runtimeContext['fc'] ?? null));
        $resolvedBot    = $this->bot ?? $this->filterContext?->bot ?? ($this->runtimeContext['bot'] ?? $this->runtimeContext['warlord'] ?? null);
        $resolvedMsg    = $this->message ?? $this->filterContext?->message ?? ($this->runtimeContext['message'] ?? null);
        $resolvedArgs   = $this->runtimeContext['args'] ?? $this->runtimeContext['arguments'] ?? null;

        return array_replace(
            $this->runtimeContext,
            [
                'value' => $this->value, 'actual' => $this->value, 'current' => $this->value,
                'initialValue' => $this->initialValue, 'initial_value' => $this->initialValue, 'subject' => $this->initialValue,
                'update' => $resolvedUpdate, 'event' => $resolvedUpdate,
                'filterContext' => $resolvedCtx, 'filter_context' => $resolvedCtx, 'ctx' => $resolvedCtx,
                'context' => $this->runtimeContext,
                'bot' => $resolvedBot, 'warlord' => $resolvedBot,
                'message' => $resolvedMsg, 'msg' => $resolvedMsg,
                'args' => $resolvedArgs, 'arguments' => $resolvedArgs,
                'params' => $this->runtimeContext['params'] ?? $resolvedArgs,
                'extras' => $this->extras,

                // Both forms always available — string for BC, enum for new code.
                'kind' => $this->kind,
                'dna' => $this->tryDna(),
            ],
            $this->extras,
            $explicit,
        );
    }

    // =========================================================================
    // ═══ Resolution ═════════════════════════════════════════════════
    // SECTION 2: Core InvocationContext Path Resolution & Immutability
    // =========================================================================

    /**
     * Resolve a dotted path against the allowed sources.
     * Order of lookup (fast → slow):
     * 1. injected
     * 2. update (heart)
     * 3. message
     * 4. bot helpers
     * 5. aura
    */
    public function hunt(string $path): mixed
    {
        if ($path === '') return null;

        // 1. Injected data (highest priority – e.g. CommandObject)
        if (array_key_exists($path, $this->injected)) {
            return $this->injected[$path];
        }

        // Support nested injected: 'command.args'
        if (str_contains($path, '.')) {
            $injectedVal = data_get($this->injected, $path, self::MIS_VAL_FALLBACK);
            if ($injectedVal !== self::MIS_VAL_FALLBACK) return $injectedVal;

            if (str_starts_with($path, 'update.'))  return $this->resolveFromUpdate(substr($path, 7));
            if (str_starts_with($path, 'bot.'))     return $this->resolveFromBot(substr($path, 4));
            if (str_starts_with($path, 'aura.'))    return $this->aura ? data_get($this->aura, substr($path, 5)) : null;
            if (str_starts_with($path, 'message.')) {

                // return $this->message ? data_get($this->message, substr($path, 8)) : null;

                $sub = substr($path, 8);
            
                // 1. Direct Message DTO access (existing behavior)
                if ($this->message !== null) {
                    $fromMessage = data_get($this->message, $sub);
                    if ($fromMessage !== null) return $fromMessage;
                }
            
                // 2. Fall back to raw message payload (effectiveData) — NEW
                //    When Message DTO is absent (common in tests / fresh updates),
                //    `message.document` should resolve to effectiveData.document.
                if ($this->update !== null && is_array($this->update->effectiveData)) {
                    $fromEffective = data_get($this->update->effectiveData, $sub);
                    if ($fromEffective !== null) return $fromEffective;
                }
            
                return null;
            }
        }

        // 2. UniversalInboundUpdate (primary normalized source)
        if ($this->update !== null) {
            $fromUpdate = $this->resolveFromUpdate($path);
            if ($fromUpdate !== null || isset(self::UPDATE_CORE_KEYS[$path])) {
                return $fromUpdate;
            }
        }

        // 3. Message entity
        if ($this->message !== null) {
            $fromMessage = data_get($this->message, $path);
            if ($fromMessage !== null) return $fromMessage;
        }

        // 4. Bot instance helpers (controlled)
        if ($this->bot !== null) {
            $fromBot = $this->resolveFromBot($path);
            if ($fromBot !== null) return $fromBot;
        }

        // 5. RenderAura
        return $this->aura ? data_get($this->aura, $path) : null;
    }

    public function investigate(string $path): mixed
    {
        return $this->hunt($path);
    }

    private function resolveFromUpdate(string $subPath): mixed
    {
        if ($this->update === null) return null;

        return match ($subPath) {
            'text' => $this->update->text,
            'chatId', 'chat_id' => $this->update->chatId,
            'senderId', 'from.id', 'user.id' => $this->update->senderId,
            'messageId' => $this->update->messageId,
            'platform' => $this->update->platform,
            'type' => $this->update->type,
            'timestamp' => $this->update->timestamp,
            'webAppData' => $this->update->webAppData,
            'source' => $this->update->source,
            'auxData' => $this->update->auxData,
            'coreData' => $this->update->coreData,
            'effectiveData' => $this->update->effectiveData,
            'essence' => $this->update->essence,
            'button_id' => $this->update->auxData['button_id'] ?? null,
            default => data_get($this->update, $subPath)
                ?? data_get($this->update->essence, $subPath)
                ?? data_get($this->update->coreData, $subPath)
                ?? data_get($this->update->effectiveData, $subPath),
        };
    }

    private function resolveFromBot(string $subPath): mixed
    {
        if ($this->bot === null) return null;

        return match (true) {
            $subPath === 'platform' => self::botPlatform($this->bot),
            $subPath === 'user' => $this->bot->user(),
            str_starts_with($subPath, 'user.') => data_get($this->bot->user(), substr($subPath, 5)),
            str_starts_with($subPath, 'userStorage.') => $this->bot->userStorage()->get(substr($subPath, 12)),
            $subPath === 'chatId' => $this->bot->getChatId(),
            default => data_get($this->bot, $subPath),
        };
    }

    private static function botPlatform(?Krubot $bot): ?string
    {
        if ($bot === null) return null;

        foreach (['resolveCurrentPlatform', 'getPlatform', 'platform'] as $method) {
            if (method_exists($bot, $method)) {
                try {
                    $result = $bot->{$method}();
                    if ($result !== null && $result !== '') {
                        return is_string($result) ? $result : (string) $result;
                    }
                } catch (Throwable) { continue; }
            }
        }

        if (property_exists($bot, 'driver_alias') && is_string($bot->driver_alias) && $bot->driver_alias !== '') {
            return $bot->driver_alias;
        }

        return null;
    }

    // ═══ Immutability ═══════════════════════════════════════════════

    /**
     * Return a new immutable instance with additional injected data merged in.
     * Create a new context with additional injected data (immutable).
     *
     * @param array<string, mixed> $data
    */
    public function withInjected(array $data): self
    {
        if ($data === []) return $this;

        return new self(
            update: $this->update, message: $this->message, bot: $this->bot,
            injected: array_replace($this->injected, $data),
            aura: $this->aura, kind: $this->kind, value: $this->value,
            initialValue: $this->initialValue, rawUpdate: $this->rawUpdate,
            filterContext: $this->filterContext, runtimeContext: $this->runtimeContext,
            extras: $this->extras, primaryValue: $this->primaryValue,
        );
    }

    // =========================================================================
    // ═══ Instance Accessors ═════════════════════════════════════════
    // SECTION 3: Static Convenience Accessors & Magic Bridge
    // =========================================================================

    public function getText(): ?string
    {
        $val = $this->hunt('text') ?? $this->hunt('caption');
        return is_scalar($val) ? (string) $val : null;
    }

    public function getChatId(): string|int|null
    {
        return $this->hunt('chatId');
    }

    public function getSenderId(): string|int|null
    {
        return $this->hunt('senderId');
    }

    public function getCallbackData(): ?string
    {
        $val = $this->hunt('callback_query.data')
            ?? $this->hunt('button_id')
            ?? $this->hunt('data');
        return is_scalar($val) ? (string) $val : null;
    }

    // ──────────────────────────────────────────────────────────────────────
    // RC.9: THE MAGIC BRIDGE | STATIC SIDE OF THE CLASS
    // ═══ Static Bridges (DSL-friendly signatures) ═════════════════════════
    // ──────────────────────────────────────────────────────────────────────

    /**
     * Fast, defensive bridge between InvocationContext and common update/message shapes.
     * Resolve *any* named value from a filter's runtime context bag.
     *
     * RC.9 addition: ::value($context) — the magic bridge that makes Db*** filters
     * genuinely useful. Db filters previously received a raw `$update` and a plain
     * `array $context` and had to guess how to get the sender/chat ID.
     *
     * With ::value($context) any filter can pull *any* named value from the
     * live InvocationContext in one call — no guessing, no custom path-walking.
     *
     * Usage inside a filter's __invoke():
     *
     *   $userId = InvocationContext::value($context, 'sender_id');
     *   $state  = InvocationContext::value($context, 'userStorage.state');
     *   $text   = InvocationContext::value($context, 'message.text');
     *
     * Resolution order (first non-null wins):
     *   1. InvocationContext::hunt($key)  — structured path traversal
     *   2. $context[$key]                 — flat runtime bag
     *   3. null
     *
     * This is the ONE method that Db*** whereBuilder closures should call
     * instead of receiving obscure ($update, $context) pairs and hoping for the best.
     *
     * @param array<string, mixed> $context  The $context array passed to __invoke()
     * @param string               $key      Dot-notation path or flat key
    */
    public static function value(array $context, string $key): mixed
    {
        $filterContext = $context['filter_context'] ?? $context['fc'] ?? null;
        if ($filterContext instanceof self) {
            $val = $filterContext->hunt($key);
            if ($val !== null) return $val;
        }

        // Flat runtime bag fallback (e.g. 'bot', 'message', 'extra_injects')
        if (array_key_exists($key, $context)) return $context[$key];
        return data_get($context, $key);
    }

    /**
     * Convenience: pull sender_id from context in one call.
     * Checks common paths in order of specificity.
     *
     * @param array<string, mixed> $context
    */
    public static function senderId(mixed $event, array $context = []): string|int|null
    {
        if ($event instanceof UniversalInboundUpdate && $event->senderId !== null) {
            return $event->senderId;
        }

        $fc = $context['filter_context'] ?? $context['fc'] ?? null;
        if ($fc instanceof self && $fc->update !== null && $fc->update->senderId !== null) {
            return $fc->update->senderId;
        }

        foreach (['sender_id', 'from.id', 'message.from.id', 'update.from.id', 'user.id'] as $key) {
            $value = self::value($context, $key) ?? self::get($event, $key);
            if (is_int($value) || (is_string($value) && $value !== '')) return $value;
        }
        return null;
    }

    /**
     * Convenience: pull chat_id from context in one call.
     *
     * @param array<string, mixed> $context
    */
    public static function chatId(mixed $event, array $context = []): string|int|null
    {
        if ($event instanceof UniversalInboundUpdate && $event->chatId !== null) {
            return $event->chatId;
        }

        $fc = $context['filter_context'] ?? $context['fc'] ?? null;
        if ($fc instanceof self && $fc->update !== null && $fc->update->chatId !== null) {
            return $fc->update->chatId;
        }

        // Context implementations may expose flattened paths instead.
        foreach (['chat_id', 'chat.id', 'message.chat.id', 'update.chat.id'] as $key) {
            $value = self::value($context, $key) ?? self::get($event, $key);
            if (is_int($value) || (is_string($value) && $value !== '')) return $value;
        }
        return null;
    }

    // ═══ Message & Platform — Core + Instance ═══════════════════════

    public static function messageText(self $context): ?string
    {
        return self::messageTextCore($context->update, $context->message);
    }

    public static function messageTextCore(?UniversalInboundUpdate $update = null, ?Message $message = null): ?string
    {
        if ($update !== null && $update->text !== null && $update->text !== '') {
            return $update->text;
        }

        if ($message !== null && $message->heart !== null && $message->heart->text !== null && $message->heart->text !== '') {
            return $message->heart->text;
        }

        if ($update !== null && is_array($update->effectiveData)) {
            foreach (['text', 'caption'] as $k) {
                if (isset($update->effectiveData[$k]) && is_scalar($update->effectiveData[$k])) {
                    $v = (string) $update->effectiveData[$k];
                    if ($v !== '') return $v;
                }
            }
        }

        if ($update !== null && $update->essence !== null) {
            foreach (['message.text', 'message.caption', 'callback_query.data'] as $p) {
                $t = data_get($update->essence, $p);
                if (is_string($t) && $t !== '') return $t;
                if (is_int($t) || is_float($t)) return (string) $t;
            }
        }

        if ($message !== null) {
            foreach (['text', 'caption'] as $k) {
                $v = self::get($message, $k);
                if (is_string($v) && $v !== '') return $v;
                if (is_int($v) || is_float($v)) return (string) $v;
            }
        }

        return null;
    }

    public static function platform(self $context): ?string
    {
        return self::platformCore($context->update, $context->message, $context->bot);
    }

    public static function platformCore(
        ?UniversalInboundUpdate $update = null,
        ?Message $message = null,
        ?Krubot $bot = null,
    ): ?string {
        if ($update !== null) {
            $s = self::str($update->platform);
            if ($s !== null) return $s;
        }

        if ($message !== null && $message->heart !== null) {
            $s = self::str($message->heart->platform);
            if ($s !== null) return $s;
        }

        return self::botPlatform($bot);
    }

    // ═══ Data Primitives ════════════════════════════════════════════

    /** Unified path reader: dotted paths, snake/camel variants, method invocation, data_get fallback. */
    public static function get(mixed $target, string $path): mixed
    {
        if ($target === null || $path === '') return null;

        if (str_contains($path, '.')) {
            foreach (explode('.', $path) as $segment) {
                $target = self::get($target, $segment);
                if ($target === null) return null;
            }
            return $target;
        }

        if (is_object($target)) {
            try {
                if (property_exists($target, $path) || isset($target->{$path})) {
                    return $target->{$path};
                }
            } catch (Throwable) {}

            if (method_exists($target, $path)) {
                try {
                    return $target->{$path}();
                } catch (Throwable) {}
            }

            $snake = self::snake($path);
            $camel = self::camel($path);
            foreach ([$snake, $camel] as $alt) {
                if ($alt === $path) continue;
                try {
                    if (property_exists($target, $alt) || isset($target->{$alt})) {
                        return $target->{$alt};
                    }
                } catch (Throwable) {}
            }
        }

        if (is_array($target)) {
            if (array_key_exists($path, $target)) return $target[$path];
            $snake = self::snake($path);
            if ($snake !== $path && array_key_exists($snake, $target)) return $target[$snake];
            $camel = self::camel($path);
            if ($camel !== $path && $camel !== $snake && array_key_exists($camel, $target)) {
                return $target[$camel];
            }
        }

        if ($target instanceof ArrayAccess) {
            try {
                if ($target->offsetExists($path)) return $target[$path];
                $snake = self::snake($path);
                if ($snake !== $path && $target->offsetExists($snake)) return $target[$snake];
            } catch (Throwable) {}
        }

        try {
            return data_get($target, $path);
        } catch (Throwable) {}

        return null;
    }

    public static function seekFor(mixed $root, string ...$paths): mixed
    {

        if($root === null)
            return null;

        foreach ($paths as $path) {
            $v = self::get($root, $path);
            if ($v !== null) return $v;
        }
        return null;
    }

    public static function first(mixed $root, string ...$paths): mixed
    {
        return self::seekFor($root, ...$paths);
    }

    public static function firstAcross(array $roots, string ...$paths): mixed
    {
        foreach ($roots as $root) {
            foreach ($paths as $path) {
                $v = self::get($root, $path);
                if ($v !== null) return $v;
            }
        }
        return null;
    }

    public static function firstNonNull(mixed ...$values): mixed
    {
        foreach ($values as $v) {
            if ($v !== null) return $v;
        }
        return null;
    }

    public static function read(mixed $target, string|int $key): mixed
    {
        if ($target === null) {
            return null;
        }

        if (is_array($target)) {
            return array_key_exists($key, $target) ? $target[$key] : data_get($target, (string) $key);
        }

        if ($target instanceof ArrayAccess && $target->offsetExists($key)) {
            return $target->offsetGet($key);
        }

        if (is_object($target)) {
            $prop = (string) $key;
            if ( isset($target->{$prop}) || property_exists($target, $prop) ) {
                try {
                    return $target->{$prop};
                } catch (Throwable) {
                    // Property may be private/protected or uninitialized; fall through to data_get.
                }
            }

            if (method_exists($target, $prop)) {
                try {
                    return $target->{$prop}();
                } catch (Throwable) {
                    // Method requires arguments or threw; fall through.
                }
            }
        }

        return data_get($target, (string) $key);
    }

    public static function str(mixed $value): ?string
    {
        if ($value === null) return null;
        if ($value instanceof BackedEnum) return (string) $value->value;
        if (is_string($value)) return $value !== '' ? $value : null;
        if (is_int($value) || is_float($value)) return (string) $value;
        if ($value instanceof UnitEnum) {
            if (method_exists($value, 'value')) {
                $v = $value->value();
                if (is_string($v) && $v !== '') return $v;
                return $value->name;
            }
            return strtolower($value->name);
        }
        if ($value instanceof Stringable) {
            $s = (string) $value;
            return $s !== '' ? $s : null;
        }
        return null;
    }

    /** @deprecated Use string() */
    public static function enumString(mixed $value): ?string
    {
        return self::str($value);
    }

    public static function arrayValue(mixed $value): ?array
    {
        if (is_array($value)) return $value;
        if ($value instanceof \Traversable) return iterator_to_array($value, true);
        return null;
    }

    public static function snake(string $name): string
    {
        $name = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1_$2', $name) ?? $name;
        return strtolower(preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name) ?? $name);
    }

    public static function camel(string $name): string
    {
        if (!str_contains($name, '_')) return $name;
        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', strtolower($name)))));
    }

    public static function normalizedKey(string $name): string
    {
        return strtolower(str_replace('_', '', $name));
    }
}

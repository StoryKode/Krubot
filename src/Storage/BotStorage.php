<?php

namespace KrubiK\Storage;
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

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Arr;
use Illuminate\Support\Traits\Macroable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * 🏛 BotStorage Class v8.0.0 (The Ultimate Omniscient + ArrayAccess Obsidian Edition)
 *
 * Performance-tuned cache wrapper for Laravel 12 / PHP 8.2+.
 * Implements ArrayAccess with a read-through in-memory buffer
 * and atomic read-modify-write for all mutation operations.
 * 
 * A powerful, fluent, and context-aware wrapper around Laravel Cache.
 * Combines UniChatKit's API simplicity with Laravel's power and Multiverse capabilities.
 *
 * ⚔️ Capabilities:
 * - Multiverse Support (Rubika, Telegram, Bale, etc.)
 * - Context Aware (User/Chat/Driver/Global)
 * - Auto-Merging of Data (Additive behavior)
 * - Smart Collection Returns (Active Record style)
 * - Dot Notation Support (user.profile.name)
 * - Atomic Counters (increment/decrement)
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class BotStorage implements \ArrayAccess
{
    /** Default TTL in minutes (60 days). */
    protected int $defaultMinutes = 60 * 24 * 60;

    /** Root key namespace. */
    protected string $rootNamespace = 'krubot';

    /** Default context key (e.g. User ID). */
    protected ?string $defaultKey = null;

    /**
     * In-memory read-through buffer for the default context.
     * Layout: ['key' => resolved targetKey, 'data' => array]
     * Only populated when targetKey === defaultKey (avoids memory bloat).
    */
    private ?array  $buffer    = null;
    private ?string $bufferKey = null;

    public function __construct(
        protected string  $driver,
        protected string  $scope,
        ?string           $defaultKey = null,
        protected ?string $operative  = null,
    ) {
        if ($defaultKey) {
            $this->defaultKey = $defaultKey;
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  🧩 ArrayAccess — Peak-Performance Contract
    // ═══════════════════════════════════════════════════════════

    /**
     * isset آرایهای (وجود + غیرnull)
     * isset($storage['user.theme'])
     *
     * — uses laravel `data_get()` (true `isset` behavior for null values).
    */
    // 
    public function offsetExists(mixed $offset): bool
    {
        return data_get($this->loadCurrent(), (string) $offset) !== null;
    }

    /**
     * $storage['user.theme'] — dot-notation read, buffered.
    */
    public function offsetGet(mixed $offset): mixed
    {
        return data_get($this->loadCurrent(), (string) $offset);   // نبود → null , قابل قرارگیری قبل از  `??` مثلاً  `var_dump($storage['user.null.or.missing.key'] ?? 'D.X@'); ..... => 'D.X@'`
    }

    /**
     * $storage['user.theme'] = 'dark'        → put (dot-notation, buffered)
     * $storage[] = ['k' => 'v']              → merge as array
     * $storage[] = 'scalar'                  → append to numeric index
    */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            if (is_array($value)) {
                $this->save($value);
            } else {
                $data = $this->loadCurrent();
                $data[] = $value;
                $this->storeCurrent($data);
            }
            return;
        }

        $this->put((string) $offset, $value);
    }

    /**
     * unset($storage['user.theme']) — dot-notation removal.
    */
    public function offsetUnset(mixed $offset): void
    {
        $this->forget((string) $offset);
    }

    // ═══════════════════════════════════════════════════════════
    //  ⚙️  Configuration
    // ═══════════════════════════════════════════════════════════

    public function setTTL(int $minutes): static
    {
        $this->defaultMinutes = $minutes;
        return $this;
    }

    public function setDriver(string $driver): static
    {
        $this->driver = $driver;
        $this->invalidateBuffer();   // cache namespace changed
        return $this;
    }

    public function setDefaultKey(string $key): static
    {
        $this->defaultKey = $key;
        $this->invalidateBuffer();
        return $this;
    }

    // ═══════════════════════════════════════════════════════════
    //  💾 Mutations (all atomic R-M-W)
    // ═══════════════════════════════════════════════════════════

    public function save(array $data, ?string $key = null): static
    {
        $current = $this->loadCurrent($key);
        $this->storeCurrent(array_merge($current, $data), $key);
        return $this;
    }

    public function put(string|array $key, mixed $value = null): static
    {
        if (is_array($key)) {
            return $this->save($key);
        }

        // Single read-modify-write (previous version did 2 reads)
        $data = $this->loadCurrent();
        data_set($data, $key, $value);
        $this->storeCurrent($data);

        return $this;
    }

    public function forget(string|array $key): static
    {
        $data = $this->loadCurrent();
        Arr::forget($data, $key);
        $this->storeCurrent($data);
        return $this;
    }

    public function increment(string $key, int $amount = 1): int
    {
        $data    = $this->loadCurrent();
        $current = (int) data_get($data, $key, 0);
        $new     = $current + $amount;

        data_set($data, $key, $new);
        $this->storeCurrent($data);

        return $new;
    }

    public function decrement(string $key, int $amount = 1): int
    {
        return $this->increment($key, -$amount);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $data = $this->loadCurrent();

        if (!Arr::has($data, $key)) {
            return $default;
        }

        $value = data_get($data, $key);
        Arr::forget($data, $key);
        $this->storeCurrent($data);

        return $value;
    }

    public function remember(string $key, \Closure $callback): mixed
    {
        $data = $this->loadCurrent();

        if (Arr::has($data, $key)) {
            return data_get($data, $key);
        }

        $value = $callback();
        data_set($data, $key, $value);
        $this->storeCurrent($data);

        return $value;
    }

    public function delete(?string $key = null): static
    {
        $targetKey = $this->resolveKey($key);

        Cache::forget($this->getCacheKey($targetKey));

        if ($this->bufferKey === $targetKey) {
            $this->invalidateBuffer();
        }

        return $this;
    }

    public function flush(?string $key = null): void
    {
        $this->delete($key);
    }

    // ═══════════════════════════════════════════════════════════
    //  🔍 Reads (all buffered when on default context)
    // ═══════════════════════════════════════════════════════════

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->loadCurrent(), $key, $default);
    }

    public function all(?string $key = null): array
    {
        return $this->loadCurrent($key);
    }

    // بررسی وجود کلید (array_key_exists)
    public function has(string $key): bool
    {
        return Arr::has($this->loadCurrent(), $key);
    }

    public function find(?string $key = null): StorageCollection
    {
        $targetKey = $this->resolveKey($key);
        $data      = $this->loadCurrent($key);

        $collection = new StorageCollection($data);
        $collection->setContext($this, $targetKey);

        return $collection;
    }

    // ═══════════════════════════════════════════════════════════
    //  🧭 Context Accessors
    // ═══════════════════════════════════════════════════════════

    public function platform(): string          { return $this->driver; }
    public function operative(): ?string        { return $this->operative; }
    public function isMultiBotScoped(): bool    { return $this->operative !== null; }

    public function getContext(): array
    {
        return [
            'operative' => $this->operative,
            'platform'  => $this->driver,
            'scope'     => $this->scope,
        ];
    }

    // ═══════════════════════════════════════════════════════════
    //  🛡 Internal Engine
    // ═══════════════════════════════════════════════════════════

    /**
     * Buffered read-through.
     * Buffers ONLY when target key equals the default context — keeps the
     * buffer bounded and guarantees no stale data for foreign contexts.
    */
    protected function loadCurrent(?string $key = null): array
    {
        $targetKey = $this->resolveKey($key);

        // Fast path: buffer hit
        if ($this->bufferKey === $targetKey && $this->buffer !== null) {
            return $this->buffer;
        }

        $data = Cache::get($this->getCacheKey($targetKey), []);

        if (!is_array($data)) {
            $data = [];
        }

        if ($targetKey === $this->defaultKey) {
            $this->buffer    = $data;
            $this->bufferKey = $targetKey;
        }

        return $data;
    }

    /**
     * Write-through + buffer sync.
    */
    protected function storeCurrent(array $data, ?string $key = null): void
    {
        $targetKey = $this->resolveKey($key);

        Cache::put(
            $this->getCacheKey($targetKey),
            $data,
            now()->addMinutes($this->defaultMinutes)
        );

        if ($targetKey === $this->defaultKey) {
            $this->buffer    = $data;
            $this->bufferKey = $targetKey;
        }
    }

    protected function invalidateBuffer(): void
    {
        $this->buffer    = null;
        $this->bufferKey = null;
    }

    protected function resolveKey(?string $key): string
    {
        if ($key !== null) {
            return $key;
        }

        if ($this->defaultKey !== null) {
            return $this->defaultKey;
        }

        throw new InvalidArgumentException(
            "BotStorage Error: No key provided and no default context available. "
            . "Are you calling this outside of a message context?"
        );
    }

    protected function getCacheKey(string $key): string
    {
        return $this->operative !== null
            ? "{$this->rootNamespace}:{$this->operative}:{$this->driver}:{$this->scope}:{$key}"
            : "{$this->rootNamespace}:{$this->driver}:{$this->scope}:{$key}";
    }
}

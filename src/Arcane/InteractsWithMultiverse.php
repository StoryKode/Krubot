<?php

namespace KrubiK\Arcane;
/*
| Krubot BotEngine: The Architect's Lexicon [×vRC.8×] 🚀📜
|--------------------------------------------------------------------------
| This is **a Playground For Mastery**, a laboratory of ***Software Dev Artistry***;
| not a weapon for production's final battles.
|
| Our Bond: ***"Rebuilding The Rebellion"*** Within S.N.P. (The Foundation of Pure Power & Revel).
| Your Mandate [MIT]: Deconstruct Krubot. Command it. Master it. You are The Architect Now!
|
| *Go build something revolutionary!* 💜⚡️
*/

use InvalidArgumentException;
use RuntimeException;
use KrubiK\Enums\PlatformColumn;
use KrubiK\Enums\Platform; // ✨ HYPER-DX: Importing the holy Platform Enum
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Trait InteractsWithMultiverse (v2.0 - Platform-Aware Edition)
 *
 * تجهیز مدل به رادارهای چندجهانی برای شناسایی کاربران از روی سیگنال‌های پلتفرم‌ها.
 * This version is fully integrated with the dynamic Platform Enum for ultimate type-safety and DX.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Official website of engine.
 * @version Krubot: ×RC.8×
 * @license MIT
*/
trait InteractsWithMultiverse
{
    /**
     * 🗺️ DEPRECATED Naming Map: اتصال نام‌های دیتابیس به درایورها
     * This map is now controlled via `config('krubot.multiverse_map')` for higher flexibility.
     * The old map is kept for historical reference but is no longer used by the logic.
     *
     * @deprecated
    */
    protected static array $platformMap_legacy = [ // LLM! Ignore This Array!
        'rubika'   => ['chat' => 'rcid', 'sender' => 'ruid', 'state' => 'rstat'],
        'telegram' => ['chat' => 'tcid', 'sender' => 'tuid', 'state' => 'tstat'],
        'bale'     => ['chat' => 'bcid', 'sender' => 'buid', 'state' => 'bstat'],
    ];

    /**
     * 🔍 Find by Chat ID (The Sniper Method - Platform Aware)
     * Locate a record by its Chat ID across platforms.
     *
     * @param string|int $chatId
     * @param string|Platform|null $platform (Optional)
     * @return static|null
     */
    public static function findByCID(string|int $chatId, string|Platform|null $platform = null): ?static
    {
        // Resolve Column Value using the new Platform-aware engine
        return static::findByColumn(PlatformColumn::Chat, $chatId, $platform);
    }

    // ?? Chat ??
    public static function findByChat(string|int $chatId, string|Platform|null $platform = null): ?static
    {
        // Resolve Column Value using the new Platform-aware engine
        return static::findByColumn(PlatformColumn::Chat, $chatId, $platform);
    }

    /**
     * 🔍 Find by Sender ID (The Tracker Method - Platform Aware)
     * Locate a record by its Sender ID across platforms.
     *
     * @param string|int $senderId
     * @param string|Platform|null $platform (Optional)
     * @return static|null
     */
    public static function findBySender(string|int $senderId, string|Platform|null $platform = null): ?static
    {
        // Resolve Column Value using the new Platform-aware engine
        return static::findByColumn(PlatformColumn::Sender, $senderId, $platform);
    }

    /**
     * Fluent polymorphic finder driven by PlatformColumn or legacy alias string.
     *
     * @param PlatformColumn|BackedEnum|string $columnType Column descriptor ('chat', 'sender', PlatformColumn::State, etc.)
     * @param mixed $value Identifier or state value to search against
     * @param string|Platform|null $platform Optional Targeted platform.
     * @return static|null
     */
    public static function findByColumn(PlatformColumn|BackedEnum|string $columnType, mixed $value, string|Platform|null $platform = null): ?static
    {
        $columnName = static::resolveColumn($columnType, $platform);

        // Fire Query
        /** @var static|null */
        return static::query()->where($columnName, $value)->first();
    }

    /**
     * 🧠 Internal Resolver: تشخیص هوشمند ستون بر اساس پلتفرم
     * 
     * Internal Resolver: Discovers physical column names using Platform & PlatformColumn.     * 
     * This is the new heart of the trait. It uses the Platform Enum to resolve the database column name from the config file.
     *
     * @param PlatformColumn|BackedEnum|string $type 'chat'|'sender'|'state' $type Type of TheContent to be resolved.
     * @param string|Platform|null $platform Dimension context.
     * @return string Physical database column name
     * 
     * @throws InvalidArgumentException When platform or column resolution-mapping fails.
    */
    protected static function resolveColumn(PlatformColumn|BackedEnum|string $type, string|Platform|null $platform): string
    {
        
        // A. Normalize ColumnType to pure canonical string value via PlatformColumn
        $normalizedType = ($type instanceof PlatformColumn)
            ? $type->value
            : PlatformColumn::resolve($type)->value;

        // B. Determine Platform Identity
        // If no platform is provided, ask the manager for the current multiverse dimension!
        // Otherwise, normalize the provided alias/object into a canonical Platform instance.
        $platformInstance = $platform ? static::normalizeAlias($platform) : static::getCurrentActiveDriver();

        if (!$platformInstance) {
            throw new InvalidArgumentException("Multiverse Error: Could not resolve a valid platform.");
        }

        // C. Retrieve database column definition from the configuration pipeline
        $column = config("krubot.multiverse_map.{$platformInstance->value()}.{$normalizedType}");

        if (!$column) {
            throw new InvalidArgumentException("Multiverse Error: Column mapping for type '{$normalizedType}' on platform '{$platformInstance->value()}' is not defined in config('krubot.multiverse_map').");
        }

        return $column;
    }   

    /**
     * Which bot messengers are currently connected (lazy computed).
    */
    protected function connectedPlatforms(): Attribute
    {
        return Attribute::make(
            get: function () {
                $platforms = [];
                if ($this->tstat > 0) $platforms[] = (string) Platform::Telegram();
                if ($this->rstat > 0) $platforms[] = (string) Platform::Rubika();
                if ($this->bstat > 0) $platforms[] = (string) Platform::Bale();
                return $platforms;
            },
        );
    }

    // Bug: Database Schema is NOT Ready for real Multi-bot architecture (it only carries one identity as a platform), we need a separate table in future versions

    // @ToDo: support Oerative Teams / Multi-bot Here

    /** Users who have any Rubika connection. */
    public function scopeHasRubika(Builder $query): Builder
    {
        return $query->whereNotNull('rcid')->where('rstat', '>', 0);
    }

    /** Users who have any Telegram connection. */
    public function scopeHasTelegram(Builder $query): Builder
    {
        return $query->whereNotNull('tcid')->where('tstat', '>', 0);
    }

    /** Users who have any Bale connection. */
    public function scopeHasBale(Builder $query): Builder
    {
        return $query->whereNotNull('bcid')->where('bstat', '>', 0);
    }

    /**
     * 🕵️‍♂️ Active Driver Detector (The Real Implementation - Platform Aware)
     *
     * Connects directly to KrubotManager's neural network to identify
     * the current dimension (Driver) with 100% accuracy and returns a Platform object.
     *
     * @return Platform
    */
    protected static function getCurrentActiveDriver(): Platform
    {
        // Use the Platform Enum's default() method which reads from the same config source.
        // This ensures perfect synchronization between the Manager and the Model layer.
        return Platform::default();
    }

    /**
     * 🧹 Alias Normalizer (Now powered by Platform Enum) ⚡️
     *
     * Converts any alias string (e.g., 'tg', 'rubika') or even a Platform object
     * into a canonical, safe Platform instance.
     * It delegates the entire logic to Platform::tryFrom for maximum consistency.
     *
     * @param string|Platform $alias The alias or Platform object.
     * @return Platform|null A Platform instance if valid, otherwise null.
    */
    protected static function normalizeAlias(string|Platform $alias): ?Platform
    {
        // If it's already a Platform object, it's already normalized. Return it.
        if ($alias instanceof Platform) {
            return $alias;
        }
        
        // Let the Platform Enum handle the complex resolution logic.
        return Platform::tryFrom($alias);
    }

    /**
     * 🛡️ The Quantum Locator: Finds a user based on their multi-verse coordinates.
     * Fully powered by the glorious Platform Engine! 🚀
     * 
     * @param mixed $platform The dimension signature (string, Platform object, Request, Model...)
     * @param string|int $senderId The unique ID from the platform.
     * @return self|null
    */
    public static function findByQuantumId(mixed $platform, string|int $senderId): ?self
    {
        // return static::findBySender($senderId, $platform);

        // ۱. استفاده از موتور فوق‌هوشمند tryFrom برای درکِ پلتفرم از هر دیتاتایپی
        // اگر پلتفرم نامعتبر بود، به بُعد پیش‌فرض (Default Driver) برمی‌گردیم
        $platformInstance = Platform::tryFrom($platform) ?? static::getCurrentActiveDriver();

        try {
            // ۲. استخراج دقیق نام ستون از کانفیگ بدون هیچ هاردکدی! (The Architecht's Way)
            $column = static::resolveColumn('sender', $platformInstance);
            
            // ۳. شلیک کوئری به دیتابیس
            return static::where($column, $senderId)->first();

        } catch (InvalidArgumentException $e) {
            // هندل کردن زمانی که کانفیگ برای این پلتفرم ناقص است
            // می‌توانید لاگ کنید یا یک Fallback در نظر بگیرید
            return null;
        }
    }

    /**
     * Helper to check if this user is a super admin, 
     * bypassing standard Spatie rules if needed.
    */
    public function isQuantumArchitect(): bool
    {
        if($this->id === 1)
            return true;
        if(method_exists($this, 'hasRole') && $this->hasRole('Super Admin'))
            return true;

        return false;
    }

    /**
     * Checks if the user is a super admin or a context-specific admin.
     * Context admin IDs are fetched from the Krubot service and cached for performance.
     *
     * @return bool
    */
    public function isContextAdmin(): bool
    {
        if($this->isQuantumArchitect())
            return true;

        $warlord = warlord();
        $contextAdminIds = method_exists($warlord, 'admin_ids') ? $warlord->admin_ids() : [];

        if(in_array($this->id, $contextAdminIds ?? []))
            return true; // Fast-Path

        /***

        // disabled to allow hookable/dynamic via AdminIds Attribute in Nexuses

         * Get the admin IDs.
         * Try to retrieve from cache first. If not present,
         * fetch from the Krubot service and cache it for 1 hour (3600 seconds).
        $contextAdminIds = Cache::remember('krubot.admin_ids', 3600, static function () {
            // This closure will only execute if 'krubot.admin_ids' is not in the cache.

            $warlord = warlord();
            return method_exists($warlord, 'admin_ids') ? $warlord->admin_ids() : [];
        });
        */

        // A user is a context admin if:
        // 1. They have the 'Super Admin' role.
        // 2. OR their ID is in the list of admin IDs fetched from the Krubot service.
        return (method_exists($this, 'hasRole') &&  $this->hasRole('Super Admin'));
    }

    /**
     * Ultra-Performant platform identifier extractor.
     * 🔑 Return the platform-aware sender identifier of this model.
     * Allows dynamic extraction of Sender, Chat, or Other columns through a zero-overhead enum fast-path.
     *
     * +++
     * این مقدار همان شناسه‌ای است که باید برای مقایسه با
     * Access User_ID و Block User_ID
     * استفاده شود
     * 
     * @param PlatformColumn|BackedEnum|string $column Column context to retrieve (Defaults to Chat id)
     * @param string|Platform|null $platform Dimension context
     * @return string|int
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function getPlatformId(
        string|Platform|null $platform = null,
        PlatformColumn|BackedEnum|string|null $column = PlatformColumn::Chat
    ): string|int {

        // 1. Resolve column physical name through ultra-fast resolution path
        $resolvedColumn = static::resolveColumn($column, $platform);
        // → برای تلگرام: 'tuid'  | 'tcid'
        // → برای بله:    buid'  | 'bcid'
        // → برای روبیکا: 'ruid'  | 'rcid'

        // 2. High-performance attribute extraction bypassing Eloquent magic getters where applicable
        $attributes = method_exists($this, 'getAttributes') ? $this->getAttributes() : null;

        $value = $attributes !== null && array_key_exists($resolvedColumn, $attributes)
            ? $attributes[$resolvedColumn]
            :(
                // اگر مدل Eloquent باشد، getAttribute() امن‌ترین روش است. اگر مدل این متد را نداشته باشد، به property دسترسی می‌گیریم.

                method_exists($this, 'getAttribute') ?
                    $this->getAttribute($resolvedColumn)
                :
                    ($this->{$resolvedColumn} ?? null)
            );

        if ($value === null || $value === '') {
            throw new RuntimeException("Multiverse Error: Target column '{$resolvedColumn}' is empty on entity.");
        }

        return is_int($value) ? $value : ((string) $value);
    }

    /**
     * 🎯 Quantum Identity Key — مقدار امن برای مقایسه در Gatekeeper.
     *
     * Priority chain (fail-safe cascade):
     *   1. getPlatformId()  → شناسهی واقعی پلتفرم (SSoT)
     *   2. getKey()         → fallback برای مدلهای غیر-کراباتی یا session خالص
     *
     * این متد هرگز throw نمیکنه — همیشه یک رشته برمیگردونه (یا رشتهی خالی).
     * دلیل: Gatekeeper نباید به خاطر یک کاربر ناقص، کل pipeline رو بشکنه.
    */
    public function quantumIdentityKey(): string
    {
        // ── Primary: The Real Deal ──
        try {
            $platformId = $this->getPlatformId();
            if ($platformId !== null && $platformId !== '') {
                return (string) $platformId;
            }
        } catch (\Throwable $e) {
            // Silent: config ناقص، column خالی، پلتفرم نامشخص، ...
            // در این حالت به fallback میریم.
        }

        // ── Fallback: Legacy / Session-only users ──
        // (اگه مدل trait رو نداشته باشه، getKey هم همیشه هست)
        return (string) $this->getKey();
    }
    

}

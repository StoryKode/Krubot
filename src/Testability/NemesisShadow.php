<?php

declare(strict_types=1);

namespace KrubiK\Testability;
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
| What you see here is the **×ReleaseCandiate v0.9×** release. Why release it now?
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


use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use KrubiK\Drivers\Contracts\MultiverseEnforcer;
use KrubiK\Drivers\Nemesis as KrubotManager;
use KrubiK\Enums\Platform;
use LogicException;
use PHPUnit\Framework\Assert;

/**
 * 👻 NemesisShadow — The Hyper-Intelligent Mirage & Multi-Operative Test Engine —{ KrubiK Simulated System-Resonator }—
 * 
 * @narrative-origin    Jamhuri ya Kenya 🇰🇪
 * @narrative-gender    Yin-Dao ☯️ {-> Resonance Sorceress <-}
 *
 * A drop-in, ultra-performant testability twin for “Nemesis” — The KrubiK Driver Manager.
 * Engineered specifically for test suites, mind-simulators, and phantom request pipelines;
 * without ever mutating the original Nemesis[KrubotManager] class,
 *               or triggering real external I/O.
 *
 * Key Architectural Capabilities:
 * - Zero-I/O Multi-Bot & Operative Team orchestration (Unified or Isolated Phantom clones).
 * - CLI-Trap Bypass so HTTP headers, routes, and webhook JSON payloads resolve naturally inside PHPUnit/Pest.
 * - Hallucination Layer for spoofing headers, webhook payloads, routes, and platforms without HTTP boot overhead.
 * - Zero-Config Resilience (Mirage Config Synthesis) that falls back gracefully when krubot.php is absent.
 * - O(1) Hot-Path Memoization for sub-microsecond driver & platform resolution in high-frequency benchmarks.
 * - Built-in Forensic Telemetry & Fluent Assertions for expressive Developer Experience (DX).
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class NemesisShadow extends KrubotManager
{
    /**
     * Maximum number of resolution events retained in memory to guarantee O(1) memory bounds
     * during massive stress-testing or long-running simulator loops.
    */
    private const MAX_TELEMETRY_RECORDS = 1024;

    /**
     * Canonical platform names recognized during zero-config synthetic resolution.
     *
     * @var list<string>
    */
    private const KNOWN_PLATFORMS = [
        'telegram',
        'rubika',
        'bale',
        'web',
        'webapp',
        'miniapp',
        'cli',
    ];

    /**
     * Explicit override for multi-bot mode; null defers to dynamic detection.
    */
    private ?bool $multiBotOverride = null;

    /**
     * Determines whether each operative/driver pair receives an isolated PhantomFighter clone
     * instead of sharing the primary injected $astralAccess instance.
    */
    private bool $isolateOperatives = false;

    /**
     * Controls whether PHP's CLI SAPI short-circuit in parent KrubotManager is bypassed.
     * Defaults to true because test runners (Pest/PHPUnit) always execute inside CLI.
    */
    private bool $bypassCliTrap = true;

    /**
     * Default fallback regiment name when no explicit, route, header, or config regiment exists.
    */
    private string $fallbackRegiment = 'main';

    /**
     * Explicitly hallucinated platform override for deterministic test scenarios.
    */
    private ?string $hallucinatedPlatform = null;

    /**
     * Simulated route parameters (`driver`, `operative`) for zero-HTTP phantom testing.
     *
     * @var array{driver?: string|null, operative?: string|null}
    */
    private array $phantomRouteParams = [];

    /**
     * Simulated HTTP headers (normalized lowercase keys) for phantom header forensics.
     *
     * @var array<string, string>
    */
    private array $phantomHeaders = [];

    /**
     * Simulated JSON webhook payload for phantom bio-metric autopsy.
     *
     * @var array<string, mixed>|null
    */
    private ?array $phantomPayload = null;

    /**
     * Virtual operative/regiment definitions registered dynamically during tests.
     *
     * @var array<string, array<string, mixed>>
    */
    private array $virtualRegiments = [];

    /**
     * Custom PhantomFighter instances explicitly bound to specific operatives.
     *
     * @var array<string, PhantomFighter>
    */
    private array $operativePhantoms = [];

    /**
     * O(1) memoization table for resolved driver instance names keyed by "regiment::alias".
     *
     * @var array<string, string>
    */
    private array $resolvedNameCache = [];

    /**
     * O(1) memoization table for resolved Platform enums keyed by "regiment::driver".
     *
     * @var array<string, Platform>
    */
    private array $platformCache = [];

    /**
     * Toggleable telemetry ledger flag (can be disabled for pure raw speed benchmarks).
    */
    private bool $telemetryEnabled = true;

    /**
     * Chronological ledger of driver resolutions for test assertions and diagnostics.
     *
     * @var list<array{
     *     regiment: string,
     *     requested: string|null,
     *     resolved: string,
     *     platform: string,
     *     used_primed: bool
     * }>
    */
    private array $telemetry = [];

    private function __construct(
        Application $app,
        private readonly PhantomFighter $astralAccess,
    ) {
        parent::__construct($app);
    }

    public static function evoke(
        Application $app,
        PhantomFighter $phantom
    )
    {
        return new self($app, $phantom);
    }

    /**
     * @throws LogicException If the Shadow attempts to manifest as a Titan.
    */
    public static function genmo(mixed ...$args): static
    {
        throw new LogicException(
            "Forbidden Ascension: NemesisShadow is an ethereal entity (Zero-I/O). " .
            "Attempting to manifest physical form (genmo) via Shadow-Layer is a violation of the Multiverse Laws. " .
            "Use Nemesis::genmo() for physical manifestation."
        );
    }

    // =========================================================================
    //  🧠 CORE MULTI-BOT & PHANTOM DRIVER GATEWAY (LSP-Compliant Overrides)
    // =========================================================================

    /**
     * Resolves the contextual or explicit driver and returns a stamped PhantomFighter.
     *
     * Preserves parent loose parameter signatures to strictly satisfy Liskov Substitution
     * Principle (LSP) across Illuminate\Support\Manager and KrubiK\Drivers\Nemesis.
     *
     * @param mixed       $driver       Driver alias, instance name, Platform, or null.
     * @param string|null $regiment     Target operative/regiment; null resolves contextually.
     * @param bool        $ignorePrimed Whether to ignore a previously primed one-shot enforcer.
    */
    public function driver($driver = null, $regiment = null, $ignorePrimed = false): PhantomFighter
    {
        if ($driver instanceof Platform) {
            $driver = (string) $driver;
        }

        $requestedDriver = is_string($driver) && $driver !== '' ? $driver : null;
        $targetRegiment  = is_string($regiment) && $regiment !== '' ? $regiment : null;
        $usedPrimed      = false;

        // Honor KrubotManager's one-shot primedEnforcer lifecycle seamlessly.
        if (! $ignorePrimed && $requestedDriver === null && $this->primedEnforcer !== null) {
            $primed = $this->primedEnforcer;
            $this->primedEnforcer = null;
            $usedPrimed = true;

            if ($primed instanceof PhantomFighter) {
                $resolvedRegiment = $this->resolveRegimentName($targetRegiment);
                $codeName = $primed->getCodeName() ?: $this->resolveDefaultDriverName($resolvedRegiment);
                $this->stampPhantomIdentity($primed, $codeName, $resolvedRegiment);
                $this->recordTelemetry($resolvedRegiment, $codeName, $codeName, $usedPrimed);

                return $primed;
            }

            if ($primed instanceof MultiverseEnforcer) {
                $requestedDriver = $primed->getCodeName();
            } elseif (is_string($primed) && $primed !== '') {
                $requestedDriver = $primed;
            }
        }

        $resolvedRegiment = $this->resolveRegimentName($targetRegiment);
        $rawDriver        = $requestedDriver ?? $this->resolveDefaultDriverName($resolvedRegiment);
        $resolvedDriver   = $this->resolveDriverName($rawDriver, $resolvedRegiment);

        $cacheKey = $this->driverCacheKey($resolvedRegiment, $resolvedDriver);

        /** @var PhantomFighter $phantom */
        $phantom = $this->drivers[$cacheKey] ??= $this->spawnEnforcer($resolvedDriver, $resolvedRegiment);

        // In Unified Mode, $this->astralAccess is shared across cache keys, so we always
        // refresh its active identity and operative assignment for the current call context.
        if (! $this->isolateOperatives) {
            $this->stampPhantomIdentity($phantom, $resolvedDriver, $resolvedRegiment);
        }

        $this->recordTelemetry($resolvedRegiment, $requestedDriver, $resolvedDriver, $usedPrimed);

        return $phantom;
    }

    /**
     * Alias gateway used by ServiceProvider and Krubot bootstrap pipelines.
    */
    public function enforcer($driver = null, $regiment = null, $ignorePrimed = false): MultiverseEnforcer
    {
        return $this->driver($driver, $regiment, $ignorePrimed);
    }

    /**
     * Overrides the Grand Factory so even direct calls to spawnEnforcer() never instantiate
     * real network drivers (RubikaDriver, TelegramDriver, etc.) or validate real API tokens.
    */
    public function spawnEnforcer(string $driver, string $regiment): PhantomFighter
    {
        $phantom = $this->resolvePhantomInstanceForOperative($regiment);
        $this->stampPhantomIdentity($phantom, $driver, $regiment);

        return $phantom;
    }

    /**
     * Retrieves the underlying PhantomFighter for assertions in tests.
     *
     * - phantomBrain()                      -> returns the primary injected PhantomFighter.
     * - phantomBrain('support')             -> returns the PhantomFighter bound/isolated for 'support'.
     * - phantomBrain('support', 'telegram') -> resolves and returns the exact cached PhantomFighter for support::telegram.
    */
    public function phantomBrain(?string $regiment = null, ?string $driver = null): PhantomFighter
    {
        if ($regiment === null && $driver === null) {
            return $this->astralAccess;
        }

        if ($driver !== null) {
            return $this->driver($driver, $regiment, ignorePrimed: true);
        }

        $resolvedRegiment = $this->resolveRegimentName($regiment);

        if (isset($this->operativePhantoms[$resolvedRegiment])) {
            return $this->operativePhantoms[$resolvedRegiment];
        }

        if ($this->isolateOperatives) {
            return $this->driver(null, $resolvedRegiment, ignorePrimed: true);
        }

        return $this->astralAccess;
    }

    // =========================================================================
    //  🎖️ MULTI-BOT & OPERATIVE TEAMS ORCHESTRATION
    // =========================================================================

    /**
     * Selects an active Regiment/Operative for fluent chain operations.
    */
    public function regiment(?string $name = null): self
    {
        parent::regiment($name);

        return $this;
    }

    /**
     * Fluent alias for regiment() matching KrubiK's Operative terminology.
    */
    public function operative(?string $name = null): self
    {
        return $this->regiment($name);
    }

    /**
     * Determines whether Multi-Bot / Operative isolation mode is active.
     *
     * Priority:
     * 1. Explicit test override via withMultiBot() / asSingleBot().
     * 2. Virtual operative teams registered via deployTeam() / registerOperative().
     * 3. Real application configuration under `krubot.regiments` or `krubot.operatives`.
    */
    public function isMultiBotMode(): bool
    {
        if ($this->multiBotOverride !== null) {
            return $this->multiBotOverride;
        }

        if ($this->virtualRegiments !== [] || $this->operativePhantoms !== []) {
            return true;
        }

        $regiments = $this->config->get('krubot.regiments')
            ?? $this->config->get('krubot.operatives')
            ?? [];

        return is_array($regiments) && $regiments !== [];
    }

    /**
     * Explicitly enables or disables Multi-Bot mode during tests.
    */
    public function withMultiBot(bool $enabled = true, bool $isolateDrivers = false): self
    {
        $this->multiBotOverride = $enabled;
        $this->isolateOperatives = $isolateDrivers;
        $this->flushDriverInstancesCache();

        return $this;
    }

    /**
     * Forces legacy Single-Bot mode regardless of underlying config files.
    */
    public function asSingleBot(): self
    {
        return $this->withMultiBot(enabled: false, isolateDrivers: false);
    }

    /**
     * Enables or disables dedicated PhantomFighter cloning per operative/driver pair.
    */
    public function isolateOperatives(bool $isolate = true): self
    {
        $this->isolateOperatives = $isolate;
        $this->flushDriverInstancesCache();

        return $this;
    }

    /**
     * Registers a single virtual Operative/Regiment with optional synthetic config or dedicated PhantomFighter.
     *
     * @param string                    $regiment        Operative identifier (e.g., 'main', 'support', 'vip').
     * @param array<string, mixed>      $syntheticConfig Optional enforcers, aliases, and champion_enforcer.
     * @param PhantomFighter|null        $customPhantom   Optional dedicated PhantomFighter instance.
    */
    public function registerOperative(
        string $regiment,
        array $syntheticConfig = [],
        ?PhantomFighter $customPhantom = null,
    ): self {
        $this->virtualRegiments[$regiment] = $this->normalizeSyntheticRegimentConfig($regiment, $syntheticConfig);

        if ($customPhantom !== null) {
            $this->operativePhantoms[$regiment] = $customPhantom;
        }

        $this->flushResolutionCaches();

        return $this;
    }

    /**
     * Wires a zero-network, closure-compiled PhantomFighter (via PhantomFighter::conjure)
     * to a specific Operative so payload normalization (e.g. Rubika/Telegram encoding)
     * runs with 100% real driver fidelity without touching external networks.
     *
     * @param string               $regiment Target operative name (e.g., 'main', 'support').
     * @param Platform|string      $platform Target platform pipeline to bind.
     * @param array<string, mixed> $config   Optional driver configuration overrides.
     * @param bool                 $encode   Whether proxy payload transformation is active.
    */
    public function conjureOperative(
        string $regiment,
        Platform|string $platform,
        array $config = [],
        bool $encode = true,
    ): self {
        $resolvedPlatform = $platform instanceof Platform
            ? $platform
            : (Platform::tryFrom($platform) ?? Platform::default());

        // Map Web/MiniApp variants safely onto 'webapp' which exists in PhantomFighter::PLATFORM_MAP
        $conjurablePlatform = match ((string) $resolvedPlatform) {
            'web', 'miniapp' => Platform::tryFrom('webapp') ?? $resolvedPlatform,
            default          => $resolvedPlatform,
        };

        // Ensure Rubika's fail-fast token guard inside createRubikaDriver / RubikaDriver never trips
        $safeConfig = [
            'driver'   => (string) $resolvedPlatform,
            'token'    => '*******',
            'regiment' => $regiment,
            ...$config,
        ];

        $conjuredPhantom = PhantomFighter::conjure($conjurablePlatform, $safeConfig, $encode)
            ->asPlatform($resolvedPlatform);

        return $this->registerOperative(
            regiment: $regiment,
            syntheticConfig: [
                'champion_enforcer' => "{$resolvedPlatform}_{$regiment}",
            ],
            customPhantom: $conjuredPhantom,
        );
    }

    /**
     * Deploys an entire squad of Operatives in one expressive call for Multi-Bot team testing.
     *
     * Supports both list syntax `['main', 'support', 'sales']` and associative config maps
     * `['main' => ['champion_enforcer' => 'telegram_main'], 'support' => [...]]`.
     *
     * @param array<int|string, string|array<string, mixed>> $team
    */
    public function deployTeam(array $team, bool $isolateDrivers = true): self
    {
        $this->multiBotOverride  = true;
        $this->isolateOperatives = $isolateDrivers;

        foreach ($team as $key => $definition) {
            if (is_int($key) && is_string($definition)) {
                $this->registerOperative($definition);
            } elseif (is_string($key) && is_array($definition)) {
                $this->registerOperative($key, $definition);
            }
        }

        $firstOperative = array_key_first($this->virtualRegiments);
        if (is_string($firstOperative) && $firstOperative !== '') {
            $this->fallbackRegiment = $firstOperative;
        }

        $this->flushDriverInstancesCache();

        return $this;
    }

    /**
     * Executes a callback inside an isolated Operative context and guarantees restoration
     * of the previous Regiment state even if an exception is thrown.
     *
     * @template TReturn
     * @param  string                              $regiment
     * @param  Closure(PhantomFighter, self): TReturn $callback
     * @param  string|null                         $driver
     * @return TReturn
    */
    public function withinOperative(string $regiment, Closure $callback, ?string $driver = null): mixed
    {
        $previousForced = $this->currentRegiment;
        $this->regiment($regiment);

        try {
            $enforcer = $this->driver($driver, $regiment);

            return $callback($enforcer, $this);
        } finally {
            $this->currentRegiment = $previousForced;
        }
    }

    /**
     * Returns all currently known Operative names across virtual and real configurations.
     *
     * @return list<string>
    */
    public function operatives(): array
    {
        $configured = $this->config->get('krubot.regiments')
            ?? $this->config->get('krubot.operatives')
            ?? $this->config->get('krubot.bots')
            ?? [];

        $names = array_unique([
            ...array_keys($this->virtualRegiments),
            ...array_keys($this->operativePhantoms),
            ...(is_array($configured) ? array_keys($configured) : []),
        ]);

        return $names !== [] ? array_values($names) : [$this->fallbackRegiment];
    }

    /**
     * Configures the fallback regiment name when no contextual signal is present.
    */
    public function withFallbackRegiment(string $regiment): self
    {
        $this->fallbackRegiment = $regiment;
        $this->flushResolutionCaches();

        return $this;
    }

    // =========================================================================
    //  🌫️ PHANTOM HALLUCINATION API (Zero-HTTP Webhook, Header & Route Spoofing)
    // =========================================================================

    /**
     * Forces threat assessment to resolve to a specific Platform until cleared.
    */
    public function pretendPlatform(Platform|string|null $platform): self
    {
        $this->hallucinatedPlatform = $platform instanceof Platform
            ? (string) $platform
            : ($platform !== null && $platform !== '' ? strtolower($platform) : null);

        return $this;
    }

    /**
     * Controls whether PHP CLI SAPI detection is bypassed during threat assessment.
    */
    public function bypassCliDetection(bool $bypass = true): self
    {
        $this->bypassCliTrap = $bypass;

        return $this;
    }

    /**
     * Injects phantom route parameters (`operative` and/or `driver`) without needing a Laravel Route match.
    */
    public function withPhantomRoute(?string $driver = null, ?string $operative = null): self
    {
        $this->phantomRouteParams = [
            'driver'    => $driver,
            'operative' => $operative,
        ];

        return $this;
    }

    /**
     * Injects simulated HTTP headers (e.g., X-Platform, X-Krubot-Operative, MiniApp InitData)
     * for instant header forensics without constructing a full Symfony/Laravel Request.
     *
     * @param array<string, string> $headers
    */
    public function withPhantomHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->phantomHeaders[strtolower(trim($name))] = $value;
        }

        return $this;
    }

    /**
     * Injects a simulated JSON webhook payload (and optional User-Agent) to trigger
     * genuine bio-metric autopsy (Telegram update_id, Bale User-Agent, Rubika enc_data).
     *
     * @param array<string, mixed> $payload
    */
    public function withPhantomWebhook(array $payload, ?string $userAgent = null): self
    {
        $this->phantomPayload = $payload;

        if ($userAgent !== null) {
            $this->phantomHeaders['user-agent'] = $userAgent;
        }

        return $this;
    }

    /**
     * resetShadow() :: DEEP-CLEANSE VERSION
     * Resets all hallucinated signals, cached clones, primed state, telemetry,
     * AND flushes internal call logs, FIFO mock queues, and memberships across all Phantoms.
     *
     * Ideal for Laravel Octane workers or multi-phase integration tests.
    */
    public function resetShadow(): self
    {
        // Deep-clean the primary PhantomFighter state
        $this->scrubPhantomState($this->astralAccess);

        // Deep-clean any isolated or conjured operative PhantomFighter instances
        foreach ($this->operativePhantoms as $operativePhantom) {
            if ($operativePhantom !== $this->astralAccess) {
                $this->scrubPhantomState($operativePhantom);
            }
        }

        $this->currentRegiment      = null;
        $this->primedEnforcer       = null;
        $this->multiBotOverride     = null;
        $this->isolateOperatives    = false;
        $this->bypassCliTrap        = true;
        $this->hallucinatedPlatform = null;
        $this->phantomRouteParams   = [];
        $this->phantomHeaders       = [];
        $this->phantomPayload       = null;
        $this->virtualRegiments     = [];
        $this->operativePhantoms    = [];
        $this->telemetry            = [];

        $this->flushResolutionCaches();
        $this->flushDriverInstancesCache();

        return $this;
    }

    // =========================================================================
    //  🔎 INTELLIGENT RESOLUTION ENGINE (Zero-Crash + O(1) Memoized)
    // =========================================================================

    /**
     * Resolves the active Regiment/Operative name using a 7-tier priority cascade.
    */
    protected function resolveRegimentName(?string $regiment = null): string
    {
        // 1. Explicit method argument
        if (is_string($regiment) && $regiment !== '') {
            return $regiment;
        }

        // 2. Fluent context set via regiment() / operative()
        if ($this->currentRegiment !== null && $this->currentRegiment !== '') {
            return $this->currentRegiment;
        }

        // 3. Phantom or real Route parameter `/{operative}/{driver}`
        $routeOperative = $this->phantomRouteParams['operative']
            ?? Route::current()?->parameter('operative');
        if (is_string($routeOperative) && $routeOperative !== '') {
            return $routeOperative;
        }

        // 4. Phantom or real `X-Krubot-Operative` HTTP header
        $headerOperative = $this->readHeader('X-Krubot-Operative');
        if ($headerOperative !== null && $headerOperative !== '') {
            return $headerOperative;
        }

        // 5. Explicit global default regiment in config
        $defaultRegiment = $this->config->get('krubot.default_regiment');
        if (is_string($defaultRegiment) && $defaultRegiment !== '') {
            return $defaultRegiment;
        }

        // 6. First registered virtual operative or first configured regiment
        if ($this->virtualRegiments !== []) {
            return (string) array_key_first($this->virtualRegiments);
        }

        $regiments = $this->config->get('krubot.regiments')
            ?? $this->config->get('krubot.operatives')
            ?? [];
        if (is_array($regiments) && $regiments !== []) {
            $first = array_key_first($regiments);
            if (is_string($first) && $first !== '') {
                return $first;
            }
        }

        // 7. Deterministic test fallback ('main' by default, or 'default' if legacy drivers exist)
        if ($this->fallbackRegiment === 'main'
            && ! is_array($this->config->get('krubot.regiments'))
            && is_array($this->config->get('krubot.drivers'))
        ) {
            return 'default';
        }

        return $this->fallbackRegiment;
    }

    /**
     * Resolves any alias, instance name, or Platform shorthand into its canonical Driver instance
     * name for the target Operative, backed by O(1) hot-path memoization.
    */
    public function resolveDriverName(string $alias, ?string $regiment = null): string
    {
        $resolvedRegiment = $this->resolveRegimentName($regiment);
        $memoKey          = "{$resolvedRegiment}::{$alias}";

        if (isset($this->resolvedNameCache[$memoKey])) {
            return $this->resolvedNameCache[$memoKey];
        }

        $botConfig  = $this->getRegimentConfig($resolvedRegiment);
        $enforcers  = $botConfig['enforcers'] ?? [];
        $aliases    = is_array($enforcers['aliases'] ?? null) ? $enforcers['aliases'] : [];
        $normalized = strtolower($alias);

        // Priority 1: Operative-scoped explicit alias (e.g., 'tg' => 'telegram_support')
        if (isset($aliases[$normalized])) {
            return $this->resolvedNameCache[$memoKey] = (string) $aliases[$normalized];
        }

        // Priority 2: Exact configured Driver instance name
        if (isset($enforcers[$alias]) && is_array($enforcers[$alias])) {
            return $this->resolvedNameCache[$memoKey] = $alias;
        }

        // Priority 3: Canonical Platform SSoT resolution
        if ($platform = Platform::tryFrom($alias)) {
            return $this->resolvedNameCache[$memoKey] = $this->resolveDriverForPlatform(
                (string) $platform,
                $resolvedRegiment
            );
        }

        // Priority 4: Configured driver type match
        $matches = [];
        foreach ($enforcers as $name => $config) {
            if ($name === 'aliases' || ! is_array($config)) {
                continue;
            }
            $type = strtolower((string) ($config['driver'] ?? $name));
            if ($type === $normalized) {
                $matches[] = (string) $name;
            }
        }

        if (count($matches) === 1) {
            return $this->resolvedNameCache[$memoKey] = $matches[0];
        }

        // Priority 5: Safe pass-through (never throws or returns void in phantom mode)
        return $this->resolvedNameCache[$memoKey] = $alias;
    }

    /**
     * Resolves the canonical Platform enum for any driver instance name or synthetic multi-bot key.
     *
     * Handles zero-config suffixed names intelligently (e.g. `rubika_support` -> `Platform::Rubika()`).
    */
    public function platformFor(string $driverName, ?string $regiment = null): Platform
    {
        $resolvedRegiment = $this->resolveRegimentName($regiment);
        $memoKey          = "{$resolvedRegiment}::{$driverName}";

        if (isset($this->platformCache[$memoKey])) {
            return $this->platformCache[$memoKey];
        }

        $config = $this->getDriverConfig($driverName, $resolvedRegiment);
        $type   = (string) ($config['driver'] ?? $driverName);

        $platform = Platform::tryFrom($type)
            ?? Platform::tryFrom($driverName)
            ?? $this->inferPlatformFromDriverConvention($driverName, $resolvedRegiment)
            ?? Platform::default();

        return $this->platformCache[$memoKey] = $platform;
    }

    /**
     * Mirage-resilient Regiment configuration resolver.
     *
     * Honors real configurations when present, merges virtual operatives when registered,
     * and synthesizes a zero-crash phantom regiment universe when running configless unit tests.
     *
     * @return array<string, mixed>
    */
    protected function getRegimentConfig(string $regiment): array
    {
        if (isset($this->virtualRegiments[$regiment])) {
            return $this->virtualRegiments[$regiment];
        }

        try {
            return parent::getRegimentConfig($regiment);
        } catch (\Throwable) {
            return $this->normalizeSyntheticRegimentConfig($regiment, []);
        }
    }

    /**
     * Mirage-resilient Driver configuration resolver that never throws on unconfigured phantom strains.
     *
     * @return array<string, mixed>
    */
    protected function getDriverConfig(string $name, string $regiment): array
    {
        $botConfig    = $this->getRegimentConfig($regiment);
        $driverConfig = $botConfig['enforcers'][$name]
            ?? $botConfig['enforcers']["{$name}_{$regiment}"]
            ?? null;

        if (is_array($driverConfig)) {
            return $driverConfig;
        }

        $inferredPlatform = $this->inferPlatformFromDriverConvention($name, $regiment);

        return [
            'driver' => $inferredPlatform !== null ? (string) $inferredPlatform : $name,
            'token'  => "phantom-token-{$regiment}-{$name}",
        ];
    }

    /**
     * Phantom-aware Threat Assessment Core.
     *
     * Evaluates hallucinated overrides, simulated/real route parameters, simulated/real headers,
     * and simulated/real webhook JSON payloads while bypassing the PHPUnit CLI SAPI trap.
    */
    protected function assessThreatEnvironment(?string $regiment = null): string
    {
        // Priority -1: Explicit test hallucination
        if ($this->hallucinatedPlatform !== null) {
            if ($platform = Platform::tryFrom($this->hallucinatedPlatform)) {
                return (string) $platform;
            }

            return $this->hallucinatedPlatform;
        }

        // Priority 0: Console SAPI (ONLY when CLI trap bypass is explicitly disabled)
        if (! $this->bypassCliTrap && (PHP_SAPI === 'cli' || $this->app->runningInConsole())) {
            return (string) Platform::Cli();
        }

        // Priority 1: Phantom or real Route `driver` parameter
        $targetStrain = $this->phantomRouteParams['driver']
            ?? Route::current()?->parameter('driver');
        if (is_string($targetStrain) && $targetStrain !== '') {
            if ($platform = Platform::tryFrom($targetStrain)) {
                return (string) $platform;
            }

            $resolvedRegiment = $this->resolveRegimentName($regiment);

            return (string) $this->platformFor($targetStrain, $resolvedRegiment);
        }

        // Priority 2: Phantom or real HTTP Header Forensics (MiniApp / WebApp / X-Platform)
        if ($headerPlatform = $this->identifyShadowHeaders()) {
            return $headerPlatform;
        }

        // Priority 3: Phantom or real Webhook JSON Bio-Metrics Autopsy
        if ($autopsyPlatform = $this->performShadowAutopsy()) {
            return $autopsyPlatform;
        }

        // Priority 4: Operative's explicit champion_enforcer if configured in virtual/real regiment
        if ($regiment !== null || $this->currentRegiment !== null || $this->virtualRegiments !== []) {
            $resolvedRegiment = $this->resolveRegimentName($regiment);
            $botConfig        = $this->getRegimentConfig($resolvedRegiment);
            $champion         = $botConfig['champion_enforcer'] ?? null;

            if (is_string($champion) && $champion !== '') {
                return (string) $this->platformFor($champion, $resolvedRegiment);
            }
        }

        // Priority 5: Standard Web Dormant Fallback
        return (string) Platform::Web();
    }

    /**
     * Resolves the contextual default driver instance name for a Regiment without CLI-trap lock-in.
    */
    protected function resolveDefaultDriverName(string $regiment): string
    {
        // If a specific route strain (e.g. instance alias `tg_vip`) was supplied, resolve it directly.
        $targetStrain = $this->phantomRouteParams['driver']
            ?? Route::current()?->parameter('driver');

        if ($this->hallucinatedPlatform === null && is_string($targetStrain) && $targetStrain !== '') {
            return $this->resolveDriverName($targetStrain, $regiment);
        }

        $detectedPlatform = $this->assessThreatEnvironment($regiment);

        return $this->resolveDriverForPlatform($detectedPlatform, $regiment);
    }

    // =========================================================================
    //  📊 FORENSIC TELEMETRY & FLUENT ASSERTIONS (Testing DX Arsenal)
    // =========================================================================

    /**
     * Enables or disables internal resolution telemetry recording.
    */
    public function withTelemetry(bool $enabled = true): self
    {
        $this->telemetryEnabled = $enabled;

        return $this;
    }

    /**
     * Returns the chronological resolution history captured during the test.
     *
     * @return list<array{
     *     regiment: string,
     *     requested: string|null,
     *     resolved: string,
     *     platform: string,
     *     used_primed: bool
     * }>
    */
    public function resolvedHistory(): array
    {
        return $this->telemetry;
    }

    /**
     * Asserts that a specific Driver instance name was resolved (optionally scoped to an Operative).
    */
    public function assertDriverResolved(string $expectedDriver, ?string $regiment = null): self
    {
        foreach ($this->telemetry as $entry) {
            $driverMatches   = $entry['resolved'] === $expectedDriver;
            $regimentMatches = $regiment === null || $entry['regiment'] === $regiment;

            if ($driverMatches && $regimentMatches) {
                $this->passAssertion();

                return $this;
            }
        }

        $scope = $regiment !== null ? " for Operative [{$regiment}]" : '';
        $this->failAssertion(
            "Expected driver [{$expectedDriver}]{$scope} to be resolved by NemesisShadow, but it never was."
        );
    }

    /**
     * Asserts that a given Operative/Regiment was activated and resolved at least once.
    */
    public function assertOperativeUsed(string $expectedRegiment): self
    {
        foreach ($this->telemetry as $entry) {
            if ($entry['regiment'] === $expectedRegiment) {
                $this->passAssertion();

                return $this;
            }
        }

        $this->failAssertion(
            "Expected Operative [{$expectedRegiment}] to participate in operations, but no resolutions were recorded for it."
        );
    }

    /**
     * Asserts that current threat assessment detects the expected Platform.
    */
    public function assertPlatformDetected(Platform|string $expected, ?string $regiment = null): self
    {
        $expectedValue = (string) $expected;
        $actualValue   = $this->inspect($regiment);

        if ($actualValue !== $expectedValue) {
            $this->failAssertion(
                "Expected NemesisShadow to detect platform [{$expectedValue}], but got [{$actualValue}]."
            );
        }

        $this->passAssertion();

        return $this;
    }

    /**
     * Asserts that no drivers have been resolved yet.
    */
    public function assertNothingResolved(): self
    {
        if ($this->telemetry !== []) {
            $count = count($this->telemetry);
            $this->failAssertion("Expected zero driver resolutions, but [{$count}] resolution(s) occurred.");
        }

        $this->passAssertion();

        return $this;
    }

    // =========================================================================
    //  ⚙️ INTERNAL BIO-ENGINEERING HELPERS
    // =========================================================================

    /**
     * Selects or clean-clones the appropriate PhantomFighter for the target Operative.
     *
     * Preserves pre-compiled normalization closures while wiping prior call/mock Contamination.
    */
    private function resolvePhantomInstanceForOperative(string $regiment): PhantomFighter
    {
        if (isset($this->operativePhantoms[$regiment])) {
            return $this->operativePhantoms[$regiment];
        }

        if ($this->isolateOperatives) {
            $isolatedClone = clone $this->astralAccess;
            $this->scrubPhantomState($isolatedClone);

            return $this->operativePhantoms[$regiment] = $isolatedClone;
        }

        return $this->astralAccess;
    }

    /**
     * Wipes transient spy logs, queued FIFO dejavu/fabricate mocks, and fake memberships
     * from a PhantomFighter without detaching its compiled real-driver closures.
    */
    private function scrubPhantomState(PhantomFighter $phantom): void
    {
        $phantom
            ->clearCalls()
            ->clearMockResponses()
            ->resetMembership();
    }

    /**
     * Injects viral code name and operative ownership into the PhantomFighter via Nemesis {The KrubotManager}'s Tentacles.
     *
     * Synchronizes viral code name, canonical Platform (`$platformValue` + `$driver_alias`),
     * and operative team ownership (`assignTo` + `setTeam`) onto the target PhantomFighter.
    */
    private function stampPhantomIdentity(PhantomFighter $phantom, string $driver, string $regiment): void
    {
        $resolvedPlatform = $this->platformFor($driver, $regiment);

        // Syncs $phantom->platform() and $phantom->driver_alias BEFORE tentacle stamps codeName
        $phantom->asPlatform($resolvedPlatform);

        // Stamps viral codeName (e.g. 'telegram_support') via parent KrubotManager `tentacle()` protocol
        $this->tentacle($phantom, $driver, $regiment);

        // Syncs NeonVitality / MultiverseEnforcer operative ownership
        $phantom->assignTo($regiment);

        if (method_exists($phantom, 'setTeam')) {
            $phantom->setTeam($regiment);
        }
    }

    /**
     * Performs header forensics across both phantom-injected headers and live Laravel Request headers.
    */
    private function identifyShadowHeaders(): ?string
    {
        // 1. Direct X-Platform override
        $xPlatform = $this->readHeader('X-Platform');
        if ($xPlatform !== null && $xPlatform !== '') {
            if ($platform = Platform::tryFrom($xPlatform)) {
                return (string) $platform;
            }
        }

        // 2. Platform-specific WebApp/MiniApp cryptographic headers
        $headerMap = $this->config->get('krubot.webapps.identity_headers.platforms', []);
        if (is_array($headerMap)) {
            foreach ($headerMap as $platformAlias => $headerName) {
                if (is_string($headerName) && $this->hasHeader($headerName)) {
                    if ($platform = Platform::tryFrom((string) $platformAlias)) {
                        return (string) $platform;
                    }
                }
            }
        }

        // 3. Generic InitData + Platform header pairs
        $genericHeaders = $this->config->get('krubot.webapps.identity_headers.generic', []);
        if (is_array($genericHeaders)) {
            foreach ($genericHeaders as $genericConfig) {
                if (! is_array($genericConfig) || empty($genericConfig['init_data_header'])) {
                    continue;
                }

                if (! $this->hasHeader((string) $genericConfig['init_data_header'])) {
                    continue;
                }

                $platformHeader = $genericConfig['platform_header'] ?? null;
                if (is_string($platformHeader) && $this->hasHeader($platformHeader)) {
                    $declared = $this->readHeader($platformHeader);
                    if ($declared !== null && ($platform = Platform::tryFrom($declared))) {
                        return (string) $platform;
                    }

                    // Mirror KrubotManager's strict security behavior: invalid explicit platform never falls back.
                    continue;
                }

                $defaultPlatform = $genericConfig['default_platform'] ?? null;
                if (is_string($defaultPlatform) && ($platform = Platform::tryFrom($defaultPlatform))) {
                    return (string) $platform;
                }
            }
        }

        return null;
    }

    /**
     * Dissects phantom-injected webhook payloads or live POST JSON requests to identify BOW strain.
    */
    private function performShadowAutopsy(): ?string
    {
        $payload   = $this->phantomPayload;
        $userAgent = $this->readHeader('User-Agent');

        if ($payload === null) {
            if (! Request::isMethod('post') || ! Request::isJson()) {
                return null;
            }
            $payload = Request::all();
        }

        if (isset($payload['update_id'])) {
            if ($userAgent !== null && stripos($userAgent, (string) Platform::Bale()) !== false) {
                return (string) Platform::Bale();
            }

            return (string) Platform::Telegram();
        }

        if (isset($payload['message_update']) || isset($payload['enc_data'])) {
            return (string) Platform::Rubika();
        }

        return null;
    }

    /**
     * Reads a header from phantom state first, falling back to Laravel's Request facade.
    */
    private function readHeader(string $name): ?string
    {
        $normalized = strtolower($name);

        if (array_key_exists($normalized, $this->phantomHeaders)) {
            return trim($this->phantomHeaders[$normalized]);
        }

        if (Request::hasHeader($name)) {
            $value = Request::header($name, '');

            return is_string($value) ? trim($value) : null;
        }

        return null;
    }

    /**
     * Checks header existence across phantom headers and live Laravel Request headers.
    */
    private function hasHeader(string $name): bool
    {
        return array_key_exists(strtolower($name), $this->phantomHeaders)
            || Request::hasHeader($name);
    }

    /**
     * Synthesizes a complete, convention-aware Regiment configuration so multi-bot resolution
     * (`telegram_main`, `rubika_support`, etc.) works out-of-the-box even with zero config files.
     *
     * @param  array<string, mixed> $overrides
     * @return array<string, mixed>
    */
    private function normalizeSyntheticRegimentConfig(string $regiment, array $overrides): array
    {
        $enforcers = is_array($overrides['enforcers'] ?? null) ? $overrides['enforcers'] : [];

        if ($enforcers === []) {
            $useSuffixedNames = $this->isMultiBotMode() && $regiment !== 'default';

            foreach (self::KNOWN_PLATFORMS as $platform) {
                $instanceKey = $useSuffixedNames ? "{$platform}_{$regiment}" : $platform;
                $enforcers[$instanceKey] = [
                    'driver' => $platform,
                    'token'  => "phantom-token-{$instanceKey}",
                ];
            }
        }

        return [
            ...$overrides,
            'enforcers'         => $enforcers,
            'champion_enforcer' => $overrides['champion_enforcer'] ?? null,
        ];
    }

    /**
     * Extracts canonical Platform identity from multi-bot naming conventions such as
     * `telegram_support`, `rubika_main`, or `bale-vip` when explicit config is absent.
    */
    private function inferPlatformFromDriverConvention(string $driverName, string $regiment): ?Platform
    {
        $lower = strtolower($driverName);

        // Strip trailing `_{regiment}` or `-{regiment}` suffix first if present
        foreach (["_{$regiment}", "-{$regiment}"] as $suffix) {
            $suffixLower = strtolower($suffix);
            if ($suffixLower !== '_' && str_ends_with($lower, $suffixLower)) {
                $candidate = substr($lower, 0, -strlen($suffixLower));
                if ($platform = Platform::tryFrom($candidate)) {
                    return $platform;
                }
            }
        }

        // Prefix scan before first delimiter (`telegram_primary_bot` -> `telegram`)
        $prefix = strtok($lower, '_-');
        if (is_string($prefix) && $prefix !== '') {
            return Platform::tryFrom($prefix);
        }

        return null;
    }

    /**
     * Appends a compact telemetry frame using bounded ring-buffer eviction.
    */
    private function recordTelemetry(
        string $regiment,
        ?string $requested,
        string $resolved,
        bool $usedPrimed,
    ): void {
        if (! $this->telemetryEnabled) {
            return;
        }

        if (count($this->telemetry) >= self::MAX_TELEMETRY_RECORDS) {
            array_shift($this->telemetry);
        }

        $this->telemetry[] = [
            'regiment'    => $regiment,
            'requested'   => $requested,
            'resolved'    => $resolved,
            'platform'    => (string) $this->platformFor($resolved, $regiment),
            'used_primed' => $usedPrimed,
        ];
    }

    /**
     * Clears memoized resolution tables when virtual team topology changes.
    */
    private function flushResolutionCaches(): void
    {
        $this->resolvedNameCache = [];
        $this->platformCache     = [];
    }

    /**
     * Clears Manager's cached driver instances when switching between Unified and Isolated modes.
    */
    private function flushDriverInstancesCache(): void
    {
        $this->drivers = [];
    }

    /**
     * Increments PHPUnit's assertion counter when running inside PHPUnit/Pest,
     * while remaining safe in standalone CLI mind-simulators.
    */
    private function passAssertion(): void
    {
        if (class_exists(Assert::class)) {
            Assert::assertTrue(true);
        }
    }

    /**
     * Triggers a clean PHPUnit assertion failure or throws a LogicException outside test runners.
    */
    private function failAssertion(string $message): never
    {
        if (class_exists(Assert::class)) {
            Assert::fail($message);
        }

        throw new LogicException($message);
    }

}

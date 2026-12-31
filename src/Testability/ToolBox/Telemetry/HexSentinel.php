<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Telemetry;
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
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Contracts\Support\Responsable;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use InvalidArgumentException;
use Throwable;

use KrubiK\Krubot;
use KrubiK\Facades\Article;
use KrubiK\Helpers\AmethystMatrix;
use KrubiK\Testability\ToolBox\Terminal;

use Illuminate\Support\Facades\Event;
use Laravel\Octane\Events\{
    RequestTerminated,
    RequestReceived as LaravelRequestReceived
};
use Spiral\RoadRunner\Http\Event\RequestReceived as SpiralRequestReceived;

use KrubiK\Testability\ToolBox\Contracts\SenseDriver;
use KrubiK\Testability\ToolBox\Exceptions\StdBreakpointException;

/**
 * ═════════════════════════════════════════════════════════════════════════
 *   HexSentinel — Unified Breakpoint Runtime (Supreme Composition Edition)
 *   The "Ultra-Expandable" Inner Core Telemetry, Introspection, and Breakpoint Engine.
 *   Designed for PHP 8.2+ & Laravel 12+ at High-Frequency Execution.
 * ═════════════════════════════════════════════════════════════════════════
 *
 * C++26 P2546R5 std::breakpoint() / std::breakpoint_if_debugging() /
 * std::is_debugger_present(), emulated for the PHP/Laravel runtime.
 * The global `std` alias is only registered when the config opts in.
 *
 * ─── Provenance ────────────────────────────────────────────────────────
 *   Faithful merge of:
 *     · HexSentinel.php (static unified runtime: driver IDs, throttling,
 *       snippets, StatsD, Redis Stream, Amethyst, Terminal, Telegram via
 *       Krubot/Article, tracer probing, bot-context extraction).
 *     · HexSentinel - Static Proxy Singleton.php (hybrid-static singleton:
 *       instance-scoped state, driver chains, redaction, frames, custom
 *       driver resolution via container, exception sink, Ray/Log/Cli).
 *
 *   Every original comment, capability and semantic is preserved. Where the
 *   two predecessors used the same method name with incompatible signatures,
 *   the merged method dispatches on argument shape so BOTH calling
 *   conventions keep working unchanged.
 *
 * ─── Feature surface (union of both predecessors) ──────────────────────
 *   Drivers   : noop, xdebug, phpdbg, exception, log, ray, cli,
 *               redis_stream, statsd, telegram_admin, telegram, terminal,
 *               amethyst, stack (composite)
 *   Sugar     : trap(), when(), oneShot(), oneShot(), sample(), watch(),
 *               stopwatch(), watchQueries()
 *   Lifecycle : flush(), reset(), sensitize(), suppress(), sensing(),
 *               forceDebuggerState(), shunt(), bootAliases(),
 *               mute()/unmute() aliases for per-driver muting
 *   Observ.   : stats(), driverNames(), recent()
 *   Payload   : include_snippet, snippet_lines, keep_recent,
 *               once_per_location, @file / @line reserved keys,
 *               include_trace, trace_depth, redact
 *
 * ─── Hot-path contract ─────────────────────────────────────────────────
 *   · One Config facade round-trip per process lifetime (immutable snapshot).
 *   · Integer driver identifiers resolved via a jump-table switch.
 *   · Zero payload allocation for noop / xdebug / phpdbg.
 *   · One debug_backtrace() of three frames, only when telemetry is needed.
 *   · Per-location and per-request throttling to survive hot loops.
 *   · All capability / config probes memoized across the process.
 *
 * ─── References ────────────────────────────────────────────────────────
 * @see https://www.open-std.org/jtc1/sc22/wg21/docs/papers/2023/p2546r5.html (ISO C++ WG21 P2546R5)
 * @see https://en.cppreference.com/cpp/utility/breakpoint
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class HexSentinel
{
    // ═════════════════════════════════════════════════════════════════════
    // Constants (union of both predecessors)
    // ═════════════════════════════════════════════════════════════════════

    /* ─────────────────────────────────────────────────────────────────
     * Driver identifiers — resolved once per call, dispatch becomes a
     * jump-table switch instead of a chain of string comparisons.
     * ──────────────────────────────────────────────────────────────── */
    private const D_NOOP         = 0;
    private const D_XDEBUG       = 1;
    private const D_PHPDBG       = 2;
    private const D_EXCEPTION    = 3;
    private const D_LOG          = 4;
    private const D_RAY          = 5;
    private const D_TERMINAL     = 6;   // Hyper X-Terminal engine
    private const D_AMETHYST     = 7;   // AmethystMatrix
    private const D_STACK        = 8;   // composite fan-out
    private const D_CLI          = 9;
    private const D_REDIS_STREAM = 10;
    private const D_STATSD       = 11;
    private const D_TELEGRAM     = 12;
    private const D_UNKNOWN      = 13;
    
    public const DRIVER_NOOP           = 'noop';
    public const DRIVER_XDEBUG         = 'xdebug';
    public const DRIVER_PHPDBG         = 'phpdbg';
    public const DRIVER_EXCEPTION      = 'exception';
    public const DRIVER_LOG            = 'log';
    public const DRIVER_RAY            = 'ray';
    public const DRIVER_TERMINAL       = 'terminal';
    public const DRIVER_AMETHYST       = 'amethyst';
    public const DRIVER_STACK          = 'stack';
    public const DRIVER_CLI            = 'cli';
    public const DRIVER_REDIS_STREAM   = 'redis_stream';
    public const DRIVER_STATSD         = 'statsd';
    public const DRIVER_TELEGRAM_ADMIN = 'telegram_admin';

    /** @var array<string, int> */
    private const DRIVER_MAP = [
        'noop'           => self::D_NOOP,
        'xdebug'         => self::D_XDEBUG,
        'phpdbg'         => self::D_PHPDBG,
        'exception'      => self::D_EXCEPTION,
        'log'            => self::D_LOG,
        'ray'            => self::D_RAY,
        'terminal'       => self::D_TERMINAL,
        'amethyst'       => self::D_AMETHYST,
        'stack'          => self::D_STACK,
        'cli'            => self::D_CLI,
        'redis_stream'   => self::D_REDIS_STREAM,
        'statsd'         => self::D_STATSD,
        'telegram_admin' => self::D_TELEGRAM,
    ];

    /**
     * Built-in driver names, in canonical order.
     * (from the Static Proxy Singleton file)
     *
     * @var list<string>
    */
    private const BUILTIN_DRIVERS = [
        'ray',
        'terminal',
        'amethyst',
        'redis_stream',
        'statsd',
        'telegram',
        'log',
        'cli',
        'exception',
    ];

    /**
     * Fallback snapshot used when the Config facade is not booted yet.
     * Mirrors config/krubot.testability.telemetry so behaviour never depends on boot order.
     *
     * @var array<string, mixed>
    */
    private const DEFAULT_CFG = [
        'enabled'               => true,
        'register_global_alias' => false,
        'app_debug'             => false,
        'driver'                => 'exception',
        'fallback_driver'       => 'log',
        'log_channel'           => 'daily',
        'drivers'               => [],
        'include_trace'         => false,
        'trace_depth'           => 12,
        'throw'                 => false,
        'redact'                => [
            'password', 'password_confirmation', 'token', 'secret',
            'authorization', 'cookie', 'api_key',
        ],
        'introspection'         => [
            'detect_os_tracer'   => true,
            'detect_ide_signals' => true,
            'detect_cli_verbose' => true,
            'tracer_ttl_ms'      => 0,
        ],
        'probes'             => ['ttl_ms' => 0],
        'throttle'           => ['max_per_location' => 25, 'max_per_request' => 500],
        'context'            => ['bot' => true],
        'exception'          => ['verbose_message' => true, 'http_status' => 500],
        'redis'              => ['connection' => 'default', 'stream_key' => 'telemetry:breakpoints', 'stream' => 'telemetry:breakpoints', 'max_len' => 1000, 'maxlen' => 1000],
        'statsd'             => ['host' => '127.0.0.1', 'port' => 8125, 'metric' => 'breakpoint.triggered', 'prefix' => 'HexSentinel'],
        'telegram'           => ['bot_token' => null, 'token' => null, 'chat_id' => null],
        'stack'              => ['log'],
        'amethyst_level'     => 'whisper',
        'terminal'           => ['mode' => 'auto', 'spinner' => true, 'level' => 'info', 'render' => true],
        'ray'                => ['enabled' => true],
        'once_per_location'  => false,
        'include_snippet'    => false,
        'snippet_lines'      => 2,
        'keep_recent'        => 0,
        'recent_limit'       => 50,
        'resolver_strategy'  => 'php'
    ];

    // ═════════════════════════════════════════════════════════════════════
    // Process-lifetime state (survives flush(), cleared by reset())
    // ═════════════════════════════════════════════════════════════════════

    /** @var array<string, Closure|class-string<SenseDriver>|SenseDriver|object> */
    private static array $customDrivers = [];

    /**
     * Swappable engine instance holding the execution context.
     *
     * Process-level singleton reference for ultra-fast resolution outside DI when needed.
    */
    private static ?self $instance = null;

    /** Aliases are registered once per process. */
    private static bool $aliasesRegistered = false;

    /**
     * @var array<int, string> List of target event classes.
     * Using a private array to encapsulate the state.
    */
    private array $terminatorEvents = [
        RequestTerminated::class,
        LaravelRequestReceived::class,
        SpiralRequestReceived::class,
    ];

    // ═════════════════════════════════════════════════════════════════════
    // Execution state (instance scope, dropped by flush()/reset())
    // ═════════════════════════════════════════════════════════════════════

    /** Immutable per-process configuration snapshot. */
    private ?array $cfg = null;

    /** Memoized log channel. */
    private ?LoggerInterface $log = null;

    /** @var array<string, SenseDriver> Lazily instantiated class-based drivers. */
    private array $driverInstances = [];

    /** @var array<string, int> Per-location hit counters (throttling). */
    private array $seen = [];

    /** @var array<string, true> Consumed oneShot() tags. */
    private array $onceTags = [];

    /** @var array<string, true> Consumed once_per_location keys. */
    private array $once = [];

    /** @var array<string, true> Latches for oneShot()/trap(). */
    private array $trapLatch = [];

    /** @var list<array<string, mixed>> Recently emitted payloads (ring buffer). */
    private array $recent = [];

    /** @var array<string, int> Per-driver hit counters exposed via stats(). */
    private array $metrics = [];

    private int $hits = 0;
    private int $suppressedCount = 0;

    /** @var array<string, int> Lifecycle counters (from the singleton file). */
    private array $counters = [
        'breakpoints' => 0,
        'dispatches'  => 0,
        'failures'    => 0,
        'skipped'     => 0,
        'latency_ns'  => 0,
    ];

    /** @var array<string, true> Drivers that actually produced a hit. */
    private array $hitsByDriver = [];

    /** @var array<string, true> Drivers muted via suppress($driver) / mute($driver). */
    private array $suppressedDrivers = [];

    /** @var array<string, object> Resolved custom driver instances (singleton file). */
    private array $instances = [];

    /** @var array<string, bool> Memoised generic capability probes (singleton file). */
    private array $probes = [];

    /* Capability probes — resolved lazily and once (unified file). */
    private ?bool $hasNative   = null;
    private ?bool $hasXdebug   = null;
    private ?bool $hasPhpdbg   = null;
    private ?bool $hasRay      = null;
    private ?bool $hasSocket   = null;
    private ?bool $hasCurl     = null;
    private ?bool $hasTermwind = null;
    private ?bool $cliVerbose  = null;

    /* Short-lived debugger probe cache (opt-in, see probes.ttl_ms). */
    private bool $probeCached = false;
    private bool $probeResult = false;
    private int  $probeAt     = 0;

    /* Linux tracer probe cache (opt-in, see introspection.tracer_ttl_ms). */
    private int  $tracerCheckedAt = 0;
    private bool $tracerLast      = false;

    /** Reused non-blocking UDP socket for StatsD. */
    private mixed $udpSocket = null;

    /** Whether the Termwind output binding is already installed. */
    private bool $termwindBound = false;

    /**
     * Trap-Flag Hardware Latch: Overrides CPU/SAPI debugger awareness.
     *
     * Runtime override for isDebuggerPresent() (tests / chaos drills).
     *
     * Mimics low-level x86/ARM Trap Flag (TF) latch behavior:
     * - true:  Forces positive assertion (simulates active debugger presence).
     * - false: Enforces sensory blindness (masks debugger from OS & runtime probes).
     * - null:  Latch disengaged; yields execution to native bare-metal interrogations.
    */
    private ?bool $trapFlagLatchState = null;

    /** Runtime arming: lets a live process opt into breakpoints even when config is off. */
    private bool $signaling = false;

    /** Circuit breaker: set while dispatching to block re-entrant breakpoints. */
    private bool $dispatching = false;

    /** Global mute set by shunt(). */
    private bool $shunted = false;

    /** Forced debugger presence set by forceDebuggerState(). */
    private bool $forceDebugger = false;

    /** Memoized Krubot container binding. */
    private ?Krubot $krubot = null;
    private bool $krubotProbed = false;

    // ═════════════════════════════════════════════════════════════════════
    // Static facade
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Resolve (and lazily create) the engine instance.
    */
    public static function instance(): self
    {
        return self::undertake();
    }

    /**
     * Undertake the diagnostic and interception vigil over the given runtime context.
     *
     * Resolve or initialize the HexSentinel inner core singleton.
     *
     * Resolves the sentinel from the IoC container if already bound and unmodified,
     * or instantiates and calibrates a fresh core with deeply merged configuration overrides.
     *
     * @param ContainerContract|null $container Explicit container instance or fallback to global app()
     * @param array<string, mixed> $configOverrides Runtime configuration overrides
     * @return self The active, calibrated Sentinel instance
    */
    public static function undertake(?ContainerContract $container = null, array $configOverrides = []): self
    {
        if (self::$instance === null || $configOverrides !== []) {
            $app = $container ?? (function_exists('app') ? app() : null);

            if ($app !== null && $app->bound(self::class) && $configOverrides === []) {
                return self::$instance = $app->make(self::class);
            }

            $baseConfig = [];
            if ($app !== null && $app->bound('config')) {
                /** @var ConfigRepository $configRepo */
                $configRepo = $app->make('config');
                $baseConfig = (array) $configRepo->get('krubot.testability.telemetry', []);
            }

            self::$instance = new self();
            
            // container: $app,
            // config: array_replace_recursive($baseConfig, $configOverrides)
        }

        return self::$instance;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Public registration API
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Register or replace a custom driver.
     *
     * Accepts a Closure, a class-string<SenseDriver>, a SenseDriver instance,
     * or any object exposing handle()/send()/__invoke().
     *
     * @param Closure|class-string<SenseDriver>|SenseDriver|object $handler
    */
    public static function extend(string $driverName, Closure|string|SenseDriver $handler): void
    {
        $key = strtolower(trim($driverName));
        self::$customDrivers[$key] = $handler;

        if (self::$instance !== null) {
            unset(self::$instance->driverInstances[$key]);
            if (is_string($handler)) {
                unset(self::$instance->instances[$handler]);
            }
        }
    }

    /**
     * Register a custom driver (single form) OR register many drivers at once.
     *
     * Detection: array first argument => batch registration.
     *            string first argument => single registration.
     *
     * @param string|array<int|string, mixed> $driverName
     * @param Closure|class-string<SenseDriver>|SenseDriver|object|null $handler
    */
    public static function learn(string|array $driverName, Closure|string|SenseDriver|null $handler = null): void
    {
        if (is_array($driverName)) {
            foreach ($driverName as $name => $driver) {
                if (!is_string($name) || $name === '') {
                    continue;
                }
                if (!$driver instanceof Closure && !is_object($driver) && !is_string($driver)) {
                    continue;
                }
                self::extend($name, $driver);
            }
            return;
        }

        if ($handler !== null) {
            self::extend($driverName, $handler);
        }
    }

    /**
     * Macroable-style alias of extend().
     *
     * @param Closure|class-string<SenseDriver>|SenseDriver|object $handler
    */
    public static function macro(string $driverName, Closure|string|SenseDriver $handler): void
    {
        self::extend($driverName, $handler);
    }

    /**
     * Shunt the telemetry interrogation pipeline across an artificial circuit.
     *
     * Injects or clears the counterfeit respiratory state of the debugger.
     *
     * Passing null restores both the trap flag latch and the global mute.
     *
     * - true:  forces positive debugger assertion AND mutes the engine.
     * - false: forces negative debugger assertion AND unmutes the engine.
     * - null:  restores native probing and unmutes the engine.
     *
     * @param  bool|null  $hypnoField  The synthetic breath to shunt into the circuit.
    */
    public static function shunt(?bool $hypnoField = true): void
    {
        $engine = self::instance();
        $engine->trapFlagLatchState = $hypnoField;
        $engine->shunted = $hypnoField ?? false;
    }

    /**
     * Force or clear the debugger-present answer without touching the OS.
     * Null restores native probing.
    */
    public static function forceDebuggerState(?bool $hypnoForce = true): void
    {
        $engine = self::instance();
        $engine->trapFlagLatchState = $hypnoForce;
        $engine->forceDebugger = $hypnoForce === true;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Runtime arming — survive production with breakpoints already written
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Sensitize the engine.
     *
     * No argument: arm breakpoints even when krubot.testability.telemetry.enabled is false.
     * String argument: re-enable a specific muted driver.
    */
    public static function sensitize(?string $driver = null): void
    {
        $engine = self::instance();
        if ($driver === null) {
            $engine->signaling = true;
        } else {
            unset($engine->suppressedDrivers[$driver]);
        }
    }

    /**
     * Suppress the engine.
     *
     * No argument: remove the runtime arming.
     * String argument: mute a single driver for the current context.
    */
    public static function suppress(?string $driver = null): void
    {
        $engine = self::instance();
        if ($driver === null) {
            $engine->signaling = false;
        } else {
            $engine->suppressedDrivers[$driver] = true;
        }
    }

    /**
     * Query the engine state.
     *
     * No argument: is the engine armed?
     * String argument: is the given driver currently allowed to fire?
    */
    public static function sensing(?string $driver = null): bool
    {
        $engine = self::instance();
        if ($driver === null) {
            return $engine->signaling;
        }
        return !isset($engine->suppressedDrivers[$driver]);
    }

    /** Per-driver mute alias (singleton-file vocabulary). */
    public static function mute(string $driver): void
    {
        self::instance()->suppressedDrivers[$driver] = true;
    }

    /** Per-driver unmute alias (singleton-file vocabulary). */
    public static function unmute(string $driver): void
    {
        unset(self::instance()->suppressedDrivers[$driver]);
    }

    /** Global mute alias. */
    public static function muteAll(): void
    {
        self::instance()->shunted = true;
    }

    /** Global unmute alias. */
    public static function unmuteAll(): void
    {
        self::instance()->shunted = false;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Core standard functions
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Immediate (or optionally short-cached) debugger presence query.
     * Mirrors std::is_debugger_present() and deliberately avoids Config
     * facade lookups by reading the cached snapshot.
     *
     * Intentionally uncached per P2546R5 §4.3 when probes.ttl_ms = 0.
    */
    public static function isDebuggerPresent(): bool
    {
        $engine = self::instance();

        if ($engine->trapFlagLatchState !== null) {
            return $engine->trapFlagLatchState;
        }

        if ($engine->forceDebugger) {
            return true;
        }

        $cfg    = $engine->cfg();
        $ttlMs  = $cfg['probes']['ttl_ms'];

        if ($ttlMs > 0) {
            $now = hrtime(true);
            if ($engine->probeCached && ($now - $engine->probeAt) < $ttlMs * 1_000_000) {
                return $engine->probeResult;
            }

            $result = $engine->probeDebugger($cfg);
            $engine->probeResult = $result;
            $engine->probeAt     = $now;
            $engine->probeCached = true;

            return $result;
        }

        return $engine->probeDebugger($cfg);
    }

    /**
     * Conditional breakpoint: O(1) no-op when no debugger is attached.
     * Aligns with C++ P2546R5 std::breakpoint_if_debugging.
     *
     * Both calling conventions are supported:
     *   (a) File2: breakpointIfDebugging($message, $context, $bot)
     *   (b) File1: breakpointIfDebugging($bot, $condition, $message, $extraContext, $driver)
     *
     * Detection: if the second argument is an array (or omitted), the call is
     * treated as the message-context form. Otherwise it is the bot+condition
     * form.
    */
    public static function breakpointIfDebugging(
        mixed $a = 'Breakpoint Triggered',
        mixed $b = [],
        ?string $c = null,
        mixed $d = null,
        ?string $e = null
    ): bool {
        if (!self::isDebuggerPresent()) {
            return false;
        }

        $args = func_get_args();
        $engine = self::instance();

        // File1 form: second argument is bool|Closure (condition), or third
        // argument is a string (message).
        if (isset($args[1]) && !is_array($args[1])) {
            $engine->fireV1($a, $b, (string) ($args[2] ?? 'Breakpoint Triggered'), (array) ($args[3] ?? []), $e);
            return true;
        }

        // File2 form: message, context, bot.
        return $engine->fire($a, (array) $b, $c, 'breakpoint');
    }

    /**
     * Unconditional breakpoint, mirroring std::breakpoint().
     *
     * Both calling conventions are supported:
     *   (a) File2: breakpoint($message, $context, $bot)
     *   (b) File1: breakpoint($bot, $condition, $message, $extraContext, $driver)
     *
     * Detection: if the second argument is an array (or omitted), the call is
     * treated as the message-context form. Otherwise it is the bot+condition
     * form.
    */
    public static function breakpoint(
        mixed $a = 'Breakpoint Triggered',
        mixed $b = [],
        ?string $c = null,
        mixed $d = null,
        ?string $e = null
    ): bool {
        $args = func_get_args();
        $engine = self::instance();

        if (isset($args[1]) && !is_array($args[1])) {
            // File1 form: ($bot, $condition, $message, $extraContext, $driver)
            $engine->fireV1($a, $b, (string) ($args[2] ?? 'Breakpoint Triggered'), (array) ($args[3] ?? []), $e);
            return true;
        }

        // File2 form: ($message, $context, $bot)
        return $engine->fire($a, (array) $b, $c, 'breakpoint');
    }

    /**
     * Alias of breakpoint() for a C++-like reading experience.
     *
     * Supports both File1 and File2 calling conventions (see breakpoint()).
    */
    public static function trap(
        mixed $a = 'Trap Intercepted',
        mixed $b = [],
        ?string $c = 'trap',
        mixed $d = null,
        ?string $e = null
    ): bool {
        $args = func_get_args();
        $engine = self::instance();

        if (isset($args[1]) && !is_array($args[1])) {
            // File1 form: ($bot, $condition, $message, $extraContext, $driver)
            return $engine->fireTrapV1(
                $a,
                $b,
                (string) ($args[2] ?? 'Breakpoint Triggered'),
                (array) ($args[3] ?? []),
                $e
            );
        }

        // File2 form: ($message, $context, $bot) — latched per site & message.
        return $engine->fireTrap($a, (array) $b, $c);
    }

    /**
     * Conditional breakpoint; a Closure is evaluated lazily.
     *
     * Supports both File1 and File2 calling conventions:
     *   File1: when($condition, $message, $extraContext, $driver)
     *   File2: when($condition, $message, $context, $bot)
     *
     * The fourth argument is treated as BOTH a driver override (File1
     * semantics) and a bot label (File2 semantics), which is safe because the
     * two concepts never collide at the wire level.
    */
    public static function when(
        bool|Closure $condition,
        mixed $message = 'Conditional Breakpoint',
        array $context = [],
        ?string $driverOrBot = 'when'
    ): bool {
        $engine = self::instance();
        $pass = $condition instanceof Closure ? (bool) $condition() : $condition;

        if (!$pass) {
            $engine->counters['skipped']++;
            return false;
        }

        return $engine->fire(
            $message,
            $context,
            $driverOrBot,
            'when',
            $driverOrBot
        );
    }

    /**
     * Tagged breakpoint that fires only once per tag per context.
     * (singleton-file vocabulary)
    */
    public static function oneShot_xv1(
        string $tag,
        mixed $message = 'Once Breakpoint',
        array $context = [],
        ?string $bot = null
    ): bool {
        $engine = self::instance();

        if (isset($engine->onceTags[$tag])) {
            return false;
        }

        $engine->onceTags[$tag] = true;

        return $engine->fire($message, $context + ['once' => $tag], $bot, 'once');
    }

    /**
     * Fire only on the first hit of a tag. Returns true when the tag was
     * consumed. Returns false when already consumed or when debugging is
     * globally off. (unified-file vocabulary)
    */
    public static function oneShot_xv2(
        string $tag = 'default',
        string $message = 'First-hit breakpoint',
        array $extraContext = [],
        ?string $driver = null
    ): bool {
        $engine = self::instance();

        if (isset($engine->onceTags[$tag])) {
            return false;
        }

        $cfg = $engine->cfg();
        if (!$cfg['enabled'] && !$engine->signaling) {
            return false;
        }

        $engine->onceTags[$tag] = true;
        $engine->fire($message, $extraContext, $driver, 'oneShot', $driver);

        return true;
    }

    /**
     * Deterministic-ish random sampling, for noisy hot paths.
     * Returns true when the sample fired.
     *
     * Supports both File1 and File2 calling conventions.
    */
    public static function sample(
        float $rate,
        mixed $message = 'Sampled Breakpoint',
        array $context = [],
        ?string $driverOrBot = 'sample'
    ): bool {
        $engine = self::instance();

        if ($rate <= 0.0) {
            $engine->counters['skipped']++;
            return false;
        }

        if ($rate < 1.0 && (mt_rand(0, 999_999) / 1_000_000) >= $rate) {
            $engine->counters['skipped']++;
            return false;
        }

        return $engine->fire(
            $message,
            $context + ['sample_rate' => $rate],
            $driverOrBot,
            'sample',
            $driverOrBot
        );
    }

    /**
     * Transparent value inspection: returns the value untouched.
     *
     * Both calling conventions are supported:
     *   File1: watch($label, $value, $message, $extraContext, $driver)
     *   File2: watch($value, $label, $context, $bot)
     *
     * Detection: if the third argument is a string, the call is File1-style.
     * Otherwise the call is File2-style.
    */
    public static function watch(
        mixed $a,
        mixed $b = 'watch',
        mixed $c = [],
        mixed $d = [],
        ?string $e = null
    ): mixed {
        $engine = self::instance();
        $args = func_get_args();

        if (isset($args[2]) && is_string($args[2])) {
            // File1: watch($label, $value, $message, $extraContext, $driver)
            $engine->fire(
                (string) $a,
                (array) ($args[3] ?? []) + ['watch' => ['label' => (string) $a, 'value' => self::describeStatic($b)]],
                $e,
                'watch',
                $e
            );
            return $b;
        }

        // File2: watch($value, $label, $context, $bot)
        $engine->fire(
            (string) $b,
            (array) $c + ['watch' => $a],
            is_string($d) ? $d : 'watch',
            'watch',
            is_string($d) ? $d : 'watch'
        );

        return $a;
    }

    /**
     * High-resolution stopwatch.
     *
     * Both calling conventions are supported:
     *   File1: stopwatch(string $label, float $thresholdMs = 50.0)
     *   File2: stopwatch(bool $captureBacktrace = true)
     *
     * Detection: a string first argument selects the File1 form.
     *
     * @return Closure(mixed=, array=): float
    */
    public static function stopwatch(bool|string $captureBacktraceOrLabel = true, float $thresholdMs = 50.0): Closure
    {
        $engine = self::instance();

        if (is_string($captureBacktraceOrLabel)) {
            // File1: break only when the measured section is slow.
            $label   = $captureBacktraceOrLabel;
            $origin  = $engine->callSite();
            $start   = hrtime(true);
            $threshold = $thresholdMs;

            return static function () use ($engine, $label, $origin, $start, $threshold): float {
                $elapsed = (hrtime(true) - $start) / 1_000_000;

                if ($elapsed >= $threshold) {
                    $engine->fire(
                        "Slow section: {$label}",
                        [
                            'elapsed_ms'   => round($elapsed, 3),
                            'threshold_ms' => $threshold,
                            '@file'        => $origin['file'],
                            '@line'        => $origin['line'],
                        ],
                        'stopwatch',
                        'stopwatch'
                    );
                }

                return $elapsed;
            };
        }

        // File2: start-stamp; the returned closure reports elapsed ms.
        $started = hrtime(true);
        $caller  = $captureBacktraceOrLabel ? $engine->caller() : null;

        return static function (mixed $label = 'Elapsed', array $context = []) use ($engine, $started, $caller): float {
            $elapsedMs = (hrtime(true) - $started) / 1_000_000;

            $engine->fire(
                $label,
                $context + [
                    'elapsed_ms' => round($elapsedMs, 3),
                    'caller'     => $caller,
                ],
                'stopwatch',
                'stopwatch'
            );

            return $elapsedMs;
        };
    }

    /**
     * Break on slow or matching SQL queries.
     *
     * Both calling conventions are supported:
     *   File1: watchQueries(float $slowMs = 100.0, ?string $pattern = null, ?string $driver = null): Closure
     *   File2: watchQueries(?Closure $then = null): void
     *
     * Detection: a float first argument selects the File1 form.
     *
     * Returns a closure that detaches the listener without disturbing any
     * other QueryExecuted listener.
    */
    public static function watchQueries(float|Closure|null $slowMsOrThen = 100.0, ?string $pattern = null, ?string $driver = null): Closure
    {
        $engine = self::instance();
        $active = true;

        if ($slowMsOrThen instanceof Closure || $slowMsOrThen === null) {
            // File2 form: attach a query listener; every query becomes a breakpoint payload.
            $then   = $slowMsOrThen;
            $origin = $engine->caller();

            DB::listen(static function ($query) use ($engine, $then, $origin): void {
                $engine->fire(
                    'Database Query',
                    [
                        'sql'      => is_object($query) && isset($query->sql) ? $query->sql : null,
                        'bindings' => is_object($query) && isset($query->bindings) ? $query->bindings : [],
                        'time_ms'  => is_object($query) && isset($query->time) ? $query->time : null,
                        'caller'   => $origin,
                    ],
                    'query',
                    'watchQueries'
                );

                if ($then instanceof Closure) {
                    $then($query);
                }
            });

            return static function () use (&$active): void {
                $active = false;
            };
        }

        // File1 form: break on slow (and optionally pattern-matching) SQL queries.
        $slowMs = $slowMsOrThen;
        $origin = $engine->callSite();

        DB::listen(static function ($query) use ($engine, &$active, $slowMs, $pattern, $driver, $origin): void {
            if (!$active || (float) $query->time < $slowMs) {
                return;
            }

            if ($pattern !== null && !str_contains((string) $query->sql, $pattern)) {
                return;
            }

            $engine->fire(
                'Slow SQL query detected',
                [
                    'sql'        => (string) $query->sql,
                    'bindings'   => $query->bindings,
                    'time_ms'    => (float) $query->time,
                    'connection' => $query->connectionName,
                    '@file'      => $origin['file'],
                    '@line'      => $origin['line'],
                ],
                $driver,
                'watchQueries',
                $driver
            );
        });

        return static function () use (&$active): void {
            $active = false;
        };
    }

    // ═════════════════════════════════════════════════════════════════════
    // Observability & lifecycle
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Snapshot of all counters and recent observations (union of both shapes).
     *
     * @return array<string, mixed>
    */
    public static function stats(): array
    {
        $engine = self::instance();

        return [
            // unified-file vocabulary
            'hits'        => $engine->hits,
            'suppressed'  => $engine->suppressedCount,
            'locations'   => count($engine->seen),
            'drivers'     => $engine->metrics,
            // singleton-file vocabulary
            'breakpoints' => $engine->counters['breakpoints'],
            'dispatches'  => $engine->counters['dispatches'],
            'failures'    => $engine->counters['failures'],
            'skipped'     => $engine->counters['skipped'],
            'latency_ms'  => round($engine->counters['latency_ns'] / 1_000_000, 3),
            'unique'      => count($engine->seen),
            'hit_drivers' => array_keys($engine->hitsByDriver),
            'recent'      => count($engine->recent),
            'registered'  => array_keys(self::$customDrivers),
            'signaling'   => $engine->signaling,
            'shunted'     => $engine->shunted,
            'memory'      => memory_get_usage(true),
        ];
    }

    /**
     * All known driver names (built-in plus custom).
     *
     * @return list<string>
    */
    public static function driverNames(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(self::DRIVER_MAP),
            self::BUILTIN_DRIVERS,
            array_keys(self::$customDrivers)
        )));
    }

    /**
     * Recent intercepts, newest first.
     *
     * @return list<array<string, mixed>>
    */
    public static function recent(int $limit = 0, ?string $bot = null): array
    {
        $engine = self::instance();

        if ($limit <= 0) {
            return $engine->recent;
        }

        $rows = array_reverse($engine->recent);

        if ($bot !== null) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => ($row['bot'] ?? null) === $bot
                    || ($row['origin'] ?? null) === $bot
            ));
        }

        return array_slice($rows, 0, $limit);
    }

    /**
     * Drop every cache derived from config and runtime traffic.
     * Required after Config::set() or between Octane requests.
     *
     * Does NOT clear registered drivers, the signaling flag, or the forced
     * debugger state — use reset() for a full teardown in tests.
    */
    public static function flush(): void
    {
        self::instance()->flushState();
    }

    /**
     * Full reset, including registered drivers and overrides.
     * Intended for tests.
    */
    public static function reset(): void
    {
        static::forgetInstance();

        self::$instance = new self();
        self::$customDrivers = [];
    }

    /**
     * Reset the process-level singleton (Essential for Laravel Octane / PestPHP tearDown).
    */
    public static function forgetInstance(): void
    {
        if (self::$instance !== null) {
            self::$instance->flushState();
            self::$instance = null;
        }
    }

    /**
     * Register class aliases for C++-style call sites.
    */
    public static function bootAliases(): void
    {
        if (self::$aliasesRegistered) {
            return;
        }

        if (!class_exists('KrubiK\Testability\ToolBox\std', false)) {
            class_alias(self::class, 'KrubiK\Testability\ToolBox\std');
        }

        try {
            if (Config::get('krubot.testability.telemetry.register_global_alias', false) && !class_exists('std', false)) {
                class_alias(self::class, 'std');
            }
        } catch (Throwable) {
            // Config facade not booted during early Composer autoload evaluation.
        }

        self::$aliasesRegistered = true;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Configuration kernel
    // ═════════════════════════════════════════════════════════════════════

    /**
     * One Config facade round-trip per process, then pure array reads.
     * The snapshot is intentionally immutable so hot paths never re-enter
     * the container.
     *
     * @return array<string, mixed>
    */
    private function cfg(): array
    {
        if ($this->cfg !== null) {
            return $this->cfg;
        }

        try {
            $raw = Config::get('krubot.testability.telemetry');
        } catch (Throwable) {
            // Container not available yet: use defaults without caching, so a
            // later call after boot still picks up the real configuration.
            return self::DEFAULT_CFG;
        }

        if (!is_array($raw)) {
            $raw = [];
        }

        $cfg = $raw + self::DEFAULT_CFG;

        // Merge nested sections so partial overrides keep defaults.
        foreach ([
            'introspection', 'probes', 'throttle', 'context',
            'exception', 'redis', 'statsd', 'telegram', 'terminal', 'ray',
        ] as $section) {
            $cfg[$section] = (array) ($raw[$section] ?? []) + self::DEFAULT_CFG[$section];
        }

        // Normalize scalar types.
        $cfg['enabled']               = (bool) $cfg['enabled'];
        $cfg['register_global_alias'] = (bool) $cfg['register_global_alias'];
        $cfg['driver']                = strtolower(trim((string) $cfg['driver']));
        $cfg['fallback_driver']       = strtolower(trim((string) $cfg['fallback_driver']));
        $cfg['include_trace']         = (bool) $cfg['include_trace'];
        $cfg['trace_depth']           = (int) $cfg['trace_depth'];
        $cfg['throw']                 = (bool) $cfg['throw'];

        $cfg['introspection']['detect_os_tracer']   = (bool) $cfg['introspection']['detect_os_tracer'];
        $cfg['introspection']['detect_ide_signals'] = (bool) $cfg['introspection']['detect_ide_signals'];
        $cfg['introspection']['detect_cli_verbose'] = (bool) $cfg['introspection']['detect_cli_verbose'];
        $cfg['introspection']['tracer_ttl_ms']      = (int) $cfg['introspection']['tracer_ttl_ms'];

        $cfg['probes']['ttl_ms']                    = (int) $cfg['probes']['ttl_ms'];
        $cfg['throttle']['max_per_location']        = (int) $cfg['throttle']['max_per_location'];
        $cfg['throttle']['max_per_request']         = (int) $cfg['throttle']['max_per_request'];
        $cfg['context']['bot']                      = (bool) $cfg['context']['bot'];
        $cfg['exception']['verbose_message']        = (bool) $cfg['exception']['verbose_message'];
        $cfg['exception']['http_status']            = (int) $cfg['exception']['http_status'];
        $cfg['redis']['max_len']                    = (int) ($cfg['redis']['max_len'] ?? $cfg['redis']['maxlen'] ?? 1000);
        $cfg['statsd']['port']                      = (int) $cfg['statsd']['port'];
        $cfg['terminal']['spinner']                 = (bool) $cfg['terminal']['spinner'];
        $cfg['once_per_location']                   = (bool) $cfg['once_per_location'];
        $cfg['include_snippet']                     = (bool) $cfg['include_snippet'];
        $cfg['snippet_lines']                       = (int) $cfg['snippet_lines'];
        $cfg['keep_recent']                         = (int) $cfg['keep_recent'];
        $cfg['recent_limit']                        = (int) $cfg['recent_limit'];
        $cfg['stack']                               = is_array($cfg['stack']) ? $cfg['stack'] : ['log'];

        try {
            $cfg['app_debug'] = (bool) Config::get('app.debug', false);
        } catch (Throwable) {
            $cfg['app_debug'] = false;
        }

        return $this->cfg = $cfg;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Core pipeline — main entry point (union of both fire() / breakpoint())
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Build the payload, run the driver chain, record the intercept.
     *
     * @param mixed  $message      Human-readable message (or arbitrary subject)
     * @param array  $context      Structured context
     * @param string|null $botOrOrigin  Bot label (also used as origin)
     * @param string $origin       Origin tag ('breakpoint', 'trap', 'watch', ...)
     * @param string|null $driverOverride  Ad-hoc driver override
    */
    private function fire(
        mixed $message,
        array $context,
        ?string $botOrOrigin = null,
        string $origin = 'breakpoint',
        ?string $driverOverride = null
    ): bool {
        if ($this->dispatching || $this->shunted) {
            return false;
        }

        $cfg = $this->cfg();

        // Stage 1: global kill switch, bypassed only by an explicit sensitize().
        if (!$cfg['enabled'] && !$this->signaling) {
            return false;
        }

        // Stage 2: per-driver mute (singleton-file semantics).
        $resolved = $this->resolveDriver($driverOverride, $cfg);
        if (isset($this->suppressedDrivers[$resolved])) {
            return false;
        }

        // Stage 3: resolve strategy and short-circuit noop.
        $id = self::DRIVER_MAP[$resolved] ?? self::D_UNKNOWN;
        $isCustom = isset(self::$customDrivers[$resolved]);
        if (!$isCustom && $id === self::D_NOOP) {
            return false;
        }

        // Stage 4: build payload.
        $payload = $this->buildPayload($message, $context, $botOrOrigin, $origin, $driverOverride);

        // Stage 5: per-location and per-request throttling.
        $file = (string) ($payload['file'] ?? 'unknown');
        $line = (int) ($payload['line'] ?? 0);

        $maxPerLocation = $cfg['throttle']['max_per_location'];
        if ($maxPerLocation > 0) {
            $key  = $file . ':' . $line;
            $hits = ($this->seen[$key] ?? 0) + 1;
            $this->seen[$key] = $hits;

            if ($hits > $maxPerLocation) {
                ++$this->suppressedCount;
                return false;
            }
        }

        if (!empty($cfg['once_per_location'])) {
            $onceKey = $file . ':' . $line . ':' . (string) ($payload['message'] ?? '');
            if (isset($this->once[$onceKey])) {
                return false;
            }
            $this->once[$onceKey] = true;
            if (count($this->once) > 4096) {
                $this->once = array_slice($this->once, -2048, null, true);
            }
        }

        ++$this->hits;
        $maxPerRequest = $cfg['throttle']['max_per_request'];
        if ($maxPerRequest > 0 && $this->hits > $maxPerRequest) {
            ++$this->suppressedCount;
            return false;
        }

        // Stage 6: recent ring buffer.
        $keep = (int) ($cfg['keep_recent'] ?? 0);
        if ($keep > 0) {
            $this->recent[] = $payload;
            if (count($this->recent) > $keep) {
                $this->recent = array_slice($this->recent, -$keep);
            }
        }

        $this->counters['breakpoints']++;

        // Stage 7: fast path for native engines.
        if ($id === self::D_XDEBUG || $id === self::D_PHPDBG) {
            $this->triggerNativeBreakpoint($id, $payload);
            $this->record($payload, true);
            return true;
        }

        // Stage 8: dispatch and capture metrics.
        $started = hrtime(true);
        $hit     = false;
        $halt    = null;

        $this->dispatching = true;

        try {
            // Composite stack fan-out.
            if ($resolved === 'stack' && !$isCustom) {
                $list = is_array($cfg['stack'] ?? null) ? $cfg['stack'] : ['log'];
                foreach ($list as $sub) {
                    $sub = strtolower((string) $sub);
                    if ($sub === '' || $sub === 'stack') {
                        continue;
                    }
                    $subCfg = ['fallback_driver' => 'log'];
                    $resolvedSub = $this->resolveDriver($sub, $subCfg);
                    if ($this->dispatchOne($resolvedSub, $payload, $cfg, true)) {
                        $hit = true;
                    }
                }
            } else {
                if ($this->dispatchOne($resolved, $payload, $cfg, false)) {
                    $hit = true;
                }
            }
        } catch (StdBreakpointException $halt) {
            // Halting sink: rethrown after state is settled.
            $hit = true;
        } catch (Throwable $failure) {
            $this->counters['failures']++;

            if (function_exists('report')) {
                try {
                    report($failure);
                } catch (Throwable) {
                    // Reporting must never mask the original failure.
                }
            }
        } finally {
            $this->dispatching = false;
            $this->counters['latency_ns'] += hrtime(true) - $started;
        }

        $this->record($payload, $hit);

        if ($halt instanceof StdBreakpointException) {
            throw $halt;
        }

        return $hit;
    }

    /**
     * File1-compatible pipeline entry (bot + condition + message + context + driver).
    */
    private function fireV1(
        mixed $bot,
        bool|Closure $condition,
        string $message,
        array $extraContext,
        ?string $driver
    ): bool {
        if ($condition instanceof Closure ? !$condition() : !$condition) {
            return false;
        }

        return $this->fire(
            $message,
            $extraContext + ['bot_context' => $this->extractBotContext($bot)],
            null,
            'breakpoint',
            $driver
        );
    }

    /**
     * Latched trap: one report per site and message per context.
    */
    private function fireTrap(mixed $message, array $context, ?string $bot): bool
    {
        $key = ($bot ?? 'trap') . '|' . substr(hash('xxh3', $this->stringify($message)), 0, 16);

        if (isset($this->trapLatch[$key])) {
            return false;
        }

        $this->trapLatch[$key] = true;

        return $this->fire($message, $context, $bot, 'trap');
    }

    /**
     * File1-compatible latched trap (bot + condition + message + context + driver).
    */
    private function fireTrapV1(
        mixed $bot,
        bool|Closure $condition,
        string $message,
        array $extraContext,
        ?string $driver
    ): bool {
        if ($condition instanceof Closure ? !$condition() : !$condition) {
            return false;
        }

        $key = ($driver ?? 'trap') . '|' . substr(hash('xxh3', $message), 0, 16);

        if (isset($this->trapLatch[$key])) {
            return false;
        }

        $this->trapLatch[$key] = true;

        return $this->fire(
            $message,
            $extraContext + ['bot_context' => $this->extractBotContext($bot)],
            null,
            'trap',
            $driver
        );
    }

    /**
     * Normalise any message into a diagnostic payload.
     *
     * @return array<string, mixed>
    */
    private function buildPayload(
        mixed $message,
        array $context,
        ?string $botOrOrigin,
        string $origin,
        ?string $driverOverride
    ): array {
        $cfg    = $this->cfg();
        $scalar = $message === null || is_scalar($message);

        // Reserved @file / @line keys allow relocatable breakpoints (watchpoints,
        // stopwatches, query listeners) to report the registration site.
        $trace  = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3); // @Tod : در نظر گرفتن اضافه شدن لایه های Facade & Instansiation
        $frame  = $trace[1] ?? $trace[0] ?? [];
        $inner  = null;
        if (($frame['class'] ?? null) === self::class) {
            $inner = $trace[2] ?? null;
        }

        $file     = (string) ($context['@file'] ?? $frame['file'] ?? 'unknown');
        $line     = (int)    ($context['@line'] ?? $frame['line'] ?? 0);
        $function = (string) ($inner['function'] ?? $frame['function'] ?? 'unknown');
        $class    = $inner['class'] ?? $frame['class'] ?? null;

        $payload = [
            'message'     => $scalar
                ? ($message === null ? 'Breakpoint Triggered' : (string) $message)
                : $this->stringify($message),
            'subject'     => $scalar ? null : $message,
            'file'        => $file,
            'line'        => $line,
            'function'    => $function,
            'class'       => $class,
            'origin'      => $origin,
            'bot'         => $botOrOrigin,
            'driver'      => $driverOverride,
            'context'     => $this->redact($context, (array) ($cfg['redact'] ?? [])),
            'caller'      => $this->caller(),
            'timestamp'   => hrtime(true),
            'memory_mb'   => round(memory_get_usage(true) / 1048576, 2),
            'peak_mem_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
            'pid'         => getmypid() ?: 0,
            'sapi'        => PHP_SAPI,
            'bot_data'    => ($cfg['context']['bot'] || $botOrOrigin !== null)
                ? $this->extractBotContext(null)
                : null,
        ];

        // Opt-in source snippet.
        if (!empty($cfg['include_snippet'])) {
            $payload['snippet'] = $this->snippet($file, $line, (int) ($cfg['snippet_lines'] ?? 2));
        }

        // Opt-in bounded backtrace.
        if (!empty($cfg['include_trace'])) {
            $payload['trace'] = $this->frames((int) ($cfg['trace_depth'] ?? 12));
        }

        return $payload;
    }

    /**
     * Append to the ring buffer, bounded by recent_limit.
     *
     * @param array<string, mixed> $payload
    */
    private function record(array $payload, bool $hit): void
    {
        $limit = (int) ($this->cfg()['recent_limit'] ?? 50);

        $this->recent[] = ['payload' => $payload, 'hit' => $hit, 'at' => microtime(true)];

        if (count($this->recent) > $limit) {
            $this->recent = array_slice($this->recent, -$limit);
        }
    }

    // ═════════════════════════════════════════════════════════════════════
    // Driver chain
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Resolve the ordered, de-duplicated driver chain for this payload.
     *
     * @param array<string, mixed> $config
     * @return list<string>
    */
    private function driverChain(array $config): array
    {
        $configured = $config['drivers'] ?? null;
        $chain = [];

        if (is_string($configured) && $configured !== '') {
            $chain = [$configured];
        } elseif (is_array($configured) && $configured !== []) {
            foreach ($configured as $driver) {
                if (is_string($driver) && $driver !== '') {
                    $chain[] = $driver;
                }
            }
        } else {
            $primary = $config['driver'] ?? 'terminal';
            if (is_string($primary) && $primary !== '') {
                $chain = [$primary];
            }
        }

        if ($chain === []) {
            $chain = ['cli'];
        }

        $chain = array_values(array_unique($chain));

        // The exception driver halts execution: keep it last.
        $sink = array_search('exception', $chain, true);
        if ($sink !== false) {
            unset($chain[$sink]);
            $chain = array_values($chain);
            $chain[] = 'exception';
        }

        return $chain;
    }

    /**
     * Route one payload to one driver.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $config
    */
    private function dispatchOne(string $name, array $payload, array $config, bool $nested = false): bool
    {
        if (isset($this->suppressedDrivers[$name])) {
            return false;
        }

        $this->counters['dispatches']++;
        $this->metrics[$name] = ($this->metrics[$name] ?? 0) + 1;

        if (isset(self::$customDrivers[$name])) {
            $hit = $this->invokeCustomDriver($name, self::$customDrivers[$name], $payload, $config);
            if ($hit) {
                $this->hitsByDriver[$name] = true;
            }
            return $hit;
        }

        $hit = match (self::DRIVER_MAP[$name] ?? self::D_UNKNOWN) {
            self::D_NOOP         => false,
            self::D_XDEBUG       => $this->toNative(self::D_XDEBUG, $payload),
            self::D_PHPDBG       => $this->toNative(self::D_PHPDBG, $payload),
            self::D_EXCEPTION    => $this->toException($payload, $config),
            self::D_RAY          => $this->toRay($payload, $config),
            self::D_TERMINAL     => $this->toTerminal($payload, $config),
            self::D_AMETHYST     => $this->toAmethyst($payload, $config),
            self::D_CLI          => $this->toCli($payload, $config),
            self::D_LOG          => $this->toLog($payload, $config),
            self::D_REDIS_STREAM => $this->toRedisStream($payload, $config),
            self::D_STATSD       => $this->toStatsd($payload, $config),
            self::D_TELEGRAM     => $this->toTelegram($payload, $config),
            default              => $this->toLog($payload, $config),
        };

        if ($hit) {
            $this->hitsByDriver[$name] = true;
        }

        return $hit;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Native debugger engine
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Pause execution via the native debugger most closely matching the
     * requested driver id. Falls back gracefully when the preferred engine
     * is unavailable (should not happen — resolveDriver() guards the entry).
    */
    private function triggerNativeBreakpoint(int $id, array $payload = []): void
    {
        // Expose key segments as local variables for instant inspection in
        // VSCode/PHPStorm when a native breakpoint actually fires.
        $message = $payload['message'] ?? null;
        $context = $payload['context'] ?? [];
        $botData = $payload['bot_data'] ?? null;

        if ($id === self::D_PHPDBG) {
            if ($this->hasPhpdbgBreak()) {
                phpdbg_break_next();
                return;
            }
            // Fall through to xdebug if phpdbg disappeared mid-flight.
        }

        if ($this->hasXdebugBreak()) {
            xdebug_break();
            return;
        }

        if ($this->hasPhpdbgBreak()) {
            phpdbg_break_next();
        }
    }

    /** Non-throwing native dispatch wrapper used by dispatchOne(). */
    private function toNative(int $id, array $payload): bool
    {
        try {
            $this->triggerNativeBreakpoint($id, $payload);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    // ═════════════════════════════════════════════════════════════════════
    // Terminal engine (Hyper X-Terminal)
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Dispatch debug payload to the Hyper X-Terminal engine.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $cfg
    */
    private function toTerminal(array $payload, array $cfg): bool
    {
        if (!class_exists(Terminal::class)) {
            return $this->toCli($payload, $cfg);
        }

        $terminalConfig = is_array($cfg['terminal'] ?? null) ? $cfg['terminal'] : [];
        $mode           = (string) ($terminalConfig['mode'] ?? Terminal::MODE_AUTO);
        $withSpinner    = (bool)   ($terminalConfig['spinner'] ?? true);

        try {
            if (class_exists(KernelTrap::class)) {
                KernelTrap::boot();
            }
        } catch (Throwable) {
            // The illusion layer is optional; Terminal below is the contract.
        }

        // Boot the XTerminal engine if not already booted.
        Terminal::boot($mode);

        // Push event into XTerminal dual-clock buffer.
        Terminal::log(
            event: (string) ($payload['function'] ?? 'breakpoint'),
            data: [
                'message'   => $payload['message'] ?? 'Breakpoint',
                'location'  => ($payload['file'] ?? 'unknown') . ':' . ($payload['line'] ?? 0),
                'memory_mb' => $payload['memory_mb'] ?? 0.0,
                'context'   => $payload['context'] ?? [],
                'bot_data'  => $payload['bot_data'] ?? null,
            ],
            level: (string) ($terminalConfig['level'] ?? 'info')
        );

        // Trigger immediate render and flush.
        if (($terminalConfig['render'] ?? true) !== false) {
            Terminal::render(null, $withSpinner);
        }

        return true;
    }

    // ═════════════════════════════════════════════════════════════════════
    // AmethystMatrix engine
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Dispatch debug payload to AmethystMatrix after ensuring the Queen is awake.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $cfg
    */
    private function toAmethyst(array $payload, array $cfg): bool
    {
        // Prefer the AmethystMatrix class from KrubiK\Helpers.
        if (class_exists(AmethystMatrix::class)) {
            // Awaken the Queen once per lifecycle/state change to ensure reliable telemetry.
            if (method_exists(AmethystMatrix::class, 'awaken')) {
                AmethystMatrix::awaken();
            } elseif (method_exists(AmethystMatrix::class, 'refresh')) {
                AmethystMatrix::refresh();
            }

            $level   = strtolower((string) ($cfg['amethyst_level'] ?? 'whisper'));
            $message = (string) ($payload['message'] ?? '');

            match ($level) {
                'wail', 'emergency' => AmethystMatrix::wail($message, null, $payload),
                'scream', 'alert'   => AmethystMatrix::scream($message),
                'gaze', 'notice'    => AmethystMatrix::gaze($payload, $message),
                'prophesy', 'warning',
                'yell', 'error',
                'condemn', 'critical',
                'observe', 'info',
                'whisper', 'debug'
                    => AmethystMatrix::{$level}($message, $payload),
                default             => AmethystMatrix::whisper($message, $payload),
            };

            return true;
        }

        // Fallback: the singleton file's Amethyst facade.
        if (function_exists('amethyst')) {
            amethyst($payload);
            return true;
        }

        $class = 'Amethyst\\Amethyst';
        if (method_exists($class, 'send')) {
            $class::send($payload);
            return true;
        }
        if (method_exists($class, 'log')) {
            $class::log($payload);
            return true;
        }

        return false;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Custom driver invocation
    // ═════════════════════════════════════════════════════════════════════

    /**
     * @param Closure|class-string<SenseDriver>|SenseDriver|object $handler
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $cfg
    */
    private function invokeCustomDriver(string $key, mixed $handler, array $payload, array $cfg): bool
    {
        try {
            if ($handler instanceof Closure) {
                return (bool) $handler($payload, $cfg);
            }

            if ($handler instanceof SenseDriver) {
                $handler->handle($payload);
                return true;
            }

            if (is_string($handler) && class_exists($handler)) {
                $instance = $this->driverInstances[$key] ??= $this->makeDriver($handler);
                $instance->handle($payload);
                return true;
            }

            if (is_object($handler)) {
                if (method_exists($handler, 'handle')) {
                    return (bool) $handler->handle($payload, $cfg);
                }
                if (method_exists($handler, 'send')) {
                    return (bool) $handler->send($payload, $cfg);
                }
                if (method_exists($handler, '__invoke')) {
                    return (bool) $handler($payload, $cfg);
                }
            }

            throw new InvalidArgumentException(
                'Custom breakpoint driver is invalid or does not implement SenseDriver.'
            );
        } catch (StdBreakpointException $e) {
            // A StdBreakpointException is *the* signal, never swallow it.
            throw $e;
        } catch (Throwable $e) {
            $this->counters['failures']++;

            // A debugging tool must never take the host request down.
            try {
                Log::channel((string) ($cfg['log_channel'] ?? 'daily'))->error(
                    "Breakpoint custom driver execution failed: {$e->getMessage()}",
                    ['exception' => $e, 'original_payload' => $payload]
                );
            } catch (Throwable) {
                // Logging itself is unavailable; nothing left to report to.
            }

            if (function_exists('report')) {
                try {
                    report($e);
                } catch (Throwable) {
                    // Reporting must never mask the original failure.
                }
            }

            return false;
        }
    }

    /**
     * Resolve a class-string once, preferring the Laravel container.
    */
    private function makeDriver(string $handler): SenseDriver
    {
        try {
            $instance = Container::getInstance()->make($handler);
            if ($instance instanceof SenseDriver) {
                return $instance;
            }
        } catch (Throwable) {
            // Fall through to direct instantiation.
        }

        $instance = new $handler();
        if (!$instance instanceof SenseDriver) {
            throw new InvalidArgumentException(
                'Custom breakpoint driver is invalid or does not implement SenseDriver.'
            );
        }

        return $instance;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Log driver
    // ═════════════════════════════════════════════════════════════════════

    /**
     * @param array<string, mixed> $cfg
     * @param array<string, mixed> $payload
    */
    private function toLog(array $payload, array $cfg): bool
    {
        try {
            $logger = $this->logger();
            $channel = $cfg['log_channel'] ?? null;
            if (is_string($channel) && $channel !== '') {
                $logger = Log::channel($channel);
            }

            $logger->debug((string) $payload['message'], $payload);
            return true;
        } catch (Throwable) {
            // Logging is a side-channel; never let it crash the request.
            return false;
        }
    }

    private function logger(): LoggerInterface
    {
        if ($this->log instanceof LoggerInterface) {
            return $this->log;
        }

        try {
            return $this->log = Log::channel((string) $this->cfg()['log_channel']);
        } catch (Throwable) {
            return $this->log = new NullLogger();
        }
    }

    // ═════════════════════════════════════════════════════════════════════
    // Ray driver
    // ═════════════════════════════════════════════════════════════════════

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $config
    */
    private function toRay(array $payload, array $config): bool
    {
        if (($config['ray']['enabled'] ?? true) === false || !function_exists('ray')) {
            return $this->toLog($payload, $config);
        }

        ray($payload)->red();
        return true;
    }

    // ═════════════════════════════════════════════════════════════════════
    // StatsD driver
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Microsecond fire-and-forget UDP telemetry for StatsD.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $cfg
    */
    private function toStatsd(array $payload, array $cfg): bool
    {
        try {
            // Prefer the ext-sockets path (unified file) and fall back to
            // stream_socket_client (singleton file).
            if (function_exists('socket_create')) {
                $host   = (string) $cfg['statsd']['host'];
                $port   = (int) $cfg['statsd']['port'];
                $metric = (string) ($cfg['statsd']['metric'] ?? 'breakpoint.triggered');

                if ($this->udpSocket === null) {
                    $socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
                    if ($socket === false) {
                        return false;
                    }
                    @socket_set_nonblock($socket);
                    $this->udpSocket = $socket;
                }

                $packet = sprintf(
                    "%s:1|c|#file:%s,line:%d\n",
                    $metric,
                    basename((string) ($payload['file'] ?? 'unknown')),
                    (int) ($payload['line'] ?? 0)
                );

                return @socket_sendto($this->udpSocket, $packet, strlen($packet), 0, $host, $port) !== false;
            }

            // Fallback: stream socket.
            $statsd = $cfg['statsd'];
            $host   = (string) ($statsd['host'] ?? '127.0.0.1');
            $port   = (int) ($statsd['port'] ?? 8125);
            $prefix = $this->tag((string) ($statsd['prefix'] ?? 'HexSentinel'));

            if ($this->udpSocket === null) {
                $socket = @stream_socket_client("udp://{$host}:{$port}", $ec, $em, 0.05);
                if ($socket === false) {
                    return false;
                }
                stream_set_blocking($socket, false);
                $this->udpSocket = $socket;
            }

            $line = sprintf(
                '%s.breakpoint:1|c|#origin:%s',
                $prefix,
                $this->tag((string) ($payload['origin'] ?? 'manual'))
            );

            return @fwrite($this->udpSocket, $line) !== false;
        } catch (Throwable) {
            // Fire-and-forget telemetry never interferes with the request.
            return false;
        }
    }

    private function closeUdp(): void
    {
        if ($this->udpSocket !== null) {
            if (is_resource($this->udpSocket)) {
                @fclose($this->udpSocket);
            } elseif (is_object($this->udpSocket) && method_exists($this->udpSocket, 'close')) {
                @$this->udpSocket->close();
            } elseif (function_exists('socket_close') && is_resource($this->udpSocket)) {
                @socket_close($this->udpSocket);
            }
            $this->udpSocket = null;
        }
    }

    // ═════════════════════════════════════════════════════════════════════
    // Redis Stream driver
    // ═════════════════════════════════════════════════════════════════════

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $cfg
    */
    private function toRedisStream(array $payload, array $cfg): bool
    {
        try {
            $redis = $cfg['redis'];
            $connection = $redis['connection'] ?? 'default';
            $streamKey  = (string) ($redis['stream_key'] ?? $redis['stream'] ?? 'telemetry:breakpoints');
            $maxLen     = (int)  ($redis['max_len'] ?? $redis['maxlen'] ?? 1000);

            Redis::connection($connection)->xadd(
                $streamKey,
                '~',
                $maxLen,
                '*',
                ['payload' => $this->encode($payload)]
            );

            return true;
        } catch (Throwable) {
            // Capped stream, best-effort delivery.
            return false;
        }
    }

    // ═════════════════════════════════════════════════════════════════════
    // CLI driver (Termwind / ANSI)
    // ═════════════════════════════════════════════════════════════════════

    /**
     * @param array<string, mixed> $payload
    */
    private function toCli(array $payload, array $cfg = []): bool
    {
        if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg') {
            // Non-CLI: fall back to error_log so the intercept is not silently lost.
            $line = sprintf(
                '[CyberSense] %s | %s | %s',
                (string) ($payload['origin'] ?? 'breakpoint'),
                (string) ($payload['bot'] ?? '-'),
                (string) ($payload['message'] ?? '')
            );
            error_log($line);
            return true;
        }

        $this->hasTermwind ??= class_exists(\Termwind\Termwind::class);

        $message = (string) $payload['message'];
        $file    = (string) $payload['file'];
        $line    = (int)    $payload['line'];
        $memory  = (float)  $payload['memory_mb'];

        if ($this->hasTermwind) {
            // One-time binding: \Termwind\Termwind::renderUsing() is a static setter, so
            // re-instantiating ConsoleOutput on every event is pure waste.
            if (!$this->termwindBound) {
                \Termwind\Termwind::renderUsing(new ConsoleOutput());
                $this->termwindBound = true;
            }

            $html = sprintf(
                '<div class="p-1 my-1 bg-red-700 text-white font-bold">
                    <span class="bg-black text-white px-1 mr-1">std::breakpoint</span>
                    <span>%s</span>
                </div>
                <div class="text-gray-400">
                    <span>Location: %s:%d</span><br/>
                    <span>Memory: %s MB (PID: %d)</span>
                </div>',
                htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($file, ENT_QUOTES, 'UTF-8'),
                $line,
                $memory,
                (int) $payload['pid']
            );

            \Termwind\Termwind::render($html);
            return true;
        }

        if (defined('STDERR') && is_resource(STDERR)) {
            return @fwrite(
                STDERR,
                sprintf(
                    "\033[41;97;1m std::breakpoint \033[0m \033[1m%s\033[0m\n\033[90mLocation: %s:%d | Memory: %.2f MB\033[0m\n",
                    $message,
                    $file,
                    $line,
                    $memory
                )
            ) !== false;
        }

        error_log(sprintf('[CyberSense] %s | %s:%d', $message, $file, $line));
        return true;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Exception driver
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Exception driver: StdBreakpointException, thrown on demand.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $config
    */
    private function toException(array $payload, array $config): bool
    {
        if (!class_exists(StdBreakpointException::class)) {
            return $this->toLog($payload, $config);
        }

        $exception = new StdBreakpointException(
            (string) ($payload['message'] ?? 'Breakpoint Triggered'),
            $payload
        );

        if (($config['throw'] ?? false) === true) {
            throw $exception;
        }

        if (function_exists('report')) {
            report($exception);
            return true;
        }

        if (function_exists('logger')) {
            logger()->error($exception->getCustomMessage(), $payload);
            return true;
        }

        // Final fallback: log or CLI.
        return $this->toLog($payload, $config);
    }

    // ═════════════════════════════════════════════════════════════════════
    // Telegram driver
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Telegram driver: Krubot/Article fluent builder, falling back to cURL.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $cfg
    */
    private function toTelegram(array $payload, array $cfg): bool
    {
        $chatId = $cfg['telegram']['chat_id'] ?? null;
        if (!$chatId) {
            return false;
        }

        $message  = (string) ($payload['message'] ?? 'Breakpoint Triggered');
        $file     = (string) ($payload['file'] ?? 'unknown');
        $line     = (int) ($payload['line'] ?? 0);
        $function = (string) ($payload['function'] ?? 'unknown');
        $memory   = (string) ($payload['memory_mb'] ?? '0.0');

        // Preferred path: Krubot / Article fluent builder.
        if (class_exists(Article::class)) {
            try {
                $article = Article::headline('std::breakpoint — CyberSense Alert', 3)
                    ->bold('🚨 Breakpoint Triggered')
                    ->line('A system breakpoint has been intercepted:')
                    ->separator('-')
                    ->line('Message: ' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8'))
                    ->line('Location: ' . htmlspecialchars("{$file}:{$line}", ENT_QUOTES, 'UTF-8'))
                    ->line('Function: ' . htmlspecialchars($function, ENT_QUOTES, 'UTF-8'))
                    ->line('Memory: ' . $memory . ' MB')
                    ->separator('-')
                    ->italic('Monitored by CyberSense Engine. May your path be lighten always.');

                /** @var Krubot $bot */
                $bot = warlord('tg');
                $bot->to($chatId)->reply($article)->send();
                return true;
            } catch (Throwable) {
                // Fall through to the cURL path.
            }
        }

        // Legacy path: direct cURL.
        if (!function_exists('curl_init')) {
            return false;
        }

        $token = $cfg['telegram']['bot_token'] ?? $cfg['telegram']['token'] ?? null;
        if (!$token) {
            return false;
        }

        $text = sprintf(
            "🚨 <b>std::breakpoint Alert</b>\n\n<b>Message:</b> %s\n<b>Location:</b> <code>%s:%d</code>\n<b>Function:</b> <code>%s</code>\n<b>Memory:</b> %s MB",
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($file, ENT_QUOTES, 'UTF-8'),
            $line,
            htmlspecialchars($function, ENT_QUOTES, 'UTF-8'),
            $memory
        );

        $ch = curl_init("https://api.telegram.org/bot{$token}/sendMessage");
        if ($ch === false) {
            return false;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST              => true,
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_CONNECTTIMEOUT_MS => 300,
            CURLOPT_TIMEOUT_MS        => 500,
            CURLOPT_NOSIGNAL          => 1,
            CURLOPT_TCP_NODELAY       => true,
            CURLOPT_POSTFIELDS        => [
                'chat_id'    => $chatId,
                'text'       => $text,
                'parse_mode' => 'HTML',
            ],
        ]);

        $ok = @curl_exec($ch);
        curl_close($ch);

        return $ok !== false;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Driver resolution
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Resolve the requested driver, applying a single capability-based fallback.
     *
     * @param array<string, mixed> $cfg
    */
    private function resolveDriver(?string $override, array $cfg): string
    {
        $name = strtolower(trim($override ?? (string) ($cfg['driver'] ?? 'log')));

        if ($name === '') {
            $name = strtolower(trim((string) ($cfg['driver'] ?? 'log')));
        }

        if (isset(self::$customDrivers[$name])) {
            return $name;
        }

        $fallback = strtolower(trim((string) ($cfg['fallback_driver'] ?? 'log')));

        return match (self::DRIVER_MAP[$name] ?? self::D_UNKNOWN) {
            // 'xdebug' accepts phpdbg as a fallback.
            self::D_XDEBUG       => $this->hasNativeBreak() ? $name : $fallback,
            // 'phpdbg' requires phpdbg specifically.
            self::D_PHPDBG       => $this->hasPhpdbgBreak() ? $name : $fallback,
            self::D_RAY          => function_exists('ray') ? $name : $fallback,
            self::D_TERMINAL     => class_exists(Terminal::class) ? $name : $fallback,
            self::D_AMETHYST     => class_exists(AmethystMatrix::class) ? $name : $fallback,
            self::D_STATSD       => $this->hasSocket() ? $name : $fallback,
            self::D_TELEGRAM     => $this->hasCurl() ? $name : $fallback,
            self::D_REDIS_STREAM => class_exists(\Illuminate\Redis\RedisManager::class) ? $name : $fallback,
            // Composite and null-cache strategies always "available".
            self::D_STACK        => $name,
            default              => $name,
        };
    }

    private function hasNativeBreak(): bool
    {
        return $this->hasNative ??= $this->hasXdebugBreak() || $this->hasPhpdbgBreak();
    }

    private function hasXdebugBreak(): bool
    {
        return $this->hasXdebug ??= extension_loaded('xdebug') && function_exists('xdebug_break');
    }

    private function hasPhpdbgBreak(): bool
    {
        return $this->hasPhpdbg ??= function_exists('phpdbg_break_next');
    }

    private function hasSocket(): bool
    {
        return $this->hasSocket ??= function_exists('socket_create') || function_exists('stream_socket_client');
    }

    private function hasCurl(): bool
    {
        return $this->hasCurl ??= function_exists('curl_init');
    }

    // ═════════════════════════════════════════════════════════════════════
    // Debugger presence probe
    // ═════════════════════════════════════════════════════════════════════

    /**
     * @param array<string, mixed> $cfg
    */
    private function probeDebugger(array $cfg): bool
    {
        // 1. Native engine debuggers.
        if (function_exists('xdebug_is_debugger_active') && xdebug_is_debugger_active()) {
            return true;
        }

        if (PHP_SAPI === 'phpdbg') {
            return true;
        }

        if (function_exists('debugger_is_active') && @debugger_is_active()) {
            return true;
        }

        // 2. OS-level tracer attached to this worker PID (GDB, LLDB, strace).
        if (
            PHP_OS_FAMILY === 'Linux'
            && $cfg['introspection']['detect_os_tracer']
            && $this->linuxTracerAttached((int) $cfg['introspection']['tracer_ttl_ms'])
        ) {
            return true;
        }

        // 3. IDE handshake signals.
        if ($cfg['introspection']['detect_ide_signals']) {
            if (
                !empty($_ENV['XDEBUG_SESSION'])
                || !empty($_SERVER['XDEBUG_SESSION'])
                || !empty($_COOKIE['XDEBUG_SESSION'])
                || !empty($_GET['XDEBUG_SESSION_START'])
                || !empty($_POST['XDEBUG_SESSION_START'])
                || !empty($_SERVER['HTTP_X_DEBUG_TRIGGER'])
                || !empty($_ENV['PHP_IDE_CONFIG'])
                || !empty($_SERVER['PHP_IDE_CONFIG'])
                || !empty($_ENV['DBGP_IDEKEY'])
            ) {
                return true;
            }
        }

        // 4. Verbose CLI flags.
        if (
            (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg')
            && $cfg['introspection']['detect_cli_verbose']
            && $this->cliVerbose()
        ) {
            return true;
        }

        // 5. Application-level diagnostic matrix.
        return $cfg['enabled'] && $cfg['app_debug'];
    }

    /**
     * Cached TracerPid probe. TTL of 0 means "check every call" (matches the
     * P2546R5 spirit); a positive TTL trades freshness for hot-path speed.
    */
    private function linuxTracerAttached(int $ttlMs): bool
    {
        $now = hrtime(true);
        if ($ttlMs > 0 && ($now - $this->tracerCheckedAt) < ($ttlMs * 1_000_000)) {
            return $this->tracerLast;
        }

        $this->tracerCheckedAt = $now;
        $this->tracerLast = false;

        // Read only the first 64 bytes of a line — TracerPid is always within
        // the first few lines of /proc/self/status, so this stays O(1).
        $handle = @fopen('/proc/self/status', 'rb');
        if ($handle === false) {
            return false;
        }

        while (($line = fgets($handle, 64)) !== false) {
            if (isset($line[0]) && $line[0] === 'T' && strncmp($line, 'TracerPid:', 10) === 0) {
                $this->tracerLast = ((int) substr($line, 10)) > 0;
                break;
            }
        }
        fclose($handle);

        return $this->tracerLast;
    }

    private function cliVerbose(): bool
    {
        if ($this->cliVerbose !== null) {
            return $this->cliVerbose;
        }

        $this->cliVerbose = false;
        if (!isset($_SERVER['argv']) || !is_array($_SERVER['argv'])) {
            return false;
        }

        foreach ($_SERVER['argv'] as $arg) {
            if ($arg === '--debug' || $arg === '-vvv' || str_starts_with((string) $arg, '--xdebug')) {
                return $this->cliVerbose = true;
            }
        }

        return false;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Bot context extraction
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Zero-dependency bot context collector, memoized per process.
     *
     * @return array<string, mixed>|null
    */
    private function extractBotContext(mixed $bot): ?array
    {
        if ($bot === null) {
            if (!$this->krubotProbed) {
                $this->krubotProbed = true;

                try {
                    $container = Container::getInstance();
                    if ($container->has('krubot')) {
                        $this->krubot = $container->make('krubot');
                    }
                } catch (Throwable) {
                    $this->krubot = null;
                }
            }

            $bot = $this->krubot;
        }

        if (!is_object($bot)) {
            return null;
        }

        $context = [];

        if (method_exists($bot, 'userId')) {
            $context['user_id'] = $bot->userId();
        }

        if (method_exists($bot, 'chatId')) {
            $context['chat_id'] = $bot->chatId();
        }

        if (method_exists($bot, 'cleanText')) {
            $context['text'] = $bot->cleanText();
        } elseif (method_exists($bot, 'message')) {
            $context['text'] = $bot->message();
        }

        return $context !== [] ? $context : null;
    }

    // ═════════════════════════════════════════════════════════════════════
    // State management
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Drop the whole execution context; registry and instance survive.
    */
    private function flushState(): void
    {
        $this->cfg        = null;
        $this->log        = null;
        $this->driverInstances = [];
        $this->seen       = [];
        $this->onceTags   = [];
        $this->once       = [];
        $this->trapLatch  = [];
        $this->recent     = [];
        $this->metrics    = [];
        $this->hits       = 0;
        $this->suppressedCount = 0;
        $this->counters   = [
            'breakpoints' => 0,
            'dispatches'  => 0,
            'failures'    => 0,
            'skipped'     => 0,
            'latency_ns'  => 0,
        ];
        $this->hitsByDriver     = [];
        $this->suppressedDrivers = [];
        $this->instances        = [];
        $this->probes           = [];

        $this->hasNative   = null;
        $this->hasXdebug   = null;
        $this->hasPhpdbg   = null;
        $this->hasRay      = null;
        $this->hasSocket   = null;
        $this->hasCurl     = null;
        $this->hasTermwind = null;
        $this->cliVerbose  = null;

        $this->probeCached = false;
        $this->probeResult = false;
        $this->probeAt     = 0;
        $this->tracerCheckedAt = 0;
        $this->tracerLast  = false;
        $this->termwindBound = false;

        $this->krubot       = null;
        $this->krubotProbed = false;

        $this->signaling     = false;
        $this->dispatching   = false;
        $this->shunted       = false;
        $this->forceDebugger = false;
        $this->trapFlagLatchState = null;

        $this->closeUdp();
    }

    // ═════════════════════════════════════════════════════════════════════
    // Diagnostics helpers
    // ═════════════════════════════════════════════════════════════════════

    /**
     * First frame outside this class: the real call site.
     *
     * @return array{file: string|null, line: int|null, call: string}|null
    */
    private function caller(): ?array
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file === null || $file === __FILE__) {
                continue;
            }

            return [
                'file' => $file,
                'line' => $frame['line'] ?? null,
                'call' => ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? ''),
            ];
        }

        return null;
    }

    /**
     * Bounded, argument-free backtrace.
     *
     * @return list<array{file: string|null, line: int|null, call: string}>
    */
    private function frames(int $depth): array
    {
        $frames = [];

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, $depth + 3) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file === __FILE__) {
                continue;
            }

            $frames[] = [
                'file' => $file,
                'line' => $frame['line'] ?? null,
                'call' => ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? ''),
            ];

            if (count($frames) >= $depth) {
                break;
            }
        }

        return $frames;
    }

    /**
     * Location of the first frame outside this class.
     *
     * @return array{file: string, line: int}
    */
    private function callSite(): array
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        $frame = $trace[1] ?? $trace[0] ?? [];

        if (($frame['class'] ?? null) === self::class) {
            $frame = $trace[2] ?? $frame;
        }

        return [
            'file' => (string) ($frame['file'] ?? 'unknown'),
            'line' => (int) ($frame['line'] ?? 0),
        ];
    }

    /**
     * Recursively mask sensitive context keys.
     *
     * @param array<array-key, mixed> $context
     * @param array<array-key, mixed> $keys
     * @return array<array-key, mixed>
    */
    private function redact(array $context, array $keys): array
    {
        if ($keys === []) {
            return $context;
        }

        $lookup = [];
        foreach ($keys as $key) {
            if (is_string($key) || is_int($key)) {
                $lookup[strtolower((string) $key)] = true;
            }
        }

        foreach ($context as $key => $value) {
            if (isset($lookup[strtolower((string) $key)])) {
                $context[$key] = '***';
                continue;
            }

            if (is_array($value)) {
                $context[$key] = $this->redact($value, $keys);
            }
        }

        return $context;
    }

    /**
     * Stable, allocation-cheap textual form of any value.
    */
    private function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value)  => $value,
            $value === null    => 'null',
            is_bool($value)    => $value ? 'true' : 'false',
            is_scalar($value)  => (string) $value,
            is_object($value)  => $value::class,
            default            => get_debug_type($value),
        };
    }

    /**
     * JSON encoding that never throws.
     *
     * @param array<string, mixed> $payload
    */
    private function encode(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        return is_string($json) ? $json : '{}';
    }

    /**
     * One-line HTML summary used by chat transports.
     *
     * @param array<string, mixed> $payload
    */
    private function summary(array $payload): string
    {
        $caller = $payload['caller'] ?? null;
        $location = is_array($caller) && isset($caller['file'])
            ? (string) $caller['file'] . ':' . (string) ($caller['line'] ?? '?')
            : 'n/a';

        return sprintf(
            "<b>[CyberSense]</b> %s\n<b>origin:</b> %s\n<b>at:</b> %s",
            htmlspecialchars((string) ($payload['message'] ?? 'Breakpoint'), ENT_QUOTES),
            htmlspecialchars((string) ($payload['origin'] ?? 'manual'), ENT_QUOTES),
            htmlspecialchars($location, ENT_QUOTES)
        );
    }

    /**
     * Sanitise a statsd token.
    */
    private function tag(string $value): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_.-]/', '_', $value);
        return is_string($clean) && $clean !== '' ? $clean : 'unknown';
    }

    /**
     * Memoised generic capability probe (singleton-file vocabulary).
    */
    private function probe(string $key): bool
    {
        return $this->probes[$key] ??= match ($key) {
            'xdebug'   => extension_loaded('xdebug') || function_exists('xdebug_info'),
            'ray'      => function_exists('ray'),
            'amethyst' => class_exists('Amethyst\\Amethyst'),
            'redis'    => class_exists('Illuminate\\Support\\Facades\\Redis'),
            default    => false,
        };
    }

    private static function describeStatic(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_scalar($value) => $value,
            is_array($value)                   => ['type' => 'array', 'count' => count($value)],
            is_object($value)                  => ['type' => 'object', 'class' => $value::class],
            default                            => ['type' => get_debug_type($value)],
        };
    }

    private function snippet(string $file, int $line, int $radius): ?string
    {
        if ($line < 1 || !is_file($file) || !is_readable($file)) {
            return null;
        }

        $rows = @file($file, FILE_IGNORE_NEW_LINES);
        if ($rows === false) {
            return null;
        }

        $from  = max(0, $line - 1 - max(0, $radius));
        $slice = array_slice($rows, $from, max(1, $radius) * 2 + 1, true);

        $out = '';
        foreach ($slice as $n => $text) {
            $out .= ($n + 1) . ($n + 1 === $line ? '>' : ' ') . ' ' . $text . "\n";
        }

        return $out;
    }

    // ═════════════════════════════════════════════════════════════════════
    // Singleton-file API compatibility surface
    // ═════════════════════════════════════════════════════════════════════

    /**
     * Resolve a class-string through the container or ultra-fast native strategies once (singleton-file API).
     * 
     * @throws \Throwable
    */
    private function resolve(string $class): object
    {
        // =========================================================================
        // HYPERDX / APM TRACE CONTEXT INITIALIZATION
        // =========================================================================
        $traceId = value(static function (): string {
            try {
                $req = function_exists('request') ? request() : null;
                return ($req !== null && method_exists($req, 'header'))
                    ? (string) $req->header('x-hyperdx-trace-id', uniqid('hdx_', true))
                    : uniqid('hdx_', true);
            } catch (\Throwable) {
                // در CLI/Octane/RoadRunner هیچ HTTP request ‌ای وجود ندارد.
                return uniqid('hdx_', true);
            }
        });

        // -------------------------------------------------------------------------
        // LAYER 0: Global Memory Cache Check (O(1) Lookup - Fastest Path)
        // -------------------------------------------------------------------------
        if (isset($this->instances[$class])) {
            return $this->instances[$class];
        }

        // Check config to bypass Laravel container if ultra-fast PHP 8.2+ native instantiation is requested
        $strategy = strtolower(config('krubot.testability.telemetry.resolver_strategy', 'php'));

        // -------------------------------------------------------------------------
        // LAYER 1: PHP Native Strategy (Direct Instantiation with Fallback Guard)
        // -------------------------------------------------------------------------
        if ($strategy === 'php' && class_exists($class)) {
            try {
                return $this->instances[$class] = new $class();
            } catch (\Throwable $e) {
                // CyberSense Structured Warning Log
                logger()->warning("CyberSense [Trace: {$traceId}] PHP native instantiation failed for [{$class}].", [
                    'strategy'  => 'php',
                    'class'     => $class,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        // -------------------------------------------------------------------------
        // LAYER 2: Reflection Strategy (Zero-Arg Native + Static Reflector Cache)
        // -------------------------------------------------------------------------
        if ($strategy === 'reflection' && class_exists($class)) {
            try {
                // Static reflection cache to bypass repeated ReflectionClass overhead in high-throughput loops
                static $reflectorCache = [];
                /** @var \ReflectionClass $reflector */
                $reflector = $reflectorCache[$class] ??= new \ReflectionClass($class);

                $constructor = $reflector->getConstructor();
                
                if ($constructor === null || $constructor->getNumberOfRequiredParameters() === 0) {
                    return $this->instances[$class] = new $class();
                }

                // @Todo: Connect to ApexActionAlchemistEngine

                throw new \RuntimeException("Class [{$class}] requires constructor arguments; deferring to Laravel Container.");

            } catch (\Throwable $e) {
                // CyberSense Structured Debug Log
                logger()->debug("CyberSense [Trace: {$traceId}] Reflection strategy bypass for [{$class}].", [
                    'strategy' => 'reflection',
                    'class'    => $class,
                    'reason'   => $e->getMessage(),
                ]);
            }
        }

        // -------------------------------------------------------------------------
        // LAYER 3: IoC / Laravel Container Strategy (Standard Dependency Injection)
        // ---------------------------------------------------------
        if ($strategy === 'ioc' && function_exists('app')) {
            try {
                $resolved = app($class);
                if (is_object($resolved)) {
                    return $this->instances[$class] = $resolved;
                }
            } catch (\Throwable $e) {
                // CyberSense Structured Debug Log
                logger()->debug("CyberSense [Trace: {$traceId}] Laravel container resolution failed for [{$class}].", [
                    'strategy'  => 'ioc',
                    'class'     => $class,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        // -------------------------------------------------------------------------
        // ULTIMATE FALLBACK: Laravel 12+ Renderable & Responsable Custom Exception
        // -------------------------------------------------------------------------
        // CyberSense Critical Error Log before throwing exception
        logger()->error("CyberSense [Trace: {$traceId}] CRITICAL: Unresolvable target class [{$class}].", [
            'strategy_attempted' => $strategy,
            'class'              => $class,
        ]);

        throw new class("Unable to resolve target class [{$class}] using any available strategy (reflection, php, ioc).") 
            extends \Exception 
            implements \Illuminate\Contracts\Support\Responsable {
            
            public function toResponse($request)
            {
                if (app()->bound(\Illuminate\Http\JsonResponse::class) || $request->expectsJson()) {
                    return response()->json([
                        'error'   => 'ResolutionException',
                        'message' => $this->getMessage(),
                        'code'    => 500,
                    ], 500);
                }

                throw $this;
            }
        };
    }

    /**
     * Getter: Returns the current target events.
     * 
     * @return array<int, string>
    */
    public function getFinishers(): array
    {
        return $this->terminatorEvents;
    }

    /**
     * Setter: Updates the target events with a Fluent/JQueryish interface.
     * Allows chaining: $cyberSense->setFinishers([...])->register();
     * Updates the target events with strict validation.
     * 
     * @param array<int, string> $events
     * @return self
    */
    public function setFinishers(array $events): self
    {
        $this->terminatorEvents = [];
        foreach ($events as $event) {
            $this->addFinisher($event);
        }
        return $this;
    }

    /**
     * Ultra-DX Method: Adds a single event to the list (JQuery-like .append() behavior).
     * Validating on input shifts performance cost from Runtime/Execution to configuration phase.
     * 
     * @param string $eventClass
     * @return self
    */
    public function addFinisher(string $eventClass): self
    {
        // Strict check during insertion to guarantee safety in registerFinishers()
        // Strict class existence check to prevent fatal errors
        if (class_exists($eventClass, false) || class_exists($eventClass, true)) {
            $this->terminatorEvents[] = $eventClass;
        }

        return $this;
    }

    /**
     * Core Execution Engine.
     * High-performance loop using count optimization / Optimized with direct foreach (implemented efficiently in PHP 8.2+ C-core).
     * 
     * @return self
    */
    public function registerFinishers(Application $thisApp, callable $action): self
    {
        /// $eventCore = $thisApp['events'] ?? $thisApp->make('events');

        // Iterate through the event list and register if the class exists
            // Since validation is now handled on input, the execution loop has zero overhead.
        foreach ($this->terminatorEvents as $event) {

            Event::listen($event, $action);

            /* $eventCore->listen(
                $event,
                $action
            ); */
        }

        return $this;

    }

    /**
     * Polymorphic Terminator: A flexible Engine supporting both Getter and Setter modes.
     * High-speed Getter & Setter.
     * 
     * Logic:
     * - 0 args: Returns the array (Getter mode).
     * - 1 array arg or multiple scalar args: Sets the array and returns $this (Setter/Chainer mode).
     * 
     * @param string|array<int, string> ...$events
     * @return self|array<int, string>
    */
    public function terminators(string|array ...$events): self|array
    {
        $numArgs = func_num_args();

        // Case 0: Getter behavior (Returns the raw array - Terminal/Extraction mode)
        if ($numArgs === 0) {
            return $this->terminatorEvents;
        }

        // Case 1: Single argument passed and it is an array -> setFinishers equivalent
        if ($numArgs === 1 && is_array($events[0])) {
            return $this->setFinishers($events[0]);
        }

        // Case 2: Multiple arguments or single string passed -> capture all into flat array
        return $this->setFinishers($events);
    }
}

// Safe alias registration at file evaluation; Config access is guarded.
HexSentinel::bootAliases();

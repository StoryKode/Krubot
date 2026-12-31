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
use KrubiK\Testability\ToolBox\Terminal;

/**
 * KernelTrap v4 — پل یکپارچه Terminal ↔ HexSentinel ↔ KIllusionist
 * KernelTrap — Primary Developer-Facing Orchestrator and CyberSenseManager.
 * Outer orchestrator for the CyberSense facade and the KIllusionist bridge.
 * Bridges the unedited Terminal engine and the HexSentinel inner core with zero overhead.
 *
 * @see HexSentinel inner core (drivers, throttle, payload pipeline)
 * 
 * Zero-arg construct   => KernelTrap bridge.
 * Injected HexSentinel => KernelTrap / Facade orchestrator.
 *
 * قرارداد طراحی:
 *  • Terminal    → رندر بافری برای لاگ تست (جدول، spinner، cyber)
 *  • HexSentinel  → breakpoint runtime برای نقاط توقف دیاگنوستیک
 *  • config/krubot.php ['testability']['telemetry'] → قاضی نهایی برای همه رفتارها
 *
 * قانون اول — پیش از هر عمل، config بخوان:
 *   اگر krubot.testability.telemetry.enabled = false  → Terminal بوت نمی‌شود، HexSentinel push نمی‌شود
 *   اگر terminal.mode تعریف شده → آن mode برای Terminal اعمال می‌شود
 *   اگر keep_recent > 0        → payloadها در ring buffer نگه داشته می‌شوند
 *
 *
 * Acts as the single authority for all Terminal interactions inside the
 * testability layer. KIllusionist injects an instance of this into every
 * diagnostic pathway so Terminal features (spin, table, cyber, prompts)
 * become a first-class citizen of every test run — without any coupling
 * between the Terminal class itself and KIllusionist.
 *
 * Design contract:
 *   • Terminal is left untouched (zero modifications required).
 *   • All test-layer interactions are routed through this adapter.
 *   • Rendering mode is auto-resolved unless overridden.
 *   • The event label convention is  [KI::{section}] for easy grep.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class KernelTrap
{
    private ?HexSentinel $hexy;

    /** True only when the container/caller injected the core. */
    private bool $orchestratorMode;

    private string $mode = 'auto';

    private bool $terminalEnabled = true;

    private bool $spinner = true;

    private function __construct(?HexSentinel $hexy = null)
    {
        $this->hexy = $hexy;
        $this->orchestratorMode = $hexy !== null;
        $this->bootLocalConfig();
    }

    public static function makeTrap(?HexSentinel $hexy = null)
    {
        return new self($hexy);
    }

    /**
     * Access the underlying HexSentinel inner core directly at any time.
    */
    public function hexy(): HexSentinel
    {
        return $this->core();
    }

    /**
     * Access the unedited Terminal static engine class name or boot it.
    */
    public function terminal(?string $mode = null, mixed $output = null): string
    {
        if ($mode !== null && $mode !== '') {
            $this->mode = $mode;
        }
        // Terminal را فقط یک بار بوت کن
        if ($this->terminalEnabled) {
            Terminal::boot($this->mode);
        }
        Terminal::setMode($this->mode);
        $output === null ? Terminal::boot($this->mode) : Terminal::boot($this->mode, $output);

        return Terminal::class;
    }

    /**
     * Unconditional or polymorphic breakpoint dispatch via HexSentinel.
     * 
     * Bridge: (message, context, bot, driver).
     * Facade: (payload, context, driver, bot, mirrorToTerminal).
    */
    public function breakpoint(
        mixed $payload,
        array $context = [],
        mixed $driverOrBot = null,
        mixed $botOrDriver = null,
        bool $mirrorToTerminal = false
    ): mixed {
        $argc = func_num_args();
        $v2Shape = $argc < 5
            && !$mirrorToTerminal
            && !$payload instanceof Closure
            && (is_object($driverOrBot) || (is_string($botOrDriver) && !is_string($driverOrBot)));

        if ($v2Shape || (!$this->orchestratorMode && $argc < 5 && !$payload instanceof Closure)) {
            return HexSentinel::breakpoint(
                $driverOrBot,
                true,
                is_string($payload) ? $payload : 'sense',
                $context,
                is_string($botOrDriver) ? $botOrDriver : null
            );
        }

        if (!HexSentinel::sensing()) {
            return false;
        }

        $driver = is_string($driverOrBot) ? $driverOrBot : null;
        $bot = $botOrDriver;
        if ($payload instanceof Closure) {
            $payload = $payload();
        }
        $message = is_string($payload) ? $payload : 'sense';
        if (!is_string($payload)) {
            $context = ['payload' => $payload] + $context;
        }

        $fired = HexSentinel::breakpoint($bot, true, $message, $context, $driver);
        if ($mirrorToTerminal) {
            Terminal::log($message, $context);
        }

        return $fired;
    }

    /**
     * Trigger a breakpoint only if an active debugger (Xdebug/phpdbg/shunt latch) is attached.
    */
    public function breakpointIfDebugging(mixed ...$args): mixed
    {
        return HexSentinel::breakpointIfDebugging(...$args);
    }

    /**
     * Conditional sensing with lazy closure evaluation. Zero allocation if condition is false.
    */
    public function breakWhen(
        bool|Closure $condition,
        mixed $payload,
        array $context = [],
        ?string $driver = null,
        mixed $bot = null
    ): mixed {
        if ($payload instanceof Closure) {
            $payload = $payload();
        }
        $message = is_string($payload) ? $payload : 'senseWhen';
        if (!is_string($payload)) {
            $context = ['payload' => $payload] + $context;
        }

        return HexSentinel::when($condition, $message, $context, $driver ?? (is_string($bot) ? $bot : 'when'));
    }

    public function oneShot(
        string $messageOrTag,
        string|array|Closure $contextOrMessage = [],
        mixed  $bot    = null,
        mixed  $driver = null,
        ?string $key   = null
    ): mixed {
        // shape A: tag, message, context, bot, driver  (core/tests)
        if (is_string($contextOrMessage)) {
            return HexSentinel::oneShot(
                $messageOrTag,                                       // key/tag
                $contextOrMessage,                                   // message
                is_array($bot) ? $bot : [],
                is_string($driver) ? $driver : (is_string($bot) ? $bot : null)
            );
        }

        // shape B: message, context|Closure, bot, driver, key  (Facade)
        $ctx = $contextOrMessage instanceof Closure
            ? (array) ($contextOrMessage)()
            : (is_array($contextOrMessage) ? $contextOrMessage : []);

        return HexSentinel::oneShot(
            $key ?? $messageOrTag,
            $messageOrTag,
            $ctx,
            is_string($driver) ? $driver : (is_string($bot) ? $bot : null)
        );
    }

    /**
     * Facade: message first, optional $key tag.
     * Core/tests: tag first when the 2nd arg is a string.
    */
    public function oneShot_ztm1(
        string $messageOrTag,
        mixed $contextOrMessage = [],
        mixed $bot = null,
        mixed $driver = null,
        ?string $key = null
    ): mixed {
        if (is_string($contextOrMessage)) {
            return HexSentinel::oneShot(
                $messageOrTag,
                $contextOrMessage,
                is_array($bot) ? $bot : [],
                is_string($driver) ? $driver : (is_string($bot) ? $bot : null)
            );
        }

        $context = $contextOrMessage instanceof Closure
            ? (array) $contextOrMessage()
            : (is_array($contextOrMessage) ? $contextOrMessage : []);

        return HexSentinel::oneShot(
            $key ?? $messageOrTag,
            $messageOrTag,
            $context,
            is_string($driver) ? $driver : (is_string($bot) ? $bot : null)
        );
    }

    public function oneShot_ztm2(
        string $key,
        string $message = 'One Shot',
        array $context = [],
        mixed $bot = null,
        ?string $driver = null
    ): mixed {
        return HexSentinel::oneShot($key, $message, $context, $driver ?? (is_string($bot) ? $bot : null));
    }

    /**
     * Probabilistic sampling for ultra-high-throughput loops (e.g., rate: 0.01 for 1% sampling).
    */
    public function sample(
        float $rate,
        mixed $message = 'Sample',
        mixed $context = [],
        mixed $bot = null,
        ?string $driver = null
    ): mixed {
        $ctx = $context instanceof Closure
            ? (array) $context()
            : (is_array($context) ? $context : []);

        return HexSentinel::sample($rate, $message, $ctx, $driver ?? (is_string($bot) ? $bot : 'sample'));
    }

    /**
     * Conditional sensing with lazy closure evaluation. Zero allocation if condition is false.
    */
    public function when(
        bool|Closure $condition,
        mixed $message = 'Conditional Breakpoint',
        array|Closure $context = [],
        mixed $bot = null,
        ?string $driver = null
    ): mixed {
        $ctx = $context instanceof Closure ? (array) $context() : $context;

        return HexSentinel::when(
            $condition,
            is_string($message) ? $message : 'Conditional Breakpoint',
            $ctx,
            $driver ?? (is_string($bot) ? $bot : 'when')
        );
    }

    /**
     * Trigger an immediate execution trap via HexSentinel.
    */
    public function trap(mixed ...$args): mixed
    {
        return HexSentinel::trap(...$args);
    }

    // =========================================================================
    // PROFILING, WATCHERS & DATABASE INTROSPECTION
    // =========================================================================

    /**
     * CyberSense stopwatch — کد کند را شکار می‌کند.
     * 
     * Measure execution time and memory delta of a callback through HexSentinel.
     * 
     * Bridge/tests: (label, thresholdMs) returns the core Closure.
     * Facade: (label, callback, context, bot, driver) returns the callback result.
     * 
     * @template TReturn
     * @param  Closure(): TReturn  $callback
     * @return TReturn
    */
    public function stopwatch(
        string $label,
        Closure|float $callbackOrThreshold = 50.0,
        array $context = [],
        mixed $bot = null,
        ?string $driver = null
    ): mixed {
        if (!$callbackOrThreshold instanceof Closure) {
            return HexSentinel::stopwatch($label, $callbackOrThreshold);
        }

        $started = hrtime(true);
        try {
            return $callbackOrThreshold();
        } finally {
            $elapsed = (hrtime(true) - $started) / 1_000_000;
            Terminal::log($label, ['elapsed_ms' => $elapsed] + $context, 'info');
            unset($bot, $driver);
        }
    }

    /**
     * Watch a variable/expression or closure execution and emit telemetry to HexSentinel.
    */
    public function watch(
        string $label,
        mixed $subject,
        mixed $message = null,
        array $context = [],
        mixed $driverOrBot = null,
        ?string $driver = null
    ): mixed {
        return HexSentinel::watch(
            $label,
            $subject,
            is_string($message) ? $message : $label,
            $context,
            $driver ?? (is_string($driverOrBot) ? $driverOrBot : null)
        );
    }

    /**
     * Attach a real-time SQL query listener through HexSentinel.
    */
    public function watchQueries(
        float|Closure $slowMsOrCallback = 50.0,
        float|string|Closure|null $patternOrSlow = null,
        ?Closure $then = null
    ): mixed {
        if ($slowMsOrCallback instanceof Closure) {
            return HexSentinel::watchQueries($slowMsOrCallback);
        }

        $args = [$slowMsOrCallback];
        if ($patternOrSlow !== null || $then !== null) {
            $args[] = $patternOrSlow;
        }
        if ($then !== null) {
            $args[] = $then;
        }

        return HexSentinel::watchQueries(...$args);
    }

    // KernelTrap bridge
    // =========================================================================
    // TERMINAL ILLUSION & VISUAL TELEMETRY HELPERS (Zero-Edit Terminal Bridge)
    // =========================================================================

    /**
     * Push a labelled diagnostic entry into Terminal's buffer.
     * 
     * Push raw event directly into the unedited Terminal buffer.
     *
     * @param string         $section  Human label: 'hear', 'call', 'latency', 'timeline'…
     * @param mixed          $data     Any scalar / array / Throwable
     * @param 'info'|'error'|'success' $level
    */
    public function push(string $event, mixed $context = null, string $level = 'info'): self
    {
        if (!$this->orchestratorMode && !$this->terminalEnabled) {
            return $this;
        }

        Terminal::log($this->orchestratorMode ? $event : '[KI::'.$event.']', $context, $level);

        return $this;
    }

    /**
     * Record a state snapshot into Terminal and HexSentinel.
    */
    public function snapshot(array $snapshot): self
    {
        if ($this->orchestratorMode) {
            Terminal::log('snapshot', $snapshot);

            return $this;
        }

        return $this->pushSnapshot($snapshot);
    }

    // ── Convenience shortcuts ────────────────────────────────────────────

    /**
     * Push a full KIllusionist diagnostic snapshot array.
     * Each top-level key becomes a separate Terminal log entry.
     *
     * @param array<string, mixed> $snapshot
    */
    public function pushSnapshot(array $snapshot): self
    {
        foreach ($snapshot as $key => $value) {
            $this->push((string) $key, $value);
        }

        return $this;
    }

    /**
     * Record an external or internal service call log.
    */
    public function callLog(?array $calls = null): self
    {
        if ($this->orchestratorMode) {
            Terminal::log('callLog', $calls);

            return $this;
        }

        return $this->pushCallLog($calls);
    }

    /**
     * Push every element of a call log as individual entries.
     *
     * @param list<array{method: string, params: array<string, mixed>}> $calls
    */
    public function pushCallLog(array $calls): self
    {
        foreach ($calls as $idx => $call) {
            $this->push('call#'.$idx, [
                'method' => $call['method'] ?? '?',
                'params' => $call['params'] ?? [],
            ]);
        }

        return $this;
    }

    /**
     * Record a latency metric point in Terminal buffer.
    */
    public function latency(string $label, float $ms, bool $isError = false): self
    {
        return $this->push(
            'latency::'.$label,
            sprintf('%.2fms', $ms),
            $isError ? 'error' : ($ms > 2000 ? 'danger' : 'info')
        );
    }

    // ── Convenience shortcuts ────────────────────────────────────────────────

    public function pushLatency(string $label, float $ms, bool $isError = false): self
    {
        return $this->latency($label, $ms, $isError);
    }

    /**
     * Push a chronological timeline milestone into Terminal.
    */
    public function timeline(string $actor, string $event, mixed $payload = null): self
    {
        return $this->push('timeline', ['actor' => $actor, 'event' => $event, 'payload' => $payload]);
    }

    public function pushTimeline(string $actor, string $event, mixed $payload = null): self
    {
        return $this->timeline($actor, $event, $payload);
    }

    /**
     * Track concurrent fiber/worker slot usage in Terminal.
    */
    public function concurrencySlot(int $slot, string $userId, string $event): self
    {
        return $this->push('concurrency::slot'.$slot, ['user' => $userId, 'event' => $event]);
    }

    public function pushConcurrencySlot(int $slot, string $userId, string $event): self
    {
        return $this->concurrencySlot($slot, $userId, $event);
    }

    /**
     * Log interactive bot/CLI keyboard layout telemetry into Terminal.
    */
    public function keyboard(string $context, array $keyboard): self
    {
        return $this->push('keyboard::'.$context, $keyboard);
    }

    public function pushKeyboard(string $context, array $keyboard): self
    {
        return $this->keyboard($context, $keyboard);
    }

    // ── Render ───────────────────────────────────────────────────────────

    /**
     * همه چیز را رندر کن و flush کن.
     * spinner فقط در TTY CLI فعال است.
    */
    /**
     * Render everything buffered so far, then flush.
     * Render the buffered Terminal events using the unedited Terminal renderer.
     * 
     * Bridge: first arg bool = spinner (omitted => true), cached mode.
     * Facade: first arg ?string mode, second arg spinner (default false).
     *
     * @param bool $withSpinner Enable the Prompts spin animation (TTY-only)
     *
    */
    public function render(mixed $modeOrSpinner = null, bool $withSpinner = false): self
    {
        if (!$this->orchestratorMode || is_bool($modeOrSpinner)) {
            if (!$this->terminalEnabled) {
                return $this;
            }
            $spin = (is_bool($modeOrSpinner) ? $modeOrSpinner : true) && $this->spinner;
            Terminal::setMode($this->mode);
            Terminal::render($spin);

            return $this;
        }

        if (is_string($modeOrSpinner) && $modeOrSpinner !== '') {
            Terminal::setMode($modeOrSpinner);
        } else {
            Terminal::setMode($this->mode);
        }
        Terminal::render($withSpinner);

        return $this;
    }

    /**
     * Render + flush but then immediately throw a RuntimeException.
     * Useful inside dd()-style debug termination.
    */
    public function renderAndDie(): never
    {
        $this->render(false);
        exit(-1); // @phpstan-ignore-line
    }

    /**
     * Mode را در runtime تغییر بده — config هماهنگ نمی‌شود (session-only).
     *
     * Override render mode at runtime (e.g. force cyber in CI).
    */
    public function withMode(string $mode): self
    {
        $this->mode = $mode;
        Terminal::setMode($mode);

        return $this;
    }

    /**
     * Set Terminal rendering mode ('prompts', 'components', 'cyber', 'auto').
    */
    public function setTerminalMode(string $mode): self
    {
        return $this->withMode($mode);
    }

    /**
     * Flush both Terminal event buffer and HexSentinel transient buffers.
     * 
     * Flush the Terminal buffer without rendering (useful in tearDown).
    */
    public function flush(): self
    {
        if ($this->orchestratorMode) {
            $this->core()->flush();
        }
        Terminal::flush();

        return $this;
    }

    /**
     * Return current buffer size (number of pending log entries).
    */
    public function pending(): int
    {
        return Terminal::count();
    }

    // ── CyberSense test helpers ──────────────────────────────────────────
    // =========================================================================
    // LIFECYCLE, DRIVER MANAGEMENT & HEXSENTINEL CONTROLS
    // =========================================================================

    /**
     * Arm HexSentinel and optionally force debugger latch state.
     *
     * CyberSense را برای یک تست فعال کن (sensitize + shunt).
     * tearDown باید suppressAndUnshunt() صدا بزند.
    */
    public function activateSense(?string $driver = null): self
    {
        HexSentinel::sensitize($driver);
        HexSentinel::shunt(true); // تظاهر می‌کند debugger حضور دارد
        $driver === null ? HexSentinel::unmuteAll() : HexSentinel::unmute($driver);

        return $this;
    }

    /**
     * Disarm HexSentinel and clear shunt/debugger latches.
     *
     * بعد از تست، CyberSense را بازنشین کن.
    */
    public function suppressAndUnshunt(?string $driver = null): self
    {
        HexSentinel::suppress($driver);
        HexSentinel::shunt(null); // latch را آزاد کن
        HexSentinel::flush();

        return $this;
    }

    /**
     * Register a custom driver into HexSentinel.
    */
    public function extend(string $name, SenseDriver|Closure|string $driver): self
    {
        HexSentinel::learn($name, $driver);

        return $this;
    }

    /**
     * Retrieve HexSentinel runtime metrics and counters.
     *
     * @return array<string, mixed>
    */
    public function stats(): array
    {
        return HexSentinel::stats();
    }

    /**
     * آمار کامل CyberSense برای assertion در تست.
     * @return array{hits: int, suppressed: int, locations: int, drivers: array}
    */
    public function cyberStats(): array
    {
        return $this->stats();
    }

    /**
     * Retrieve recent telemetry payloads captured by HexSentinel.
     *
     * @return array<int, array<string, mixed>>
    */
    public function recent(): array
    {
        return HexSentinel::recent();
    }

    /**
     * آخرین payloadهای ring buffer.
     * @return list<array<string, mixed>>
    */
    public function cyberRecent(): array
    {
        return $this->recent();
    }

    public function drivers(): array
    {
        return HexSentinel::driverNames();
    }

    /**
     * Dynamically forward any direct HexSentinel method calls (shunt, mute, unmute, isDebuggerPresent, etc.)
     * with O(1) first-class callable speed.
    */
    public function __call(string $method, array $parameters): mixed
    {
        return $this->core()->{$method}(...$parameters);
    }

    public static function __callStatic(string $method, array $parameters): mixed
    {
        return HexSentinel::{$method}(...$parameters);
    }

    private function core(): HexSentinel
    {
        return $this->hexy ??= HexSentinel::undertake();
    }

    private function bootLocalConfig(): void
    {
        try {
            $root = function_exists('config') ? (array) config('krubot.testability.telemetry', []) : [];
        } catch (\Throwable) {
            $root = [];
        }

        $terminal = is_array($root['terminal'] ?? null) ? $root['terminal'] : [];

        $this->terminalEnabled = (bool) ($root['enabled'] ?? true);
        $this->mode            = (string) ($terminal['mode']    ?? 'auto');
        $this->spinner         = (bool)   ($terminal['spinner'] ?? true);
    }
}

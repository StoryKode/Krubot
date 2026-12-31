<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox;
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

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Console\View\Components\Factory as ConsoleFactory;
use Illuminate\Support\Traits\Macroable;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use JsonException;
use RuntimeException;
use Throwable;

// --- Laravel Prompts - The HyperDX Engine ---
use function Laravel\Prompts\{
    info, note, warning, outro, spin, table
};

/**
 * XTerminal: Unified Ultra-Performant Meta-Logging & Diagnostics Engine
 * Architected for Laravel 12+ | PHP 8.2+
 *
 * Unifies:
 * 1. Laravel 12+ Native Console View Components (Factory & Stringable)
 * 2. Laravel Prompts Hyper-Interactive CLI Experience (Spin, Table, Note, Outro)
 * 3. High-Frequency Symfony Console Output Formatter with Monotonic hrtime() Precision
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class Terminal
{
    use Macroable {
        __callStatic as macroCallStatic;
    }

    /**
     * Supported rendering engines.
    */
    public const MODE_PROMPTS    = 'prompts';
    public const MODE_COMPONENTS = 'components';
    public const MODE_CYBER      = 'cyber';
    public const MODE_AUTO       = 'auto';

    /**
     * Unified internal log buffer.
     *
     * @var Collection<int, array{
     *     event: string,
     *     raw_data: mixed,
     *     serialized: string,
     *     carbon: Carbon,
     *     hrtime: float,
     *     delta_ms: float,
     *     level: string
     * }>|null
    */
    private static ?Collection $buffer = null;

    /**
     * Symfony ConsoleOutput singleton for zero-allocation cyber rendering.
    */
    private static ?ConsoleOutput $output = null;

    /**
     * Laravel 12+ Console View Component Factory singleton.
    */
    private static ?ConsoleFactory $factory = null;

    /**
     * Boot state guard to prevent redundant style and stream initialization.
    */
    private static bool $isBooted = false;

    /**
     * Active rendering mode ('auto', 'prompts', 'components', 'cyber').
    */
    private static string $renderMode = self::MODE_AUTO;

    /**
     * Tracks the monotonic timestamp of the previous log entry for delta calculation.
    */
    private static ?float $lastHrTime = null;

    /**
     * Custom Symfony Console Formatter styles for cyber mode.
     *
     * @var array<string, array{0: string, 1: string|null, 2: array<int, string>}>
    */
    private static array $styles = [
        'cyber'   => ['cyan', null, ['bold']],
        'danger'  => ['red', null, ['bold']],
        'success' => ['green', null, ['bold']],
        'ghost'   => ['magenta', null, ['bold']],
    ];

    /**
     * Initializes internal buffers, output streams, and custom formatter styles.
     * Safe to call multiple times (idempotent).
    */
    public static function boot(?string $mode = null, ?OutputInterface $customOutput = null): void
    {
        if ($mode !== null) {
            self::setMode($mode);
        }

        if (self::$isBooted && $customOutput === null) {
            return;
        }

        self::$buffer ??= new Collection();
        self::$output = $customOutput instanceof ConsoleOutput
            ? $customOutput
            : new ConsoleOutput();

        foreach (self::$styles as $name => $style) {
            if (!self::$output->getFormatter()->hasStyle($name)) {
                self::$output->getFormatter()->setStyle($name, new OutputFormatterStyle(...$style));
            }
        }

        self::$factory = new ConsoleFactory(self::$output);
        self::$isBooted = true;
    }

    /**
     * Configures the rendering engine mode at runtime.
    */
    public static function setMode(string $mode): void
    {
        $validModes = [
            self::MODE_AUTO,
            self::MODE_PROMPTS,
            self::MODE_COMPONENTS,
            self::MODE_CYBER,
        ];

        if (!in_array($mode, $validModes, true)) {
            throw new RuntimeException(sprintf('Invalid XTerminal render mode [%s].', $mode));
        }

        self::$renderMode = $mode;
    }

    /**
     * Backward Compatibility Bridge & Macroable Static Dispatcher.
     * Supports legacy alias calls (e.g., Terminal::$logs / Terminal::$buffer)
     * as well as custom registered Laravel macros.
     *
     * @param string $name
     * @param array<int, mixed> $arguments
    */
    public static function __callStatic($name, $arguments): mixed
    {
        // allows Every private/protected methods to overwrriten at runtime via Laravel Macroable Along with PHP Magic !!
        // smart peoples still can obtain their access to "Real" methods in this class ;)

        if (self::hasMacro($name)) {
            return self::macroCallStatic($name, $arguments);
        }

        if (method_exists(self::class, $name)) {
            return self::{$name}(...$arguments); // running private/protected methods is allowed here without any extra effort!
        }

        throw new RuntimeException(sprintf('Method %s::%s does not exist.', self::class, $name));
    }

    /**
     * Captures a log entry with dual-clock precision (Carbon + Monotonic hrtime).
     * Preserves exact backward-compatible signature while accepting optional metadata.
    */
    protected static function log(string $event, mixed $data = null, string $level = 'info'): void
    {
        if (!self::$isBooted) {
            self::boot();
        }

        $currentHr = hrtime(true) / 1e9;
        $deltaMs = self::$lastHrTime !== null
            ? round(($currentHr - self::$lastHrTime) * 1000, 3)
            : 0.0;

        self::$lastHrTime = $currentHr;

        self::$buffer->push([
            'event'      => $event,
            'raw_data'   => $data,
            'serialized' => self::serializePayload($data),
            'carbon'     => now(),
            'hrtime'     => $currentHr,
            'delta_ms'   => $deltaMs,
            'level'      => $level,
        ]);
    }

    /**
     * Renders all buffered logs using the active or resolved rendering engine,
     * then performs an atomic flush of the phantom memory buffer.
     *
     * @param string|null $mode Optional one-off override ('prompts', 'components', 'cyber', 'auto')
     * @param bool $withSpinner Enables/disables the Laravel Prompts spin animation
    */
    protected static function render(?string $mode = null, bool $withSpinner = true): void
    {
        if (!self::$isBooted) {
            self::boot();
        }

        $resolvedMode = self::resolveRenderMode($mode ?? self::$renderMode);

        if (self::$buffer->isEmpty()) {
            self::renderEmptyState($resolvedMode);
            return;
        }

        match ($resolvedMode) {
            self::MODE_PROMPTS    => self::renderViaPrompts($withSpinner),
            self::MODE_COMPONENTS => self::renderViaComponents(),
            self::MODE_CYBER      => self::renderViaCyberEngine(),
        };

        self::flush();
    }

    /**
     * Atomically clears the internal log buffer and resets the delta timer.
    */
    protected static function flush(): void
    {
        self::$buffer = new Collection();
        self::$lastHrTime = null;
    }

    /**
     * Returns the current buffered collection without flushing (non-destructive inspection).
     *
     * @return Collection<int, array<string, mixed>>
    */
    protected static function inspect(): Collection
    {
        if (!self::$isBooted) {
            self::boot();
        }

        return clone self::$buffer;
    }

    /**
     * Returns the total count of currently buffered events.
    */
    protected static function count(): int
    {
        return self::$buffer?->count() ?? 0;
    }

    /**
     * Fluent entry point for instance-style chaining.
    */
    protected static function instance(): self
    {
        if (!self::$isBooted) {
            self::boot();
        }

        return new self();
    }

    /**
     * Fluent proxy for logging on an instance.
    */
    public function push(string $event, mixed $data = null, string $level = 'info'): self
    {
        self::log($event, $data, $level);

        return $this;
    }

    /**
     * Fluent proxy for rendering on an instance.
    */
    public function dump(?string $mode = null, bool $withSpinner = true): void
    {
        self::render($mode, $withSpinner);
    }

    /**
     * Engine 1: Renders logs via Laravel Prompts (Spin + Table + Banners).
    */
    private static function renderViaPrompts(bool $withSpinner): void
    {
        if ($withSpinner) {
            spin(
                callback: static fn (): int => usleep(150_000),
                message: 'Dumping Ghost Memories...'
            );
        }

        info('KRUBOT-ILLUSION DUMP ACTIVE');

        $rows = self::$buffer->map(static fn (array $log): array => [
            $log['carbon']->format('H:i:s.v'),
            sprintf('+%sms', number_format($log['delta_ms'], 2)),
            $log['event'],
            $log['serialized'],
        ])->all();

        table(
            headers: ['Time', 'Delta', 'Event', 'Data'],
            rows: $rows
        );

        warning('--- [END OF DUMP] ---');
        outro('Synchronization Complete.');
    }

    /**
     * Engine 2: Renders logs via Laravel 12+ Native Console View Components.
    */
    private static function renderViaComponents(): void
    {
        self::$factory->info('KRUBOT-ILLUSION DUMP STARTING...');

        self::$buffer->each(static function (array $log): void {
            $formattedLine = (string) str($log['carbon']->format('H:i:s'))
                ->wrap('[', ']')
                ->append(sprintf(' (+%.2fms)', $log['delta_ms']))
                ->append(" {$log['event']}: ")
                ->append($log['serialized']);

            self::$factory->line($formattedLine);
        });

        self::$factory->warn('--- [END OF DUMP] ---');
    }

    /**
     * Engine 3: Renders logs via Ultra-Fast Symfony Console Formatter & Monotonic Clock.
    */
    private static function renderViaCyberEngine(): void
    {
        self::$output->writeln("\n<cyber>--- [SYSTEM LOG: KRUBOT-ILLUSION DUMP] ---</cyber>");

        self::$buffer->each(static function (array $log): void {
            $tag = match ($log['level']) {
                'error', 'danger' => 'danger',
                'success'         => 'success',
                default           => 'info',
            };

            self::$output->writeln(
                sprintf(
                    '<comment>[%s]</comment> <ghost>(+%.2fms)</ghost> %s: <%s>%s</%s>',
                    date('H:i:s', (int) $log['hrtime']),
                    $log['delta_ms'],
                    $log['event'],
                    $tag,
                    $log['serialized'],
                    $tag
                )
            );
        });

        self::$output->writeln("<cyber>--- [END OF DUMP] ---</cyber>\n");
    }

    /**
     * Handles empty buffer notification cleanly per active driver.
    */
    private static function renderEmptyState(string $resolvedMode): void
    {
        if ($resolvedMode === self::MODE_PROMPTS && function_exists('Laravel\Prompts\note')) {
            note('No logs found in the phantom memory.');
            return;
        }

        if ($resolvedMode === self::MODE_COMPONENTS) {
            self::$factory->warn('No logs found in the phantom memory.');
            return;
        }

        self::$output->writeln('<comment>[XTerminal] No logs found in the phantom memory.</comment>');
    }

    /**
     * Resolves the best rendering driver when running in 'auto' mode.
    */
    private static function resolveRenderMode(string $mode): string
    {
        if ($mode !== self::MODE_AUTO) {
            return $mode;
        }

        // Use Laravel Prompts only in interactive TTY CLI environments
        if (
            PHP_SAPI === 'cli'
            && function_exists('Laravel\Prompts\table')
            && stream_isatty(STDOUT)
        ) {
            return self::MODE_PROMPTS;
        }

        return self::MODE_COMPONENTS;
    }

    /**
     * Safely serializes any scalar, array, object, or Throwable into clean UTF-8 text.
    */
    private static function serializePayload(mixed $data): string
    {
        if ($data === null) {
            return 'null';
        }

        if (is_bool($data)) {
            return $data ? 'true' : 'false';
        }

        if (is_scalar($data)) {
            return (string) $data;
        }

        if ($data instanceof Throwable) {
            return sprintf(
                '%s: %s in %s:%d',
                $data::class,
                $data->getMessage(),
                $data->getFile(),
                $data->getLine()
            );
        }

        try {
            return json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        } catch (JsonException) {
            return '[Unserializable Payload: ' . get_debug_type($data) . ']';
        }
    }
}

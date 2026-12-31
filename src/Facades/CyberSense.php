<?php

declare(strict_types=1);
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
namespace KrubiK\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use Illuminate\Contracts\Foundation\Application;

use KrubiK\Testability\ToolBox\Terminal;
use KrubiK\Testability\Contracts\SenseDriver;
use KrubiK\Testability\ToolBox\Telemetry\{
    KernelTrap, HexSentinel
};
use RuntimeException;

/**
 * CyberSense — Ultra-Performant Laravel 12+ Facade for KernelTrap & HexSentinel Inner Core.
 *
 * @narrative-identity  Eleonore Schneider (behind her renowned public cyber-hero identity : Nora Jäger)
 * @narrative-phonetic  el-ee-oh-NOHR SHNAY-der /ˌeːleoˈnoːʁə ˈʃnaɪ̯dɐ/            ( Codename:  NOHR-ah YAY-ger /ˈnoʊrə ˈjɛːɡər/ ); -- scientific transcription => /ˈnoːʁa ˈjɛːɡər/
 * @narrative-origin    The Germany 🇩🇪
 * @narrative-gender    Yin ♀️
 * @ethos               Der Teufel steckt im Detail ؛; Gefahr erkannt, Gefahr gebannt.
 * @ethos               Probieren geht über Studieren ؛; Vertrauen ist gut, Kontrolle ist besser.
 * @ethos               Nach dem Spiel ist vor dem Spiel ؛; Andere Länder, andere Sitten.
 *
 * @method static HexSentinel hexy()
 * @method static string terminal(?string $mode = null, ?\Symfony\Component\Console\Output\OutputInterface $output = null)
 * @method static mixed breakpoint(mixed $payload, array $context = [], ?string $driver = null, mixed $bot = null, bool $mirrorToTerminal = false)
 * @method static mixed breakWhen(bool|Closure $condition, mixed $payload, array $context = [], ?string $driver = null, mixed $bot = null)
 * @method static mixed oneShot(string $message, array|Closure $context = [], mixed $bot = null, ?string $driver = null, ?string $key = null)
 * @method static mixed oneShot(string $key, string $message, array $context = [], mixed $bot = null, ?string $driver = null)
 * @method static mixed sample(float $rate, string $message, array|Closure $context = [], mixed $bot = null, ?string $driver = null)
 * @method static mixed breakpointIfDebugging(mixed ...$args)
 * @method static mixed breakpoint(mixed ...$args)
 * @method static mixed trap(mixed ...$args)
 * @method static mixed when(bool|Closure $condition, string $message = 'Conditional breakpoint', array|Closure $context = [], mixed $bot = null, ?string $driver = null)
 * @method static mixed stopwatch(string $label, Closure $callback, array $context = [], mixed $bot = null, ?string $driver = null)
 * @method static mixed watch(string $label, mixed $subject, array $context = [], mixed $bot = null, ?string $driver = null)
 * @method static mixed watchQueries(?Closure $filter = null, ?string $driver = null, mixed $bot = null, float $slowThresholdMs = 0.0)
 * @method static KernelTrap push(string $event, mixed $data = null, string $level = 'info')
 * @method static KernelTrap snapshot(string $name, mixed $state, string $level = 'info')
 * @method static KernelTrap callLog(string $target, array $payload = [], ?float $durationMs = null, string $status = 'ok')
 * @method static KernelTrap latency(string $operation, float $milliseconds, float $budgetMs = 100.0)
 * @method static KernelTrap timeline(string $phase, array $meta = [])
 * @method static KernelTrap concurrencySlot(string|int $slotId, string $state, array $meta = [])
 * @method static KernelTrap keyboard(string $title, array $buttons, array $meta = [])
 * @method static KernelTrap render(?string $mode = null, bool $withSpinner = false)
 * @method static KernelTrap setTerminalMode(string $mode)
 * @method static KernelTrap activateSense(?string $driver = null, ?bool $forceDebugger = null)
 * @method static KernelTrap suppressAndUnshunt(?string $driver = null)
 * @method static KernelTrap extend(string $name, SenseDriver|Closure|string $driver)
 * @method static HexSentinel learn(string $name, SenseDriver|Closure|string $driver)
 * @method static HexSentinel macro(string $name, SenseDriver|Closure|string $driver)
 * @method static HexSentinel shunt(?bool $state = true, bool $mute = false)
 * @method static HexSentinel forceDebuggerState(?bool $present)
 * @method static HexSentinel sensitize(?string $driver = null)
 * @method static HexSentinel suppress(?string $driver = null)
 * @method static bool sensing(?string $driver = null)
 * @method static HexSentinel mute(?string $driver = null)
 * @method static HexSentinel unmute(?string $driver = null)
 * @method static HexSentinel muteAll()
 * @method static HexSentinel unmuteAll()
 * @method static bool isDebuggerPresent()
 * @method static array stats()
 * @method static array recent(?int $limit = null)
 * @method static array drivers()
 * @method static KernelTrap flush()
 * @method static HexSentinel reset()
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
 *
 * @see \KrubiK\Testability\ToolBox\Telemetry\KernelTrap
 * @see \KrubiK\Testability\ToolBox\Telemetry\HexSentinel
*/
final class CyberSense extends Facade
{
    /**
     * Get the registered container binding key.
    */
    protected static function getFacadeAccessor(): string
    {
        return KernelTrap::class;
    }

    /**
     * Direct ultra-fast bypass to HexSentinel core for hot-loop micro-optimizations.
    */
    public static function core(): HexSentinel
    {
        /** @var KernelTrap $manager */
        $manager = static::getFacadeRoot()
            ?? throw new RuntimeException('CyberSense Facade not bound. Did you invoked CyberSense::registerOnSP($app)?');

        return $manager->hexy();
    }

    /**
     * Register any application services.
     *
     * This is where the magic is bound. We define how our artisans are born.
    */
    public static function registerOnSP(Application $thisApp): void
    {
        $thisApp->singleton(KernelTrap::class, static fn($app)=>
            KernelTrap::makeTrap(HexSentinel::undertake())     // orchestrator mode with HexSentinel singleton inner core
        );

        // alias برای راحتی:
        $thisApp->alias(KernelTrap::class, 'cybersense.kernel');
    
        // مشکل (Octane/Swoole critical): static properties که بین request‌ها
        //          باقی می‌مانند — $cfg, $seen, $recent, $hits, $suppressed.
        //          در Octane هر worker یک process است و این‌ها reset نمی‌شوند.
        //
        // اصلاح: در ServiceProvider یک Octane listener اضافه کن:
        // در CyberSenseServiceProvider::boot():

        // Laravel Octane compatibility: flush per-request buffers without losing custom static drivers
        if ($thisApp->bound('events')) {

            // Initializing the closure once to ensure maximum performance during iteration
            // Static closure is allocated once in OPcache/Heap, ensuring maximum speed.
            $flushStates = static function()
            {
                /// CyberSense::flush(...) ==> $thisApp->make(KernelTrap::class)->flush(...)
                HexSentinel::flush(); // per-request throttle reset |//| throttle counters reset
                Terminal::flush();    // بافر rendering را پاک کن
            };

            $trap = static::getFacadeRoot(); /// === $thisApp->make(KernelTrap::class); ...>>{ $hexy => HexSentinel::undertake() }
            $hexCore = $trap->hexy();
    
            // ══════════════════════════════════════════════════════════════════════════
            // Octane/RoadRunner safe reset pattern
            // ══════════════════════════════════════════════════════════════════════════
            $hexCore->registerFinishers($thisApp, $flushStates);
        }
    }
}

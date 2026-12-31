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
use ReflectionMethod;
use InvalidArgumentException;

use KrubiK\Krubot;
use KrubiK\Enums\Platform;
use KrubiK\Drivers\Contracts\MultiverseEnforcer;
use KrubiK\Drivers\Strategies\DeferredResponse;
use KrubiK\Drivers\Arcane\{
    PayloadProjector, NeonVitality
};

use Illuminate\Container\Container;
use KrubiK\Drivers\{
    TelegramDriver, BaleDriver, RubikaDriver, WebAppDriver, CLIDriver
};

/**
 * PhantomFighter — The Supreme Zero-Network Test Engine & Spy Driver.
 *
 * Absorbs PlatformDrivers registry directly into its sovereign core.
 * Features zero-overhead closure-bound normalization pipelines,
 * Laravel 12 IoC integration, and hyper-ergonomic assertion tools.
 * 
 * @narrative-origin    Ukraine 🇺🇦
 * @narrative-gender    Yang ♂️
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class PhantomFighter implements MultiverseEnforcer
{
    use NeonVitality;
    use PayloadProjector;

    // ── Driver Registry Map (Dissolved from PlatformDrivers) ─────────────────

    /** @var array<string, class-string> */
    public const PLATFORM_MAP = [
        'bale'     => BaleDriver::class,
        'rubika'   => RubikaDriver::class,
        'telegram' => TelegramDriver::class,
        'webapp'   => WebAppDriver::class,
        'cli'      => CLIDriver::class,
    ];

    // ── Encoding Strategies ──────────────────────────────────────────────────

    public const ENC_RAW        = 0;
    public const ENC_NORMALIZED = 1; // Bale, Telegram, WebApp, CLI (normalizePayload)
    public const ENC_RUBIKA     = 2; // Rubika (resolveMethod + normalizeParams)

    // ── Identity & State Properties ──────────────────────────────────────────

    public string $driver_alias = 'fake';
    public bool $proxyEncoding = true;

    /** @var list<array{method: string, params: array, result: mixed, ts: float}> */
    /** @var list<array{method: string, params: array<string, mixed>, result: mixed, ts: float, mocked: bool}> */
    private array $callLog = [];

    /** @var array{method: string, params: array, response: mixed}|null */
    /** @var array{method: string, params: array<string, mixed>, response: mixed, mocked: bool}|null */
    private ?array $lastCapturedCall = null;

    /** @var list<object> Responses deferred for asynchronous resolution */
    private array $deferredResponses = [];

    /** @var array<int, array{ok: bool, result: mixed, error_code: ?int, description: ?string, parameters: array<string, mixed>}> */
    protected array $mockedResponses = [];

    private string $platformValue = 'fake';
    private ?MultiverseEnforcer $hijackedEngine = null;
    private int $encodeStrategy = self::ENC_RAW;

    /** @var Closure(string): string|null */
    private ?Closure $methodNameResolver = null;

    /** @var array<string, bool> Static cache for public method lookups in O(1) */
    private static array $publicMethodCache = [];

    /** @var Closure(array): array|Closure(array): array|null */
    private ?Closure $payloadNormalizer = null;
    /** @var Closure(string, array): array|Closure(array): array|null */
    // private ?Closure $paramNormalizer = null;

    /** @var array<string, bool> Simulated channel/group membership status */
    private array $fakeMembership = [];

    // ── Constructor ──────────────────────────────────────────────────────────

    /**
     * Sealing the constructor against standard instantiation.
     * Entities in KrubiK Citadel are never casually constructed; they are summoned via sovereign will.
    */
    private function __construct() {}

    /**
     * ╔══════════════════════════════════════════════════════════════════════════════════════════╗
     * ║                                                                                          ║
     * ║      « I have seen a medicine,                                                           ║
     * ║        That’s able to breathe life into a stone,                                         ║
     * ║        Quicken a rock, and make you dance canary                                         ║
     * ║        With sprightly fire and motion; whose simple touch                                ║
     * ║        Is powerful to ***Araise*** King Pepin, or revive                                 ║
     * ║        …I’ll show you                                                                    ║
     * ║        A thing unstained, till he has couched, —                                         ║
     * ║        Nay, come not down... »                                                           ║
     * ║                                                                                          ║
     * ║                                      — William Shakespeare (All's Well That Ends Well)   ║
     * ╚══════════════════════════════════════════════════════════════════════════════════════════╝
     * @reference https://internetshakespeare.uvic.ca/doc/AWW_M/scene/2.1/index.html#tln-674
     *
     * The Sacred Sovereign Invocator.
     *
     * Transitive, sovereign ontological manifestation of the PhantomFighter.
     * Forcefully pulls the dormant cybernetic titan out of the unallocated heap
     * into active thread execution via raw will and divine causation.
     *
     * @param  array<string, mixed>  $config     Stance vectors, telemetry hooks, and battle flags
     * @param  MultiverseEnforcer    $realDriver Target matrix MultiverseEnforcer (Rubika, Telegram, Bale Driver)
     * @return static                            The materialized, unstained, and breathing PhantomFighter
    */
    public static function araise(
        ?array $config = null,
        ?MultiverseEnforcer $realDriver = null
    ): static {
        $fighter = new static();
        
        $fighter->igniteNeon($config ?? [
            'driver'   => 'fake',
            'token'    => '*******',
            'base_url' => 'https://phantom.krubik.local',
        ]);

        $fighter->assignCodeName('fake');
        $fighter->setName('PhantomKing');
        $fighter->setTeam($config['regiment'] ?? 'main');

        if ($realDriver !== null) {
            $fighter->overtake($realDriver);
        }

        return $fighter;
    }

    // ── IoC Factory & Invocation Primitives ──────────────────────────────────

    /**
     * Resolve a real concrete driver via Laravel's IoC container.
    */
    public static function makeRealDriver(Platform $platform, array $config = [], array $overrides = []): MultiverseEnforcer
    {
        $class = self::classForPlatform($platform);

        /** @var MultiverseEnforcer */
        return Container::getInstance()->makeWith(
            $class,
            ['config' => $config] + $overrides
        );
    }

    /**
     * Determine the concrete driver class from a Platform SuperEnum.
    */
    public static function classForPlatform(Platform $platform): string
    {
        foreach (self::PLATFORM_MAP as $name => $class) {
            if ($platform->matches(Platform::tryFrom($name) ?? $name)) {
                return $class;
            }
        }

        throw new InvalidArgumentException(
            "No real driver bound to platform [{$platform->value()}]."
        );
    }

    /**
     * Hyper-DX Conjurer: Spawns a PhantomFighter coupled with a real driver from Laravel IoC.
    */
    public static function conjure(Platform $platform, array $config = [], bool $encode = true): self
    {
        $realDriver = self::makeRealDriver($platform, $config);

        return (new self($config, $realDriver))->simmask($encode);
    }

    /**
     * Hyper-DX Config Bootstrapper: Spawns a proxy Phantom directly from krubot.php config key.
    */
    public static function conjureFromCodex(string $key, ?array $krubotConfig = null, bool $encode = true): self
    {
        $krubotConfig ??= (array) (function_exists('base_path') && file_exists(base_path('krubot.php'))
            ? require base_path('krubot.php')
            : config('krubot', []));

        $driverConfig = (array) ($krubotConfig[$key] ?? []);
        $platform = self::resolvePlatformFromKey($key, $driverConfig);

        return self::conjure($platform, $driverConfig, $encode);
    }

    /**
     * Named factory: Wraps an existing instantiated driver.
    */
    public static function overtakeEnforcer( // old name : attachProxy
        MultiverseEnforcer $realDriver,
        ?array $config = null,
        bool $encode = true
    ): self {
        return (new self($config, $realDriver))->simmask($encode);
    }

    // ── Platform & Proxy Wiring (Zero-Reflection Fast Closure Binding) ──────

    /**
     * Wire or replace the target real driver and compile hot closures.
    */
    public function overtake(
        MultiverseEnforcer $realDriver,
        bool $adoptIdentity = true
    ): self {
        $this->hijackedEngine = $realDriver;
        $platform = self::extractDriverPlatform($realDriver);

        // Classify pipeline strategy
        $this->encodeStrategy = match (true) {
            $platform->matches(Platform::Rubika()) => self::ENC_RUBIKA,
            $platform->matches(Platform::Telegram(), Platform::Bale())   => self::ENC_NORMALIZED,
            default                                => self::ENC_NORMALIZED,
        };

        // Compile high-speed scope closures to avoid call_user_func or runtime reflection overhead
        $this->compilePipelineClosures($realDriver, $this->encodeStrategy);

        if ($adoptIdentity) {
            $codeName = method_exists($realDriver, 'getCodeName')
                ? (string) $realDriver->getCodeName()
                : $platform->value();

            $this->assignCodeName($codeName);

            /*if (method_exists($realDriver, 'team')) {
                $this->setTeam($realDriver->team());
            }*/

            $this->platformValue = $platform->value();
            $this->driver_alias  = $this->platformValue;

            $this->igniteNeon([
                'driver'   => $codeName,
                'token'    => '*******',
                'base_url' => 'https://phantom.krubik.local',
            ]);
        }

        return $this;
    }

    /**
     * Detach real driver and fallback to a bare fake sink.
    */
    public function decoupleEnforcer(): self
    {
        $this->hijackedEngine       = null;
        $this->encodeStrategy    = self::ENC_RAW;
        $this->methodNameResolver    = null;
        $this->payloadNormalizer = null;

        return $this;
    }

    /**
     * True when at least one encoder closure has been wired — via overtake()
     * or (later) via a manual withEncoder() escape hatch.
     *
     * Diagnostic helper: use after withRealEncoding() to confirm that the
     * payload-transform pipeline is actually active in the test environment.
    */
    public function hasEncoder(): bool
    {
        return $this->payloadNormalizer !== null
            || $this->methodNameResolver    !== null;
    }

    /**
     * Toggle or configure simulation-masking state for zero-network payload inspection.
    */
    public function simmask(bool $enabled = true): self    // useProxyEncoding
    {
        $this->proxyEncoding = $enabled;
        return $this;
    }

    public function useTargetPlatfromEncoding(bool $enabled = true): self
    {
        return $this->simmask($enabled);
    }

    /**
     * Determine whether the driver is actively wired and fully masked.
    */
    public function isWired(): bool
    {
        return $this->proxyEncoding && $this->hijackedEngine !== null;
    }

    /**
     * Retrieve the underlying hijackedEngine object instance safely.
    */
    public function getHijacked(): ?MultiverseEnforcer
    {
        return $this->hijackedEngine;
    }

    // ── Identity Overrides ───────────────────────────────────────────────────

    public function platform(): Platform|string
    {
        if ($this->platformValue !== 'fake') {
            return Platform::tryFrom($this->platformValue) ?? $this->platformValue;
        }

        if ($this->isWired()) {
            $inherited = method_exists($this->hijackedEngine, 'platform')
                ? $this->hijackedEngine->platform()
                : (method_exists($this->hijackedEngine, 'getCodeName') ? $this->hijackedEngine->getCodeName() : null);

            if ($inherited instanceof Platform || is_string($inherited)) {
                return $inherited;
            }
        }

        return Platform::tryFrom($this->platformValue) ?? $this->platformValue;
    }

    public function asPlatform(Platform|string $platform): self
    {
        $val = $platform instanceof Platform ? $platform->value() : strtolower($platform);
        $this->platformValue = $val;
        $this->driver_alias  = $val;

        return $this;
    }

    // ── Execution Pipeline & Encoding Engine ─────────────────────────────────

    protected function capture(string $method, array $params, mixed $result = null): mixed
    {
        if ($this->isWired()) {
            [$method, $params] = $this->transformPayload($method, $params);
        }

        return $this->recordAndResolve(
            $method,
            $params,
            fn (): mixed => $result ?? [
                'ok'     => true,
                'result' => $this->synthesizeDefaultResult($method, $params),
            ]
        );
    }

    public function captureEncoded(string $method, array $params, mixed $result = null): mixed
    {
        return $this->recordAndResolve(
            $method,
            $params,
            fn (): mixed => $result ?? [
                'ok'     => true,
                'result' => $this->synthesizeDefaultResult($method, $params),
            ]
        );
    }

    protected function store(string $method, array $params, mixed $result, bool $mocked = false): mixed
    {
        $this->callLog[] = [
            'method' => $method,
            'params' => $params,
            'result' => $result,
            'ts'     => microtime(true),
            'mocked' => $mocked,
        ];

        $this->lastCapturedCall = [
            'method'   => $method,
            'params'   => $params,
            'response' => $result,
            'mocked'   => $mocked,
        ];

        if ($result instanceof DeferredResponse) {
            $this->deferredResponses[] = $result;
        }

        return $result;
    }

    /**
     * @param Closure(): mixed $defaultResolver
    */
    protected function recordAndResolve(string $method, array $params, Closure $defaultResolver): mixed
    {
        $queued = $this->consumeMockResponse();

        return $this->store(
            $method,
            $params,
            $queued ?? $defaultResolver(),
            $queued !== null
        );
    }

    /**
     * Envelope observed today by every method that does not supply its own result.
     * $method is the extension point; the shape stays uniform on purpose.
     *
     * @param array<string, mixed> $params
     * @return array{message_id: int, date: int, chat: array{id: mixed}}
    */
    protected function synthesizeDefaultResult(string $method, array $params): array
    {
        return [
            'message_id' => random_int(10000, 99999),
            'date'       => time(),
            'chat'       => ['id' => $params['chat_id'] ?? 0],
        ];
    }
    /**
     * Transform method and payload through pre-compiled closures.
     *
     * Rubika is the only platform that renames methods; every platform
     * normalizes params through the same normalizePayload hook. The
     * internal method name is passed as optional context.
     *
     * @return array{0: string, 1: array}
     */
    protected function transformPayload(string $method, array $params): array
    {
        $internalMethod = $method;                // ← برای context به normalizer

        if ($this->methodNameResolver !== null) {
            $method = ($this->methodNameResolver)($method);
        }

        if ($this->payloadNormalizer !== null) {
            $params = ($this->payloadNormalizer)($params, $internalMethod);
        }

        return [$method, $params];
    }

    /**
     * Contract compliance. PhantomFighter delegates normalization to the
     * hijacked engine via payloadNormalizer; direct invocation returns
     * params untouched.
     * 
     * Contract compliance — PhantomFighter itself does not normalize outbound
     * params (that's delegated to the hijacked engine via payloadNormalizer).
     * If directly invoked, return params unchanged.
    */
    public function normalizePayload(array $params, ?string $methodName = null): array
    {
        return $params;
    }

    // ── Public Telegram-Compliant API Surface ────────────────────────────────

    public function makeRequest(string $method, array $params = []): mixed
    {
        $isPublic = self::$publicMethodCache[$method] ??= (
            method_exists($this, $method) && (new ReflectionMethod($this, $method))->isPublic()
        );

        if ($isPublic) {
            return $this->{$method}($params);
        }

        return $this->__call($method, [$params]);
    }

    public function sendMessage(array $params = []): mixed
    {
        return $this->capture('sendMessage', $params);
    }

    public function editMessageText(array $params = []): mixed
    {
        return $this->capture('editMessageText', $params);
    }

    public function editMessageReplyMarkup(array $params = []): mixed
    {
        return $this->capture('editMessageReplyMarkup', $params);
    }

    public function answerCallbackQuery(array $params = []): mixed
    {
        return $this->capture('answerCallbackQuery', $params);
    }

    public function sendPhoto(array $params = []): mixed
    {
        return $this->capture('sendPhoto', $params);
    }

    public function sendDocument(array $params = []): mixed
    {
        return $this->capture('sendDocument', $params);
    }

    public function sendVideo(array $params = []): mixed
    {
        return $this->capture('sendVideo', $params);
    }

    public function sendAudio(array $params = []): mixed
    {
        return $this->capture('sendAudio', $params);
    }

    public function sendVoice(array $params = []): mixed
    {
        return $this->capture('sendVoice', $params);
    }

    public function sendAnimation(array $params = []): mixed
    {
        return $this->capture('sendAnimation', $params);
    }

    public function sendSticker(array $params = []): mixed
    {
        return $this->capture('sendSticker', $params);
    }

    public function sendLocation(array $params = []): mixed
    {
        return $this->capture('sendLocation', $params);
    }

    public function sendContact(array $params = []): mixed
    {
        return $this->capture('sendContact', $params);
    }

    public function sendMediaGroup(array $params = []): mixed
    {
        return $this->capture('sendMediaGroup', $params);
    }

    public function deleteMessage(array $params = []): mixed
    {
        return $this->capture('deleteMessage', $params);
    }

    public function getMe(): mixed
    {
        return $this->capture('getMe', [], [
            'ok' => true,
            'result' => [
                'id'         => 1337,
                'is_bot'     => true,
                'first_name' => 'PhantomSupreme',
                'username'   => 'PhantomSupremeBot',
            ],
        ]);
    }

    public function getUpdates(array $params = []): mixed
    {
        return $this->capture('getUpdates', $params, []);
    }

    public function setWebhook(array $params = []): mixed
    {
        return $this->capture('setWebhook', $params, ['ok' => true, 'result' => true]);
    }

    public function deleteWebhook(array $params = []): mixed
    {
        return $this->capture('deleteWebhook', $params, ['ok' => true, 'result' => true]);
    }

    public function getChatMember(array $params = []): mixed
    {
        $chatId = (string) ($params['chat_id'] ?? '');
        $userId = $params['user_id'] ?? null;
        $isMember = $this->fakeMembership[$chatId] ?? true;

        return $this->capture('getChatMember', $params, [
            'ok' => true,
            'result' => [
                'status'    => $isMember ? 'member' : 'left',
                'is_member' => $isMember,
                'user'      => ['id' => $userId],
            ],
        ]);
    }

    // ── Dynamic Dispatch Fallback ────────────────────────────────────────────

    public function __call(string $method, array $arguments): mixed
    {
        static $transportBridges = ['makeRequest', 'pulseApi', 'dispatchApi', 'apiRequest'];

        if (
            in_array($method, $transportBridges, true)
            && isset($arguments[0], $arguments[1])
            && is_string($arguments[0])
            && is_array($arguments[1])
        ) {
            return $this->capture($arguments[0], $arguments[1]);
        }

        $params = isset($arguments[0]) && is_array($arguments[0]) ? $arguments[0] : $arguments;
        return $this->capture($method, $params);
    }

    // ── Ultra-DX State & Assertion Inspection Helpers ────────────────────────

    public function allCalls(): array
    {
        return $this->callLog;
    }

    public function peekCalls(): array
    {
        return $this->callLog;
    }

    public function drainCalls(): array
    {
        $logs = $this->callLog;
        $this->callLog = [];
        $this->lastCapturedCall = null;
        return $logs;
    }

    public function lastCall(): ?array
    {
        return $this->lastCapturedCall;
    }

    public function callsOf(string $method): array
    {
        return array_values(array_filter(
            $this->callLog,
            static fn (array $call): bool => $call['method'] === $method
        ));
    }

    public function callCount(?string $method = null): int
    {
        return $method === null ? count($this->callLog) : count($this->callsOf($method));
    }

    public function clearCalls(): self
    {
        $this->callLog = [];
        $this->lastCapturedCall = null;
        $this->deferredResponses = [];
        return $this;
    }

    public function setMembership(string $chatId, bool $isMember): self
    {
        $this->fakeMembership[$chatId] = $isMember;
        return $this;
    }

    public function resetMembership(): self
    {
        $this->fakeMembership = [];
        return $this;
    }

    public function getFakeMemberships(): array
    {
        return $this->fakeMembership;
    }

    /** @return list<object> */
    public function deferredResponses(): array
    {
        return $this->deferredResponses;
    }

    // ── Internal Closure Compilation & Resolution Helpers ───────────────────

    /**
     * Compile zero-overhead encoder closures from the driver's public contract.
     *
     * Single hook, single signature — MultiverseEnforcer::normalizePayload.
     * Every platform exposes exactly this method. Rubika is the only one
     * where the wire method name differs, so it also gets a resolver.
    */
    protected function compilePipelineClosures(object $source, int $strategy): void
    {
        if ($strategy === self::ENC_RUBIKA && method_exists($source, 'resolveMethod')) {
            $this->rubikaResolver = Closure::bind(
                fn (string $m): string => $this->resolveMethod($m),
                $source,
                $source
            );
        }

        if (method_exists($source, 'normalizePayload')) {
            $this->payloadNormalizer = Closure::bind(
                fn (array $p, ?string $m = null): array => $this->normalizePayload($p, $m),
                $source,
                $source
            );
        }
    }

    /**
     * Compile zero-overhead encoder closures from the driver's public contract.
     *
     * Single hook, single signature — MultiverseEnforcer::normalizePayload.
     * Every platform exposes exactly this one method; the strategy only decides
     * whether the Rubika method-name resolver is also wired.
     *
     * No Reflection. No method-ownership heuristics. No signature probing.
     * The Contract IS the contract.
    */
    protected function compilePipelineClosureszzzzzzzz(object $source, int $strategy): void
    {
        // Rubika is the only platform where the wire method name differs
        // from the internal name. Bind its resolver.
        if ($strategy === self::ENC_RUBIKA && method_exists($source, 'resolveMethod')) {
            $this->rubikaResolver = Closure::bind(
                fn (string $m): string => $this->resolveMethod($m),
                $source,
                $source
            );
        }

        // Universal params normalizer — same name, same signature, every driver.
        if (method_exists($source, 'normalizePayload')) {
            $this->payloadNormalizer = Closure::bind(
                fn (array $p): array => $this->normalizePayload($p),
                $source,
                $source
            );
        }
    }

    /**
     * Binds private/protected normalization methods into zero-overhead closures.
    */
    protected function compilePipelineClosuresdsadsadsadas(object $source, int $strategy): void
    {
        if ($strategy === self::ENC_RUBIKA) {
            if (method_exists($source, 'resolveMethod')) {
                $this->methodNameResolver = Closure::bind(
                    fn (string $m): string => $this->resolveMethod($m),
                    $source,
                    $source
                );
            }

            if (method_exists($source, 'normalizePayload')) {
                $this->payloadNormalizer = Closure::bind(
                    fn (array $p): array => $this->normalizePayload($p),
                    $source,
                    $source
                );

                return;
            }

            if (method_exists($source, 'normalizeParams')) {
                $this->paramNormalizer = Closure::bind(
                    fn (string $m, array $p): array => $this->normalizeParams($m, $p),
                    $source,
                    $source
                );
            }

            return;
        }

        if (method_exists($source, 'normalizePayload')) { /// $strategy === self::ENC_NORMALIZED && 
            $this->payloadNormalizer = Closure::bind(
                fn (array $p): array => $this->normalizePayload($p),
                $source,
                $source
            );
        }
    }

    /**
     * Resolves driver platform via reflection-free heuristics.
    */
    private static function extractDriverPlatform(object $driver): Platform
    {
        if (method_exists($driver, 'platform') && ($p = $driver->platform()) instanceof Platform) {
            return $p;
        }

        if (method_exists($driver, 'getConfig') && is_string($raw = $driver->getConfig('driver'))) {
            return Platform::tryFrom($raw) ?? Platform::default();
        }

        if (method_exists($driver, 'getCodeName') && is_string($raw = $driver->getCodeName())) {
            return Platform::tryFrom($raw) ?? Platform::default();
        }

        return Platform::default();
    }

    /**
     * Parses platform from config key (e.g. 'rubika_main' -> Platform::Rubika).
    */
    private static function resolvePlatformFromKey(string $key, array $config): Platform
    {
        if (isset($config['driver']) && is_string($config['driver'])) {
            $parsed = Platform::tryFrom($config['driver']);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        $prefix = strtok($key, '_') ?: $key;
        return Platform::tryFrom($prefix) ?? Platform::default();
    }

    // ── Native FIFO Mock Queue API ───────────────────────────────────────────

    /**
     * Fabricate a single response override for the immediate next execution.
     * 
     * Enqueue a mocked platform response envelope (FIFO).
     *
     * @param array{
     *     ok: bool,
     *     result: mixed,
     *     error_code: ?int,
     *     description: ?string,
     *     parameters: array<string, mixed>
     * } $envelope
    */
    public function fabricate(array $envelope): static
    {
        $this->mockedResponses[] = $envelope;

        return $this;
    }

    public function queueResponse(array $envelope): static
    {
        return $this->fabricate($envelope);
    }

    /**
     * Inject a sequence of responses into the matrix queue using variadic parameters or array unpacking.
     * Reverses the response sequence to align with the FIFO execution semantics of fabricate().
     *
     * @param array<string, mixed> ...$responses
    */
    public function dejavu(array ...$responses): static
    {
        /** @var array<array<string, mixed>> $responses */

        // High-performance O(1) unwrapping for a single list array passed via variadic input
        if (\count($responses) === 1 && \is_array($responses[0]) && \array_is_list($responses[0])) {

            return $this->fabricate($responses[0]);
        }

        // Zero-allocation reverse traversal loop to avoid array_reverse memory overhead
        for ($i = \count($responses) - 1; $i >= 0; $i--) {
            $response = $responses[$i];

            // Handle nested list arrays recursively
            if (\is_array($response) && \array_is_list($response)) {
                $this->dejavu(...$response);
                continue;
            }

            // Enqueue directly into matrix queue via fabricate()
            $this->fabricate($response);
        }

        return $this;
    }

    /**
     * Alias for fabricate() for explicit test readability.
     * 
     * @param array{
     *     ok: bool,
     *     result: mixed,
     *     error_code: ?int,
     *     description: ?string,
     *     parameters: array<string, mixed>
     * } $envelope
    */
    public function pushMockResponse(array $envelope): static
    {
        return $this->fabricate($envelope);
    }

    /**
     * 
     * Pop the next queued response envelope if available; returns null when the queue is empty.
     *
     * @return array{
     *     ok: bool,
     *     result: mixed,
     *     error_code: ?int,
     *     description: ?string,
     *     parameters: array<string, mixed>
     * }|null
    */
    public function consumeMockResponse(): ?array
    {
        if ($this->mockedResponses === []) {
            return null;
        }

        return array_shift($this->mockedResponses);
    }

    /**
     * Clear all pending mocked responses.
     * Flush all pending mocked responses (should also be invoked inside PhantomFighter::reset()).
    */
    public function clearMockResponses(): static
    {
        $this->mockedResponses = [];

        return $this;
    }
}

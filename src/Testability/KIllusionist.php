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


use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;

use Closure;
use PHPUnit\Framework\Assert;
use Throwable;

use KrubiK\Krubot;
use KrubiK\Drivers\Nemesis;

use KrubiK\Testability\{
    PhantomFighter, NemesisShadow  // Fake Driver & Manager
};
use KrubiK\Testability\IllusionMetallurgy\{
    RealityMirror, VirtualIdentity
};
use KrubiK\Drivers\Contracts\MultiverseEnforcer;
use KrubiK\DTOs\Message;
use KrubiK\Routing\Route;
use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Enums\Platform;
use KrubiK\Helpers\JackPoint;
use KrubiK\Filters\Core\Routing\RoleSpec;

use KrubiK\Facades\CyberSense; // Facade
use KrubiK\Testability\ToolBox\Telemetry\KernelTrap; // Core

use KrubiK\Testability\Arcane\{
    FullAttributeSupport, AttributeAsserts,
    CyberSenseTerminal, PhantomBridge, JackPointBridge, PluginHypno, TitanFilterImposter, 
    ConversationTimeline, TimeTraveler, MultiSession, NetworkChaos, KeyboardInspector
};
use KrubiK\Testability\ToolBox\Storage\Link as StorageLink;

use KrubiK\Testability\ToolBox\Parsers\FormDataParser;
use KrubiK\Testability\ToolBox\Resources\OutgoingResource;

/**
 * KIllusionist — `Nutgram::Fake()`-inspired HyperAdvanced Assert layer for Krubot Manifestor!
 * 
 *              Plus +299 Unique Testing/Mocking Methods !!!
 * 
 * @narrative-identity  馮 卓潛 (Fung Cheuk-Chim)
 * @narrative-phonetic  Fùhng Cheuk-Chim /fʊŋ˨˩ tsʰœːk̚˧ tsʰiːm˨˩/
 * @narrative-origin    Hong Kong 🇭🇰
 * @narrative-gender    Yang ♂️
 *
 * @ethos 偷天換日 ؛; 瞞天過海                                           🎴
 * @ethos 兵者, 诡道也 ؛; 弄假成真                                       🪆
 * @ethos 靜如處子, 動如脫兔 ؛; 請君入甕                                 🎭️
 * @ethos 夫兵形象水… 水因地而制流, 兵因敌而制胜. 能因敌变化而制胜者, 谓之神... ⚡️🧌⚡️
 * @ethos 故其疾如风, 其徐如林, 侵掠如火, 不动如山                        ♓️
 * @ethos 運籌帷幄 ؛; 知彼知己, 百战不殆                                 🪩
 * @ethos 不战而胜, 善之善者也                                          🎲
 * @ethos 無中生有                                                     🪄
 *
 * Built on Krubot fusion points:
 *
 *  ① Nemesis (krubot.manager)  →  NemesisShadow / register PhantomFighter
 *  ② Krubot::core('tg')        →  always returns PhantomFighter
 *  ③ JackPoint('update.after') →  captures handler return value + response
 *  ④ EpicEngine::callAction    →  $actionResult is the real return of the handler
 *  ⑤ Conversation Cache keys   →  krubot:conversation:{$chatId}:{$userId}
 *  ⑥ NeonVitality::serve()     →  PhantomFighter is linked to the Warlord
 *
 * Ultra-DX usage:
 *
 *   $bot = KIllusionist::makeVision();
 *   $bot->hearText('/start')->assertReplied('Welcome');
 *   // Fluent, expressive signal generation via the public mirror
 *   $bot->hear($bot->gen->photo(extra: ['caption' => 'Dreamscape']))
 *       ->assertSent('sendMessage');
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class KIllusionist
{
    use FullAttributeSupport, AttributeAsserts,
    CyberSenseTerminal, PhantomBridge, JackPointBridge, PluginHypno, TitanFilterImposter, 
    ConversationTimeline, TimeTraveler, MultiSession, NetworkChaos, KeyboardInspector, StorageLink;

    /**
     * The RealityMirror instance for fluent, realistic fake-update creation.
     * @var RealityMirror
    */
    public readonly RealityMirror $gen;

    private Application $app;
    private ?Krubot $kernel = null;
    private PhantomFighter|MultiverseEnforcer $driver;
    
    /**
     * Shared KernelTrap instance — the bridge to Terminal for all Traits.
     * Initialized in __construct after boot.
    */
    private KernelTrap $kernelTrap;

    /** Last handler return value captured via JackPoint */
    private mixed $lastReturnValue = null;
    
    /** @var list<mixed> results from multi-action fan-out (in order) */
    private array $lastActionResults = [];

    /** Last matched Route object (if engine exposes it) */
    private ?Route $lastMatchedRoute = null;

    /** Last response object (from HasWebInterface::response()) */
    private mixed $lastResponse = null;

    /** Last processed Message DTO */
    private ?Message $lastMessage = null;

    /** @var string|null The last recorded veto reason from EpicEngine */
    protected ?string $lastAccessDenial = null;
    
    /** @var string|null The last recorded veto message from EpicEngine */
    protected ?Message $lastAccessDenialMessage = null;

    /** @var string|null The last recorded restriction notice emitted by Gatekeeper */
    protected ?string $lastAccessDenialNotice = null;

    private int|string $defaultChatId = 1001;
    private int|string $defaultUserId = 2002;
    private string $defaultPlatform = 'fake';
    
    // ═══════════════════════════════════════════════════════════════
    //  IDENTITY — Access / AdminIds / Block
    // ═══════════════════════════════════════════════════════════════
    /** Simulated user identity for Access / AdminIds / Block */
    public int|string|null $actingUserId = 2002;
    public int|string|null $actingChatId = 5005;
    public array $actingRoles = [];

    public ?bool $isGuest = null;

    /** State bag for #[When] (conversation/storage state keys) */
    private array $fakeState = [];

    /** Membership flag for #[ForceJoin] */
    private bool $fakeJoined = true;

    // ═══════════════════════════════════════════════════════════════════
    //  JACKPOINT — capture hooks for regression
    // ═══════════════════════════════════════════════════════════════════
    /** @var list<array{event: string, payload: list<mixed>, at: float}> */
    private array $jackPointLog = [];

    /** @var list<string> plugin class names seen via plugin.register */
    private array $registeredPlugins = [];

    /** Optional: last matched route's enchased EmFilter count (if engine exposes it) */
    private ?int $lastEnchasedEmFilterCount = null;

    /** @var list<mixed> descriptors observed on last matched route (if exposed) */
    private array $lastEmFilterDescriptors = [];

    // FIFO queue buffering predictable mock Telegram API responses for outgoing calls

    /** @var array<int, array{ok: bool, result: mixed, error_code: ?int, description: ?string, parameters: array<string, mixed>}> */
    protected array $mockResponseQueue = [];

    /** @var array<int, class-string|string> */
    protected array $bypassedMiddlewares = [];

    protected bool $bypassAllMiddlewares = false;

    /** @var array<int, class-string|string|Closure> */
    protected array $overriddenMiddlewares = [];

    protected bool $hasOverriddenMiddlewares = false;

    /** @var array<int, class-string|string> */
    protected array $bypassedFilters = [];

    protected bool $bypassAllFilters = false;

    /** @var array{id: int|string|null, type: string, meta: array<string, mixed>} */
    protected array $commonChatContext = [
        'id' => null,
        'type' => 'private',
        'meta' => [],
    ];

    /** @var array<string, mixed> */
    protected array $commonUserContext = [];

    protected bool $shouldRememberStartedConversation = true;

    /** @var array<class-string, \ReflectionClass<object>> */
    private static array $conversationReflectionCache = [];

    /** @var array<string, true>|null Memoized O(1) role set */
    private ?array $roleSetMemo = null;

    /** @var string|null Cache key for role set invalidation */
    private ?string $roleSetMemoKey = null;

    /** @var array<string, array{set: array<string,true>, all: bool}> Parse memo */
    private static array $roleSpecMemo = [];

    // Terminalic
    /** @var array<int, array<string, mixed>> */
    protected array $dumpHistory = [];

    private function __construct(Application $app, PhantomFighter $driver)
    {
        $this->app    = $app;
        $this->driver = $driver;

        // ── 1. KernelTrap را از config بوت کن ──────────────────────
        $this->kernelTrap = KernelTrap::makeTrap(); // Warnote! Do Not Use $app->make(KernelTrap::class); or laravel will inject $hexy param

        // ── 2. CyberSense را فعال کن اگر debug روشن است ──────────────────
        if ($this->isDebugEnabled()) {
            CyberSense::sensitize();
            CyberSense::shunt(true); // همواره debugger را فعال فرض کن در تست
        }

        // ── 3. TimeTraveler clock anchor ──────────────────────────────────
        if(method_exists($this, 'bootTimeTraveler'))
            $this->bootTimeTraveler();

        // Direct injection for maximum performance
        $this->gen = RealityMirror::gen($this->resolveCandidateChatId(), $this->resolveCandidateUserId());
    }

    protected function resolveCandidateUserId(): int|string|null
    {
        return $this->commonUserContext['id'] ?? $this->actingUserId ?? $this->defaultUserId;
    }

    protected function resolveCandidateChatId(): int|string|null
    {
        return $this->actingChatId ?? $this->commonChatContext['id'] ?? $this->defaultChatId;
    }

    protected function resolveCandidateChatId2(): int|string|null
    {
        return $this->commonChatContext['id'] ?? $this->actingChatId ?? $this->defaultChatId;
    }

    // ═══════════════════════════════════════════════════════════════
    //  BOOT
    // ═══════════════════════════════════════════════════════════════

    /**
     * Boot a fully isolated Fake environment.
     *
     * - Cache::fake() for conversation isolation
     * - Binds PhantomFighter into ShadowNemesis / container
     * - Hooks JackPoint('update.after') to capture return values
    */
    public static function makeVision(
        ?Application $app = null,
        ?array $driverConfig = null,
        string $platform = 'fake',
        array|string|null $nexuses = null,
    ): static {
        $app ??= App::getFacadeRoot() ?? app();

        // 1. Isolate conversation state safely
        if (class_exists(Cache::class)) { /// (0 || (false && false)) && 
            try {
                Cache::fake();
            } catch (Throwable) {
                try {
                    Cache::store()->flush();
                } catch (Throwable) {
                    // Ignore if store is completely uninitialized
                }
            }
        }

        // 2. Create a PhantomFighter instance and stamp his platform
        $fighter = PhantomFighter::araise($driverConfig);

        $fighter->asPlatform($platform);
        // $this->asPlatform($platform);

        $app->instance(PhantomFighter::class, $fighter);

        // 3. Override Nemesis / manager so core() always returns PhantomFighter
        $fakeManager = NemesisShadow::evoke($app, $fighter); // $pretendedManager
        $app->instance('krubot.manager', $fakeManager);
        $app->instance(Nemesis::class,   $fakeManager);
        $app->instance(MultiverseEnforcer::class, $fighter);

        // 4. Build KIllusionist instance
        $self = new self($app, $fighter);
        /// $self->asPlatform($platform);
        $self->defaultPlatform = strtolower($platform);  // sync property هم
        $self->gen->reFate($self->defaultChatId, $self->resolveCandidateUserId());

        // KIllusionist::makeVision — بعد از:
        // $self->defaultPlatform = strtolower($platform);

        // اضافه کن:
        if (false && false && method_exists($self->kernel, 'getPlatform')) {
            try {
                $reported = $self->kernel->getPlatform();
                if (is_object($reported) && property_exists($reported, 'value')) {
                    $reported = $reported->value;
                }
                $reported = strtolower((string) $reported);
                if ($reported !== '' && $reported !== $self->defaultPlatform) {
                    // هشدار بده ولی به defaultPlatform اعتماد کن (چون write side از آن استفاده می‌کند)
                    \Illuminate\Support\Facades\Log::warning(
                        'KIllusionist: defaultPlatform/bot->getPlatform mismatch',
                        ['default' => $self->defaultPlatform, 'bot' => $reported]
                    );
                    // اختیاری: $self->defaultPlatform = $reported;  // اگر ترجیح می‌دهی از bot تبعیت کند
                }
            } catch (Throwable) {}
        }

        // 5. Hook JackPoints for return-value + multi-action capture
        JackPoint::on('update.after', static function ($message, $response, $duration) use ($self) {
            $self->lastMessage  = $message instanceof Message ? $message : $self->lastMessage;
            $self->lastResponse = $response;
        });

        JackPoint::on('handler.returned', static function ($actionResult, $message = null, $route = null) use ($self) {
            $self->recordActionResult($actionResult);
            if ($route instanceof Route) {
                $self->setLastMatchedRoute($route);
            }
        });
        
        JackPoint::on('update.failed', static function ($message, $e) use ($self) {
            $self->lastMessage = $message instanceof Message ? $message : $self->lastMessage;
            throw $e; // rethrow so PHPUnit sees it
        });
        
        JackPoint::on('route.matched', static function ($route, $message) use ($self) {
            if ($route instanceof Route) {
                $self->setLastMatchedRoute($route);
            }
        });

        // 5. Hook JackPoints for return-value + multi-action capture
        JackPoint::on('routing.access.denied', static function (Message $message, string $reason, ?string $notice = null) use ($self) {
            $self->lastAccessDenial = $reason;
            $self->lastAccessDenialMessage = $message;
            $self->lastAccessDenialNotice = $notice;
        });
        
        // اضافه کردن به لیست جهت ردیابی در لاگ        
        $self->captureJackPoint([
            'nexus.synapses.injected',
            'nexus.integrating',
            'nexus.integrated',
            'route.added',
            'route.matched',
            'update.before',
            'update.skipped',
            'update.after',
            'update.failed',
            'update.finally',
            'handler.returned',
            'routing.access.denied'
        ]);

        // 6. Resolve / build the Warlord (Krubot instance)
        try {
            $self->kernel = warlord(); // OR:: $app->make(Krubot::class);
        } catch (Throwable) {
            $self->kernel = $app->make(Krubot::class, ['enforcer' => $fighter]);
        }

        // 7. Integrate Nexuses
        $nexuses = (array) ($nexuses ?? []);
        if($nexuses !== []) {
            foreach ($nexuses as $nexus) {
                $self->kernel->integrateNexus($nexus, false);
                if (method_exists($nexus, 'setup')) {
                    $nexus::setup($self->kernel);
                }
                elseif (method_exists($nexus, 'setUp')) {
                    $nexus::setUp($self->kernel);
                }
            }
            $self->kernel->finalizeRouting();
        }

        $self->kernel->enforceContext($self->defaultChatId, $self->resolveCandidateUserId());

        // 8. Ensure PhantomFighter is linked to the WarLord
        $self->kernel->enforcer($fighter);

        // ⚡ Pin the current driver so userStorage resolves the correct platform key
        if (method_exists($self->kernel, 'setCurrentDriver')) {
            try {
                $self->kernel->setCurrentDriver(strtolower($platform));
            } catch (Throwable) { /* best-effort */ }
        }

        return $self;
    }

    // DX-alias for makeVision(...)
    public static function dream(
        ?Application $app = null,
        ?array $driverConfig = null,
        string $platform = 'fake',
        array|string|null $nexuses = null,
    ): static {
        return static::makeVision($app, $driverConfig, $platform, $nexuses);
    }

    /** Access the Krubot Warlord instance, for advanced assertions. */
    public function kernel(): ?Krubot
    {
        return $this->kernel;
    }

    /** DX-alias for Access the underlying PhantomFighter */
    public function driver(): PhantomFighter|MultiverseEnforcer
    {
        return $this->phantomCore();
    }

    // ═══════════════════════════════════════════════════════════════
    //  Factory accessor
    // ═══════════════════════════════════════════════════════════════

    private ?RealityMirror $updateFactory = null;
    
    /**
     * Synthesize any DTO/value-object via RealityMirror's cached Reflection engine.
     *
     * @template T of object
     * @param class-string<T> $dtoClass
     * @param array<string, mixed> $partial
     * @return T
     */
    public function fakeDto(string $dtoClass, array $partial = [], bool $fillNullable = false): object
    {
        return RealityMirror::makeA($dtoClass, $partial, $fillNullable);
    }

    protected function factory(): RealityMirror
    {
        return $this->updateFactory ??= RealityMirror::gen();
    }

    /**
     * ═══════════════════════════════════════════════════════════════════
     * Strap() accessor
     * ═══════════════════════════════════════════════════════════════════
     * همه Traitها از این متد برای دسترسی به bridge استفاده می‌کنند.
    */
    /**
     * Return the shared KernelTrap bridge.
     * All Traits (NetworkChaos, TimeTraveler, etc.) call this to push log entries.
     * This is the single wiring point between the Trait ecosystem and Terminal.
     */
    public function trap(): KernelTrap
    {
        return $this->kernelTrap;
    }
    
    /**
     * Resets the telemetry state. Called during makeVision() or test cleanup.
    */
    public function resetTelemetry(): void
    {
        $this->lastAccessDenial = null;
        $this->lastAccessDenialMessage = null;
        $this->lastAccessDenialNotice = null;
    }

    // ═══════════════════════════════════════════════════════════════
    //  HEAR — simulate inbound updates (Refactored with RealityMirror)
    // ═══════════════════════════════════════════════════════════════

    /**
     * Simulate a text message update.
     * Now powered by RealityMirror.
     */
    public function hearText(string $text, ?int $chatId = null, ?int $userId = null, array $extra = []): self
    {
        $chatId ??= $this->resolveCandidateChatId();
        $userId ??= $this->resolveCandidateUserId();
        
        // Directly use the power of the Mirror
        return $this->hear($this->gen->text($text, $chatId, $userId, $extra));
    }

    /**
     * Simulate a command message update.
     */
    public function hearCommand(string $command, ?int $chatId = null, ?int $userId = null, array $extra = []): self
    {
        $cmd = ltrim($command, '/');
        // This method automatically benefits from the hearText refactor
        return $this->hearText('/' . $cmd, $chatId, $userId, $extra);
    }

    /**
     * Simulate a callback query update (e.g., from an inline button).
     * Now powered by RealityMirror.
     */
    public function hearCallback(string $data, ?int $chatId = null, ?int $userId = null, array $extra = []): self
    {
        $chatId ??= $this->resolveCandidateChatId();
        $userId ??= $this->resolveCandidateUserId();

        return $this->hear($this->gen->callback($data, $chatId, $userId, $extra));
    }

    /**
     * The core method to process a simulated update.
     * @param Message|UniversalInboundUpdate|array $update
    */
    public function hear(mixed $update): static
    {
        $this->phantomCore()->clearCalls();
        $this->lastReturnValue = null;
        $this->lastResponse    = null;
        $this->resetActionResults();
        $this->resetTelemetry();

        // ⚡ ① FIRST: switch identity/context (may wipe kernel data bag)
        $userId = $this->resolveCandidateUserId();
        $this->syncActingIdentityWithEngine($userId, $this->actingRoles);

        // ⚡ ② THEN: sync state so it lands in the CURRENT context bag
        $this->syncFakeStateToStorage();

        // ③ Stamp identity on payload
        $update = $this->stampIdentityOnPayload($update, $userId);

        $this->lastAccessDenial = null;
        $this->lastAccessDenialMessage = null;

        $message = $this->normalizeToMessage($update);
        $this->lastMessage = $message;

        if (method_exists($this->kernel, 'processUpdate')) {
            $this->kernel->processUpdate($message);
        } else {
            throw new \RuntimeException(
                'Krubot instance does not expose processUpdate(). ' .
                'Ensure the real Krubot class is bound and EpicEngine trait is loaded.'
            );
        }

        if (method_exists($this->kernel, 'hasResponse') && $this->kernel->hasResponse()) {
            $this->lastResponse = $this->kernel->response();
        }

        if (property_exists($this->kernel, 'lastActionResult')) {
            $val = $this->kernel->lastActionResult;
            if ($this->lastActionResults === [] && $val !== null) {
                $this->recordActionResult($val);
            }
        }

        $this->lastReturnValue = $this->getSingleReturnValue() ?? $this->lastReturnValue;

        return $this;
    }

    /**
     * actingUserId را روی payload stamped می‌کند
     * تا message->sender_id / from->id با actingUserId یکسان باشد.
     * این برای AdminIds gate (که senderId() می‌خواند) حیاتی است.
    */
    private function stampIdentityOnPayload(mixed $update, int|string|null $userId): mixed
    {
        if ($userId === null || !is_array($update)) {
            return $update;
        }

        // message payload (text / command / photo / ...)
        if (isset($update['message']['from'])) {
            $update['message']['from']['id'] = $userId;
        }
    
        // callback_query payload
        if (isset($update['callback_query']['from'])) {
            $update['callback_query']['from']['id'] = $userId;
        }
    
        // inline_query payload
        if (isset($update['inline_query']['from'])) {
            $update['inline_query']['from']['id'] = $userId;
        }
    
        // chat_join_request payload
        if (isset($update['chat_join_request']['from'])) {
            $update['chat_join_request']['from']['id'] = $userId;
        }
    
        return $update;
    }
    
    /**
     * Synchronizes the acting identity with the engine using a User-compatible instance.
     * 
     * @param int|string|null $userId Optionally override the acting user ID.
     * @param array|null $forcedRoles Optionally override the acting roles.
    */
    protected function syncActingIdentityWithEngine(int|string|null $userId = null, ?array $forcedRoles = null): void
    {
        $uid   = $userId ?? $this->resolveCandidateUserId();
        $roles = $forcedRoles ?? $this->actingRoles;

        // If guest mode (no roles set or explicitly guest), let it resolve to null as a pure guest
        if (($roles === []) && ($this->isGuest ?? false)) {
            $this->kernel->resolveUsersUsing(static fn () => null);
            return;
        }

        // تزریق یک شیء مصنوعی که واسط‌های مورد نیاز Krubot را دارد
        // Inject a synthetic object providing necessary interfaces for the Engine
        $this->kernel->resolveUsersUsing(static fn () => 
            ($uid === null && empty($roles)) ? null : VirtualIdentity::make($uid, $roles ?? [])
        );

        // مقادیر chatId & userId در  Kernel را هم re-enforce کن
        $this->kernel->enforceContext($this->resolveCandidateChatId(), $uid);
        // Kernel doesn't store roles, ordinary they are retrieved from Spatie/Premission Compatible DB
    }

    /**
     * Retrieve the exact Gatekeeper denial reason captured via JackPoint ('blocked', 'forbidden', 'unauthenticated').
    */
    public function lastAccessDenial(): ?string
    {
        return $this->lastAccessDenial;
    }

    /**
     * Retrieve the optional restriction notice text emitted during Gatekeeper abort.
    */
    public function lastAccessDenialNotice(): ?string
    {
        return $this->lastAccessDenialNotice;
    }

    // ═══════════════════════════════════════════════════════════════
    //  ASSERTIONS — Nutgram-style + return-value regression
    // ═══════════════════════════════════════════════════════════════

    public function assertSent(string $method, ?callable $paramsCheck = null, string $message = ''): self
    {
        $calls = $this->phantomCore()->callsOf($method);
        Assert::assertNotEmpty(
            $calls,
            $message ?: "Expected at least one [{$method}] API call, got none."
        );
        if ($paramsCheck !== null) {
            $matched = collect($calls)->contains(fn ($call) => $paramsCheck($call['params']) === true);
            Assert::assertTrue($matched, $message ?: "No [{$method}] call matched the params predicate.");
        }
        return $this;
    }

    public function assertReplied(string|callable $textOrCheck, string $message = ''): self
    {
        $calls = $this->phantomCore()->callsOf('sendMessage');
        Assert::assertNotEmpty($calls, $message ?: 'Expected a sendMessage (reply), got none.');

        if (is_string($textOrCheck)) {
            $found = collect($calls)->contains(function ($call) use ($textOrCheck) {
                $text = $call['params']['text'] ?? $call['params']['message'] ?? '';
                return is_string($text) && str_contains($text, $textOrCheck);
            });
            Assert::assertTrue($found, $message ?: "No reply containing [{$textOrCheck}] found.");
        } else {
            $matched = collect($calls)->contains(fn ($call) => $textOrCheck($call['params']) === true);
            Assert::assertTrue($matched, $message ?: 'No reply matched the custom predicate.');
        }
        return $this;
    }

    public function assertNoReply(string $message = ''): self
    {
        Assert::assertEmpty(
            $this->phantomCore()->callsOf('sendMessage'),
            $message ?: 'Expected no sendMessage calls.'
        );
        return $this;
    }

    public function assertAnsweredCallback(?string $text = null, string $message = ''): self
    {
        $calls = $this->phantomCore()->callsOf('answerCallbackQuery');
        Assert::assertNotEmpty($calls, $message ?: 'Expected answerCallbackQuery.');
        if ($text !== null) {
            $found = collect($calls)->contains(function ($c) use ($text) {
                $callbackText = (string)($c['params']['text'] ?? '');
                return $callbackText === $text || str_contains($callbackText, $text);
            });
            Assert::assertTrue($found, $message ?: "answerCallbackQuery text mismatch.");
        }
        return $this;
    }

    public function assertReturnValue(mixed $expected, string $message = ''): self
    {
        if ($expected instanceof Closure) {
            Assert::assertTrue(
                (bool) $expected($this->lastReturnValue),
                $message ?: 'Handler return value did not satisfy the predicate.'
            );
        } else {
            Assert::assertSame(
                $expected,
                $this->lastReturnValue,
                $message ?: 'Handler return value mismatch.'
            );
        }
        return $this;
    }

    public function assertMatchedRouteHandler(string $expectedHandlerOrSuffix, string $message = ''): static
    {
        $route = $this->lastMatchedRoute ?? null;
        Assert::assertNotNull($route, 'No route matched at all.');

        Assert::assertStringContainsString($expectedHandlerOrSuffix, $route->resolveHandlerId(), $message);
        return $this;
    }
    
    public function assertApiCallCount(int $expected, string $message = ''): self
    {
        Assert::assertCount($expected, $this->phantomCore()->allCalls(), $message ?: "API call count mismatch.");
        return $this;
    }

    // ═══════════════════════════════════════════════════════════════
    //  GETTERS & HELPERS
    // ═══════════════════════════════════════════════════════════════

    public function getReturnValue(): mixed { return $this->lastReturnValue; }
    public function getLastResponse(): mixed { return $this->lastResponse; }
    public function getLastMessage(): ?Message { return $this->lastMessage; }

    /**
     * Resolve the single return value from recorded action results.
    */
    public function getSingleReturnValue(): mixed
    {
        if ($this->lastActionResults === []) {
            return null;
        }

        if (count($this->lastActionResults) === 1) {
            return reset($this->lastActionResults);
        }

        return end($this->lastActionResults);

        /// اگر در فلسفه KrubotIllusion, فیلد $lastReturnValue یعنی «مقدار برگشتی وقتی دقیقاً یک روت/اکشن اجرا شده» ← از return null; استفاده کنید
        /// return null;
    }

    /***
     * Diagnostic: dump DTO state after hear() — برای debug سریع 
     *
        $this->bot->hearText('hello')
            ->dumpLastMessage()   // ← اضافه کنید تا ببینید چه در DTO هست
            ->assertReplied('Hello!');
     *
    ***/
    public function dumpLastMessage(): self
    {
        $msg = $this->lastMessage;
        echo sprintf(
            "[DTO State] text=%s | chatId=%s | userId=%s | signal=%s\n",
            var_export($msg?->text, true),
            var_export($msg?->chatId(), true),
            var_export($msg?->userId(), true),
            var_export($msg?->signal ?? 'n/a', true),
        );
        return $this;
    }

    public function asPlatform(string $platform): self
    {
        // PhantomFighter را stamp می‌کنیم
        $this->phantomCore()->asPlatform($platform);
        $this->defaultPlatform = strtolower($platform);
        return $this;
    }

    private function normalizeToMessage(Message|UniversalInboundUpdate|array $update): Message
    {
        if ($update instanceof Message) {
            return $update;
        }

        if ($update instanceof UniversalInboundUpdate) {
            if (method_exists(Message::class, 'fromInboundPayload')) {
                return Message::fromInboundPayload($update);
            }
        }

        if (is_array($update)) {
            // ① مسیر اصلی از طریق UniversalInboundUpdate
            
            $universalDto = UniversalInboundUpdate::forge($update, $this->defaultPlatform);
            
            if (method_exists(Message::class, 'fromInboundPayload')) {
                $msg = Message::fromInboundPayload($universalDto);
                
                // ② تضمین صحت فیلدهای حیاتی — Marker point A
                // اگر text در DTO null ماند ولی در raw array موجود بود
                if ($msg->text === null && isset($update['message']['text'])) {

                    /// $msg->text = trim($update['message']['text']);

                    // هشدار: forge() یا fromInboundPayload() text را drop کرد
                    // این نقطه باید log بشود — ر.ک. نقاط هشدار پیشنهادی
                    throw new \RuntimeException(
                        '[KIllusionist] Message.text lost during DTO conversion. '
                        . 'Raw text: ' . $update['message']['text']
                    );
                }
                
                return $msg;
            }

            // ③ Fallback legacy
            if (method_exists(Message::class, 'fromTelegramUpdate')) {
                return Message::fromTelegramUpdate($update);
            }
        }

        if (false && false && is_array($update)) {
            if (class_exists(UniversalInboundUpdate::class) && method_exists(UniversalInboundUpdate::class, 'forge')) {
                $universalDto = UniversalInboundUpdate::forge($update, $this->defaultPlatform);
                if (method_exists(Message::class, 'fromInboundPayload')) {
                    return Message::fromInboundPayload($universalDto);
                }
            }
            // Fallback for older Krubot versions
            if (method_exists(Message::class, 'fromTelegramUpdate')) {
                return Message::fromTelegramUpdate($update);
            }
        }

        throw new \InvalidArgumentException('Unsupported update type for hear(). Provide an array, Message, or UniversalInboundUpdate DTO.');
    }

    // ═══════════════════════════════════════════════════════════════
    //  MEMBERSHIP — #[ForceJoin]
    // ═══════════════════════════════════════════════════════════════

    public function withMembership(bool $joined, int|string|null $chatId = null): static
    {
        $this->fakeJoined = $joined;
        $this->phantomCore()->setMembership((string) ($chatId ?? $this->resolveCandidateChatId()), $joined);
        return $this;
    }

    public function setMembershipFor(int|string $chatId, bool $joined = true): static
    {
        $this->phantomCore()->setMembership((string) $chatId, $joined);
        return $this;
    }

    public function asMember(int|string|null $chatId = null): static
    {
        return $this->withMembership(true, $chatId);
    }

    public function asNonMember(int|string|null $chatId = null): static
    {
        return $this->withMembership(false, $chatId);
    }

    public function resetMembership(): static
    {
        $this->phantomCore()->resetMembership();
        $this->fakeJoined = true; // default:true

        return $this;
    }

    public function grantMembership(int|string $chatId): static
    {
        $this->phantomCore()->setMembership((string) $chatId, true);

        return $this;
    }

    public function revokeMembership(int|string $chatId): static
    {
        $this->phantomCore()->setMembership((string) $chatId, false);

        return $this;
    }

    /**
     * Nutgram-compatible assertReply supporting method name or payload array, optional index, and multipart parsing.
     *
     * @param string|array<string, mixed> $method
     * @param array<string, mixed>|null $expected
     */
    public function assertReply(
        string|array $method,
        ?array $expected = null,
        ?int $index = null,
        bool $forceMultipart = false,
    ): static {
        if (is_array($method)) {
            return $this->assertReplyMessage($method, $index);
        }

        $resolvedIndex = $this->resolveCallIndex($index);

        return $this->assertCallAt($resolvedIndex, $method, $expected, null, $forceMultipart);
    }

    /**
     * Nutgram-compatible assertReplyMessage asserting message payload fields on a specific or latest call.
     *
     * @param array<string, mixed> $expected
     */
    public function assertReplyMessage(array $expected, ?int $index = null, ?string $forceMethod = null): static
    {
        $resolvedIndex = $this->resolveCallIndex($index);
        $calls = array_values($this->phantomCalls());

        Assert::assertArrayHasKey(
            $resolvedIndex,
            $calls,
            sprintf('No outbound message call found at index #%d.', $resolvedIndex),
        );

        $record = $calls[$resolvedIndex];
        $method = $forceMethod ?? (string) ($record['method'] ?? 'sendMessage');

        return $this->assertCallAt($resolvedIndex, $method, $expected);
    }

    /**
     * Nutgram-compatible assertReplyText supporting single text at index OR ordered array of sequential reply texts.
     *
     * @param string|array<int, string> $expected
     */
    public function assertReplyText(string|array $expected, ?int $index = null): static
    {
        if (is_array($expected)) {
            return $this->assertReplyTexts($expected);
        }

        $resolvedIndex = $this->resolveCallIndex($index);

        return $this->assertCallAt($resolvedIndex, 'sendMessage', ['text' => $expected]);
    }

    /**
     * Assert an ordered sequence of outbound text messages across multiple replies.
     *
     * @param array<int, string> $expectedTexts
     */
    public function assertReplyTexts(array $expectedTexts, bool $strictOrder = true): static
    {
        $textCalls = array_values(array_filter(
            $this->phantomCalls(),
            static fn (array $call): bool => isset($call['params']['text']) || isset($call['params']['caption']),
        ));

        $actualTexts = array_map(
            static fn (array $call): string => (string) ($call['params']['text'] ?? $call['params']['caption'] ?? ''),
            $textCalls,
        );

        if ($strictOrder) {
            Assert::assertSame(
                array_values($expectedTexts),
                $actualTexts,
                'Sequential outbound reply texts did not match expected order.',
            );
        } else {
            foreach ($expectedTexts as $expectedText) {
                Assert::assertContains($expectedText, $actualTexts);
            }
        }

        return $this;
    }

    /**
     * Assert an uploaded file / stream resource on an outbound call using OutgoingResource.
     */
    public function assertSentResource(
        string $method,
        string $field,
        ?Closure $resourceCheck = null,
        ?int $index = null,
    ): static {
        $resolvedIndex = $this->resolveCallIndex($index);
        $calls = array_values($this->phantomCalls());

        Assert::assertArrayHasKey($resolvedIndex, $calls);
        $record = $calls[$resolvedIndex];

        Assert::assertSame($method, (string) ($record['method'] ?? ''));

        $params = $this->extractNormalizedCallParams($record, true);
        Assert::assertArrayHasKey(
            $field,
            $params,
            sprintf('Expected multipart field [%s] was not found on [%s] call #%d.', $field, $method, $resolvedIndex),
        );

        $resource = $params[$field] instanceof OutgoingResource
            ? $params[$field]
            : OutgoingResource::fromMixed($params[$field], $field);

        if ($resourceCheck !== null) {
            $verdict = $resourceCheck($resource);
            if ($verdict === false) {
                Assert::fail(sprintf('Resource inspection failed for field [%s] on [%s].', $field, $method));
            }
        }

        return $this;
    }

    /**
     * Nutgram-compatible low-level inspection of the raw call record (headers, raw body, encoded payload).
     */
    public function assertRaw(Closure $closure, ?int $index = null, string $message = ''): static
    {
        $resolvedIndex = $this->resolveCallIndex($index);
        $calls = array_values($this->phantomCalls());

        Assert::assertArrayHasKey(
            $resolvedIndex,
            $calls,
            $message !== '' ? $message : sprintf('No raw call found at index #%d.', $resolvedIndex),
        );

        $verdict = $closure($calls[$resolvedIndex], $resolvedIndex);
        if ($verdict === false) {
            Assert::fail($message !== '' ? $message : sprintf('Raw call assertion failed at index #%d.', $resolvedIndex));
        }

        return $this;
    }

    /**
     * Alias for assertRaw() matching Krubot naming conventions.
     */
    public function assertRawCall(Closure $inspector, int $index = 0): static
    {
        return $this->assertRaw($inspector, $index);
    }

    /**
     * assertCyberHit: اثبات که CyberSense حداقل $n بار صدا زده شده.
     */
    public function assertCyberHit(int $n = 1, string $message = ''): static
    {
        $stats = CyberSense::stats();
        Assert::assertGreaterThanOrEqual(
            $n,
            $stats['hits'],
            $message ?: "Expected CyberSense to fire ≥{$n} time(s), got {$stats['hits']}."
        );
        return $this;
    }

    /**
     * assertNoCyberBreakpoints: اثبات که هیچ breakpoint‌ای trigger نشده.
     * برای تست happy path‌هایی که نباید diagnostic داشته باشند.
     */
    public function assertNoCyberBreakpoints(string $message = ''): static
    {
        $stats = CyberSense::stats();
        Assert::assertSame(
            0,
            $stats['hits'],
            $message ?: "Expected 0 CyberSense hits, got {$stats['hits']}."
        );
        return $this;
    }

    /**
     * Recursively project only the keys present in $expected from $actual for crisp PHPUnit IDE diffs.
     *
     * @param array<mixed> $expected
     * @param array<mixed> $actual
     * @return array<mixed>
     */
    public static function getActualData(array $expected, array $actual): array
    {
        $projected = [];

        foreach ($expected as $key => $expectedValue) {
            if (!array_key_exists($key, $actual)) {
                continue;
            }

            $actualValue = $actual[$key];

            $projected[$key] = (is_array($expectedValue) && is_array($actualValue))
                ? self::getActualData($expectedValue, $actualValue)
                : $actualValue;
        }

        return $projected;
    }

    private function resolveCallIndex(?int $index): int
    {
        if ($index !== null) {
            return $index >= 0 ? $index : max(0, count($this->phantomCalls()) + $index);
        }

        $count = count($this->phantomCalls());
        return $count > 0 ? $count - 1 : 0;
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function extractNormalizedCallParams(array $record, bool $forceMultipart): array
    {
        $params = $record['params'] ?? [];
        if (is_string($params)) {
            return FormDataParser::parse($params, $record['content_type'] ?? null);
        }

        if ($forceMultipart && is_array($params)) {
            return FormDataParser::parse($params);
        }

        return is_array($params) ? $params : [];
    }

    /**
     * Fluent readability separator between mocked response setup and inbound update dispatch.
     */
    public function reply(): static
    {
        return $this;
    }

    /**
     * Return canonical outbound API method return types for schema-aware inspection.
     *
     * @return array<string, string>
     */
    public function getMethodsReturnTypes(): array
    {
        return [
            'sendMessage' => 'Message',
            'editMessageText' => 'Message|bool',
            'editMessageReplyMarkup' => 'Message|bool',
            'deleteMessage' => 'bool',
            'answerCallbackQuery' => 'bool',
            'sendPhoto' => 'Message',
            'sendDocument' => 'Message',
            'sendVideo' => 'Message',
            'sendVoice' => 'Message',
            'sendAudio' => 'Message',
            'sendSticker' => 'Message',
            'sendLocation' => 'Message',
            'sendContact' => 'Message',
            'sendPoll' => 'Message',
            'sendChatAction' => 'bool',
            'getMe' => 'User',
            'getChat' => 'Chat',
            'getChatMember' => 'ChatMember',
            'banChatMember' => 'bool',
            'unbanChatMember' => 'bool',
            'restrictChatMember' => 'bool',
            'promoteChatMember' => 'bool',
            'setWebhook' => 'bool',
            'deleteWebhook' => 'bool',
        ];
    }

    /**
     * Flush conversation stores, user/chat caches, and rate-limiter buckets mid-test
     * while keeping PhantomFighter and VirtualIdentity intact.
     *
     * Optimized for high-throughput concurrency and zero memory leaks.
     */
    public function clearMockCache(bool $preserveFakeState = false): static
    {
        // Extract context with null coalescing fallback
        $chatId = $this->commonChatContext['id'] ?? $this->defaultChatId;
        $userId = $this->commonUserContext['id'] ?? $this->defaultUserId;

        // 1. Reset kernel runtime/in-memory state first (Inside-Out Invalidation)
        $this->kernel()?->clearConversationCache($chatId, $userId);

        // 2. Batch-delete distributed cache keys to reduce Redis I/O latency
        // In Laravel 12, passing an array to Cache::forget / Cache::deleteMultiple maximizes throughput
        $cacheKeys = [
            "krubot:conversation:{$chatId}:{$userId}",
            "krubot:state:user:{$userId}",
            "krubot:state:chat:{$chatId}",
            "krubot:throttle:{$userId}",
            "krubot:rate_limit:{$userId}",
        ];

        // Pipeline key eviction to avoid 6 individual round-trip socket calls
        foreach ($cacheKeys as $key) {
            Cache::forget($key);
        }

        // 3. Clear simulated local mock states
        if (!$preserveFakeState) {
            $this->clearState();
        }

        return $this;
    }

    /**
     * Bypass all or specific middlewares for isolated handler unit testing.
     *
     * @param array<int, class-string|string>|class-string|string|null $middlewares
     */
    public function withoutMiddleware(array|string|null $middlewares = null): static
    {
        if ($middlewares === null) {
            $this->bypassAllMiddlewares = true;
        } else {
            $this->bypassedMiddlewares = array_values(array_unique([
                ...$this->bypassedMiddlewares,
                ...(array) $middlewares,
            ]));
        }

        $this->syncMiddlewareOverridesWithContainer();

        return $this;
    }

    /**
     * Replace the active middleware pipeline with an explicit test stack.
     *
     * @param array<int, class-string|string|Closure> $middlewares
     */
    public function overrideMiddleware(array $middlewares): static
    {
        $this->hasOverriddenMiddlewares = true;
        $this->overriddenMiddlewares = $middlewares;
        $this->syncMiddlewareOverridesWithContainer();

        return $this;
    }

    /**
     * Persist chat context (supergroup/channel/private, topic thread ID, title) across subsequent hears.
     *
     * @param int|string|object $chat
     * @param array<string, mixed> $chatMeta
     */
    public function inChat(int|string|object $chat, string $type = 'private', array $chatMeta = []): static
    {
        if (is_object($chat)) {
            $extracted = json_decode((string) json_encode($chat, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            $this->commonChatContext = [
                'id' => $extracted['id'] ?? null,
                'type' => (string) ($extracted['type'] ?? $type),
                'meta' => array_merge($extracted, $chatMeta),
            ];

            return $this;
        }

        $this->commonChatContext = [
            'id' => $chat,
            'type' => $type,
            'meta' => $chatMeta,
        ];

        return $this;
    }

    /**
     * Nutgram-compatible alias for inChat().
     *
     * @param int|string|object $chat
     * @param array<string, mixed> $chatMeta
     */
    public function setCommonChat(int|string|object $chat, string $type = 'private', array $chatMeta = []): static
    {
        return $this->inChat($chat, $type, $chatMeta);
    }

    /**
     * Persist user profile metadata (username, first_name, language_code, is_premium) across subsequent hears.
     *
     * @param array<string, mixed>|object $userMeta
     */
    public function withProfile(array|object $userMeta): static
    {
        $normalized = is_object($userMeta)
            ? json_decode((string) json_encode($userMeta, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)
            : $userMeta;

        $this->commonUserContext = array_merge($this->commonUserContext, $normalized);

        if (isset($normalized['id']) && is_numeric($normalized['id'])) {
            $this->actingAs((int) $normalized['id']);
        }

        return $this;
    }

    /**
     * Nutgram-compatible alias for withProfile().
     *
     * @param array<string, mixed>|object $user
     */
    public function setCommonUser(array|object $user): static
    {
        return $this->withProfile($user);
    }

    /**
     * Merge persistent commonChatContext and commonUserContext into inbound $extra payloads.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function applyCommonContextToExtra(array $extra = []): array
    {
        if ($this->commonChatContext['id'] !== null) {
            $chatDefaults = array_filter([
                'id' => $this->commonChatContext['id'],
                'type' => $this->commonChatContext['type'],
                ...$this->commonChatContext['meta'],
            ], static fn (mixed $v): bool => $v !== null);

            $extra['chat'] = array_merge($chatDefaults, (array) ($extra['chat'] ?? []));
        }

        if ($this->commonUserContext !== []) {
            $extra['from'] = array_merge($this->commonUserContext, (array) ($extra['from'] ?? []));
        }

        return $extra;
    }

    /**
     * Publish middleware overrides to Laravel's container and Krubot kernel if supported.
     */
    private function syncMiddlewareOverridesWithContainer(): void
    {
        $state = [
            'bypass_all' => $this->bypassAllMiddlewares,
            'bypassed' => $this->bypassedMiddlewares,
            'overridden' => $this->hasOverriddenMiddlewares ? $this->overriddenMiddlewares : null,
        ];

        $this->app->instance('krubot.testability.middleware_overrides', $state);

        $kernel = $this->kernel();
        if ($kernel !== null && method_exists($kernel, 'applyTestMiddlewareOverrides')) {
            $kernel->applyTestMiddlewareOverrides($state);
        }
    }

    /**
 * InspectsPhantomTelemetry
 * 
 * Provides RealityMirror-backed update simulation (hearUpdateType, fakeDto) and
 * Krubot Terminal-integrated CLI debugging (dump, dd, printHistory, getDumpHistory).
 */

    /**
     * Simulate any update type (e.g., pre_checkout_query, poll_answer, chat_boost, edited_message)
     * via RealityMirror with minimal partial attributes and active commonChat/commonUser context.
     *
     * @param string|BackedEnum $type
     * @param array<string, mixed> $partialAttributes
     */
    public function hearUpdateType(
        string|BackedEnum $type,
        array $partialAttributes = [],
        bool $fillNullableFields = false,
    ): static {
        $resolvedType = $type instanceof BackedEnum ? (string) $type->value : $type;

        $contextExtra = method_exists($this, 'applyCommonContextToExtra')
            ? $this->applyCommonContextToExtra([])
            : [];

        $mergedPartial = array_replace_recursive($contextExtra, $partialAttributes);
        $payload = RealityMirror::fakeUpdate($resolvedType, $mergedPartial, $fillNullableFields);

        return $this->hear($payload);
    }

    
    // ═══════════════════════════════════════════════════════════════
    //  ULTRA-DX ROLE API — check, assert, mask
    // ═══════════════════════════════════════════════════════════════

    /**
     * Ultra-DX role check against the acting roles.
     *
     *   hasActingRole('admin')              // single role
     *   hasActingRole('admin|is_admin')     // OR (any of)
     *   hasActingRole('admin&verified')     // AND (all of)
     *   hasActingRole(['admin', 'editor'])  // OR over list
    */
    public function hasActingRole(string|array $roles): bool
    {
        return RoleSpec::matches($this->actingRoleSet(), $roles);
    }

    /**
     * Static role matcher — usable from ANY class (Nexus, filters, etc.).
     * Accepts either a set, list, single string, or null.
     *
     * @param array<string,true>|array<int,string>|string|null $actual
     * @param string|array<string>                            $requested
    */
    public static function roleMatches(mixed $actual, string|array $requested): bool
    {
        return RoleSpec::matches($actual, $requested);
    }

    /**
     * O(1) role set for the current acting roles.
     * Memoized; invalidates automatically when $actingRoles changes.
     *
     * @return array<string, true>
    */
    public function actingRoleSet(): array
    {
        $key = \implode("\x1f", $this->actingRoles);
        if ($this->roleSetMemo !== null && $this->roleSetMemoKey === $key) {
            return $this->roleSetMemo;
        }

        $set = [];
        foreach ($this->actingRoles as $r) {
            if (\is_string($r) && $r !== '') {
                $set[$r] = true;
            }
        }

        $this->roleSetMemoKey = $key;
        $this->roleSetMemo    = $set;

        return $set;
    }

    public function assertHasActingRole(string|array $roles, string $message = ''): static
    {
        Assert::assertTrue(
            $this->hasActingRole($roles),
            $message !== '' ? $message : 'Actor must hold role(s): ' . self::roleSpecLabel($roles),
        );
        return $this;
    }

    public function assertLacksActingRole(string|array $roles, string $message = ''): static
    {
        Assert::assertFalse(
            $this->hasActingRole($roles),
            $message !== '' ? $message : 'Actor must NOT hold role(s): ' . self::roleSpecLabel($roles),
        );
        return $this;
    }
}

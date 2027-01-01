<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Cases;

use Closure;
use ReflectionClass;
use ReflectionProperty;

use KrubiK\Testability\KIllusionist;
use Illuminate\Foundation\Application;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\{
    TitanFilter, FBrain
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Invocation\Result;

/**
 * Class TitanFilterTestCase
 *
 * Production-grade base TestCase for every TitanFilter / EmFilter / FBrain test.
 *
 * ── Guarantees ──────────────────────────────────────────────────────
 *
 *   1. FBrain state isolation — every static property on FBrain is auto-
 *      discovered via reflection and snapshotted/restored. Unlike the legacy
 *      hardcoded list, this version cannot silently miss a registry.
 *
 *   2. KIllusionist-first setup — child tests override platform() and
 *      nexuses() to configure the harness; never re-implement setUp().
 *
 *   3. Fluent identity helpers — actingAsAdmin(), actingAsWithRoles(…)
 *      hide the maskAs/maskAs ambiguity once and for all.
 *
 *   4. Filter-flavoured assertions — assertEmFilterPassesFor() and
 *      assertEmFilterRejectsFor() bundle act + hear + assert into one line.
 *
 *   5. Diagnostic — diagnoseFilter() dumps every signal you need when a
 *      test fails (roles, handler_reached, access_denial, registry state).
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
abstract class TitanFilterTestCase extends TestCase
{
    protected KIllusionist $bot;

    /** @var array<string, mixed> */
    private array $brainSnapshot = [];

    /** @var array<string, mixed> TitanFilter deploy bookkeeping, kept in step with FBrain */
    private array $deploySnapshot = [];

    // ═══════════════════════════════════════════════════════════════════
    //  SETUP / TEARDOWN
    // ═══════════════════════════════════════════════════════════════════

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapshotFBrain();
        TitanFilter::flushLogicalExpressionCache();
 
        $this->bot = $this->makeBot(); 
    } 

    protected function tearDown(): void
    {
        $this->restoreFBrain();
        $this->brainSnapshot = [];
        $this->deploySnapshot = [];

        parent::tearDown();
    }

    // ═══════════════════════════════════════════════════════════════════
    //  BOT FACTORY — overridable hooks
    // ═══════════════════════════════════════════════════════════════════

    /** Default platform. Override in child tests. */
    protected function platform(): string
    {
        return 'telegram';
    }

    /**
     * Nexuses to preload. Override in child tests.
     *
     * @return list<class-string>
    */
    protected function nexuses(): array
    {
        return [];
    }

    /** Build the KIllusionist harness. Override only if you need a custom driver. */
    protected function makeBot(): KIllusionist
    {
        $bot = KIllusionist::makeVision(
            app: app(Application::class),
            platform: $this->platform(),
            nexuses: $this->nexuses(),
        );

        $bot->captureJackPoint();

        return $bot;
    }

    /**
     * Run a callback against a fully isolated bot (fresh FBrain + fresh KIllusionist).
     *
     * @template R
     * @param  Closure(KIllusionist): R $fn
     * @return R
    */
    protected function withFreshBot(Closure $fn): mixed
    {
        $this->restoreFBrain();
        $this->snapshotFBrain();
        TitanFilter::flushLogicalExpressionCache();

        $previous = $this->bot;
        $this->bot = $this->makeBot();

        try {
            return $fn($this->bot);
        } finally {
            $this->bot = $previous;
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    //  FLUENT IDENTITY HELPERS
    // ═══════════════════════════════════════════════════════════════════

    public function actingAsAdmin(int|string $id = 1): KIllusionist
    {
        return $this->bot->actingAs($id)->maskAs('admin');
    }

    public function actingAsOwner(int|string $id = 1): KIllusionist
    {
        return $this->bot->actingAs($id)->maskAs('owner');
    }

    /**
     * Act as an authenticated user with arbitrary roles.
     *
     * ⚠️  Uses `maskAs(['a', 'b'])`, NOT `maskAs('a', 'b')` interprets the
     *     second positional arg as `bool $reset` because the signature is
     *     `maskAs(string $role, bool $reset = false)`. That means the second
     *     role is silently swallowed. `maskAs` accepts `string|array` and
     *     appends every role.
     *
     * @param list<string> $roles
    */
    public function actingAsWithRoles(array $roles, int|string $id = 1): KIllusionist
    {
        return $this->bot->actingAs($id)->maskAs($roles);
    }

    public function actingAsGuest($guard = null): static
    {
        parent::actingAsGuest($guard);
        $this->bot->actingAsGuest();
        return $this;
    }

    /**
     * Fluent round-trip: set roles, hear a command, return the bot for chaining.
     *
     *   $this->runAs(['admin', 'owner'], 'em_repeat_and')
     *       ->assertTitanFilterPassed('em_repeat_and ok');
     *
     * @param string|list<string> $roles
    */
    protected function runAs(string|array $roles, string $command): KIllusionist
    {
        return $this->actingAsWithRoles((array) $roles)->hearCommand($command);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  HIGH-LEVEL FILTER ASSERTIONS
    // ═══════════════════════════════════════════════════════════════════

    public function assertReplyDoesNotContain(string $needle): void
    {
        foreach ($this->bot->driver()->callsOf('sendMessage') as $call) {
            $text = $call['params']['text'] ?? $call['params']['message'] ?? '';
            $this->assertIsString($text);
            $this->assertStringNotContainsString($needle, $text);
        }
    }

    /**
     * Assert the EmFilter chain PASSES for the given identity + command,
     * and the handler emits the given marker.
     *
     *   $this->assertEmFilterPassesFor('admin', 'em_gate', 'em_gate ok');
    */
    protected function assertEmFilterPassesFor(
        string|array $roles,
        string $command,
        string $marker = '',
    ): void {
        $this->runAs($roles, $command)->assertTitanFilterPassed($marker);
    }

    /**
     * Assert the EmFilter chain REJECTS for the given identity + command.
    */
    protected function assertEmFilterRejectsFor(
        string|array $roles,
        string $command,
        string $marker = '',
    ): void {
        $this->runAs($roles, $command)->assertTitanFilterRejected($marker);
    }

    /** Assert the handler for the given command is reached (no marker check). */
    protected function assertHandlerReached(string $command): void
    {
        $this->bot->hearCommand($command)->assertTitanFilterHandled();
    }

    /** Assert the handler for the given command is skipped. */
    protected function assertHandlerSkipped(string $command): void
    {
        $this->bot->hearCommand($command)->assertTitanFilterBlocked();
    }

    /** Assert an access denial was recorded with the given reason (e.g. 'forbidden'). */
    protected function assertAccessDeniedAs(string $reason): void
    {
        $denial = method_exists($this->bot, 'lastAccessDenial')
            ? $this->bot->lastAccessDenial()
            : null;

        self::assertSame(
            $reason,
            $denial,
            "Expected access denial reason [{$reason}], got [" . var_export($denial, true) . '].',
        );
    }

    /** Assert no access denial was recorded. */
    protected function assertNoAccessDenial(): void
    {
        $denial = method_exists($this->bot, 'lastAccessDenial')
            ? $this->bot->lastAccessDenial()
            : null;

        self::assertNull($denial, "Expected no access denial, got [{$denial}].");
    }

    // ═══════════════════════════════════════════════════════════════════
    //  DIAGNOSTIC — run this when a filter test fails
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Dispatch a command and return a diagnostic report. Nothing is asserted.
     *
     *   dump($this->diagnoseFilter('em_repeat_and', 'IsAdmin'));
     *
     * @return array<string, mixed>
    */
    protected function diagnoseFilter(string $command, string $registryKey = ''): array
    {
        $this->bot->hearCommand($command);

        $report = [
            'command'         => $command,
            'acting_roles'    => $this->bot->actingRoles,
            'is_guest'        => $this->bot->isGuest,
            'handler_reached' => $this->bot->getReturnValue() !== null,
            'return_value'    => $this->bot->getReturnValue(),
            'api_call_count'  => count($this->bot->driver()->peekCalls()),
        ];

        if ($registryKey !== '') {
            $report['registry'] = [
                'key'          => $registryKey,
                'has_router'   => FBrain::hasProvisioner($registryKey),
                'has_examiner' => FBrain::recallExaminer($registryKey) !== null,
                'has_mutation' => FBrain::recallMutation($registryKey) !== null,
                'has_source'   => FBrain::hasSource($registryKey),
            ];
        }

        if (method_exists($this->bot, 'lastAccessDenial')) {
            $report['access_denial'] = $this->bot->lastAccessDenial();
        }

        return $report;
    }

    // ═══════════════════════════════════════════════════════════════════
    //  RAW FILTER ASSERTIONS — bypass the KIllusionist pipeline
    // ═══════════════════════════════════════════════════════════════════

    protected function assertFilterPasses(FilterAdaptor $filter, mixed $update, array $ctx = []): void
    {
        $result = $filter($update, $ctx);
        self::assertNotFalse($result, 'Expected filter to PASS but it rejected the update.');
    }

    protected function assertFilterRejects(FilterAdaptor $filter, mixed $update, array $ctx = []): void
    {
        $result = $filter($update, $ctx);
        self::assertSame(false, $result, 'Expected filter to REJECT but it passed the update.');
    }

    protected function assertFilterInjects(FilterAdaptor $filter, mixed $update, string $key, mixed $expected, array $ctx = []): void
    {
        $result = $filter($update, $ctx);
        self::assertIsArray($result, 'Expected filter to inject an array but it returned a non-array.');
        self::assertArrayHasKey($key, $result, "Inject key [{$key}] missing from result.");
        self::assertSame($expected, $result[$key], "Inject value for [{$key}] does not match.");
    }

    // ═══════════════════════════════════════════════════════════════════
    //  RESULT MONAD ASSERTIONS
    // ═══════════════════════════════════════════════════════════════════

    protected function assertResultOk(Result $result, mixed $expected = null): void
    {
        self::assertTrue($result->isOk, 'Expected Result::ok but got Result::err.');
        if ($expected !== null) {
            self::assertEquals($expected, $result->value);
        }
    }

    protected function assertResultErr(Result $result): void
    {
        self::assertFalse($result->isOk, 'Expected Result::err but got Result::ok.');
    }

    // ═══════════════════════════════════════════════════════════════════
    //  STUB FILTER FACTORIES
    // ═══════════════════════════════════════════════════════════════════

    protected function alwaysPass(): FilterAdaptor
    {
        return Filter::defaultTrue();
    }

    protected function alwaysFail(): FilterAdaptor
    {
        return Filter::alwaysFail();
    }

    /** Injecting stub. Wraps closure via the canonical CallableFilter. */
    protected function injectingFilter(string $key, mixed $value): FilterAdaptor
    {
        return CallableFilter::make(static fn (): array => [$key => $value]);
    }

    protected function injectingFilterXOld(string $key, mixed $value): FilterAdaptor
    {
        return new class($key, $value) implements FilterAdaptor {
            public function __construct(
                private readonly string $k,
                private readonly mixed $v,
            ) {}
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor { return [$this->k => $this->v]; }
            public function isPure(): bool { return true; }
            public function important(): bool { return false; }
        };
    }

    /** Result::ok stub. Wraps closure via the canonical CallableFilter. */
    protected function resultOkFilter(mixed $value = true): FilterAdaptor
    {
        return CallableFilter::make(static fn (): Result => Result::ok($value));
    }
    
    /** Result::err stub. Wraps closure via the canonical CallableFilter. */
    protected function resultErrFilter(mixed $error = 'error'): FilterAdaptor
    {
        return CallableFilter::make(static fn (): Result => Result::err($error));
    }

    // ═══════════════════════════════════════════════════════════════════
    //  FBrain STATE ISOLATION — dynamic, auto-discovering
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Snapshot EVERY static property on FBrain. This replaces the legacy
     * hardcoded list, which:
     *
     *   - Missed `$resolvedPersistSourceCache` (was typo'd as `$resolvedPersistCache`)
     *   - Missed `$parameterResolver` entirely
     *   - Would silently skip any new registry added to FBrain
    */
    private function snapshotFBrain(): void
    {
        $this->brainSnapshot = [];
        $ref = new ReflectionClass(FBrain::class);

        foreach ($ref->getProperties(ReflectionProperty::IS_STATIC) as $prop) {
            $this->brainSnapshot[$prop->getName()] = $prop->getValue();
        }

        $titan = new ReflectionClass(TitanFilter::class);
        foreach (['installed', 'deployedSkills'] as $name) {
            $this->deploySnapshot[$name] = $titan->getProperty($name)->getValue();
        }
    }

    private function restoreFBrain(): void
    {
        if ($this->brainSnapshot === []) {
            return;
        }

        $brainRef = new ReflectionClass(FBrain::class);
        foreach ($this->brainSnapshot as $propName => $value) {
            if (!$brainRef->hasProperty($propName)) {
                continue;
            }
            $brainRef->getProperty($propName)->setValue(null, $value);
        }

        $titanRef = new ReflectionClass(TitanFilter::class);
        foreach ($this->deploySnapshot as $name => $value) {
            $titanRef->getProperty($name)->setValue(null, $value);
        }
    }
}

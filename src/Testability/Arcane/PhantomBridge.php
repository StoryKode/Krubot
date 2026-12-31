<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use KrubiK\Facades\CyberSense;
use PHPUnit\Framework\{
    ExpectationFailedException, Assert
};

use KrubiK\Enums\Platform;
use KrubiK\Drivers\Contracts\MultiverseEnforcer;
use KrubiK\Testability\PhantomFighter;  // Fake Driver
use KrubiK\Testability\IllusionMetallurgy\RealityMirror;

/**
 * PhantomBridge — Ultra-DX wiring layer between KIllusionist and PhantomFighter.
 *
 * Zero reflection, zero intermediate allocation on hot paths:
 * every read is an O(1) property/index access, every scan is a single foreach.
 * Requires: PhantomFighter property already resolved by KIllusionist::driver().
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait PhantomBridge
{

    // ── Core Access ──────────────────────────────────────────────────────────
    /**
     * Retrieve the active Astral Cortex (PhantomFighter instance).
     * The bound spy engine, failing loudly instead of leaking a null downstream.
     * 
     * Forged through an entire hour of architectural naming transcendence, elevating legacy `xdriver()` to `phantomCore()`. Hope you love it :)
     *
     * Serves as the primary gateway to the underlying zero-network spy driver.
     * Throws an exception if the Illusion is detached from the astral driver.
     *
     * @throws \RuntimeException If Krubot is not bound to a PhantomFighter.
    */
    public function phantomCore(): PhantomFighter
    {
        $driver = $this->driver;

        if ($driver instanceof PhantomFighter) {
            return $driver;
        }

        self::phantomFail('Krubot is not bound to a PhantomFighter instance.');
    }

    

/**
 * InteractsWithPhantomMocking
 * 
 * Provides Nutgram-grade mock response queuing, native conversation step seeding,
 * middleware/filter isolation, and persistent chat/user context for KIllusionist.
*/

    /**
     * Queue a mocked outbound API response (FIFO) directly inside PhantomFighter.
     *
     * @param array<string, mixed>|object|int|bool $result
     * @param array<string, mixed> $parameters
    */
    public function willReceive(
        array|object|int|bool $result,
        bool $ok = true,
        ?int $errorCode = null,
        ?string $description = null,
        array $parameters = [],
    ): static {
        $normalizedResult = is_object($result)
            ? json_decode((string) json_encode($result, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)
            : $result;

        $envelope = [
            'ok' => $ok,
            'result' => $ok ? $normalizedResult : null,
            'error_code' => $ok ? null : ($errorCode ?? 400),
            'description' => $ok ? null : ($description ?? 'Bad Request'),
            'parameters' => $parameters,
        ];

        $this->mockResponseQueue[] = $envelope;

        $driver = $this->driver();
        if (method_exists($driver, 'fabricate')) {
            $driver->fabricate($envelope);
        } elseif (method_exists($driver, 'pushMockResponse')) {
            $driver->pushMockResponse($envelope);
        }

        return $this;
    }

    /**
     * Queue a partial response payload auto-hydrated via RealityMirror::defaultPayload().
     *
     * @param array<string, mixed> $partialResult
    */
    public function willReceivePartial(array $partialResult, bool $ok = true): static
    {
        $merged = array_replace_recursive(RealityMirror::defaultPayload(), $partialResult);

        return $this->willReceive($merged, $ok);
    }

    /**
     * Queue an explicit platform/network failure (e.g., 429 Too Many Requests with retry_after, or 403 Blocked).
     *
     * @param array<string, mixed> $parameters
    */
    public function willFailWith(
        int $errorCode = 400,
        string $description = 'Bad Request',
        array $parameters = [],
    ): static {
        return $this->willReceive(
            result: [],
            ok: false,
            errorCode: $errorCode,
            description: $description,
            parameters: $parameters,
        );
    }

    /**
     * True when a real (network-capable) enforcer is hijacked behind the phantom.
    */
    public function phantomWired(): bool
    {
        return $this->phantomCore()->isWired();
    }

    /**
     * The hijacked real driver, if any.
    */
    public function phantomEngine(): ?MultiverseEnforcer
    {
        return $this->phantomCore()->getHijacked();
    }

    /**
     * Public alias of the phantom, useful in failure messages.
    */
    public function phantomAlias(): string
    {
        return $this->phantomCore()->driver_alias;
    }

    /**
     * Current platform of the phantom (enum or raw string, depending on binding).
    */
    public function phantomPlatform(): Platform|string
    {
        return $this->phantomCore()->platform();
    }

    /**
     * O(1) platform equality check, tolerant of enum|string arguments.
    */
    public function phantomIs(Platform|string $platform): bool
    {
        $current = $this->phantomCore()->platform();

        $currentValue = $current instanceof Platform ? $current->value() : $current;
        $needle = $platform instanceof Platform ? $platform->value() : $platform;

        return $currentValue === $needle;
    }

    public function overtake(MultiverseEnforcer $realDriver, bool $adoptIdentity = true): static
    {
        $driver = $this->phantomCore();

        $driver->overtake($realDriver, $adoptIdentity);

        $platform = $driver->platform();
        $this->defaultPlatform = strtolower($platform instanceof Platform ? $platform->value : (string) $platform);

        return $this;
    }

    public function simmask(bool $enabled = true): static
    {
        $this->phantomCore()->simmask($enabled);

        return $this;
    }

    /**
     * Inject a synthetic API result through the active encoding pipeline.
     * This is the networkless door into hear().
    */
    public function captureEncoded(string $method, array $params, mixed $result = null): mixed
    {
        return $this->phantomCore()->captureEncoded($method, $params, $result);
    }

    public function makeRequest(string $method, array $params = []): mixed
    {
        return $this->phantomCore()->makeRequest($method, $params);
    }

    // ── Fluent Mutators (all return $this) ───────────────────────────────────

    /**
     * Re-point the phantom at another platform without rebuilding it.
    */
    public function retarget(Platform|string $platform): static
    {
        $this->phantomCore()->asPlatform($platform);

        return $this;
    }

    /**
     * Hijack a concrete driver at runtime, adopting its identity.
    */
    public function attach(MultiverseEnforcer $driver, bool $adoptIdentity = true): static
    {
        $this->phantomCore()->overtake($driver, $adoptIdentity);

        return $this;
    }

    /**
     * Drop the real driver and fall back to a bare fake sink.
    */
    public function detach(): static
    {
        $this->phantomCore()->decoupleEnforcer();

        return $this;
    }

    // ── Trace Readers (non-destructive) ──────────────────────────────────────

    /** @return list<array{method: string, params: array, result: mixed, ts: float}> */
    public function phantomCalls(): array
    {
        return $this->phantomCore()->allCalls();
    }

    /** @return list<array{method: string, params: array, result: mixed, ts: float}> */
    public function phantomPeekCalls(): array
    {
        return $this->phantomCore()->peekCalls();
    }

    public function clearCalls(): static
    {
        $this->phantomCore()->clearCalls();

        return $this;
    }

    /**
     * Destructive read: returns the log and empties it in one step.
    */
    public function drainCalls(): array // phantomDrain()
    {
        return $this->phantomCore()->drainCalls();
    }

    /** @return list<object> */
    public function deferredResponses(): array
    {
        return $this->phantomCore()->deferredResponses();
    }

    public function lastCall(): ?array // phantomLast()
    {
        return $this->phantomCore()->lastCall();
    }

    public function lastCallParams(): array
    {
        return (array) ($this->phantomCore()->lastCall()['params'] ?? []);
    }

    public function lastCallResult(): mixed
    {
        $call = $this->lastCall();

        if (! is_array($call)) {
            return null;
        }

        if (array_key_exists('response', $call)) {
            return $call['response'];
        }

        return $call['result'] ?? null;
    }

    public function lastCallMethod(): ?string
    {
        return $this->phantomCore()->lastCall()['method'] ?? null;
    }

    public function lastCallMocked(): bool
    {
        return ($this->phantomCore()->lastCall()['mocked'] ?? false) === true;
    }

    /** @return list<array{method: string, params: array, result: mixed, ts: float}> */
    public function callsOf(string $method): array
    {
        return $this->phantomCore()->callsOf($method);
    }

    public function callCountOf(?string $method = null): int
    {
        return $this->phantomCore()->callCount($method);
    }

    public function phantomCalled(string $method): bool
    {
        return $this->phantomCore()->callsOf($method) !== [];
    }

    /**
     * Distinct method names in first-seen order (single pass, no array_unique).
     *
     * @return list<string>
    */
    public function phantomMethods(): array
    {
        $seen = [];

        foreach ($this->phantomPeekCalls() as $call) {
            $method = $call['method'] ?? null;

            if ($method !== null) {
                $seen[$method] = true;
            }
        }

        return array_keys($seen);
    }

    /**
     * Compact human timeline: ["sendMessage(2)", "getMe", ...].
     *
     * @return list<string>
    */
    public function phantomTrace(int $limit = 0): array
    {
        $calls = $this->phantomPeekCalls();

        if ($limit > 0 && count($calls) > $limit) {
            $calls = array_slice($calls, -$limit);
        }

        $trace = [];

        foreach ($calls as $call) {
            $params = $call['params'] ?? [];
            $trace[] = ($call['method'] ?? '')
                . ($params === [] ? '' : '(' . count($params) . ')');
        }

        return $trace;
    }

    /**
     * Per-method call counters, hottest first.
     *
     * @return array<string, int>
    */
    public function phantomMetrics(): array
    {
        $counts = [];

        foreach ($this->phantomPeekCalls() as $call) {
            $method = $call['method'] ?? '';
            $counts[$method] = ($counts[$method] ?? 0) + 1;
        }

        arsort($counts);

        return $counts;
    }

    /**
     * Stable hash of the call trace — ideal for snapshot assertions.
    */
    public function phantomFingerprint(): string
    {
        return sha1(implode('|', $this->phantomMethods()));
    }

    /**
     * One-shot state digest for logging / debug dumps.
    */
    public function phantomSnapshot(): array
    {
        return [
            'alias'       => $this->phantomCore()->driver_alias,
            'platform'    => $this->phantomPlatform(),
            'wired'       => $this->phantomCore()->isWired(),
            'calls'       => $this->callCountOf(),
            'methods'     => $this->phantomMethods(),
            'deferred'    => count($this->phantomCore()->deferredResponses()),
            'fingerprint' => $this->phantomFingerprint(),
        ];
    }

    // ── State Control ────────────────────────────────────────────────────────

    public function phantomFlush(): static
    {
        $this->phantomCore()->clearCalls();

        return $this;
    }

    /**
     * Full reset: call log + simulated membership map.
    */
    public function phantomPurge(): static
    {
        $phantom = $this->phantomCore();
        $phantom->clearCalls();
        $phantom->resetMembership();

        return $this;
    }

    /**
     * Escape hatch: run arbitrary work against the raw phantom.
    */
    public function phantomTap(Closure $callback): static // phantomOnThe()
    {
        $callback($this->phantomCore());

        return $this;
    }

    /*****
    Usage Example ::

        $dream->queueResponses(
            ['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests'],
            ['ok' => true, 'result' => ['message_id' => 77]],
        )->hearCommand('start');

        $dream->assertMocked('sendMessage');
        $dream->lastCallMocked();   // true
        $dream->lastCallResult();   // همان response صف‌شده برای آخرین تماس
        $dream->clearMockResponses();

    ****/

    public function fabricate(mixed $response): static
    {
        $this->phantomCore()->fabricate($response);

        return $this;
    }

    public function queueResponses(mixed ...$responses): static
    {
        $driver = $this->phantomCore();

        foreach ($responses as $response) {
            $driver->fabricate($response);
        }

        return $this;
    }

    public function pushMockResponse(mixed $response): static
    {
        return $this->fabricate($response);
    }

    public function clearMockResponses(): static
    {
        $this->phantomCore()->clearMockResponses();

        return $this;
    }

    public function assertMocked(string $method, string $message = ''): self
    {
        $calls = $this->callsOf($method);

        Assert::assertNotEmpty(
            $calls,
            $message ?: "Expected at least one [{$method}] API call, got none."
        );

        $matched = collect($calls)->contains(
            fn ($call) => ($call['mocked'] ?? false) === true
        );

        Assert::assertTrue($matched, $message ?: "No mocked [{$method}] call found.");

        return $this;
    }

    // ── Assertions (fail fast, one pass each) ────────────────────────────────

    public function assertPhantomWired(): void
    {
        if (! $this->phantomCore()->isWired()) {
            self::phantomFail('Phantom is not wired to a real driver; nothing is being hijacked.');
        }
    }

    public function assertPhantomDetached(): void
    {
        if ($this->phantomCore()->isWired()) {
            self::phantomFail('Phantom is still wired to a real driver.');
        }
    }

    public function assertPhantomPlatform(Platform|string $platform): void
    {
        if (! $this->phantomIs($platform)) {
            $current = $this->phantomCore()->platform();
            $value = $current instanceof Platform ? $current->value() : $current;
            $needle = $platform instanceof Platform ? $platform->value() : $platform;

            self::phantomFail("Expected phantom platform [{$needle}], got [{$value}].");
        }
    }

    public function assertNoPhantomCalls(): void
    {
        $total = $this->callCountOf();

        if ($total > 0) {
            self::phantomFail("Expected zero phantom calls, got {$total}: " . implode(', ', $this->phantomMethods()) . '.');
        }
    }

    public function assertCalledOnce(string $method): void
    {
        $this->assertCalledTimes(1, $method);
    }

    public function assertNeverCalled(string $method): void
    {
        $count = $this->callCountOf($method);

        if ($count > 0) {
            self::phantomFail("[{$method}] should never be called, but ran {$count} time(s).");
        }
    }

    public function assertCalledTimes(int $expected, string $method): void
    {
        $actual = $this->callCountOf($method);

        if ($actual !== $expected) {
            self::phantomFail("[{$method}] expected {$expected} call(s), got {$actual}.");
        }
    }

    public function assertLastMethod(string $method): void
    {
        $last = $this->phantomCore()->lastCall()['method'] ?? null;

        if ($last !== $method) {
            self::phantomFail("Expected last phantom call [{$method}], got [" . ($last ?? 'none') . '].');
        }
    }

    /**
     * Exact ordered trace equality.
     *
     * @param list<string> $expected
    */
    public function assertCalledSequence(array $expected): void
    {
        $actual = [];

        foreach ($this->phantomPeekCalls() as $call) {
            $actual[] = (string) ($call['method'] ?? '');
        }

        if ($actual !== $expected) {
            self::phantomFail(
                'Call sequence mismatch.' . PHP_EOL
                . '  expected: ' . implode(', ', $expected) . PHP_EOL
                . '  actual  : ' . implode(', ', $actual)
            );
        }
    }

    /**
     * Ordered subsequence check — ignores any interleaved calls.
     *
     * @param list<string> $expected
    */
    public function assertCalledInOrder(array $expected): void
    {
        $cursor = 0;
        $size = count($expected);

        if ($size === 0) {
            self::phantomFail('assertCalledInOrder() expects a non-empty sequence.');
        }

        foreach ($this->phantomPeekCalls() as $call) {
            if (($call['method'] ?? null) === $expected[$cursor]) {
                if (++$cursor === $size) {
                    return;
                }
            }
        }

        self::phantomFail(
            'Missing ordered call [' . $expected[$cursor] . '] (step ' . ($cursor + 1) . " of {$size}). "
            . 'Trace: ' . implode(', ', $this->phantomTrace())
        );
    }

    /**
     * Deep-subset match against call params. Pass $lastOnly for the final call.
    */
    public function assertCalledWith(string $method, array $subset, bool $lastOnly = false): void
    {
        $calls = $this->phantomCore()->callsOf($method);

        if ($calls === []) {
            self::phantomFail("[{$method}] was never called.");
        }

        if ($lastOnly) {
            $calls = [$calls[array_key_last($calls)]];
        }

        $firstMismatch = null;

        foreach ($calls as $call) {
            $mismatch = self::phantomMatch((array) ($call['params'] ?? []), $subset);

            if ($mismatch === null) {
                return;
            }

            $firstMismatch ??= $mismatch;
        }

        self::phantomFail("[{$method}] was called " . count($calls) . " time(s) but no call matched params: {$firstMismatch}.");
    }

    public function assertLastCalledWith(string $method, array $subset): void
    {
        $this->assertCalledWith($method, $subset, true);
    }

    public function assertDeferred(int $expected): void
    {
        $actual = count($this->phantomCore()->deferredResponses());

        if ($actual !== $expected) {
            self::phantomFail("Expected {$expected} deferred response(s), got {$actual}.");
        }
    }

    public function assertMember(string $chatId): void
    {
        $this->assertCalledWith('getChatMember', ['chat_id' => $chatId]);
    }

    

    // ── Internals (private, allocation-light) ────────────────────────────────

    /**
     * Recursive subset comparison. Returns the first mismatch path, or null on match.
    */
    private static function phantomMatch(array $haystack, array $needle, string $path = ''): ?string
    {
        foreach ($needle as $key => $expected) {
            $pointer = $path === '' ? (string) $key : $path . '.' . $key;

            if (! array_key_exists($key, $haystack)) {
                return "missing key [{$pointer}]";
            }

            $actual = $haystack[$key];

            if (is_array($expected)) {
                if (! is_array($actual)) {
                    return "[{$pointer}] expected array, got " . get_debug_type($actual);
                }

                $mismatch = self::phantomMatch($actual, $expected, $pointer);

                if ($mismatch !== null) {
                    return $mismatch;
                }

                continue;
            }

            if (is_object($expected) || is_object($actual)) {
                if ($expected != $actual) {
                    return "[{$pointer}] object mismatch";
                }

                continue;
            }

            if ($actual !== $expected) {
                return "[{$pointer}] expected " . var_export($expected, true)
                    . ', got ' . var_export($actual, true);
            }
        }

        return null;
    }

    /**
     * Throws the best available assertion exception without instantiating anything twice.
    */
    private static function phantomFail(string $message): never
    {
        if (class_exists(ExpectationFailedException::class)) {
            throw new ExpectationFailedException($message);
        }

        throw new \AssertionError($message);
    }

    /**
     * شبیه‌سازی encoding platform واقعی
     * Enable real-payload encoding for OUTBOUND API calls only.
     *
     * ⚠️ Does NOT touch `$this->defaultPlatform` — that property drives the
     *    INBOUND hint passed to UniversalInboundUpdate::forge(). Polluting it
     *    here would force forge() into the rubika mapper for a Telegram-shaped
     *    payload and drop every Action route into mapRubikaFallback.
     *
     * مثال:
     *   $this->bot->withRealEncoding(Platform::Bale())
     *       ->hearCommand('menu')
     *       ->assertSent('sendMessage')
     *       ->assertEncodedAs(Platform::Bale(), [...]);
     *
     * Note! For inbound platform simulation, use asPlatform() / KIllusionist::asPlatform().
    */
    public function withRealEncoding(string $platform, ?array $config = null): static
    {
        $key    = strtolower($platform);
        $driver = $this->phantomCore();

        // Fast path: already wired for this platform
        if ($this->phantomWired()) {
            $current    = $driver->platform();
            $currentKey = $current instanceof Platform ? $current->value : (string) $current;
            if ($currentKey === $key) {
                return $this;
            }
        }

        $realDriver = $this->buildRealDriverStub($key, $config);

        if ($realDriver === null) {
            // Encoder can't be wired in this environment — degrade gracefully.
            // Outbound stays raw; caller should not expect dialect transformation.
            return $this->asPlatform($key);
        }

        // Wire the real driver → activates ENC_RUBIKA / ENC_NORMALIZED strategy
        // and compiles the payload/param/method closures inside PhantomFighter.
        $driver->overtake($realDriver);
        $driver->simmask(true);       // enable proxy encoding
        $driver->asPlatform($key);    // PhantomFighter.platform = 'rubika' (outbound only)

        // ✨ KEY CHANGE: leave $this->defaultPlatform untouched.
        //    That property is the INBOUND hint for forge(); mutating it here
        //    was the original poisoning that sent every Action callback
        //    through mapRubikaFallback (type='Unknown', button_id=null).
        //
        // $this->defaultPlatform = $key;   ← REMOVED

        return $this;
    }

    /**
     * Write/Check platform-native payload encoding via PhantomFighter (normalizePayload / Rubika resolver).
    */
    public function phantomREncoding(bool $enabled = true): static|bool
    {
        if(func_num_args() === 0) {
            return $this->phantomCore()->proxyEncoding;
        }

        $this->phantomCore()->useTargetPlatfromEncoding($enabled);

        return $this;
    }

    private function buildRealDriverStub(string $platform, ?array $config = null): ?MultiverseEnforcer
    {
        /** @var array<string, class-string|null> $classes */
        static $classes = [];

        $key  = strtolower($platform);
        $enum = Platform::tryFrom($key);

        if ($enum === null) {
            return null;
        }

        // driver واقعی را با config مینیمال می‌سازیم — فقط برای encoding
        // token لازم نیست چون HTTP call نمی‌زنیم
        $config ??= ['token' => 'STUB:TOKEN', 'base_url' => 'https://krubot.test.local'];

        try {
            return PhantomFighter::makeRealDriver($enum, $config);
        } catch (Throwable) {
            // IoC not booted — fall through to direct instantiation.
        }

        if (!array_key_exists($key, $classes)) {
            try {
                $classes[$key] = PhantomFighter::classForPlatform($enum);
            } catch (Throwable) {
                $classes[$key] = null;
            }
        }

        $class = $classes[$key];

        if ($class === null) {
            return null;
        }

        try {
            return new $class($config);
        } catch (Throwable) {
            return null;
        }
    }

    // ═══════════════════════════════════════════════════════════════
    //  PHANTOM BRIDGE
    // ═══════════════════════════════════════════════════════════════

    public function assertEncodedAs(string $platform, array $expected = [], string $message = ''): static
    {
        $call = $this->phantomCore()->lastCall();
        Assert::assertNotNull($call, $message ?: "Expected an encoded [{$platform}] call, got none.");

        $params = $call['params'];

        foreach ($expected as $key => $value) {
            Assert::assertTrue(
                array_key_exists($key, $params) && $params[$key] === $value,
                $message ?: "Encoded [{$platform}] payload mismatch at [{$key}]."
            );
        }

        return $this;
    }

    public function assertLastCall(string $method, ?callable $paramsCheck = null, string $message = ''): static
    {
        $call = $this->phantomCore()->lastCall();
        Assert::assertNotNull($call, $message ?: "Expected a last call of [{$method}], got none.");

        $actual = $call['method'] ?? '';
        Assert::assertSame($method, $actual, $message ?: "Last call was [{$actual}], expected [{$method}].");

        if ($paramsCheck !== null) {
            Assert::assertTrue(
                $paramsCheck($call['params']) === true,
                $message ?: "Last [{$method}] call params did not match the predicate."
            );
        }

        return $this;
    }

/**
 * AssertsPhantomSequences
 *
 * Sequential call assertions, indexed call inspection with PHPUnit IDE side-by-side diffs,
 * multi-reply text assertions, and multipart OutgoingResource verification.
*/

    /**
     * Assert outbound driver calls sequentially by passing each call record to its dedicated closure.
    */
    public function assertSequence(Closure ...$callbacks): static
    {
        $calls = array_values($this->phantomCalls());

        Assert::assertCount(
            count($callbacks),
            $calls,
            sprintf(
                'Expected sequence of %d outbound call(s), but %d call(s) were recorded.',
                count($callbacks),
                count($calls),
            ),
        );

        foreach ($callbacks as $index => $callback) {
            $callback($calls[$index], $index, $this);
        }

        return $this;
    }

    /**
     * Inspect an outbound call at a specific 0-based index with projected IDE-friendly subset diffing.
     *
     * @param array<string, mixed>|null $expectedSubset
    */
    public function assertCallAt(
        int $index,
        string $method,
        ?array $expectedSubset = null,
        ?Closure $inspector = null,
        bool $forceMultipart = false,
    ): static {
        $calls = array_values($this->phantomCalls());

        Assert::assertArrayHasKey(
            $index,
            $calls,
            sprintf('No outbound call recorded at index #%d (total recorded: %d).', $index, count($calls)),
        );

        $record = $calls[$index];
        $actualMethod = (string) ($record['method'] ?? '');
        $actualParams = $this->extractNormalizedCallParams($record, $forceMultipart);

        Assert::assertSame(
            $method,
            $actualMethod,
            sprintf('Expected call #%d to be [%s], got [%s].', $index, $method, $actualMethod),
        );

        if ($expectedSubset !== null) {
            $projectedActual = self::getActualData($expectedSubset, $actualParams);
            Assert::assertEquals(
                $expectedSubset,
                $projectedActual,
                sprintf('Payload mismatch on outbound call #%d [%s].', $index, $method),
            );
        }

        if ($inspector !== null) {
            $verdict = $inspector($record, $actualParams, $index);
            if ($verdict === false) {
                Assert::fail(sprintf('Custom inspector closure failed on call #%d [%s].', $index, $method));
            }
        }

        return $this;
    }
}

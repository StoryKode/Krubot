<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Kernel;

use LogicException;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Core\FBrain;
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Invocation\{
    InvocationContext, Result
};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 23 — FBrain::launchSource & Source Memoization
 *  Covers: launchSource() basic execution, persist memoization,
 *          temporal (non-persist) sources called each time,
 *          callArguments override, resolve persist logic,
 *          memo flush between requests, unregistered source throws,
 *          Result unwrapping, willPersist micro-caching.
 * ══════════════════════════════════════════════════════════════════
*/
final class FBrainSourceLaunchTest extends TestCase
{
    private InvocationContext $fakeContext;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeContext = InvocationContext::gen(dna: MagicDNA::Source);
    }

    // ── 1. Basic launchSource execution ──────────────────────────────

    #[Test]
    public function launch_source_executes_callable(): void
    {
        FBrain::uplinkSource('LaunchSrc23Basic', fn() => 'result_value');
        $result = FBrain::launchSource('LaunchSrc23Basic', $this->fakeContext);
        self::assertSame('result_value', $result);
    }

    #[Test]
    public function launch_source_passes_registered_arguments(): void
    {
        FBrain::uplinkSource(
            'LaunchSrc23Args',
            fn($v, string $greeting) => $greeting . ' World',
            arguments: ['greeting' => 'Hello'],
        );
        $result = FBrain::launchSource('LaunchSrc23Args', $this->fakeContext);
        self::assertSame('Hello World', $result);
    }

    #[Test]
    public function launch_source_call_arguments_override_registered(): void
    {
        FBrain::uplinkSource(
            'LaunchSrc23Override',
            fn($v, string $prefix) => $prefix . ':value',
            arguments: ['prefix' => 'default'],
        );
        $result = FBrain::launchSource(
            'LaunchSrc23Override',
            $this->fakeContext,
            callArguments: ['prefix' => 'custom'],
        );
        self::assertSame('custom:value', $result);
    }

    // ── 2. Source returns null/false ──────────────────────────────────

    #[Test]
    public function launch_source_returns_null(): void
    {
        FBrain::uplinkSource('LaunchSrc23Null', fn() => null);
        $result = FBrain::launchSource('LaunchSrc23Null', $this->fakeContext);
        self::assertNull($result);
    }

    #[Test]
    public function launch_source_returns_false(): void
    {
        FBrain::uplinkSource('LaunchSrc23False', fn() => false);
        $result = FBrain::launchSource('LaunchSrc23False', $this->fakeContext);
        self::assertFalse($result);
    }

    // ── 3. Result monad unwrapping ───────────────────────────────────

    #[Test]
    public function launch_source_unwraps_result_ok(): void
    {
        FBrain::uplinkSource('LaunchSrc23ResultOk', fn() => Result::ok('unwrapped'));
        $result = FBrain::launchSource('LaunchSrc23ResultOk', $this->fakeContext);
        self::assertSame('unwrapped', $result);
    }

    #[Test]
    public function launch_source_unwraps_result_err_to_null(): void
    {
        FBrain::uplinkSource('LaunchSrc23ResultErr', fn() => Result::err('error'));
        $result = FBrain::launchSource('LaunchSrc23ResultErr', $this->fakeContext);
        self::assertNull($result);
    }

    // ── 4. Memoization: persist = true (auto) ────────────────────────

    #[Test]
    public function launch_source_memoizes_on_persist(): void
    {
        $callCount = 0;
        FBrain::uplinkSource('LaunchSrc23Memo', function() use (&$callCount) {
            $callCount++;
            return 'memoized';
        });

        // No args → persist=true by default
        self::assertTrue(FBrain::willPersist('LaunchSrc23Memo'));

        $r1 = FBrain::launchSource('LaunchSrc23Memo', $this->fakeContext);
        $r2 = FBrain::launchSource('LaunchSrc23Memo', $this->fakeContext);

        self::assertSame('memoized', $r1);
        self::assertSame('memoized', $r2);
        self::assertSame(1, $callCount, 'Source should be memoized — called once only');
    }

    // ── 5. No memoization: persist = false (source has args) ─────────

    #[Test]
    public function launch_source_calls_every_time_when_no_persist(): void
    {
        $callCount = 0;
        FBrain::uplinkSource(
            'LaunchSrc23NoMemo',
            function($v, string $key) use (&$callCount) {
                $callCount++;
                return 'value_' . $callCount;
            },
            arguments: ['key' => 'x'],
        );

        self::assertFalse(FBrain::willPersist('LaunchSrc23NoMemo'));

        FBrain::launchSource('LaunchSrc23NoMemo', $this->fakeContext);
        FBrain::launchSource('LaunchSrc23NoMemo', $this->fakeContext);

        self::assertSame(2, $callCount, 'Non-persist source should be called each time');
    }

    // ── 6. makePersist() forces memoization regardless of args ───────

    #[Test]
    public function make_persist_enables_memoization_for_arg_source(): void
    {
        $callCount = 0;
        FBrain::uplinkSource(
            'LaunchSrc23ForcePersist',
            function($v, int $n) use (&$callCount) {
                $callCount++;
                return $n * 2;
            },
            arguments: ['n' => 5],
        );

        FBrain::makePersist('LaunchSrc23ForcePersist');

        FBrain::launchSource('LaunchSrc23ForcePersist', $this->fakeContext);
        FBrain::launchSource('LaunchSrc23ForcePersist', $this->fakeContext);

        self::assertSame(1, $callCount, 'Force-persist source should be memoized');
    }

    // ── 7. makeTemporal() disables memoization ────────────────────────

    #[Test]
    public function make_temporal_disables_memoization(): void
    {
        $callCount = 0;
        FBrain::uplinkSource('LaunchSrc23ForceTemporal', function() use (&$callCount) {
            $callCount++;
            return rand();
        });

        FBrain::makeTemporal('LaunchSrc23ForceTemporal');

        FBrain::launchSource('LaunchSrc23ForceTemporal', $this->fakeContext);
        FBrain::launchSource('LaunchSrc23ForceTemporal', $this->fakeContext);

        self::assertSame(2, $callCount, 'Temporal source should not be memoized');
    }

    // ── 8. flush clears memo for a fresh request ─────────────────────

    #[Test]
    public function flush_clears_memo(): void
    {
        $callCount = 0;
        FBrain::uplinkSource('LaunchSrc23Flush', function() use (&$callCount) {
            $callCount++;
            return 'fresh';
        });

        // First "request"
        FBrain::launchSource('LaunchSrc23Flush', $this->fakeContext);
        self::assertSame(1, $callCount);

        // Simulate start of next request
        FBrain::flushSourceRuntimeCache();

        // Second "request" — should call again
        FBrain::launchSource('LaunchSrc23Flush', $this->fakeContext);
        self::assertSame(2, $callCount, 'After flush, source should be called again');
    }

    // ── 9. Unregistered source throws ────────────────────────────────

    #[Test]
    public function launch_unregistered_source_throws(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/unregistered/i');
        FBrain::launchSource('NonExistentSource_XYZ_Never', $this->fakeContext);
    }

    // ── 10. persist runtime override ─────────────────────────────────

    #[Test]
    public function persist_explicit_override_true(): void
    {
        $callCount = 0;
        FBrain::uplinkSource(
            'LaunchSrc23PersistOverride',
            function($v, int $n) use (&$callCount) {
                $callCount++;
                return $n;
            },
            arguments: ['n' => 7],
        );

        // Even though source has args (normally no-persist), force persist via override
        FBrain::launchSource('LaunchSrc23PersistOverride', $this->fakeContext, persist: true);
        FBrain::launchSource('LaunchSrc23PersistOverride', $this->fakeContext, persist: true);

        self::assertSame(1, $callCount);
    }

    // ── 11. willPersist micro-cache invalidation ─────────────────────

    #[Test]
    public function will_persist_micro_cache_invalidated_after_make_persist(): void
    {
        FBrain::uplinkSource('LaunchSrc23MicroCache', fn($v, $x) => $x, arguments: ['x' => 1]);

        // Initial: has args → false
        self::assertFalse(FBrain::willPersist('LaunchSrc23MicroCache'));

        FBrain::makePersist('LaunchSrc23MicroCache');

        // After makePersist → true
        self::assertTrue(FBrain::willPersist('LaunchSrc23MicroCache'));
    }

    // ── 12. Enjoyful Laravel 12 DX sample — 🔑 Auth user caching 🔑 ─

    /**
     * 🌟 Real-world pattern: Auth user loaded once per request,
     * memoized transparently — just like Laravel's auth()->user()
     * but as a first-class filter source!
     */
    #[Test]
    public function authenticated_user_source_caching(): void
    {
        $dbCalls = 0;

        FBrain::uplinkSource('AuthUser23', function() use (&$dbCalls) {
            $dbCalls++;
            return ['id' => 42, 'name' => 'Alice', 'role' => 'admin'];
        });

        FBrain::storeExaminer('IsAdmin23', fn(array $user) => $user['role'] === 'admin', pure: true);
        FBrain::storeExaminer('HasName23', fn(array $user) => !empty($user['name']), pure: true);

        $ctx = InvocationContext::gen(dna: MagicDNA::Source);

        $user1 = FBrain::launchSource('AuthUser23', $ctx);
        $user2 = FBrain::launchSource('AuthUser23', $ctx);
        $user3 = FBrain::launchSource('AuthUser23', $ctx);

        self::assertSame(1, $dbCalls, 'DB query should run ONCE per request (memoized)');
        self::assertSame($user1, $user2);
        self::assertSame($user1, $user3);
        self::assertSame('Alice', $user1['name']);
    }
}

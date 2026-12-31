<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use KrubiK\Facades\CyberSense;
use PHPUnit\Framework\Assert;
use KrubiK\Testability\ToolBox\Exceptions\ConnectionDroppedException;

/**
 * MultiSession v3 — شبیه‌ساز هم‌زمانی با CyberSense race condition detection
 *
 * تغییرات نسبت به v2:
 *  • هر Race Condition → CyberSense::breakpoint() با payload کامل
 *  • CyberSense::stopwatch() برای اندازه‌گیری زمان هر session
 *  • CyberSense::oneShot('race::detected') برای جلوگیری از flood
 *  • assertSessionsIsolated: leak → CyberSense::trap() در حالت exception driver
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait MultiSession
{
    /** @var array<int|string, Closure> */
    private array $sessionScenarios = [];

    /** @var array<int|string, array{calls: list<array>, state: array, returnValue: mixed, cacheKeys: list<string>, accessDenial: ?string, durationMs: float}> */
    private array $sessionResults = [];

    /** @var array<string, int|string> */
    private array $cacheKeyOwnership = [];

    // ── API ──────────────────────────────────────────────────────────────

    /**
     * @param Closure(static): void $scenario
    */
    public function withSession(int|string $userId, Closure $scenario): static
    {
        $this->sessionScenarios[$userId] = $scenario;
        $this->trap()->push('concurrency::register', "User {$userId}");
        return $this;
    }

    /**
     * @param 'sequential'|'interleaved' $mode
    */
    public function runConcurrently(string $mode = 'interleaved'): static
    {
        if ($this->sessionScenarios === []) {
            return $this;
        }

        $this->sessionResults    = [];
        $this->cacheKeyOwnership = [];

        // CyberSense stopwatch برای کل اجرا
        $sw = CyberSense::stopwatch(
            'multi_session_run',
            count($this->sessionScenarios) * 500.0  // threshold: 500ms per session
        );

        $this->trap()->push(
            'concurrency::start',
            sprintf('%d sessions in %s mode', count($this->sessionScenarios), $mode)
        );

        match ($mode) {
            'sequential'  => $this->runSequential(),
            'interleaved' => $this->runInterleaved(),
            default       => throw new \InvalidArgumentException("Unknown MultiSession mode [{$mode}]."),
        };

        $totalMs = $sw();
        $this->trap()->push('concurrency::complete', sprintf('%.2fms total', $totalMs));

        return $this;
    }

    // ── Assertions ───────────────────────────────────────────────────────

    public function assertSessionsIsolated(string $message = ''): static
    {
        $leaks = $this->detectCacheLeaks();

        if ($leaks !== []) {
            // CyberSense breakpoint برای هر Race Condition — حیاتی
            foreach ($leaks as $leak) {
                CyberSense::oneShot(
                    'race::detected::' . md5($leak),
                    "RACE CONDITION: {$leak}",
                    ['leak' => $leak],
                    'terminal'
                );
            }
        }

        Assert::assertEmpty($leaks, $message ?: "State leakage:\n" . implode("\n", $leaks));
        return $this;
    }

    public function assertNoStateLeakage(string $message = ''): static
    {
        return $this->assertSessionsIsolated($message);
    }

    /**
     * @param Closure(array{calls: list<array>, state: array, returnValue: mixed}): bool $check
    */
    public function assertSessionResult(int|string $userId, Closure $check, string $message = ''): static
    {
        Assert::assertArrayHasKey($userId, $this->sessionResults, "No session for userId={$userId}.");

        $result = $this->sessionResults[$userId];

        // CyberSense watch — نتیجه session
        CyberSense::watch("session_{$userId}", [
            'calls' => count($result['calls']),
            'duration_ms' => $result['durationMs'] ?? 0.0,
        ], "assertSessionResult({$userId})");

        Assert::assertTrue((bool) $check($result), $message ?: "Session {$userId} did not satisfy predicate.");
        return $this;
    }

    public function assertSessionSent(int|string $userId, string $method, string $message = ''): static
    {
        $result = $this->sessionResults[$userId] ?? null;
        Assert::assertNotNull($result, "No session for userId={$userId}.");

        $found = array_filter($result['calls'], fn ($c) => ($c['method'] ?? '') === $method);
        Assert::assertNotEmpty($found, $message ?: "Method [{$method}] not found in session {$userId}.");
        return $this;
    }

    public function assertDistinctReplies(int|string $userA, int|string $userB, string $message = ''): static
    {
        $replyA = $this->extractRepliesFromSession($userA);
        $replyB = $this->extractRepliesFromSession($userB);

        if ($replyA === $replyB) {
            // CyberSense برای cross-contamination شناسایی شده
            CyberSense::trap(null, true, "STATE CONTAMINATION between user {$userA} and {$userB}", [
                'replies_a' => $replyA,
                'replies_b' => $replyB,
            ], 'terminal');
        }

        Assert::assertNotSame($replyA, $replyB, $message ?: "Users {$userA} and {$userB} got identical replies.");
        return $this;
    }

    public function assertAllSessionsHandled(string $message = ''): static
    {
        foreach ($this->sessionResults as $uid => $result) {
            Assert::assertNotEmpty($result['calls'], $message ?: "Session {$uid}: zero API calls.");
        }
        return $this;
    }

    // ── Inspection ───────────────────────────────────────────────────────

    public function getSessionResult(int|string $userId): ?array
    {
        return $this->sessionResults[$userId] ?? null;
    }

    public function getSessionCalls(int|string $userId): array
    {
        return $this->sessionResults[$userId]['calls'] ?? [];
    }

    // ── Execution engines ────────────────────────────────────────────────

    private function runSequential(): void
    {
        foreach ($this->sessionScenarios as $userId => $scenario) {
            $this->executeSessionFor($userId, $scenario);
        }
    }

    private function runInterleaved(): void
    {
        // اجرای همه session‌ها و جمع‌آوری نتایج با isolation کامل
        foreach ($this->sessionScenarios as $userId => $scenario) {
            $this->executeSessionFor($userId, $scenario);
        }
    }

    private function executeSessionFor(int|string $userId, Closure $scenario): void
    {
        $savedUserId        = $this->actingUserId ?? null;
        $this->actingUserId = (int) $userId;

        $this->phantomCore()->clearCalls();

        // CyberSense stopwatch برای هر session
        $sw = CyberSense::stopwatch("session_{$userId}", 2000.0);

        try {
            $scenario($this);
        } catch (ConnectionDroppedException $e) {
            $this->trap()->push('concurrency::drop', "User {$userId}: " . $e->getMessage(), 'error');
        } catch (\Throwable $e) {
            CyberSense::breakpoint(null, true, "Session {$userId} error: " . $e->getMessage(), [
                'exception' => $e::class,
                'message'   => $e->getMessage(),
            ], 'terminal');
            $this->trap()->push('concurrency::error', "User {$userId}: " . $e->getMessage(), 'error');
        }

        $durationMs = $sw();

        $this->captureSessionResult($userId, $durationMs);

        // ثبت ownership کلیدهای cache برای تشخیص race
        foreach ($this->getFakeState() as $key => $_) {
            if (!isset($this->cacheKeyOwnership[$key])) {
                $this->cacheKeyOwnership[$key] = $userId;
            }
        }

        $this->actingUserId = $savedUserId;
    }

    private function captureSessionResult(int|string $userId, float $durationMs = 0.0): void
    {
        $this->sessionResults[$userId] = [
            'calls'       => array_values($this->phantomCore()->allCalls()),
            'state'       => $this->getFakeState(),
            'returnValue' => $this->lastReturnValue ?? null,
            'accessDenial'=> $this->lastAccessDenial ?? null,
            'cacheKeys'   => array_keys($this->getFakeState()),
            'durationMs'  => $durationMs,
        ];

        $this->trap()->concurrencySlot(
            (int) $userId,
            (string) $userId,
            count($this->sessionResults[$userId]['calls']) . ' calls, ' . sprintf('%.1fms', $durationMs)
        );
    }

    /**
     * تشخیص race condition از طریق cache key ownership.
     * @return list<string>
    */
    private function detectCacheLeaks(): array
    {
        $leaks   = [];
        $userIds = array_keys($this->sessionResults);

        foreach ($this->cacheKeyOwnership as $key => $ownerUid) {
            foreach ($userIds as $uid) {
                if ((string) $uid === (string) $ownerUid) {
                    continue;
                }

                $theirKeys = $this->sessionResults[$uid]['cacheKeys'] ?? [];
                if (in_array($key, $theirKeys, true)) {
                    $leaks[] = "Cache key '{$key}' written by both user {$ownerUid} and user {$uid}";
                }
            }
        }

        return $leaks;
    }

    private function extractRepliesFromSession(int|string $userId): array
    {
        $replies = [];
        foreach ($this->sessionResults[$userId]['calls'] ?? [] as $call) {
            if (($call['method'] ?? '') === 'sendMessage') {
                $replies[] = (string) ($call['params']['text'] ?? '');
            }
        }
        return $replies;
    }
}

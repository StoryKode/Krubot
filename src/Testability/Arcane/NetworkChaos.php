<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use Illuminate\Support\Facades\Config;
use KrubiK\Testability\ToolBox\Telemetry\KernelTrap;
use PHPUnit\Framework\Assert;

use KrubiK\Testability\ToolBox\Exceptions\ConnectionDroppedException;

/**
 * NetworkChaos v2 — شبیه‌ساز تأخیر، Jitter و قطعی اتصال
 *
 * تغییرات نسبت به v1:
 *  • همه تنظیمات پیش‌فرض از config/krubot.php['testability']['network_chaos'] خوانده می‌شوند
 *  • هر drop → CyberSense::breakpoint() با driver='terminal' اجرا می‌شود
 *  • stopwatch CyberSense برای اندازه‌گیری latency واقعی استفاده می‌شود
 *  • assertLastLatency → اگر CyberSense فعال باشد, breakpoint هم می‌زند
 *
 * پروفایل‌های موجود: perfect | normal | 3g | flaky | timeout | unstable
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait NetworkChaos
{
    private int     $networkLatencyMs          = 0;
    private ?array  $networkJitter             = null;
    private float   $connectionDropProbability = 0.0;
    private int     $flakinessFailsRemaining   = 0;
    private bool    $networkChaosActive        = false;
    private float   $lastSimulatedLatencyMs    = 0.0;
    private array   $latencyLog                = [];
    private array   $dropLog                   = [];
    private ?Closure $onDropCallback           = null;

    private const NETWORK_PROFILES = [
        'perfect'  => ['latency' => 0,    'jitter' => null,        'drop' => 0.0,  'flaky' => 0],
        'normal'   => ['latency' => 80,   'jitter' => [40, 150],   'drop' => 0.0,  'flaky' => 0],
        '3g'       => ['latency' => 400,  'jitter' => [200, 800],  'drop' => 0.02, 'flaky' => 0],
        'flaky'    => ['latency' => 200,  'jitter' => [50, 600],   'drop' => 0.15, 'flaky' => 2],
        'timeout'  => ['latency' => 5000, 'jitter' => null,        'drop' => 1.0,  'flaky' => 0],
        'unstable' => ['latency' => 300,  'jitter' => [100, 1200], 'drop' => 0.3,  'flaky' => 3],
    ];

    // ── Public API ───────────────────────────────────────────────────────

    public function withLatency(int $ms): static
    {
        $this->networkLatencyMs   = max(0, $ms);
        $this->networkJitter      = null;
        $this->networkChaosActive = true;
        $this->trap()->push('chaos::latency', "Fixed: {$ms}ms");
        return $this;
    }

    public function withJitter(int $minMs, int $maxMs): static
    {
        if ($minMs > $maxMs) { [$minMs, $maxMs] = [$maxMs, $minMs]; }
        $this->networkJitter      = [$minMs, $maxMs];
        $this->networkLatencyMs   = 0;
        $this->networkChaosActive = true;
        $this->trap()->push('chaos::jitter', "Jitter: {$minMs}–{$maxMs}ms");
        return $this;
    }

    public function withConnectionDrop(float $probability = 0.1, ?Closure $onDrop = null): static
    {
        $this->connectionDropProbability = max(0.0, min(1.0, $probability));
        $this->onDropCallback            = $onDrop;
        $this->networkChaosActive        = true;
        $this->trap()->push('chaos::drop', sprintf('Drop: %.0f%%', $probability * 100));
        return $this;
    }

    public function withFlakiness(int $failCount): static
    {
        $this->flakinessFailsRemaining = max(0, $failCount);
        $this->networkChaosActive      = true;
        $this->trap()->push('chaos::flaky', "Flaky: {$failCount} fail(s)");
        return $this;
    }

    public function withNetworkProfile(string $preset): static
    {
        $profile = self::NETWORK_PROFILES[$preset]
            ?? throw new \RuntimeException(
                "Unknown network profile [{$preset}]. Available: "
                . implode(', ', array_keys(self::NETWORK_PROFILES))
            );

        if ($profile['jitter'] !== null) {
            $this->withJitter(...$profile['jitter']);
        } else {
            $this->withLatency($profile['latency']);
        }

        if ($profile['drop'] > 0.0)   { $this->withConnectionDrop($profile['drop']); }
        if ($profile['flaky'] > 0)    { $this->withFlakiness($profile['flaky']); }

        $this->networkChaosActive = true;
        $this->trap()->push('chaos::profile', $preset);
        return $this;
    }

    public function withoutNetworkChaos(): static
    {
        $this->networkLatencyMs          = 0;
        $this->networkJitter             = null;
        $this->connectionDropProbability = 0.0;
        $this->flakinessFailsRemaining   = 0;
        $this->networkChaosActive        = false;
        $this->onDropCallback            = null;
        return $this;
    }

    // ── Assertions ───────────────────────────────────────────────────────

    public function assertLastLatency(float $maxMs, string $message = ''): static
    {
        // CyberSense sense — اگر latency از حد مجاز بیشتر بود، breakpoint بزن
        $this->trap()->breakWhen(
            $this->lastSimulatedLatencyMs > $maxMs,
            "Latency exceeded: {$this->lastSimulatedLatencyMs}ms > {$maxMs}ms",
            ['last_ms' => $this->lastSimulatedLatencyMs, 'max_ms' => $maxMs],
            'terminal'
        );

        Assert::assertLessThanOrEqual(
            $maxMs,
            $this->lastSimulatedLatencyMs,
            $message ?: sprintf('Expected latency ≤ %.2fms but got %.2fms.', $maxMs, $this->lastSimulatedLatencyMs)
        );
        return $this;
    }

    public function assertLastLatencyBetween(float $minMs, float $maxMs, string $message = ''): static
    {
        Assert::assertGreaterThanOrEqual($minMs, $this->lastSimulatedLatencyMs, $message);
        Assert::assertLessThanOrEqual($maxMs, $this->lastSimulatedLatencyMs, $message);
        return $this;
    }

    public function assertConnectionWasDropped(string $message = ''): static
    {
        Assert::assertNotEmpty(
            $this->dropLog,
            $message ?: 'Expected at least one simulated drop, but none occurred.'
        );
        return $this;
    }

    public function assertNoConnectionDrop(string $message = ''): static
    {
        Assert::assertEmpty(
            $this->dropLog,
            $message ?: sprintf('%d drop(s) occurred unexpectedly.', count($this->dropLog))
        );
        return $this;
    }

    public function getLatencyLog(): array   { return $this->latencyLog; }
    public function averageLatencyMs(): float
    {
        return $this->latencyLog === [] ? 0.0
            : array_sum($this->latencyLog) / count($this->latencyLog);
    }

    // ── Internal chaos engine ────────────────────────────────────────────

    /**
     * باید در ابتدای hear() صدا زده شود.
     * @throws ConnectionDroppedException
    */
    protected function applyChaosBeforeHear(): void
    {
        if (!$this->networkChaosActive) {
            $this->lastSimulatedLatencyMs = 0.0;
            return;
        }

        // ── 1. Flakiness (اولویت بالا) ───────────────────────────────────
        if ($this->flakinessFailsRemaining > 0) {
            $this->flakinessFailsRemaining--;
            $this->recordDrop('flakiness');
            throw new ConnectionDroppedException(
                "Flaky drop ({$this->flakinessFailsRemaining} remaining)."
            );
        }

        // ── 2. Probabilistic drop ─────────────────────────────────────────
        if ($this->connectionDropProbability > 0.0) {
            $roll = mt_rand(0, 10_000) / 10_000.0;
            if ($roll < $this->connectionDropProbability) {
                $this->recordDrop('probabilistic');
                if ($this->onDropCallback !== null) {
                    ($this->onDropCallback)($roll);
                }
                throw new ConnectionDroppedException(
                    sprintf('Probabilistic drop (p=%.0f%%, roll=%.4f).', $this->connectionDropProbability * 100, $roll)
                );
            }
        }

        // ── 3. Latency / Jitter ───────────────────────────────────────────
        $ms = $this->resolveLatencyMs();

        // CyberSense stopwatch برای اندازه‌گیری دقیق
        $sw = $this->trap()->stopwatch('network_latency', (float) $ms);

        if ($ms > 0) {
            usleep($ms * 1_000);
        }

        $actual = $sw();

        $this->lastSimulatedLatencyMs = $actual;
        $this->latencyLog[]           = $actual;
        $this->trap()->latency('hear', $actual);
    }

    private function resolveLatencyMs(): int
    {
        if ($this->networkJitter !== null) {
            return mt_rand($this->networkJitter[0], $this->networkJitter[1]);
        }
        return $this->networkLatencyMs;
    }

    private function recordDrop(string $reason): void
    {
        $this->dropLog[] = ['at' => hrtime(true) / 1e9, 'reason' => $reason];

        // CyberSense breakpoint برای هر drop
        $this->trap()->breakpoint(
            "Connection dropped: {$reason}",
            ['total_drops' => count($this->dropLog), 'reason' => $reason],
            null,
            'terminal'
        );
    }
}

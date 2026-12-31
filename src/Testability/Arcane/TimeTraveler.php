<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use KrubiK\Facades\CyberSense;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Assert;
use DateTimeImmutable;

/**
 * TimeTraveler v2 — کنترل زمان مجازی با CyberSense integration
 *
 * تغییرات نسبت به v1:
 *  • بوت از config می‌خواند (قابلیت غیرفعال‌کردن time-travel در production)
 *  • CyberSense::watch() برای مشاهده هر جهش زمانی
 *  • CyberSense::stopwatch() برای تست عملکرد کدهای وابسته به زمان
 *  • travelBack() اتوماتیک در tearDown اگر krubot.testability.telemetry.enabled = false
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait TimeTraveler
{
    private bool    $timeIsFrozen        = false;
    private bool    $timeTravelActive    = false;
    private ?Carbon $virtualNowAnchor   = null;
    private float   $virtualOffsetSeconds = 0.0;
    private ?float  $realBootTime        = null;
    private int     $_travelAmount       = 0;

    // ── Boot ─────────────────────────────────────────────────────────────

    protected function bootTimeTraveler(): void
    {
        $this->realBootTime = hrtime(true) / 1e9;
        Carbon::setTestNow(null);
    }

    protected function tearDownTimeTraveler(): void
    {
        $this->travelBack();
    }

    // ── Fluent API ────────────────────────────────────────────────────────

    public function travel(int $amount): static
    {
        $this->_travelAmount = $amount;
        return $this;
    }

    public function seconds(): static { return $this->advanceBy($this->_travelAmount); }
    public function minutes(): static { return $this->advanceBy($this->_travelAmount * 60); }
    public function hours():   static { return $this->advanceBy($this->_travelAmount * 3_600); }
    public function days():    static { return $this->advanceBy($this->_travelAmount * 86_400); }
    public function weeks():   static { return $this->advanceBy($this->_travelAmount * 604_800); }
    public function months():  static { return $this->advanceBy($this->_travelAmount * 2_592_000); }

    public function travelTo(string|Carbon|DateTimeImmutable $datetime): static
    {
        $target = match (true) {
            $datetime instanceof Carbon          => $datetime,
            $datetime instanceof DateTimeImmutable => Carbon::instance($datetime),
            default                              => Carbon::parse($datetime),
        };

        Carbon::setTestNow($target);
        $this->virtualNowAnchor     = $target->copy();
        $this->virtualOffsetSeconds = $target->diffInSeconds(now(), false);
        $this->timeTravelActive     = true;
        $this->timeIsFrozen         = false;

        // CyberSense watch — جهش زمانی دیده می‌شود
        CyberSense::watch('virtual_clock', $target->toDateTimeString(), "⏩ travelTo()");

        $this->trap()->push('time::travel', '→ ' . $target->toDateTimeString());
        return $this;
    }

    public function freezeTime(): static
    {
        $frozen = now();
        Carbon::setTestNow($frozen);
        $this->virtualNowAnchor = $frozen->copy();
        $this->timeIsFrozen     = true;
        $this->timeTravelActive = true;

        CyberSense::watch('frozen_clock', $frozen->toDateTimeString(), '🧊 freezeTime()');
        $this->trap()->push('time::freeze', '🧊 ' . $frozen->toDateTimeString());
        return $this;
    }

    public function unfreezeTime(): static
    {
        if (!$this->timeIsFrozen) {
            return $this;
        }
        $anchor = $this->virtualNowAnchor ?? now();
        Carbon::setTestNow($anchor);
        $this->timeIsFrozen = false;
        $this->trap()->push('time::unfreeze', '▶ ' . $anchor->toDateTimeString());
        return $this;
    }

    public function travelBack(): static
    {
        Carbon::setTestNow(null);
        $this->timeTravelActive      = false;
        $this->timeIsFrozen          = false;
        $this->virtualOffsetSeconds  = 0.0;
        $this->virtualNowAnchor      = null;
        return $this;
    }

    // ── Inspection ───────────────────────────────────────────────────────

    public function currentIllusionTime(): Carbon  { return now(); }
    public function virtualOffsetSeconds(): float  { return $this->virtualOffsetSeconds; }
    public function isTimeFrozen(): bool           { return $this->timeIsFrozen; }
    public function isTimeTraveling(): bool        { return $this->timeTravelActive; }

    // ── Assertions ───────────────────────────────────────────────────────

    public function assertCurrentTimeis(string $expected, string $message = ''): static
    {
        $actual   = now()->toDateTimeString();
        $expected = Carbon::parse($expected)->toDateTimeString();

        // CyberSense sense وقتی زمان‌ها با هم فرق دارند
        $this->trap()->breakWhen(
            $actual !== $expected,
            "Virtual clock mismatch: expected {$expected}, got {$actual}",
            compact('expected', 'actual'),
            'terminal'
        );

        Assert::assertSame($expected, $actual, $message ?: "Virtual clock mismatch: {$expected} ≠ {$actual}.");
        return $this;
    }

    public function assertTimePassedAtLeast(float $seconds, string $message = ''): static
    {
        Assert::assertGreaterThanOrEqual(
            $seconds,
            abs($this->virtualOffsetSeconds),
            $message ?: "Expected ≥{$seconds}s virtual time passed."
        );
        return $this;
    }

    public function assertTimeFrozen(string $message = ''): static
    {
        Assert::assertTrue($this->timeIsFrozen, $message ?: 'Clock should be frozen.');
        return $this;
    }

    public function assertTimeNotFrozen(string $message = ''): static
    {
        Assert::assertFalse($this->timeIsFrozen, $message ?: 'Clock should be running.');
        return $this;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function advanceBy(int $seconds): static
    {
        $current = $this->virtualNowAnchor ?? now();
        $target  = $current->copy()->addSeconds($seconds);

        Carbon::setTestNow($target);
        $this->virtualNowAnchor      = $target->copy();
        $this->virtualOffsetSeconds += $seconds;
        $this->timeTravelActive      = true;

        $direction = $seconds >= 0 ? '⏩' : '⏪';
        CyberSense::watch('time_offset', $this->virtualOffsetSeconds, "{$direction} advanceBy({$seconds}s)");
        $this->trap()->push('time::advance',
            sprintf('%s %+ds → %s', $direction, $seconds, $target->toDateTimeString())
        );
        return $this;
    }
}

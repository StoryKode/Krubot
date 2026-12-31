<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use KrubiK\Facades\CyberSense;
use PHPUnit\Framework\Assert;
use Closure;
use KrubiK\Helpers\JackPoint;

/**
 * EmFilter + JackPoint regression support for KIllusionist
 *
 * ── #[EmFilter] forms (from EmFilter.php RC.9) ──────────────────────────
 *   1) Named factory string:   #[EmFilter('UserResolver')]
 *   2) Dot method reference:   #[EmFilter('.myFilterMethod')]
 *   3) Closure (PHP 8.5+):     #[EmFilter(static fn(): FilterAdaptor => ...)]
 *   Mixed / repeatable → AND-chained
 *
 * Compiled once in integrateNexus → Route::$enchasedEmFilters
 * Hot path: zero reflection
 *
 * ── JackPoint / ToxicOverlord ───────────────────────────────────────────
 *   plugin.register  — fired by ToxicOverlord::make()
 *   synapses.*       — BlackWire absorption lifecycle
 *   handler.returned / update.after — already used for return capture
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait JackPointBridge
{    
    /**
     * Wire JackPoint listeners that record events into this Fake instance.
     * Call once after make() / in setUp — idempotent enough for tests.
    */
    public function captureJackPoint(array $events = []): static
    {
        $defaults = [
            'plugin.register',
            'update.after',
            'handler.returned',
            'synapses.absorption.started',
            'synapses.absorption.completed',
            'synapses.file.loaded',
            'blaze.discovery.completed',
        ];

        foreach ($events ?: $defaults as $event) {
            $this->listenJackPoint($event);
        }

        return $this;
    }

    public function listenJackPoint(string $event): static
    {
        $fake = $this;
        JackPoint::on($event, static function (...$payload) use ($fake, $event) {
            $fake->recordJackPoint($event, $payload);
            if ($event === 'plugin.register' && isset($payload[0])) {
                $plugin = $payload[0];
                $fake->registeredPlugins[] = is_object($plugin) ? $plugin::class : (string) $plugin;
            }
            if ($event === 'handler.returned' && isset($payload[0])) {
                // already handled by main Fake return capture if wired
            }
            return null; // do not short-circuit
        }, JackPoint::PRIORITY_AFTER);

        return $this;
    }

    /** @internal */
    public function recordJackPoint(string $event, array $payload): void
    {
        $this->jackPointLog[] = [
            'event'   => $event,
            'payload' => $payload,
            'at'      => microtime(true),
        ];
    }

    public function getJackPointLog(): array
    {
        return $this->jackPointLog;
    }

    public function clearJackPointLog(): static
    {
        $this->jackPointLog = [];
        $this->registeredPlugins = [];
        return $this;
    }

    private function didFireAnyJackPointEvent(array $events): bool
    {
        foreach ($this->jackPointLog as $row) {
            if (in_array($row['event'], $events, true)) {
                return true;
            }
        }
        return false;
    }

    public function assertJackPointFired(string $event, ?int $minTimes = 1, string $message = ''): static
    {
        $count = 0;
        foreach ($this->jackPointLog as $row) {
            if ($row['event'] === $event) {
                $count++;
            }
        }
        Assert::assertGreaterThanOrEqual(
            $minTimes ?? 1,
            $count,
            $message ?: "Expected JackPoint event [{$event}] to fire at least " . ($minTimes ?? 1) . " time(s); got {$count}."
        );
        return $this;
    }

    public function assertJackPointNotFired(string $event, string $message = ''): static
    {
        foreach ($this->jackPointLog as $row) {
            if ($row['event'] === $event) {
                Assert::fail($message ?: "Expected JackPoint event [{$event}] NOT to fire.");
            }
        }
        Assert::assertTrue(true);
        return $this;
    }

    /**
     * Assert payload of the N-th occurrence of an event (0-based).
     *
     * @param  callable(list<mixed>): bool|null  $predicate  null = only check existence
    */
    public function assertJackPointPayload(
        string $event,
        int $occurrence = 0,
        ?callable $predicate = null,
        string $message = ''
    ): static {
        $matches = array_values(array_filter(
            $this->jackPointLog,
            static fn(array $r): bool => $r['event'] === $event
        ));
        Assert::assertArrayHasKey(
            $occurrence,
            $matches,
            $message ?: "JackPoint [{$event}] occurrence #{$occurrence} not found."
        );
        if ($predicate !== null) {
            Assert::assertTrue(
                (bool) $predicate($matches[$occurrence]['payload']),
                $message ?: "JackPoint [{$event}] payload predicate failed."
            );
        }
        return $this;
    }
}

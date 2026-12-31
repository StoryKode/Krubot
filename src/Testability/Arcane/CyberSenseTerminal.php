<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use Illuminate\Support\Facades\Config;
use KrubiK\Facades\CyberSense;
use KrubiK\Testability\ToolBox\Storage\Inspector as StorageInspector;
use PHPUnit\Framework\Assert;
use Throwable;

trait CyberSenseTerminal
{    
    /**
     * ═══════════════════════════════════════════════════════════════════
     * SECTION I — private helpers
     * ═══════════════════════════════════════════════════════════════════
    */
    private function isDebugEnabled(): bool
    {
        try {
            return (bool) Config::get('krubot.testability.telemetry.enabled', true);
        } catch (Throwable) {
            return true; // پیش‌فرض در تست: debug روشن
        }
    }

    /**
     * Produce a human-readable one-liner from an inbound update payload.
    */
    private function summarizeUpdate(mixed $update): string
    {
        if (is_array($update)) {
            if (isset($update['message']['text']))           return 'text: '     . mb_substr((string) $update['message']['text'], 0, 60);
            if (isset($update['callback_query']['data']))    return 'callback: ' . (string) $update['callback_query']['data'];
            if (isset($update['inline_query']['query']))     return 'inline_q: ' . (string) $update['inline_query']['query'];
            return 'update[' . implode(', ', array_keys($update)) . ']';
        }
        return get_debug_type($update);
    }

    /**
     * Capture a telemetry snapshot into $dumpHistory and render it via Krubot Terminal.
    */
    public function dump(?string $section = null): static
    {
        $snapshot = $this->buildDiagnosticSnapshot($section);
        $this->dumpHistory[] = $snapshot;
        $this->renderSnapshotToKrubotTerminal($snapshot);

        return $this;
    }

    /**
     * Print formatted outbound PhantomFighter call history via Krubot Terminal.
    */
    public function printHistory(): static
    {
        return $this->dump('calls');
    }

    /**
     * Dump full telemetry snapshot and immediately terminate test execution.
    */
    public function dd(?string $section = null): never
    {
        $this->dump($section);
        die(-1); // exit(1);
    }

    /**
     * Retrieve all recorded diagnostic dump snapshots.
     *
     * @return array<int, array<string, mixed>>
    */
    public function getDumpHistory(): array
    {
        return $this->dumpHistory;
    }

    public function dumpStorage(?string $platform = null): static
    {
        $inspector = StorageInspector::make();
        if ($platform !== null) $inspector->platform($platform);
        $inspector->dump();
        return $this;
    }

    public function dumpStorageMatrix(?string $scope = null): static
    {
        StorageInspector::make()->dumpMatrix($scope);
        return $this;
    }

    public function ddStorage(?string $platform = null): never
    {
        $this->dumpStorage($platform);
        die(-1);
    }

    /**
     * @return array<string, mixed>
    */
    private function buildDiagnosticSnapshot(?string $section): array
    {
        $calls = array_values($this->phantomCalls());

        $full = [
            'timestamp' => microtime(true),
            'platform' => (string) $this->phantomPlatform(),
            'total_calls' => count($calls),
            'calls' => $calls,
            'state' => $this->getFakeState(),
            'jackpoint_log' => $this->getJackPointLog(),
            'last_access_denial' => $this->lastAccessDenial(),
            'last_access_notice' => $this->lastAccessDenialNotice(),
        ];

        if ($section !== null && array_key_exists($section, $full)) {
            return [
                'timestamp' => $full['timestamp'],
                'section' => $section,
                $section => $full[$section],
            ];
        }

        return $full;
    }

    /**
     * Render diagnostic output using Krubot's native Terminal class when available,
     * falling back to lightweight ANSI CLI formatting.
     *
     * @param array<string, mixed> $snapshot
    */
    private function renderSnapshotToKrubotTerminal(array $snapshot): void
    {
        $terminal = $this->resolveKrubotTerminal();
        $calls = $snapshot['calls'] ?? array_values($this->phantomCalls());

        if ($terminal !== null) {
            if (method_exists($terminal, 'header')) {
                $terminal->header('KIllusionist Telemetry Dump (' . count($calls) . ' calls)');
            } elseif (method_exists($terminal, 'title')) {
                $terminal->title('KIllusionist Telemetry Dump (' . count($calls) . ' calls)');
            }

            if (method_exists($terminal, 'table')) {
                $rows = [];
                foreach ($calls as $idx => $call) {
                    $rows[] = [
                        '#' . $idx,
                        (string) ($call['method'] ?? 'unknown'),
                        (string) json_encode($call['params'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ];
                }
                $terminal->table(['Index', 'Method', 'Payload'], $rows);
                return;
            }

            if (method_exists($terminal, 'dump')) {
                $terminal->dump($snapshot);
                return;
            }
        }

        if (PHP_SAPI === 'cli') {
            fwrite(STDOUT, "\n\033[1;36m=== KIllusionist Call History (" . count($calls) . " calls) ===\033[0m\n");
            foreach ($calls as $idx => $call) {
                $method = (string) ($call['method'] ?? 'unknown');
                $json = (string) json_encode($call['params'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                fwrite(STDOUT, sprintf("  \033[1;33m#%d\033[0m \033[1;32m%s\033[0m %s\n", $idx, $method, $json));
            }
            if (!empty($snapshot['last_access_denial'])) {
                fwrite(STDOUT, sprintf("  \033[1;31mAccess Denial:\033[0m %s\n", (string) $snapshot['last_access_denial']));
            }
            fwrite(STDOUT, "\033[1;36m===================================================\033[0m\n");
        }
    }

    private function resolveKrubotTerminal(): ?object
    {
        $class = 'KrubiK\\Testability\\ToolBox\\Terminal';

        return class_exists($class)
            ?
            (
                $this->app->bound($class) ? $this->app->make($class) : new $class()
            )
            :
                null;
    }

    /**
     * ═══════════════════════════════════════════════════════════════════
     * SECTION H — متدهای جدید
     * ═══════════════════════════════════════════════════════════════════
    */

    /**
     * CyberSense را مستقیماً از KIllusionist دسترسی بده.
     * برای استفاده در تست‌های پیشرفته.
    */
    public function breakpoint(
        string $message,
        array  $context = [],
        ?string $driver = null,
    ): static {
        CyberSense::breakpoint(null, true, $message, $context, $driver ?? 'terminal');
        return $this;
    }

    /**
     * CyberSense conditional از KIllusionist.
    */
    public function breakWhen(
        bool|\Closure $condition,
        string $message,
        array  $context = [],
    ): static {
        CyberSense::when($condition, $message, $context, 'terminal');
        return $this;
    }

    /**
     * آمار کامل CyberSense برای assertion در تست.
     * @return array{hits: int, suppressed: int, locations: int, drivers: array}
    */
    public function cyberStats(): array
    {
        return CyberSense::stats();
    }
}

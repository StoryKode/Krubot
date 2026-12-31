<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use KrubiK\Facades\CyberSense;
use PHPUnit\Framework\Assert;

/**
 * KeyboardInspector v2 — اعتبارسنجی کیبورد با CyberSense integration
 *
 * تغییرات نسبت به v1:
 *  • assertNoDeadButtons: هر دکمه مرده → CyberSense::breakpoint() با payload کامل
 *  • assertKeyboardGrid:  نامطابقت → CyberSense::watch() برای مقایسه دیداری
 *  • registerCallbackHandlers: pattern‌ها در CyberSense::watch() لاگ می‌شوند
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait KeyboardInspector
{
    /** @var array<string, true> */
    private array $registeredCallbackPatterns = [];

    // ── Handler registration ─────────────────────────────────────────────

    public function registerCallbackHandlers(string ...$callbackData): static
    {
        foreach ($callbackData as $data) {
            $this->registeredCallbackPatterns[$data] = true;
        }

        $patterns = array_keys($this->registeredCallbackPatterns);
        $this->trap()->push('keyboard::register', $patterns);
        CyberSense::watch('callback_handlers', $patterns, 'registerCallbackHandlers()');
        return $this;
    }

    // ── Extraction ───────────────────────────────────────────────────────

    /**
     * @return list<list<array<string, mixed>>>|null
    */
    public function getLastKeyboard(?string $method = null): ?array
    {
        $calls = $this->phantomCore()->allCalls();

        $targets = $method !== null
            ? array_filter($calls, fn ($c) => $c['method'] === $method)
            : array_filter($calls, fn ($c) => in_array(
                $c['method'] ?? '',
                ['sendMessage', 'editMessageText', 'editMessageReplyMarkup', 'sendPhoto', 'sendDocument'],
                true
            ));

        foreach (array_reverse(array_values($targets)) as $call) {
            $markup = $call['params']['reply_markup'] ?? null;
            if (is_string($markup)) {
                $markup = json_decode($markup, true) ?? [];
            }
            $kb = $markup['inline_keyboard'] ?? $markup['keyboard'] ?? null;
            if (is_array($kb)) {
                return $kb;
            }
        }

        return null;
    }

    /**
     * @return list<array{method: string, keyboard: list<list<array<string, mixed>>>}>
    */
    public function getAllKeyboards(): array
    {
        $results = [];
        foreach ($this->phantomCore()->allCalls() as $call) {
            $markup = $call['params']['reply_markup'] ?? null;
            if (is_string($markup)) {
                $markup = json_decode($markup, true) ?? [];
            }
            $kb = $markup['inline_keyboard'] ?? $markup['keyboard'] ?? null;
            if (is_array($kb) && $kb !== []) {
                $results[] = ['method' => $call['method'] ?? '?', 'keyboard' => $kb];
            }
        }
        return $results;
    }

    // ── Structural assertions ────────────────────────────────────────────

    public function assertKeyboardRowCount(int $rows, string $message = ''): static
    {
        $kb = $this->requireLastKeyboard($message);
        Assert::assertCount($rows, $kb, $message ?: "Expected {$rows} keyboard row(s).");
        return $this;
    }

    public function assertKeyboardColumnCount(int $row, int $cols, string $message = ''): static
    {
        $kb = $this->requireLastKeyboard($message);
        Assert::assertArrayHasKey($row, $kb);
        Assert::assertCount($cols, $kb[$row], $message ?: "Expected {$cols} button(s) in row {$row}.");
        return $this;
    }

    public function assertKeyboardButtonAt(int $row, int $col, string $text, string $message = ''): static
    {
        $button = $this->requireButtonAt($row, $col, $message);
        $actual = (string) ($button['text'] ?? '');

        // CyberSense watch برای نامطابقت
        $this->trap()->breakWhen(
            $actual !== $text,
            "Button [{$row}][{$col}] text mismatch: expected '{$text}', got '{$actual}'",
            compact('row', 'col', 'text', 'actual'),
            'terminal'
        );

        Assert::assertSame($text, $actual, $message ?: "Button [{$row}][{$col}] text mismatch.");
        return $this;
    }

    public function assertKeyboardCallbackData(int $row, int $col, string $data, string $message = ''): static
    {
        $button = $this->requireButtonAt($row, $col, $message);
        $actual = (string) ($button['callback_data'] ?? '');
        Assert::assertSame($data, $actual, $message ?: "Button [{$row}][{$col}] callback_data mismatch.");
        return $this;
    }

    public function assertButtonExists(string $text, string $message = ''): static
    {
        $kb    = $this->requireLastKeyboard($message);
        $found = false;

        foreach ($kb as $row) {
            foreach ($row as $button) {
                if (($button['text'] ?? '') === $text) {
                    $found = true;
                    break 2;
                }
            }
        }

        Assert::assertTrue($found, $message ?: "No button with text '{$text}' found.");
        return $this;
    }

    public function assertButtonNotExists(string $text, string $message = ''): static
    {
        $kb = $this->getLastKeyboard();
        if ($kb === null) {
            return $this;
        }

        foreach ($kb as $row) {
            foreach ($row as $button) {
                if (($button['text'] ?? '') === $text) {
                    Assert::fail($message ?: "Button '{$text}' was found but was not expected.");
                }
            }
        }
        return $this;
    }

    /**
     * @param list<list<array{text: string, callback_data?: string}>> $expectedGrid
    */
    public function assertKeyboardGrid(array $expectedGrid, string $message = ''): static
    {
        $kb = $this->requireLastKeyboard($message);
        Assert::assertCount(count($expectedGrid), $kb, 'Grid row count mismatch.');

        foreach ($expectedGrid as $ri => $expectedRow) {
            Assert::assertArrayHasKey($ri, $kb);
            Assert::assertCount(count($expectedRow), $kb[$ri], "Row {$ri} column count mismatch.");

            foreach ($expectedRow as $ci => $cell) {
                $actual = $kb[$ri][$ci] ?? [];
                Assert::assertSame($cell['text'], (string) ($actual['text'] ?? ''),
                    $message ?: "Button [{$ri}][{$ci}] text mismatch.");

                if (isset($cell['callback_data'])) {
                    Assert::assertSame($cell['callback_data'], (string) ($actual['callback_data'] ?? ''),
                        $message ?: "Button [{$ri}][{$ci}] callback_data mismatch.");
                }
            }
        }

        // CyberSense watch — grid موفق
        CyberSense::watch('keyboard_grid', count($expectedGrid) . ' rows ✓', 'assertKeyboardGrid()');
        return $this;
    }

    public function assertNoKeyboard(string $message = ''): static
    {
        Assert::assertNull($this->getLastKeyboard(), $message ?: 'Expected no keyboard.');
        return $this;
    }

    // ── Dead-button detection ────────────────────────────────────────────

    /**
     * @param array<string> $additionalHandlers
    */
    public function assertNoDeadButtons(array $additionalHandlers = [], string $message = ''): static
    {
        $kb = $this->requireLastKeyboard($message ?: 'assertNoDeadButtons: no keyboard found.');

        $allRegistered = array_merge(
            array_keys($this->registeredCallbackPatterns),
            $additionalHandlers
        );

        $dead = [];
        foreach ($kb as $ri => $row) {
            foreach ($row as $ci => $button) {
                $data = $button['callback_data'] ?? null;
                if ($data === null) {
                    continue;
                }
                if (!$this->callbackDataIsHandled((string) $data, $allRegistered)) {
                    $dead[] = [
                        'position'      => "[{$ri}][{$ci}]",
                        'text'          => $button['text'] ?? '?',
                        'callback_data' => $data,
                    ];
                }
            }
        }

        if ($dead !== []) {
            // CyberSense breakpoint برای هر دکمه مرده — این حیاتی است
            foreach ($dead as $d) {
                CyberSense::breakpoint(
                    null,
                    true,
                    "DEAD BUTTON DETECTED: {$d['position']} text=\"{$d['text']}\" data=\"{$d['callback_data']}\"",
                    ['dead_button' => $d],
                    'terminal'
                );
            }

            $list = implode("\n  ", array_map(
                fn ($d) => sprintf('%s text="%s" data="%s"', $d['position'], $d['text'], $d['callback_data']),
                $dead
            ));
            Assert::fail($message ?: count($dead) . " dead button(s):\n  {$list}");
        }

        $total = $this->countKeyboardButtons($kb);
        $this->trap()->push('keyboard::dead-check', "{$total} buttons ✓", 'success');
        CyberSense::watch('dead_buttons', 0, 'assertNoDeadButtons() passed');
        return $this;
    }

    /**
     * @return list<string>
    */
    public function extractCallbackDatas(): array
    {
        $kb = $this->getLastKeyboard();
        if ($kb === null) {
            return [];
        }

        $datas = [];
        foreach ($kb as $row) {
            foreach ($row as $button) {
                if (isset($button['callback_data'])) {
                    $datas[] = (string) $button['callback_data'];
                }
            }
        }
        return $datas;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function requireLastKeyboard(string $message): array
    {
        $kb = $this->getLastKeyboard();
        Assert::assertNotNull($kb, $message ?: 'No keyboard found in last outbound API call.');
        return $kb;
    }

    private function requireButtonAt(int $row, int $col, string $message): array
    {
        $kb = $this->requireLastKeyboard($message);
        Assert::assertArrayHasKey($row, $kb, "No row {$row}.");
        Assert::assertArrayHasKey($col, $kb[$row], "No col {$col} in row {$row}.");
        return $kb[$row][$col];
    }

    private function callbackDataIsHandled(string $data, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($data === $pattern) return true;
            if (str_ends_with($pattern, ':') && str_starts_with($data, $pattern)) return true;
            if (str_starts_with($pattern, '/') && @preg_match($pattern, $data) === 1) return true;
        }
        return false;
    }

    private function countKeyboardButtons(array $kb): int
    {
        return array_sum(array_map('count', $kb));
    }
}

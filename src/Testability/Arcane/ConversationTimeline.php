<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use Illuminate\Support\Facades\Cache;
use KrubiK\Conversations\Conversation;
use KrubiK\Facades\CyberSense;
use PHPUnit\Framework\Assert;

use ReflectionClass;
use Laravel\SerializableClosure\SerializableClosure;

/**
 * ConversationTimeline v2 — لاگ توالی + CyberSense diagnostic breakpoints
 *
 * تغییرات نسبت به v1:
 *  • assertTimelineHasNoErrors: هر error → CyberSense::trap() با payload کامل
 *  • dumpTimeline: قبل از رندر، CyberSense::sample(1.0) برای ثبت کامل
 *  • assertConversationFlow: شکست → CyberSense::breakpoint() با diff
 *  • CyberSense::stopwatch() برای اندازه‌گیری فاصله بین turn‌ها
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait ConversationTimeline
{
    /** @var list<array{turn: int, direction: string, actor: string, event: string, payload: mixed, ts: float, delta_ms: float, is_error: bool}> */
    private array $conversationTimeline = [];

    private bool  $timelineRecording    = false;
    private int   $currentTurn          = 0;
    private float $timelineStartTs      = 0.0;
    private float $timelineLastEventTs  = 0.0;
    private string $actorUser           = 'User';
    private string $actorBot            = 'Bot';
    private string $actorSystem         = 'System';

    /**
     * Seed an active Conversation directly at a target step via native kernel hook without replaying prior steps.
     * Supports both Nutgram's `willStartConversation(bool $remember)` and Krubot's class/step seeding.
     *
     * @param Conversation|class-string<Conversation>|Closure|bool $conversation
     * @param array<string, mixed> $initialState
    */
    public function willStartConversation(
        Conversation|string|Closure|bool $conversation = true,
        ?string $atStep = null,
        int|string|null $chatId = null,
        int|string|null $userId = null,
        array $initialState = [],
        bool $remember = true,
    ): static {
        if (is_bool($conversation)) {
            $this->shouldRememberStartedConversation = $conversation;
            return $this;
        }

        $this->shouldRememberStartedConversation = $remember;

        $resolvedChatId = $chatId ?? $this->resolveCandidateChatId();
        $resolvedUserId = $userId ?? $this->resolveCandidateUserId();

        if ($initialState !== []) {
            $this->withStates($initialState);
        }

        $instance = is_string($conversation)
            ? $this->app->make($conversation)
            : $conversation;

        if ($atStep !== null && is_object($instance)) {
            $this->applyConversationStepFast($instance, $atStep);
        }

        $kernel = $this->kernel();
        if ($kernel !== null && method_exists($kernel, 'seedConversation')) {
            $kernel->seedConversation($instance, $resolvedChatId, $resolvedUserId, $atStep);
            return $this;
        }

        if ($kernel !== null && method_exists($kernel, 'startConversation')) {
            $kernel->startConversation($instance, $resolvedChatId, $resolvedUserId);
            return $this;
        }

        $cachePayload = [
            'class' => is_object($instance) ? $instance::class : 'Closure',
            'instance' => $instance,
            'step' => $atStep,
            'chat_id' => $resolvedChatId,
            'user_id' => $resolvedUserId,
            'state' => $initialState,
        ];

        Cache::put("krubot:conversation:{$resolvedChatId}:{$resolvedUserId}", $cachePayload, 1800);

        return $this;
    }
    
    public function getActiveConversation(?int $chatId = null, ?int $userId = null): ?Conversation
    {
        $chatId ??= $this->resolveCandidateChatId();
        $userId ??= $this->resolveCandidateUserId();
        $key     = "krubot:conversation:{$chatId}:{$userId}";
        $payload = Cache::get($key);

        // fallback: اگر نبود از findAllConversationKeys بگرد
        if ($payload === null) {
            $allKeys = $this->findAllConversationKeys();
            if (count($allKeys) === 1) {
                $actualKey = array_key_first($allKeys);
                $payload   = Cache::get($actualKey);
            }
        }

        if ($payload === null) {
            return null;
        }

        $conv = is_string($payload) ? @unserialize($payload) : $payload;
        return ($conv instanceof Conversation) ? $conv : null;
    }

    /*
    * یک option را روی conversation فعال set می‌کند.
    * مثلاً برای test §5.3 — disable_cancel_pattern
    */
    public function withConversationOption(string $option, mixed $value): static
    {
        $conv = $this->getActiveConversation();

        if ($conv === null) {
            return $this;
        }

        match ($option) {
            'disable_cancel_pattern' => $value
                ? $conv->disableStopPatterns('/cancel')
                : $conv->enableStopPatterns('/cancel'),

            'disable_skip_pattern' => $value
                ? $conv->disableSkipPatterns('/skip')
                : $conv->enableSkipPatterns('/skip'),

            default => null,
        };

        $conv->save();

        return $this;
    }
    
    /**
     * همه conversation keyهای موجود در Cache را پیدا کن.
     * فقط برای debug — در تست بگذار تا key واقعی را ببینی.
     *
     * @return array<string, mixed>  key → class name
    */
    public function findAllConversationKeys(): array
    {
        // Cache::fake() در ArrayStore همه keyها قابل خواندن است
        $store = Cache::getStore();

        $found = [];

        // روش A: اگر ArrayStore است (که Cache::fake() می‌سازد)
        if ($store instanceof \Illuminate\Cache\ArrayStore) {
            $reflection = new ReflectionClass($store);
            $prop = $reflection->getProperty('storage');
            $prop->setAccessible(true);
            $all = $prop->getValue($store);

            foreach ($all as $key => $value) {
                if (str_starts_with($key, 'krubot:conversation:')) {
                    $payload = $value['value'] ?? $value;
                    if (is_string($payload)) {
                        $conv = @unserialize($payload);
                        $found[$key] = is_object($conv) ? $conv::class : '(unserialize failed)';
                    } else {
                        $found[$key] = gettype($payload);
                    }
                }
            }
        }

        // dd($store);

        return $found;
    }

    /**
     * Assign target step on a Conversation instance using native setters or cached Reflection.
    */
    private function applyConversationStepFast(object $conversation, string $step): void
    {
        if (method_exists($conversation, 'setNextStep')) {
            $conversation->setNextStep($step);
            return;
        }

        if (method_exists($conversation, 'setStep')) {
            $conversation->setStep($step);
            return;
        }

        $class = $conversation::class;
        $ref = self::$conversationReflectionCache[$class] ??= new ReflectionClass($class);

        foreach (['step', 'nextStep', 'currentStep'] as $propName) {
            if ($ref->hasProperty($propName)) {
                /** @var ReflectionProperty $prop */
                $prop = $ref->getProperty($propName);
                $prop->setValue($conversation, $step);
                return;
            }
        }
    }

    // ── Timeline Control Toolkit ──────────────────────────────────────────────────────────

    public function startRecording(string $actorUser = 'User', string $actorBot = 'Bot'): static
    {
        $this->actorUser          = $actorUser;
        $this->actorBot           = $actorBot;
        $this->timelineRecording  = true;
        $this->timelineStartTs    = hrtime(true) / 1e9;
        $this->timelineLastEventTs = $this->timelineStartTs;

        // CyberSense once — فقط یک بار در کل session ثبت شود
        CyberSense::oneShot('timeline::recording::started', 'ConversationTimeline recording started');
        $this->recordSystemEvent('Timeline recording started');
        return $this;
    }

    public function stopRecording(): static
    {
        if ($this->timelineRecording) {
            $this->recordSystemEvent('Timeline recording stopped');
            $this->timelineRecording = false;

            // CyberSense watch — خلاصه کامل
            CyberSense::watch('timeline_summary', [
                'turns'    => $this->currentTurn,
                'events'   => count($this->conversationTimeline),
                'errors'   => count(array_filter($this->conversationTimeline, fn ($e) => $e['is_error'])),
            ], 'stopRecording()');
        }
        return $this;
    }

    public function resetTimeline(): static
    {
        $this->conversationTimeline = [];
        $this->currentTurn          = 0;
        $this->timelineStartTs      = 0.0;
        $this->timelineLastEventTs  = 0.0;
        $this->timelineRecording    = false;
        return $this;
    }

    // ── Internal event capture ───────────────────────────────────────────

    protected function recordInboundEvent(mixed $summary, bool $isError = false): void
    {
        if (!$this->timelineRecording) {
            return;
        }

        $this->currentTurn++;

        // CyberSense watch برای هر inbound
        CyberSense::watch("turn_{$this->currentTurn}_inbound", $this->summarize($summary), 'hear()');

        $this->appendTimelineEvent('USER→BOT', $this->actorUser, $this->summarize($summary), $summary, $isError);
    }

    protected function recordOutboundEvent(array $call, bool $isError = false): void
    {
        if (!$this->timelineRecording) {
            return;
        }

        $method  = $call['method'] ?? 'unknown';
        $params  = $call['params'] ?? [];

        $summary = match ($method) {
            'sendMessage'         => 'Reply: ' . $this->tlTruncate((string) ($params['text'] ?? '')),
            'editMessageText'     => 'Edit: '  . $this->tlTruncate((string) ($params['text'] ?? '')),
            'answerCallbackQuery' => 'AnswerCB: ' . ($params['text'] ?? '(silent)'),
            'sendPhoto'           => 'Photo' . (isset($params['caption']) ? ': ' . $this->tlTruncate($params['caption']) : ''),
            'deleteMessage'       => 'DeleteMessage',
            default               => $method,
        };

        $this->appendTimelineEvent('BOT→USER', $this->actorBot, $summary, compact('method', 'params'), $isError);
    }

    protected function recordSystemEvent(string $event, mixed $payload = null, bool $isError = false): void
    {
        if (!$this->timelineRecording && $event !== 'Timeline recording started') {
            return;
        }

        if ($isError) {
            // CyberSense trap برای system error events
            CyberSense::trap(null, true, "SYSTEM ERROR: {$event}", ['payload' => $payload], 'terminal');
        }

        $this->appendTimelineEvent('SYSTEM', $this->actorSystem, $event, $payload, $isError);
    }

    // ── Rendering ────────────────────────────────────────────────────────

    public function dumpTimeline(?string $title = null): static
    {
        $title ??= '🎬 Conversation Timeline (' . $this->currentTurn . ' turns, ' . count($this->conversationTimeline) . ' events)';

        // CyberSense sample — همیشه ۱۰۰٪ ثبت (در حالت debug)
        CyberSense::sample(1.0, $title, [
            'turns'  => $this->currentTurn,
            'events' => count($this->conversationTimeline),
        ], 'terminal');

        $this->trap()->push('timeline::header', $title);

        foreach ($this->conversationTimeline as $event) {
            $this->trap()->timeline(
                $event['actor'],
                $event['event'],
                ['turn' => $event['turn'], 'delta' => sprintf('+%.2fms', $event['delta_ms'])]
            );
        }

        $this->trap()->render(false);
        $this->printSequenceDiagram($title);
        return $this;
    }

    public function printSequenceDiagram(?string $title = null): static
    {
        if (PHP_SAPI !== 'cli') {
            return $this;
        }

        $title ??= 'Sequence Diagram';
        $w    = 76;
        $line = str_repeat('─', $w);

        echo "\n\033[1;36m┌{$line}┐\033[0m\n";
        echo "\033[1;36m│\033[0m " . str_pad(" ⚡ {$title}", $w - 1) . "\033[1;36m│\033[0m\n";
        echo "\033[1;36m├{$line}┤\033[0m\n";
        echo "\033[1;33m│  #   T  Direction      Actor             Event                         Delta  │\033[0m\n";
        echo "\033[1;36m├{$line}┤\033[0m\n";

        foreach ($this->conversationTimeline as $idx => $e) {
            $dir = match ($e['direction']) {
                'USER→BOT' => "\033[1;34m→ IN \033[0m",
                'BOT→USER' => "\033[1;32m← OUT\033[0m",
                default    => "\033[1;35m● SYS\033[0m",
            };
            $err   = $e['is_error'] ? ' \033[31m[ERR]\033[0m' : '      ';
            $delta = sprintf('%+7.1fms', $e['delta_ms']);
            $event = $this->tlTruncate($e['event'], 30);

            printf(
                "\033[1;36m│\033[0m %3d  T%d  %s  %-16s  %-30s %s%s\033[1;36m│\033[0m\n",
                $idx + 1, $e['turn'], $dir,
                $this->tlTruncate($e['actor'], 16),
                $event, $delta, $err
            );
        }

        echo "\033[1;36m└{$line}┘\033[0m\n\n";
        return $this;
    }

    // ── Assertions ───────────────────────────────────────────────────────

    public function assertTurnCount(int $n, string $message = ''): static
    {
        Assert::assertSame($n, $this->currentTurn,
            $message ?: "Expected {$n} turn(s), got {$this->currentTurn}.");
        return $this;
    }

    public function assertLastTurnReplied(string $message = ''): static
    {
        $outbound = array_filter(
            $this->conversationTimeline,
            fn ($e) => $e['direction'] === 'BOT→USER' && $e['turn'] === $this->currentTurn
        );

        if (empty($outbound)) {
            // CyberSense breakpoint — تور بدون reply
            CyberSense::breakpoint(null, true,
                "Turn {$this->currentTurn} produced NO outbound reply",
                ['turn' => $this->currentTurn, 'total_events' => count($this->conversationTimeline)],
                'terminal'
            );
        }

        Assert::assertNotEmpty($outbound, $message ?: "Turn {$this->currentTurn} has no outbound messages.");
        return $this;
    }

    /**
     * @param Closure(list<array>): bool $check
    */
    public function assertConversationFlow(Closure $check, string $message = ''): static
    {
        $result = (bool) $check($this->conversationTimeline);

        if (!$result) {
            // CyberSense breakpoint با کل timeline به عنوان payload
            CyberSense::breakpoint(null, true, 'CONVERSATION FLOW ASSERTION FAILED', [
                'timeline' => array_map(
                    fn ($e) => "{$e['direction']} [{$e['actor']}] {$e['event']}",
                    $this->conversationTimeline
                ),
            ], 'terminal');
        }

        Assert::assertTrue($result, $message ?: 'Conversation flow did not satisfy predicate.');
        return $this;
    }

    public function assertTimelineContains(string $fragment, string $message = ''): static
    {
        $found = array_filter(
            $this->conversationTimeline,
            fn ($e) => str_contains($e['event'], $fragment)
        );
        Assert::assertNotEmpty($found, $message ?: "No timeline event containing '{$fragment}'.");
        return $this;
    }

    public function assertTimelineHasNoErrors(string $message = ''): static
    {
        $errors = array_values(array_filter(
            $this->conversationTimeline,
            fn ($e) => $e['is_error'] === true
        ));

        if ($errors !== []) {
            // CyberSense trap — هر error event را جداگانه گزارش کن
            foreach ($errors as $e) {
                CyberSense::trap(null, true, "TIMELINE ERROR: {$e['event']}", $e, 'terminal');
            }
        }

        Assert::assertEmpty($errors, $message ?: count($errors) . ' error event(s) in timeline.');
        return $this;
    }

    public function assertBotSentAtLeast(int $min, string $message = ''): static
    {
        $outbound = array_filter($this->conversationTimeline, fn ($e) => $e['direction'] === 'BOT→USER');
        Assert::assertGreaterThanOrEqual($min, count($outbound),
            $message ?: "Expected ≥{$min} outbound messages, got " . count($outbound) . '.');
        return $this;
    }

    // ── Inspection ───────────────────────────────────────────────────────

    public function getTimeline(): array       { return $this->conversationTimeline; }
    public function getInboundEvents(): array  { return array_values(array_filter($this->conversationTimeline, fn ($e) => $e['direction'] === 'USER→BOT')); }
    public function getOutboundEvents(): array { return array_values(array_filter($this->conversationTimeline, fn ($e) => $e['direction'] === 'BOT→USER')); }

    // ── Internal helpers ─────────────────────────────────────────────────

    private function appendTimelineEvent(
        string $direction,
        string $actor,
        string $event,
        mixed  $payload,
        bool   $isError,
    ): void {
        $now     = hrtime(true) / 1e9;
        $deltaMs = $this->timelineLastEventTs > 0.0
            ? ($now - $this->timelineLastEventTs) * 1000 : 0.0;

        $this->timelineLastEventTs = $now;

        $this->conversationTimeline[] = [
            'turn'      => $this->currentTurn,
            'direction' => $direction,
            'actor'     => $actor,
            'event'     => $event,
            'payload'   => $payload,
            'ts'        => $now,
            'delta_ms'  => round($deltaMs, 3),
            'is_error'  => $isError,
        ];
    }

    private function summarize(mixed $data): string
    {
        if (is_string($data)) {
            return $this->tlTruncate($data);
        }
        if (is_array($data)) {
            $text = $data['message']['text']
                ?? $data['callback_query']['data']
                ?? $data['inline_query']['query']
                ?? null;
            if ($text !== null) {
                return $this->tlTruncate((string) $text);
            }
            return 'Array[' . implode(', ', array_keys($data)) . ']';
        }
        return get_debug_type($data);
    }

    private function tlTruncate(string $text, int $max = 48): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
    
    public function assertConversation(
        ?string $class  = null,
        ?string $step   = null,
        ?int    $chatId = null,
        ?int    $userId = null,
        string  $message = ''
    ): static {
        // ── اول با مقادیر صریح امتحان کن ───────────────────────────
        $chatId ??= $this->resolveCandidateChatId();
        $userId ??= $this->resolveCandidateUserId();

        $primaryKey = "krubot:conversation:{$chatId}:{$userId}";

        // ── اگر primary key نبود، همه keyها را بگرد ─────────────────
        if (!Cache::has($primaryKey)) {
            $allKeys = $this->findAllConversationKeys();

            if (empty($allKeys)) {
                Assert::fail(
                    $message ?: sprintf(
                        "No active conversation found.\n"
                        . "  Expected key: [%s]\n"
                        . "  No krubot:conversation:* keys exist in Cache.\n"
                        . "  Hint: stampIdentityOnPayload() may not be stamping userId=[%s] correctly.",
                        $primaryKey,
                        $userId
                    )
                );
            }

            // فقط یک conversation وجود دارد → از همان استفاده کن
            if (count($allKeys) === 1) {
                $actualKey = array_key_first($allKeys);

                // کلید واقعی را parse کن: krubot:conversation:{$chatId}:{$userId}

                if (preg_match('/^krubot\:conversation\:([A-Za-z0-9_.+-]+)\:([A-Za-z0-9_.+-]+)\z/', $actualKey, $m)) {
                // if (preg_match('/^krubot\:conversation\:(\w+)\:(\w+)$/', $actualKey, $m)) {
                    Assert::fail(
                        $message ?: sprintf(
                            "Conversation key mismatch!\n"
                            . "  assertConversation expected: [%s] (chat=%s, user=%s)\n"
                            . "  Conversation actually wrote: [%s] (chat=%s, user=%s)\n"
                            . "  FIX: Use actingAs(%s) before hearCommand(), or pass userId=%s to assertConversation().",
                            $primaryKey, $chatId, $userId,
                            $actualKey, $m[1], $m[2],
                            $m[2], $m[2]
                        )
                    );
                }
            }

            // چند conversation → لیست بده
            $keyList = implode("\n    ", array_keys($allKeys));
            Assert::fail(
                $message ?: sprintf(
                    "No conversation at [%s].\n  Found these keys:\n    %s",
                    $primaryKey,
                    $keyList
                )
            );
        }

        // ── key پیدا شد → ادامه بده ─────────────────────────────────
        $conv = Cache::get($primaryKey);
        $conv = is_string($conv) ? @unserialize($conv) : $conv;

        if ($class !== null) {
            Assert::assertInstanceOf(
                $class,
                $conv,
                $message ?: "Conversation is not [{$class}]."
            );
        }

        if ($step !== null && $conv instanceof Conversation) {
            // 'step' property مستقیم در Conversation class است
            $actual = $conv->step instanceof SerializableClosure
                ? '[Closure]'
                : (string) $conv->step;

            Assert::assertSame(
                $step,
                $actual,
                $message ?: "Step mismatch: expected [{$step}], got [{$actual}]."
            );
        }

        return $this;
    }

    public function assertNoConversation(?int $chatId = null, ?int $userId = null, string $message = ''): self
    {
        $chatId ??= $this->resolveCandidateChatId();
        $userId ??= $this->resolveCandidateUserId();
        $key = "krubot:conversation:{$chatId}:{$userId}";

        Assert::assertFalse(
            Cache::has($key),
            $message ?: "Expected no active conversation for chat={$chatId} user={$userId}."
        );

        return $this;
    }
}

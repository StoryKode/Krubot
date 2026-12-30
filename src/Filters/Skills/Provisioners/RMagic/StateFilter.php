<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\RMagic;

use KrubiK\Invocation\{
    InvocationContext, Result
};
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use BackedEnum;
use UnitEnum;
use Throwable;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║                     StateFilter                                  ║
 * ║         aiogram-style State matching for Krubot Engine           ║
 * ║                                                                  ║
 * ║  SSoT: $bot->userStorage()->get('state')                         ║
 * ║        — the exact cache slot that $bot->now('state', X) writes  ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * State sources (in priority order):
 *
 *   1. userStorage('state')  ← canonical, aligned with now()/#[When]
 *   2. $fc->hunt('state') ← injected/update/message/bot cascade
 *   3. $fc->bot->getState()  ← custom state provider (if present)
 *   4. $context['state']     ← test harness / direct callers
 *   5. $context['bot']->getState() ← test harness bot
 */
/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║                     newer StateFilter                                  ║
 * ║         aiogram-style State matching for Krubot                  ║
 * ║                                                                  ║
 * ║  SSoT: $bot->userStorage()->get('state')                         ║
 * ║        — the exact cache slot that $bot->now('state', X) writes  ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Single-arg contract, exactly like aiogram:
 *
 *   StateFilter::make('active')                 // state === 'active'
 *   StateFilter::make(MyStates::waiting)        // state === 'Form:waiting'
 *   StateFilter::make('active', 'inactive')     // state IN ['active','inactive']
 *   StateFilter::of('active')                   // shorthand
 *   StateFilter::any()                          // state is set and non-empty
 *   StateFilter::none()                         // state is absent or empty
 *
 * ── Reading priority ──────────────────────────────────────────────
 *
 *   1. userStorage->get('state')   ← canonical, aligned with now()
 *   2. filter_context->hunt('state')  ← injected / update / message / bot
 *   3. $fc->bot->getState()        ← custom provider
 *   4. $context['state']           ← test harness / direct callers
 *   5. $context['bot']->getState() ← test harness bot
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class StateFilter extends Filter
{
    /** @var list<string> */
    private array $states;

    private bool $matchAny;
    private bool $matchNone;

    /** Storage key this filter reads from. Default: 'state' (aiogram-compatible). */
    private string $key = 'state';

    private function __construct(string|UnitEnum|BackedEnum ...$states)
    {
        $this->matchAny  = false;
        $this->matchNone = false;
        $this->states    = [];

        foreach ($states as $state) {
            if ($state instanceof BackedEnum) {
                $this->states[] = (string) $state->value;
            } elseif ($state instanceof UnitEnum) {
                $this->states[] = $state->name;
            } else {
                $this->states[] = (string) $state;
            }
        }
    }

    public static function make(string|UnitEnum|BackedEnum ...$states): static
    {
        return new static(...$states);
    }

    public static function of(string|UnitEnum|BackedEnum $state): static
    {
        return new static($state);
    }

    public static function any(): static
    {
        $i = new static();
        $i->matchAny = true;
        return $i;
    }

    public static function none(): static
    {
        $i = new static();
        $i->matchNone = true;
        return $i;
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $current = $this->resolveState($context);

        // none(): state absent / null / empty
        // matches ONLY when state is absent or empty.
        if ($this->matchNone) {
            return $current === null || $current === '';
        }

        // any(): state present and non-empty
        // matches ONLY when state is present and non-empty.
        if ($this->matchAny) {
            return $current !== null && $current !== '';
        }

        // Absent state cannot match a specific value.
        // exact / multi-state match
        if ($current === null || $current === '') {
            return false;
        }

        return \in_array($current, $this->states, true);
    }

    /**
     * Point this filter at a different storage key.
     *
     *   StateFilter::make('active')->setKey('mode')
     *   // → userStorage->get('mode') === 'active'
     *
     *   StateFilter::any()->setKey('level')
     *   // → 'level' is present and non-empty
     *
     *   StateFilter::none()->setKey('form_step')
     *   // → 'form_step' is absent or empty
     *
     * @return $this
    */
    public function setKey(string $key): static
    {
        $this->key = $key;
        return $this;
    }

    /**
     * Resolve the current 'state' value — no filter_context required.
     * Returns the raw value as string (or null when absent). Callers
     * compare against $this->states[] (which are all strings).
     */
    /**
     * Resolve the current state — no filter_context required.
     *
     * Priority:
     *   1. userStorage('state')   — SSoT aligned with $bot->now('state', X)
     *   2. filter_context cascade — injected / update / message / bot / aura
     *   3. $fc->bot->getState()   — custom provider
     *   4. raw $context['state']  — test harness / direct callers
     *   5. raw $context['bot']    — test harness bot
     */
    private function resolveState(array $context): ?string
    {
        $fc = $context['filter_context'] ?? $context['fc'] ?? null;

        // ═══ 1. CANONICAL SSoT ════════════════════════════════════════
        // $bot->now('state', 'active') → userStorage()->put('state', 'active')
        // This is the exact cache slot #[When] also reads. Bypasses the
        // resolve() cascade so that no injected/message override can
        // shadow the canonical storage value — the same way now() always
        // writes to storage, StateFilter always reads from storage first.
        if ($fc instanceof InvocationContext && $fc->bot !== null) {
            try {
                $state = $fc->bot->userStorage()->get($this->key);
                if ($state !== null && $state !== '') {
                    return \is_scalar($state) ? (string) $state : null;
                }
            } catch (Throwable) {
                // userStorage() throws when no defaultKey is set
                // (direct unit-test call outside a message dispatch).

                // Outside a message-dispatch context (e.g. direct unit-test
                // call with a synthetic context): userStorage() throws
                // InvalidArgumentException because defaultKey is unset.
                // Fall through to the defensive channels below.
            }
        }

        // ═══ 2. filter_context cascade (injected → update → message → bot) ═══
        if ($fc instanceof InvocationContext) {
            $injected = $fc->hunt($this->key);
            if ($injected !== null && $injected !== '') {
                return \is_scalar($injected) ? (string) $injected : null;
            }
        }

        // ═══ 3. $fc->bot->getState() (custom state provider) ══════════
        if ($fc instanceof InvocationContext
            && $fc->bot !== null
            && \method_exists($fc->bot, 'getState')) {
            $state = $fc->bot->getState();
            if ($state !== null && $state !== '') {
                return \is_scalar($state) ? (string) $state : null;
            }
        }

        // ═══ 4. raw $context['state'] (test harness / direct callers) ══
        if (\array_key_exists($this->key, $context)
            && $context[$this->key] !== null
            && $context[$this->key] !== '') {
            return \is_scalar($context[$this->key]) ? (string) $context[$this->key] : null;
        }

        // ═══ 5. raw $context['bot']->getState() (test harness bot) ═══
        $bot = $context['bot'] ?? null;
        if ($bot !== null && \method_exists($bot, 'getState')) {
            $state = $bot->getState();
            if ($state !== null && $state !== '') {
                return \is_scalar($state) ? (string) $state : null;
            }
        }

        return null;
    }

    public function isPure(): bool
    {
        // Touches userStorage → not pure.
        return false;
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\PowerKit;

use Closure;
use KrubiK\Invocation\Result;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\F;
use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Filters\Core\Context\ExtraInjects;

class DpChainerFilter extends Filter
{
    /**
     * Context key holding the raw `$update` after a chain resolves a primary value.
     * Guards can read `$context[RAW_UPDATE_CONTEXT_KEY]` to access the original payload.
    */
    public const RAW_UPDATE_CONTEXT_KEY = '_raw_update';

    private function __construct(
        private readonly FilterAdaptor $chain,
        private readonly FilterAdaptor $next,
    ) {}

    public static function make(
        FilterAdaptor $chain,
        FilterAdaptor $next,
    ) {
        return new self($chain, $next);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        // ── 1. Evaluate chain — must pass (short-circuit on reject)
        if ($this->chain->isTerminated()) {
            // Terminated chain: __invoke runs predicate → bool
            $chainResult = ($this->chain)($update, $context);

            if ($chainResult === false) {
                return $this->next->important()
                    ? ($this->next)($update, $context)
                    : false;
            }

            $resolvedValue = $this->chain->resolve($update, $context);
        } else {
            // Non-terminated: resolve gives value directly (1× resolve)
            $resolvedValue = $this->chain->resolve($update, $context);

            if ($resolvedValue === null || $resolvedValue === false || $resolvedValue === '') {
                return $this->next->important()
                    ? ($this->next)($update, $context)
                    : false;
            }

            $chainResult = $resolvedValue;
        }

        // ── 2. Merge chain injects (if array)
        if (\is_array($chainResult) && $chainResult !== []) {
            $context[ExtraInjects::CONTEXT_KEY] = \array_replace(
                $context[ExtraInjects::CONTEXT_KEY] ?? [],
                $chainResult,
            );
        }

        // ── 3. Preserve raw update for guards that need the original payload
        $context[static::RAW_UPDATE_CONTEXT_KEY] = $update;

        // ── 4. Delegate to next with resolved value as primary subject
        return ($this->next)($resolvedValue, $context);
    }

    public function isPure(): bool
    {
        return $this->chain->isPure() && $this->next->isPure();
    }

    public function important(): bool
    {
        // Propagate from next (TryFilter::CaptureIntoContext) AND chain
        // (impure MagicFilter must run its side effects even when siblings reject).
        return $this->next->important() || $this->chain->important();
    }
}

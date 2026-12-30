<?php

declare(strict_types=1);

namespace KrubiK\Filters\Base;

use KrubiK\Invocation\Result;

interface FilterAdaptor
{
    /**
     * Evaluate the filter against the incoming update and accumulated ExtraInjects.
     *
     * Can return:
     * - `bool`: `true` to pass (preserving upstream ExtraInjects), `false` to reject.
     * - `array<string, mixed>`: passes the gate AND merges these keys into downstream ExtraInjects.
     * - `Result<T, E>`: First-Class Monad (`Result::ok(...)` passes & merges payload/injects; `Result::err(...)` rejects or triggers Fallible recovery).
     *
     * @param mixed                $update
     * @param array<string, mixed> $context
     * @return bool|array<string, mixed>|Result<mixed, mixed>
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|self;

    public function isPure(): bool;
    public function important(): bool;
}

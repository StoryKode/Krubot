<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Uncatchable control-flow signal for `FalliblePolicy::PanicAbort`.
 * Short-circuits both nested `BranchFilter` and `TitanTurbine::runTitanFiltersOn()`.
*/
final class FalliblePanicException extends RuntimeException
{
    public function __construct(
        string $message = 'TitanFilter Pipeline panicked during fallible execution.',
        public readonly mixed $errorPayload = null,
        public readonly ?string $filterName = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

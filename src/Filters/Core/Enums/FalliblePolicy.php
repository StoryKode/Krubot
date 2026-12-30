<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Enums;

use Throwable;

// use KrubiK\Invocation\Result;

/**
 * Defines how the Krubot TitanFilters engine reacts when a fallible filter/mapper
 * throws an Throwable or returns Result::err().
*/
enum FalliblePolicy: string
{
    /**
     * Converts any exception or Result::err() into a standard `false` filter rejection.
     * The current route/branch silently fails and the router tries the next candidate.
    */
    case RejectSilently = 'reject_silently';

    /**
     * Rejects the route (`false`), automatic logging/reporting via callback or error hook,
     * while keeping the dispatch loop alive for subsequent branches.
    */
    case RejectAndReport = 'reject_and_report';

    /**
     * Passes the filter gate (`true` / array) even on failure, injecting the captured
     * `Result` or `Throwable` into `ExtraInjects` so the target Handler or `important()`
     * downstream filter can inspect the error directly via DI!
    */
    case CaptureIntoContext = 'capture_into_context';

    /**
     * Immediately aborts the entire route/branch evaluation by throwing a `FalliblePanicException`
     * (dptree Panic / Hard Short-Circuit), bypassing remaining filters and branches.
    */
    case PanicAbort = 'panic_abort';


    public const DEFAULT_RESULT_KEY   = 'fallible_result';
    public const DEFAULT_ERROR_KEY    = 'fallible_error';
    public const DEFAULT_RETRIED_KEY  = 'fallible_retried';
}

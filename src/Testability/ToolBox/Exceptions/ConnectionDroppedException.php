<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Thrown on simulated network drops. */
class ConnectionDroppedException extends RuntimeException
{
}

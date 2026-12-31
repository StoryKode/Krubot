<?php
declare(strict_types=1);

namespace Krubot\Tests\Materials;

use Closure;

final class BareMiddleware
{
    public function handle($bot, Closure $next): mixed
    {
        // Structural no-op that proves middleware runs
        return $next($bot);
    }
}

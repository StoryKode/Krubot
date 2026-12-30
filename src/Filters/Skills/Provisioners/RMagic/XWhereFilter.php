<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\RMagic;

use Closure;
use KrubiK\Invocation\Result;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

class XWhereFilter extends Filter
{
    private readonly Closure $fn;

    private function __construct(callable $fn)
    {
        $this->fn = Closure::fromCallable($fn);
    }

    public static function make(callable $fn) {
        return new self($fn);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        return (bool) ($this->fn)($update, $context);
    }
}

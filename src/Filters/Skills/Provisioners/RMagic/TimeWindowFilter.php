<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\RMagic;

use KrubiK\Filters\Base\{Filter, FilterAdaptor};
use KrubiK\Invocation\Result;

class TimeWindowFilter extends Filter
{
    private function __construct(
        private readonly float $from = 0.0,
        private readonly float $to = INF,
    ) {}

    public static function make(float $from = 0.0, float $to = INF) {
        return new self($from, $to);
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $now = microtime(true);
        return $now >= $this->from && $now <= $this->to;
    }

    public function isPure(): bool { return false; }
}

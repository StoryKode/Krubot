<?php
declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Filters;

use KrubiK\Filters\Base\Filter;
use KrubiK\Invocation\Result;

class ProbeFilter extends Filter
{
    public int $calls = 0;

    private function __construct(
        private readonly mixed $result,
        private readonly bool $pure
    ) {}

    public static function make(
        mixed $result,
        bool $pure = true,
    ) {
        return new self($result, $pure);
    }

    public function __invoke(mixed $update, array $context = []): bool|Result|array
    {
        ++$this->calls;
        return is_callable($this->result)
            ? ($this->result)($update, $context)
            : $this->result;
    }

    public function isPure(): bool
    {
        return $this->pure;
    }
}

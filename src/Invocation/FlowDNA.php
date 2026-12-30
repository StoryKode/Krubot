<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

interface FlowDNA
{
    public static function convert(string|self $value): self;
    public static function tryConvert(string|self $value): ?self;
    public function label(): string;
    public function toStr(): string;
}

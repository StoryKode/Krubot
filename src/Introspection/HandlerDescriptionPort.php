<?php

declare(strict_types=1);

namespace KrubiK\Introspection;

use Stringable;

/**
 * Contract for any custom filter/handler description object in Krubot TitanFilters.
 */
interface HandlerDescriptionPort extends Stringable
{
    /**
     * Get the human-readable label of the filter node.
    */
    public function label(): string;

    /**
     * Get the structural node kind (e.g., 'filter', 'map', 'filter_map', 'inspect', 'from_fn', 'and', 'or', 'branch', 'try').
    */
    public function dna(): string;

    /**
     * Optional metadata tags for telemetry and Mermaid rendering.
     *
     * @return array<string, mixed>
    */
    public function meta(): array;
}

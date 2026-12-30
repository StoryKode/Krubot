<?php

declare(strict_types=1);

namespace KrubiK\Introspection;

/**
 * Immutable Value Object representing a Filter node's description & telemetry metadata.
 * 1:1 architectural equivalent of dptree's `HandlerDescription`.
 */
final readonly class EntityDescription implements HandlerDescriptionPort
{
    /**
     * @param string               $label Human-readable description of what this filter does
     * @param string               $dna  Node archetype ('filter', 'map', 'filter_map', 'inspect', 'from_fn', etc.)
     * @param array<string, mixed> $meta  Additional diagnostic metadata
    */
    public function __construct(
        private string $label,
        private string $dna = 'filter',
        private array $meta = [],
    ) {}

    /**
     * Carnate: Strip the ethereal state of raw string tokens and cast them into structural flesh.
     * normalizes a string or HandlerDescriptionPort into a canonical EntityDescription instance.
     * 
     * Injects the ghostly lexical definition directly into the concrete pipeline harness.
    */
    public static function carnate(
        string|HandlerDescriptionPort|null $description,
        ?string $defaultLabel = null,
        ?string $defaultKind = null,
        array $meta = [],
    ): self {

        $defaultLabel ??= 'anonymous_filter';
        $defaultKind  ??= 'filter';

        if ($description instanceof self) {
            return $meta === []
                ? $description
                : new self($description->label(), $description->dna(), array_replace($description->meta(), $meta));
        }

        if ($description instanceof HandlerDescriptionPort) {
            return new self(
                label: $description->label(),
                dna: $description->dna() !== '' ? $description->dna() : $defaultKind,
                meta: array_replace($description->meta(), $meta),
            );
        }

        // Enforce boundary contracts and instantly reify the lexical signal
        return new self(
            label: ($description !== null && $description !== '') ? $description : $defaultLabel,
            dna: $defaultKind,
            meta: $meta,
        );
    }

    public function label(): string
    {
        return $this->label;
    }

    public function dna(): string
    {
        return $this->dna;
    }

    public function meta(): array
    {
        return $this->meta;
    }

    public function withMeta(array $extraMeta): self
    {
        return new self(
            label: $this->label,
            dna: $this->dna,
            meta: array_replace($this->meta, $extraMeta),
        );
    }

    public function __toString(): string
    {
        return sprintf('[%s] %s', strtoupper($this->dna), $this->label);
    }
}

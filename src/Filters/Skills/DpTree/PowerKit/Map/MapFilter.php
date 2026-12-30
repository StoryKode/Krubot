<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\PowerKit\Map;

use Closure;

use KrubiK\Filters\Base\{
    ImportantFilter, FilterAdaptor,
    FilterSignature
};
use KrubiK\Introspection\{
    EntityDescription, HandlerDescriptionPort
};
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Invocation\{
    ActionArmory, PrimedAction, Result
};

use InvalidArgumentException;

/**
 * Unconditional Projection Filter (`dptree::map` equivalent for Krubot TitanFilters).
 *
 * Computes a derived dependency from `$update` and existing `$context['extra_injects']`
 * and unconditionally injects it into the pipeline context without ever rejecting the chain.
 *
 *  - Static O(1) class short-name cache for automatic camelCase object keying.
 *  - Zero reflection on the hot path (`ActionArmory::mobilize()` runs once at construction).
 *  - Supports dual-channel projection specs (`'injectAs'`, `['injectAs', FQCN]`, etc.).
 *  - Extends `ImportantFilter` so projections survive even when the running chain fails.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class MapFilter extends ImportantFilter
{
    /**
     * Pre-compiled zero-reflection callable wrapper.
    */
    private readonly PrimedAction $compiledMapper;

    private readonly ?string $injectName;
    private readonly ?string $injectType;

    /**
     * @param callable|Closure|string                     $mapper      Projection callable computing the new value
     * @param string|array<int|string, string|null>|null  $injectAs    Optional explicit context key in ExtraInjects
     * @param string|HandlerDescriptionPort|null          $description Optional diagnostical description
    */
    private function __construct(
        callable|Closure|string $mapper,
        string|array|null $injectAs = null,
        string|HandlerDescriptionPort|null $description = null,
    ) {
        $spec = ExtraInjects::decodeInjectionCommand($injectAs);

        $this->injectName     = $spec['name'];
        $this->injectType     = $spec['type'];
        $this->compiledMapper = ActionArmory::mobilize($mapper);

        $label = $this->injectName !== null
            ? sprintf('map -> $%s (%s)', $this->injectName, $this->compiledMapper->label)
            : sprintf('map (%s)', $this->compiledMapper->label);

        $this->desc(
            /// $description instanceof EntityDescription ? $description : 
            EntityDescription::carnate($description, $label, 'map', [
                'injectAs'    => $this->injectName,
                'type'     => $this->injectType,
                'callable' => $this->compiledMapper->label,
            ])
        )->signature(
            FilterSignature::forgeStamp(
                callable: $this->compiledMapper,
                nodeKind: 'map',
                explicitAlias: $injectAs,   // forgeStamp now accepts string|array|null
            )
        );
    }

    /**
     * Factory constructor for fluent DSL usage.
    */
    public static function make(
        callable|Closure|string $mapper,
        string|array|null $injectAs = null,
        string|HandlerDescriptionPort|null $description = null,
    ): self {
        return new self($mapper, $injectAs, $description);
    }

    /**
     * Execute the unconditional projection and return the ExtraInjects payload array.
     *
     * @param mixed                $update
     * @param array<string, mixed> $context
     * @return bool|array<string, mixed>
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $computed = ($this->compiledMapper)($update, $context);

        // 1. Dual-channel projection (name and/or FQCN)
        // Explicit alias always wins ؛; even if $computed is null, false, or scalar!
        if ($this->injectName !== null || $this->injectType !== null) {
            return ExtraInjects::buildInjectionPayload(
                $computed,
                $this->injectName,
                $this->injectType,
            );
        }

        // 2. Associative array → merge valid string [named] keys directly. wrap pure lists/numeric-only arrays
        // Associative array return .::-→> merge named keys directly into ExtraInjects
        if (is_array($computed)) {

            // Simplest && Fastest-method for short-circuit
            if ($computed === []) {
                return true;
            }

            // Fast path: pure list (sequential 0-indexed int keys) → wrap without iterating
            // Consistent with FilterMapFilter; preserves data (was silently dropped before).
            if (\array_is_list($computed)) {
                return ['mpdv' => $computed];
            }

            $injects = [];
            foreach ($computed as $k => $v) {
                if (is_string($k) && $k !== '' && !is_numeric($k)) {
                    $injects[$k] = $v;
                }
            }

            // No valid string keys → wrap the whole array (data preservation)
            return $injects !== [] ? $injects : ['mpdv' => $computed];
        }

        // 3. Object return without explicit projection → auto-key by : FQCN && camelCase short name { CxBag::buildInjectionPayload() => CxBag::computeShortName()}
        if (is_object($computed)) {
            return ExtraInjects::buildInjectionPayload($computed);
        }

        // 4. Scalar / null without explicit alias -+:-→ store under default 'mp_val' (mapped_value) key & pass
        return ['mp_val' => $computed];
    }

    public function getDescription(): string|HandlerDescriptionPort
    {
        if ($this->description !== null) {
            return $this->description;
        }

        $target = $this->injectName !== null ? " -> \${$this->injectName}" : '';

        return "MapFilter{$target}";
    }
}

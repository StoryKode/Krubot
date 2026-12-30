<?php

declare(strict_types=1);

namespace KrubiK\Filters\Base;

use Closure;
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\{
    MapFilter, FilterMapFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\InspectFilter;
use KrubiK\Filters\Core\Context\ExtraInjects;

use KrubiK\Filters\Skills\DpTree\DeepGaze\{
    FilterTypeChecker, MermaidExporter
};

use KrubiK\Filters\Base\FilterSignature;
use KrubiK\Introspection\EntityDescription;
use KrubiK\Introspection\HandlerDescriptionPort;

use function KrubiK\Filters\{
    f_gen, f_and, f_or, f_not
};

use KrubiK\Invocation\Result;

/**
 * Canonical Abstract Base Class for all Krubot TitanFilters (RC.9+ dptree-Powered Edition).
 *
 * Provides full fluent combinator chaining (`and`, `or`, `not`, `then`, `chain`),
 * `dptree` projection & inspection primitives (`map`, `filter_map`, `inspect`, `from_fn`),
 * descriptive metadata (`*_with_description`), static dependency verification (`type_check`),
 * and live AST Mermaid flowchart generation (`toMermaidDiagram`).
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
abstract class Filter implements FilterAdaptor
{
    private ?EntityDescription $description = null;

    private ?FilterSignature $signature = null;

    /** @var string|null Lazily computed string cache — invalidated when metadata changes. */
    private ?string $stringCache = null;

    // =========================================================================
    // EXPERIMENTAL FLAG — krubot.filters.experimental_always_run_importants
    // =========================================================================
    //
    // When false (default): ImportantFilter behavior is DISABLED.
    //   And/Or/Invert combinators use pure short-circuit semantics.
    //   Zero overhead — `important()` scans are skipped entirely at construction.
    //
    // When true: Important-aware behavior is ENABLED.
    //   Combinators run important siblings even after the outer result is
    //   decided, so their side effects / injects still reach downstream.
    //
    // Config path: config('krubot.filters.experimental_always_run_importants')
    // =========================================================================

    /** @var bool|null Cached flag — null means not yet read. */
    private static ?bool $alwaysRunImportants = null;

    /**
     * Evaluate the filter against the incoming update and current dispatcher context.
     *
     * @param mixed                $update
     * @param array<string, mixed> $context
     * @return bool|array<string, mixed>
    */
    abstract public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor;

    public function isPure(): bool
    {
        return true;
    }

    public function important(): bool
    {
        return false;
    }

    // =========================================================================
    // 1. INTROSPECTION, DESCRIPTION & SIGNATURE METADATA
    // =========================================================================

    /**
     * Return child filters for composite AST nodes (`AndFilter`, `OrFilter`, `InvertFilter`, `BranchFilter`).
     * Leaf filters return an empty array.
     *
     * @return list<FilterAdaptor>
    */
    public function children(): array
    {

        if(property_exists(static::class, 'filters') && is_array($this->filters))
            return array_values($this->filters);

        return [];
    }

    /**
     * Attach or override the human-readable description for this Filter node.
     *
     * @return $this
    */
    public function desc(
        string|HandlerDescriptionPort|null $description = null,
        ?string $kind = null,
        ?array $meta = [],
    ): EntityDescription|static {

        if(func_num_args() === 0) {
            // Get the EntityDescription of this node (lazily initialized if not explicitly set).
            return $this->description ??= new EntityDescription(
                label: $this->inferShortClassName(),
                dna:   $this->inferDefaultKind(),
            );
        }

        $currentKind = $kind ?? ($this->description?->dna() ?? $this->inferDefaultKind());
        $this->description = EntityDescription::carnate(
            description: $description,
            defaultLabel: static::class,
            defaultKind: $currentKind,
            meta: $meta,
        );

        $this->stringCache = null;   // ← NEW: invalidate string cache
        return $this;
    }

    /**
     * Get or Attach a static dependency signature of this node.
     *
     * @return self|FilterSignature
    */
    public function signature(?FilterSignature $signature = null): static|FilterSignature
    {
        if(func_num_args() === 0 || $signature === null)
        {
            return $this->signature ??= new FilterSignature(
                requiredTypes: [],
                providedTypes: [],
                nodeKind: $this->inferDefaultKind(),
                isAsync: false,
            );
        }

        $this->signature = $signature;
        return $this;
    }

    /**
     * Create a Filter that unconditionally passes (`true`).
    */
    public static function defaultTrue(): self
    {
        $node = new class extends Filter implements FilterAdaptor {
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                return true;
            }
        };

        return $node->desc('defaultTrue (pass)', 'filter');
    }

    /**
     * Create a Filter that unconditionally passes (`fale`).
    */
    public static function alwaysFail(): self
    {
        $node = new class extends Filter implements FilterAdaptor {
            public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
            {
                return false;
            }
        };

        return $node->desc('alwaysFail (block)', 'filter');
    }


    /**
     * Read the experimental flag (cached).
     * Safe in Octane: config is boot-time; a single read survives the worker.
     */
    public static function alwaysRunImportants(): bool
    {
        return self::$alwaysRunImportants ??= \function_exists('config')
            ? (bool) \config(
                'krubot.filters.experimental_always_run_importants',
                false
            )
            : false;
    }

    /**
     * Programmatic override (tests / env-specific tuning).
     * Pass `null` to fall back to config on next read.
     */
    public static function setAlwaysRunImportants(?bool $enabled): void
    {
        self::$alwaysRunImportants = $enabled;
    }

    /**
     * Flush the cached flag — Octane worker restart / test teardown.
     */
    public static function flushAlwaysRunImportants(): void
    {
        self::$alwaysRunImportants = null;
    }

    // =========================================================================
    // INTERNAL HELPERS
    // =========================================================================

    private function inferShortClassName(): string
    {
        $fqcn = static::class;
        $pos  = strrpos($fqcn, '\\');

        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }

    private function inferDefaultKind(): string
    {
        $short = strtolower($this->inferShortClassName());

        return match (true) {
            str_contains($short, 'andfilter')          => 'and',
            str_contains($short, 'orfilter')           => 'or',
            str_contains($short, 'invertfilter')       => 'not',
            str_contains($short, 'branch')             => 'branch',
            str_contains($short, 'tryfiltermapfilter') => 'try_filter_map',
            str_contains($short, 'tryfilter')          => 'try',
            str_contains($short, 'filtermap')          => 'filter_map',
            str_contains($short, 'mapfilter')          => 'map',
            str_contains($short, 'inspect')            => 'inspect',
            default                                    => 'filter',
        };
    }

    // =========================================================================
    // STRINGIFICATION — Context-Free Human-Readable Representation
    // =========================================================================

    /**
     * Context-free string representation of this filter node.
     *
     * Guarantees:
     *   • Never throws (guarded by Throwable catch)
     *   • Never invokes __invoke() — safe for logging even in error paths
     *   • Recursive for composite nodes, with a depth guard (max 32)
     *   • Uses explicitly-set description label when available
     *   • Memoized — repeated calls are O(1)
     *
     * Format:
     *   Leaf node:      ClassName  |  "description label" (when desc() was called)
     *   Composite node: kind(child1, child2, …)  — e.g. "and(a, b, c)"
     *
     * @return string
     */
    public function __toString(): string
    {
        if ($this->stringCache !== null) {
            return $this->stringCache;
        }

        try {
            return $this->stringCache = $this->renderAsString(0);
        } catch (\Throwable) {
            // __toString() must never throw — fall back to the class name.
            return $this->stringCache = '<' . $this->inferShortClassName() . '>';
        }
    }

    /**
     * Recursive renderer — internal to __toString().
     *
     * @param int $depth Current nesting level (guards against pathological trees).
     */
    private function renderAsString(int $depth): string
    {
        if ($depth > 32) {
            return '…';
        }

        $children = $this->children();

        // ── Leaf node ──────────────────────────────────────────────────────
        if ($children === []) {
            $label = $this->descriptionLabel();
            return $label !== null && $label !== $this->inferShortClassName()
                ? $label
                : $this->inferShortClassName();
        }

        // ── Composite node ─────────────────────────────────────────────────
        $kind = $this->description?->dna() ?? $this->inferDefaultKind();

        $parts = [];
        foreach ($children as $child) {
            if ($child instanceof self) {
                $parts[] = $child->renderAsString($depth + 1);
            } elseif (is_string($child)) {
                $parts[] = $child;
            } else {
                try {
                    $s = (string) $child;
                    $parts[] = $s !== '' ? $s : get_debug_type($child);
                } catch (\Throwable) {
                    $parts[] = get_debug_type($child);
                }
            }
        }

        return sprintf('%s(%s)', $kind, implode(', ', $parts));
    }

    /**
     * Extract a human-readable label from the attached EntityDescription, if any.
     *
     * Defensive — tries multiple getter conventions because EntityDescription's
     * exact API is decoupled from this class. Never throws.
     */
    private function descriptionLabel(): ?string
    {
        if ($this->description === null) {
            return null;
        }

        // Try common getter conventions on EntityDescription.
        foreach (['label', 'getLabel', 'title', 'getTitle'] as $method) {
            if (method_exists($this->description, $method)) {
                try {
                    $v = $this->description->{$method}();
                    if (is_string($v) && $v !== '') {
                        return $v;
                    }
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        // Fall back to __toString on EntityDescription itself.
        if (method_exists($this->description, '__toString')) {
            try {
                $s = (string) $this->description;
                if ($s !== '') return $s;
            } catch (\Throwable) {}
        }

        return null;
    }

    /**
     * ── Chainable combinators on the base class ──────────────────────
     *
     * Historically these lived only on MagicFilter. But f_gen() can legally
     * return other FilterAdaptor implementations (anonymous defaultTrue(),
     * CallableFilter, TitanFilter::entangle(...), …). Users naturally chain
     * ->or()/->and()/->not() on ANY filter; those calls must not explode.
     *
     * MagicFilter still overrides these with its richer semantics
     * (no-op on empty root, MeltMode-aware composition, …).
    */

    public function and(mixed ...$filters): AndFilter|static
    {
        if ($filters === []) {
            return $this;
        }
        return f_and($this, ...$filters);
    }

    public function or(mixed ...$filters): OrFilter|static
    {
        if ($filters === []) {
            return $this;
        }
        return f_or($this, ...$filters);
    }

    public function not(mixed ...$args): InvertFilter
    {
        if ($args !== []) {
            return f_not(...$args);
        }
        return f_not($this);
    }

    /********
     * ── Chainable combinators on the base class ──────────────────────
     *
     * We deliberately use __call (not concrete methods) so that:
     *   • InvertFilter can keep its own `public static function and()/or()`
     *     factories without violating PHP's LSP rule
     *     ("cannot make non-static parent method static in child").
     *   • MagicFilter's richer, MeltMode-aware concrete and()/or()/not()
     *     overrides continue to take precedence — __call only fires for
     *     method names that are genuinely undefined on the concrete class.
     *
     * Net effect: ANY FilterAdaptor can be chained with ->and()/->or()/->not()
     * regardless of which concrete class it happens to be.
    * /
    public function __call(string $name, array $args): mixed
    {
        switch ($name) {
            case 'and':
            case '_and':
                return $args === [] ? $this : f_and($this, ...$args);

            case 'or':
            case '_or':
                return $args === [] ? $this : f_or($this, ...$args);

            case 'not':
            case '_not':
                return $args === [] ? f_not($this) : f_not(...$args);
        }

        throw new \BadMethodCallException(
            sprintf('Call to undefined method %s::%s()', static::class, $name)
        );
    }
    ********/

}

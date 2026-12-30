<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Routing;

use WeakMap;
use SplFixedArray;

use KrubiK\Krubot;
use KrubiK\Routing\{
    Route, RouteMeta
};
use KrubiK\Filters\Base\FilterAdaptor;
// use KrubiK\Filters\Core\Routing\ResultsToRoute;

use KrubiK\Filters\Builtin\Logic\{
    AndFilter,
    OrFilter,
    InvertFilter,
    BranchFilter
};
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;

/**
 * Class GhostRouter - Filter'z RouteAST Extractor
 *
 * The invisible architect of the Krubot route subsystem. 
 * Synthesizes AST into operational routes at integration-time.
 * Static, Stateless, and Zero-Allocation.
 *
 * Google-Grade Static AST Analyzer & Route Synthesizer for Krubot TitanFilters.
 * 
 * --- Traverses a compiled TitanFilter AST (including nested AND, OR, Branch, and Fallible nodes)
 * and extracts the minimal, sound set of `RouteMeta` descriptors for EpicEngine registration. ---
 *
 * Traverses compiled filter trees in O(N) time (with DAG memoization via spl_object_id)
 * to deterministically synthesize bounded RouteMeta descriptors at boot/integration time:
 *
 * - Zero-allocation root conjunction evaluation (avoids temporary AndFilter instantiation).
 * - Native support for TitanTurbine compiled method packets (`['nodes' => ...]`).
 * - Soundness-preserving disjunction (OR) & conditional (Branch) analysis: any unbounded
 *   execution path safely degrades to the fallback update-type bucket to guarantee zero false-negatives.
 * - Multi-stage conjunction narrowing, pattern coalescing, and deterministic O(1) hash deduplication.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class GhostRouter
{
    // Use WeakMap to associate metadata with filter instances to allow GC to reclaim memory.
    private static array $dagMemo = [];

    public const IndexLimit = 63;

    public const SynthesisCacheLimit = 2048;

    /**
     * Recursively inspect a single AST node with O(1) DAG object-id memoization.
     *
     * Semantics of return value:
     * - Non-empty `list<RouteMeta>`: The node is strictly BOUNDED by these route anchors.
     * - Returning `[]` (empty array) means the node is UNBOUNDED with respect to specific
     *   text/command/regex routes (cannot be safely restricted to specific route buckets
     *     i.e., it can match general updates if its runtime predicate passes).
     *
     * @param  FilterAdaptor               $node
     * @param  array<int, list<RouteMeta>>   $memo
     * @return list<RouteMeta>
    */
    private static function inspectNode(FilterAdaptor $node, array &$memo): array
    {
        $objId = \spl_object_id($node);
        if (\array_key_exists($objId, $memo)) {
            return $memo[$objId];
        }

        // ── 1) Logical Invert (NOT) ──────────────────────────────────────────────
        // Negating any filter (even a ResultsToRoute atom like `NOT /start`) matches
        // the complement set of updates, which is inherently unbounded at the router level.
        if ($node instanceof InvertFilter) {
            return $memo[$objId] = [];
        }

        // ── 2) Logical Conjunction (AND) ─────────────────────────────────────────
        // In an AND chain, ANY bounded child restricts the valid incoming update space.
        if ($node instanceof AndFilter) {
            return $memo[$objId] = self::inspectConjunctionList($node->children(), $memo);
        }

        // ── 3) Logical Disjunction (OR) ──────────────────────────────────────────
        // Soundness Law: Every single branch of an OR filter MUST be bounded.
        // Example: `F::or(F::command('/start'), F::isAdmin())` -> `isAdmin` is unbounded (`[]`),
        // so the union is unbounded (`[]`). Narrowing to `/start` alone would drop non-/start admin messages!
        if ($node instanceof OrFilter) {
            $branches = $node->children();
            if ($branches === []) {
                return $memo[$objId] = [];
            }

            $union = [];
            foreach ($branches as $branch) {
                if (!$branch instanceof FilterAdaptor) {
                    continue;
                }

                $branchRoutes = self::inspectNode($branch, $memo);
                if ($branchRoutes === []) {
                    // Immediate short-circuit: one unbounded branch makes the entire OR unbounded
                    return $memo[$objId] = [];
                }

                foreach ($branchRoutes as $routeMeta) {
                    $union[] = $routeMeta;
                }
            }

            return $memo[$objId] = $union;
        }

        // ── 4) Conditional Flow (BranchFilter: condition ? then : otherwise) ────
        if ($node instanceof BranchFilter) {
            $otherwise = $node->getOtherwise();

            // Case A: Guarded Then (`if (condition) then`) without `otherwise` branch
            // Semantically equivalent to `condition AND then`.
            if ($otherwise === null) {
                $combined = [];
                foreach (self::inspectNode($node->getCondition(), $memo) as $r) {
                    $combined[] = $r;
                }
                foreach (self::inspectNode($node->getThen(), $memo) as $r) {
                    $combined[] = $r;
                }

                return $memo[$objId] = self::narrowConjunctionRoutes($combined);
            }

            // Case B: Full Ternary (`condition ? then : otherwise`)
            // Semantically equivalent to `(condition AND then) OR (NOT(condition) AND otherwise)`.
            // Since `NOT(condition)` is always unbounded, the second path's boundedness relies entirely on `otherwise`.
            $thenPath = [];
            foreach (self::inspectNode($node->getCondition(), $memo) as $r) {
                $thenPath[] = $r;
            }
            foreach (self::inspectNode($node->getThen(), $memo) as $r) {
                $thenPath[] = $r;
            }
            $thenBounded = self::narrowConjunctionRoutes($thenPath);

            if ($thenBounded === []) {
                return $memo[$objId] = [];
            }

            $elseBounded = self::inspectNode($otherwise, $memo);
            if ($elseBounded === []) {
                return $memo[$objId] = [];
            }

            foreach ($elseBounded as $r) {
                $thenBounded[] = $r;
            }

            return $memo[$objId] = $thenBounded;
        }

        // ── 5) Resilient / Decorator Wrapper Unwrapping (TryFilter & Custom Wrappers) ──
        if ($node instanceof TryFilter) {
            return $memo[$objId] = self::inspectNode($node->getInnerFilter(), $memo);
        }

        // Forward-compatible support for any custom wrapper filter exposing `getInnerFilter()`
        if (\method_exists($node, 'getInnerFilter')) {
            $inner = $node->getInnerFilter();
            if ($inner instanceof FilterAdaptor && $inner !== $node) {
                return $memo[$objId] = self::inspectNode($inner, $memo);
            }
        }

        // ── 6) Route-Producing Atom (ResultsToRoute) ─────────────────────────────
        // Checked after composite/decorator nodes so wrappers implementing ResultsToRoute
        // or delegating to inner nodes follow structural rules first.
        if ($node instanceof ResultsToRoute) {
            $extracted = [];
            foreach ($node->extractRoutes() as $meta) {
                if ($meta instanceof RouteMeta && $meta->patterns !== []) {
                    $extracted[] = $meta;
                }
            }

            return $memo[$objId] = $extracted;
        }

        // Pure runtime guard (e.g., IsAdmin, HasMedia, ClosureFilter, StateFilter) -> Unbounded at router level
        return $memo[$objId] = [];
    }

    /**
     * Evaluate an implicit or explicit conjunction (AND) list of filters without extra object allocations.
     *
     * @param   iterable<mixed>              $children
     * @param  array<int, list<RouteMeta>>  $memo
     * @return list<RouteMeta>
    */
    private static function inspectConjunctionList(iterable $children, array &$memo): array
    {
        $collected = [];

        foreach ($children as $child) {
            if (!$child instanceof FilterAdaptor) {
                continue;
            }

            $childRoutes = self::inspectNode($child, $memo);
            if ($childRoutes !== []) {
                foreach ($childRoutes as $routeMeta) {
                    $collected[] = $routeMeta;
                }
            }
        }

        if ($collected === []) {
            return [];
        }

        return self::narrowConjunctionRoutes($collected);
    }

    /**
     * Narrow conjunction (AND) route anchors by specificity hierarchy.
     *
     * When multiple route descriptors appear inside an AND chain, specific anchors
     * (command, text, regex, button) are preferred over generic update_type descriptors.
     *
     * Specificity Hierarchy:
     *   High-Specificity Anchors (`command`, `text`, `regex`, `button`, `inline_query`, etc.)
     *   strictly dominate generic `update_type` anchors inside an AND expression.
     *   Example: `UpdateType('message') AND Command('/start')` -> narrows strictly to `Command('/start')`.
     *
     * @param  list<RouteMeta>  $routes
     * @return list<RouteMeta>
    */
    private static function narrowConjunctionRoutes(array $routes): array
    {
        if (\count($routes) <= 1) {
            return $routes;
        }

        $specific = [];
        foreach ($routes as $descriptor) {
            if ($descriptor->kind !== RouteMeta::TYPE_UPDATE_TYPE) {
                $specific[] = $descriptor;
            }
        }

        // If at least one specific anchor exists, drop generic update_type anchors;
        // otherwise keep the update_type constraints.
        return $specific !== [] ? $specific : $routes;
    }

    /**
     * Deduplicate RouteMeta descriptors while preserving registration order, and optionally
     * coalesce descriptors sharing the exact same `kind` and `options`.
     *
     * @param  list<RouteMeta>  $descriptors
     * @param  bool             $coalescePatterns
     * @return list<RouteMeta>
    */
    private static function deduplicateAndNormalize(array $descriptors, bool $coalescePatterns): array
    {
        if (\count($descriptors) <= 1) {
            return $descriptors;
        }

        $seenSignatures = [];
        $unique         = [];

        foreach ($descriptors as $descriptor) {
            $sig = self::computeSignature($descriptor);
            if (isset($seenSignatures[$sig])) {
                continue;
            }

            $seenSignatures[$sig] = true;
            $unique[]             = $descriptor;
        }

        if (!$coalescePatterns || \count($unique) <= 1) {
            return $unique;
        }

        // Pattern Coalescing: Merge multiple RouteMeta objects of the same `kind` and `options`
        // into unified pattern arrays to minimize provisioner registration overhead.
        /** @var array<string, RouteMeta> $coalescedMap */
        $coalescedMap = [];

        foreach ($unique as $descriptor) {
            $bucketKey = $descriptor->kind . "\x1F" . RouteMeta::serializeOptions($descriptor->options);

            if (!isset($coalescedMap[$bucketKey])) {
                // Clone or create fresh instance so we never mutate shared AST node metadata in-place
                $coalescedMap[$bucketKey] = RouteMeta::gen(
                    kind: $descriptor->kind,
                    patterns: $descriptor->patterns,
                    options: $descriptor->options,
                );
                continue;
            }

            // Append only unseen patterns into the existing bucket
            $existingPatterns = $coalescedMap[$bucketKey]->patterns;
            foreach ($descriptor->patterns as $pattern) {
                if (!\in_array($pattern, $existingPatterns, true)) {
                    $existingPatterns[] = $pattern;
                }
            }
            $coalescedMap[$bucketKey]->patterns = $existingPatterns;
        }

        return \array_values($coalescedMap);
    }

    /**
     * Compute a fast deterministic signature for a RouteMeta instance.
     *
     * Uses native `RouteMeta::signature()`;
    */
    private static function computeSignature(RouteMeta $descriptor): string
    {
        return (string) $descriptor->signature();
    }

    /**
     * Static configuration cache for zero-overhead feature flag resolution.
    */
    private static ?bool $experimentalRoutingEnabledCache = null;

    /**
     * Determines whether Titan Filter-based route registration is enabled in config.
     * Moved to GhostRouter for strict Separation of Concerns (SoC) and static Ultra-DX access.
    */
    public static function isExperimentalFilterRoutingEnabled(?bool $forceOverride = null): bool
    {
        if ($forceOverride !== null) {
            return self::$experimentalRoutingEnabledCache = $forceOverride;
        }

        if (self::$experimentalRoutingEnabledCache !== null) {
            return self::$experimentalRoutingEnabledCache;
        }

        try {
            if (\function_exists('config')) {
                return self::$experimentalRoutingEnabledCache = (bool) \config(
                    'krubot.filters.experimental_register_routes_via_filters',
                    false
                );
            }
        } catch (\Throwable) {
            // Standalone environment without Laravel config container initialized
        }

        return self::$experimentalRoutingEnabledCache = false;
    }

    /**
     * Extract a deduplicated, normalized list of RouteMeta descriptors from a method's compiled filters.
     *
     * Inspects a flat list of method-level filters (or a compiled Turbine packet)
     * and synthesizes normalized RouteMeta descriptors.
     *
     * Accepts either:
     *   1) A flat list of FilterAdaptor instances: `list<FilterAdaptor>`
     *   2) A TitanTurbine compiled packet: `array{nodes?: list<FilterAdaptor>, ...}`
     *
     * @param  array<int|string, mixed> $filters
     * @param  string|null              $fallbackUpdateType
     * @param  bool                     $coalescePatterns
     * @return list<RouteMeta>
    */
    public static function fetchRouteMetaFromTitanFilters(
        array $filters,
        ?string $fallbackUpdateType = 'any',
        bool $coalescePatterns = true,
    ): array {

        // Self-healing unwrap: accept either raw filter list or a compiled Turbine packet
        // Self-healing extraction: transparently unwrap TitanTurbine hyper-struct if passed directly

        /** @var list<FilterAdaptor> $nodes */
        $nodes = (isset($filters['nodes']) && \is_array($filters['nodes']))
            ? $filters['nodes']
            : $filters;

        if ($nodes === []) {
            return [];
        }

        // Fast static memoization (guarded against unserializable closures)
        $cacheKey = null;
        try {
            // 1. Generate a unique, fast hash for the array structure
            // 'xxh128' is extremely fast and collision-resistant for this purpose in PHP 8.1+
            $cacheKey = \hash('xxh128', \serialize([$nodes, $fallbackUpdateType, $coalescePatterns]));

            // 2. Check the static cache
            if (isset(self::$dagMemo[$cacheKey])) {
                return self::$dagMemo[$cacheKey];
            }
        } catch (\Throwable) {
            // Contains non-serializable live Closure instances; bypass static cache safely
            $cacheKey = null;
        }

        // Local per-extraction DAG memoization table: array<int (spl_object_id), list<RouteMeta>>
        $memo = [];

        // 2. Zero-allocation root evaluation:
        // Single filter -> inspect directly. Multiple filters -> implicit AND conjunction without instantiating AndFilter.
        if (\count($nodes) === 1) {
            $first = \reset($nodes);
            $descriptors = self::inspectNode($first, $memo);
        } else {
            // Multiple filters on a single handler have implicit AND (conjunction) semantics
            // forward $memo by reference so DAG memoization works
            $descriptors = self::inspectConjunctionList($nodes, $memo);
        }

        // 3. Fallback synthesis:
        // If the AST contains only guard/state filters (e.g., IsAdmin, RateLimit, InvertFilter) or an unbounded OR branch,
        // synthesize a safe fallback update_type route so the handler remains reachable in the router.

        // Apply fallback update type ONLY when explicitly requested (non-null & non-empty)
        if ($descriptors === [] && $fallbackUpdateType !== null && $fallbackUpdateType !== '') {
            $descriptors = [
                RouteMeta::gen(
                    kind: RouteMeta::TYPE_UPDATE_TYPE,
                    patterns: [$fallbackUpdateType],
                    options: ['is_fallback' => true],
                ),
            ];
        }

        // 4. Deduplicate and optionally coalesce compatible pattern lists for ultra-fast route registration
        $collectedMetadata = self::deduplicateAndNormalize($descriptors, $coalescePatterns);

        // 5. Cache and return

        if ($cacheKey !== null) {
            // Prevent unbounded memory growth in long-running workers (Octane / Swoole / Daemon)
            if (\count(self::$dagMemo) >= static::SynthesisCacheLimit) {
                // self::$dagMemo = \array_slice(self::$dagMemo, -1*round(static::SynthesisCacheLimit/2), null, true);
                self::$dagMemo = \array_slice(self::$dagMemo, -(static::SynthesisCacheLimit >> 1), null, true);
            }
            self::$dagMemo[$cacheKey] = $collectedMetadata;
        }

        return $collectedMetadata;
    }

    /**
     * Compile a list<FilterAdaptor> into an execution plan array.
     * 
     * Compiles & Builds an execution-optimized complete plan from normalized filters.
     * Uses bitmask-aware node construction for O(1) jump-table execution.
     *
     * Designed for Shared-Hosting Mastery & High-Throughput Daemons:
     *  - Flattens nested lists into a contiguous Zend packed array (`array_values`).
     *  - Pre-calculates `important()` and `isPure()` bitmasks at boot time so the hot loop
     *    performs zero `instanceof` checks and zero virtual method calls for metadata.
     *  - Pre-computes `spl_object_id()` for instant per-update pure-node memoization.
     *
     * @param FilterAdaptor[] $filters
     * @return array{
     *     nodes: list<FilterAdaptor>,
     *     important_mask: int,     Bitmask for filters requiring mandatory execution
     *     pure_mask: int,          Bitmask for filters that are pure functions (no side-effects)
     *     node_ids: list<int>,
     *     count: int,
     *     has_important: bool,
     *     order    : list<int>     Node indexes, important first, declaration order preserved
     *     memo_ids : list<string>  spl_object_id for pure nodes, null for impure ones
     * }
     * @return void
    */
    public static function compilePlan(array $filters): array
    {
        $nodes = $nodeIds = $memoIds = $first = $rest = [];
        $importantMask = $pureMask = $i = 0;

        foreach ($filters as $filter) {
            if (!$filter instanceof FilterAdaptor) {
                continue;
            }

            $id        = \spl_object_id($filter);
            $important = (bool) $filter->important();
            $pure      = \method_exists($filter, 'isPure') && $filter->isPure();

            $nodes[]   = $filter;
            $nodeIds[] = $id;
            $memoIds[] = $pure ? $id : null;

            // Bitwise flag packing (supports up to 64 filters per method in a single CPU register)
            if ($i < self::IndexLimit) {
                $importantMask |= (int) $important << $i;
                $pureMask      |= (int) $pure << $i;
            }

            if ($important) {
                $first[] = $i;
            } else {
                $rest[] = $i;
            }

            ++$i;
        }

        return [
            'nodes'          => $nodes,
            'node_ids'       => $nodeIds,
            'memo_ids'       => $memoIds,
            'order'          => $first === [] ? $rest : [...$first, ...$rest],
            'count'          => $i,
            'important_mask' => $importantMask, // Bitmask for filters requiring mandatory execution
            'pure_mask'      => $pureMask,       // Bitmask for filters that are pure functions (no side-effects)
            'has_important'  => $first !== [],
        ];
    }

    /**
     * Attach the router-preverified mask and precompute the shorter schedule
     * used when the route was matched by the native index.
    */
    public static function sealPreverification(array $plan, array $mask): array
    {
        $plan['router_preverified_mask'] = $mask;
        unset($plan['native_order']);

        if (isset($plan['order']) && self::hasActiveMask($mask)) {
            $native = [];
            foreach ($plan['order'] as $i) {
                if (!self::isNodeBitSet($mask, $i)) {
                    $native[] = $i;
                }
            }
            $plan['native_order'] = $native;
        }

        return $plan;
    }

    /**
     * Computes the universal preverified bitmask across ALL synthesized RouteMeta descriptors of a handler.
     *
     * Why this works everywhere (Single-Branch AND Multi-Branch):
     * - For a single descriptor, it returns its exact preverified mask directly.
     * - For multiple descriptors (e.g., DNF OR-branches), any top-level conjunction filter node
     *   that is exact-verified across ALL branches (Bitwise Intersection) is 100% guaranteed
     *   to be satisfied regardless of which synthesized route triggered the handler!
     *
     * @param  array<int, array<string, mixed>>                        $nodes
     * @param  list<RouteMeta>                                         $descriptors
     * @return array{primary: int, overflow: \SplFixedArray<int>|null}
    */
    public static function computePlanPreverifiedMask(array $nodes, array $descriptors): array
    {
        if ($nodes === [] || $descriptors === []) {
            return ['primary' => 0, 'overflow' => null];
        }

        // Fast-path: Single RouteMeta descriptor (covers 95%+ of handlers, even if it registers multiple patterns)
        if (\count($descriptors) === 1) {
            return self::computeExactRouterPreverifiedMask($nodes, $descriptors[0]);
        }

        // Multi-branch intersection: retain bits that are guaranteed across EVERY branch
        $accumulated = null;

        foreach ($descriptors as $descriptor) {
            $branchMask = self::computeExactRouterPreverifiedMask($nodes, $descriptor);

            // If any branch has zero exact guarantees, the intersection is immediately zero
            if ($branchMask['primary'] === 0 && $branchMask['overflow'] === null) {
                return ['primary' => 0, 'overflow' => null];
            }

            if ($accumulated === null) {
                $accumulated = $branchMask;
                continue;
            }

            $accumulated['primary'] &= $branchMask['primary'];

            if ($accumulated['overflow'] !== null && $branchMask['overflow'] !== null) {
                $chunkCount = $accumulated['overflow']->getSize();
                $hasAnyOverflowBit = false;
                for ($c = 0; $c < $chunkCount; ++$c) {
                    $intersected = ($accumulated['overflow'][$c] & $branchMask['overflow'][$c]);
                    $accumulated['overflow'][$c] = $intersected;
                    if ($intersected !== 0) {
                        $hasAnyOverflowBit = true;
                    }
                }
                if (!$hasAnyOverflowBit) {
                    $accumulated['overflow'] = null;
                }
            } else {
                $accumulated['overflow'] = null;
            }

            if ($accumulated['primary'] === 0 && $accumulated['overflow'] === null) {
                return ['primary' => 0, 'overflow' => null];
            }
        }

        return $accumulated ?? ['primary' => 0, 'overflow' => null];
    }

    /**
     * Computes a 64-bit arbitrary-width bit-packed mask of top-level conjunction filter nodes
     * whose conditions are 100% mathematically satisfied by the native Router's primary dispatch index.
     *
     * Extends beyond the static::IndexLimit-bit threshold { support index >= static::IndexLimit } to maintain lossless routing without `Reflection`
     * Utilizing high-performance bit-chunking & SplFixedArray (primary + overflow), achieving true C-level array performance.
     *
     * @param  array<int, array<string, mixed>>                        $nodes
     * @param  RouteMeta                                               $descriptor
     * @return array{primary: int, overflow: \SplFixedArray<int>|null}
    */
    public static function computeExactRouterPreverifiedMask(array $nodes, RouteMeta $descriptor): array
    {
        // Short-circuit early if the descriptor does not declare lossless/exact routing
        
        // Only apply bitmask elision if the descriptor declares itself lossless/exact
        // Short-circuit early if the descriptor does not declare lossless/exact routing
        if (!($descriptor->options['exact'] ?? false)) {
            return ['primary' => 0, 'overflow' => null];
        }

        $primaryMask = 0;
        $overflowMask = null;
        $hasOverflowBits = false;

        // Pre-calculate fixed array size for overflow chunks (static::IndexLimit bits per chunk)
        $nodeCount = \count($nodes);
        if ($nodeCount > static::IndexLimit) {
            $chunkCount = (int) \ceil(($nodeCount - static::IndexLimit) / static::IndexLimit);
            $overflowMask = new \SplFixedArray($chunkCount);
            for ($c = 0; $c < $chunkCount; ++$c) {
                $overflowMask[$c] = 0;
            }
        }

        // Pre-normalize descriptor patterns and prepare an ultra-fast O(1) hash lookup map
        $descriptorPatterns = $descriptor->patterns !== []
            ? $descriptor->patterns
            : ($descriptor->pattern !== '' ? [$descriptor->pattern] : []);
        $descriptorCount = \count($descriptorPatterns);
        $descriptorMap = null;

        foreach ($nodes as $index => $node) {
            // $instance = $node['instance'] ?? ($node instanceof ResultsToRoute ? $node : null);

            $instance = $node instanceof ResultsToRoute ?
                    $node
                :
                    (
                    is_array($node) ?
                        ($node['instance'] ?? null)
                    :
                        null
                    );

            if (!($instance instanceof ResultsToRoute)) {
                continue;
            }

            $extracted = $instance->extractRoutes();

            // Strict single-leaf exact equivalence guarantee
            if (!\is_array($extracted) || \count($extracted) !== 1) {
                continue;
            }

            $route = $extracted[0];

            if (
                $route->kind === $descriptor->kind
                && ($route->options['exact'] ?? false) === true
            ) {
                $routePatterns = $route->patterns !== []
                    ? $route->patterns
                    : ($route->pattern !== '' ? [$route->pattern] : []);

                // Fast-path 1: Count mismatch check (O(1))
                if (\count($routePatterns) !== $descriptorCount) {
                    continue;
                }

                $isMatch = false;

                // Fast-path 2: Direct strict array identity / identical order (O(N) Zend internal C-level loop)
                if ($routePatterns === $descriptorPatterns) {
                    $isMatch = true;
                } elseif ($descriptorCount > 0) {
                    // Fast-path 3: Order-independent verification using O(1) hash lookup instead of heavy array_diff
                    $descriptorMap ??= \array_flip($descriptorPatterns);

                    $isMatch = true;
                    foreach ($routePatterns as $pat) {
                        if (!isset($descriptorMap[$pat])) {
                            $isMatch = false;
                            break;
                        }
                    }
                }

                // If fully verified, pack the bit into primary or SplFixedArray overflow chunk

                if ($isMatch) {
                    if ($index < static::IndexLimit) {
                        $primaryMask |= (1 << $index);
                    } elseif ($overflowMask !== null) {

                        /***

                            // Using a bit-packed approach for overflow indices
                            // Bit-packed chunking: chunk = ($index >> 6), offset = ($index & static::IndexLimit)
                            $chunk = $index >> 6;
                            $overflowMask[$chunk] = ($overflowMask[$chunk] ?? 0) | (1 << ($index & static::IndexLimit));

                        ***/

                        $overflowOffset = $index - static::IndexLimit;
                        $chunk = \intdiv($overflowOffset, static::IndexLimit);
                        $bitOffset = $overflowOffset % static::IndexLimit;

                        $overflowMask[$chunk] = $overflowMask[$chunk] | (1 << $bitOffset);
                        $hasOverflowBits = true;
                    }
                }
            }
        }

        return [
            'primary'  => $primaryMask,
            'overflow' => $hasOverflowBits ? $overflowMask : null,
        ];
    }

    /**
     * Ultra-fast O(1) bitwise check across both static::IndexLimit-bit primary integer and SplFixedArray overflow chunks.
     *
     * Checks if a specific node index is set in a static::IndexLimit-bit integer mask or arbitrary-width overflow mask.
     *
     * @param  array{primary: int, overflow: \SplFixedArray<int>|null}|int $mask
     * @param  int                                                         $index
     * @return bool
    */
    public static function isNodeBitSet(array|int $mask, int $index): bool
    {
        // Guard against negative bit positions (prevents ArithmeticError on bitshift)
        if ($index < 0) {
            return false;
        }

        if (\is_int($mask)) {
            return $index < static::IndexLimit && (($mask & (1 << $index)) !== 0);
        }

        if ($index < static::IndexLimit) {
            return (($mask['primary'] ?? 0) & (1 << $index)) !== 0;
        }

        $overflow = $mask['overflow'] ?? null;
        if (!($overflow instanceof \SplFixedArray)) {
            return false;
        }

        $overflowOffset = $index - static::IndexLimit;
        $chunk = \intdiv($overflowOffset, static::IndexLimit);

        if ($chunk >= $overflow->getSize()) {
            return false;
        }

        return (($overflow[$chunk] & (1 << ($overflowOffset % static::IndexLimit))) !== 0);
    }

    /**
     * Evaluates whether a specific node index is marked as important using direct
     * bitwise shift on the static::IndexLimit-bit primary integer mask, falling back to overflow or node metadata.
     *
     * @param  int|array{primary: int, overflow: ?\SplFixedArray<int>} $importantMask
     * @param  int                                                     $idx
     * @param  array<string, mixed>                                    $node
     * @return bool
    */
    public static function isImportantBitSet(int|array $importantMask, int $idx, array $node): bool
    {
        // When $idx < 0, Bitshift operations causes "ArithmeticError: Bit shift by negative number"
        if ($idx < 0) {
            return (bool) ($node['important'] ?? false);
        }

        // Fast-path for standard integer bitmask: exact bitwise shift & AND operation
        if (\is_int($importantMask)) {
            return ($idx < static::IndexLimit)
                ? (($importantMask & (1 << $idx)) !== 0)
                : (bool) ($node['important'] ?? false);
        }

        // Arbitrary-width bitmask structure support
        if ($idx < static::IndexLimit) {
            return ((($importantMask['primary'] ?? 0) & (1 << $idx)) !== 0);
        }

        $overflow = $importantMask['overflow'] ?? null;
        if ($overflow instanceof SplFixedArray) {
            $overflowOffset = $idx - static::IndexLimit;
            $chunkIndex     = \intdiv($overflowOffset, static::IndexLimit);
            $bitOffset      = $overflowOffset % static::IndexLimit;

            if ($chunkIndex < $overflow->getSize()) {
                return (((int) $overflow[$chunkIndex] & (1 << $bitOffset)) !== 0);
            }
        }

        return (bool) ($node['important'] ?? false);
    }

    /**
     * Determines if a node is marked as 'important' (either by bitmask or explicit property).
     * Fully encapsulates bitwise logic away from the Execution loop.
    */
    public static function isNodeImportant(int|array $mask, int $index, array $node): bool
    {
        // Check bitmask first (O(1))
        if (self::isNodeBitSet($mask, $index)) {
            return true;
        }
        // Fallback to node attribute if not set in mask
        return (bool) ($node['important'] ?? false);
    }

    /**
     * Determines if a node should be skipped due to router pre-verification.
    */
    public static function isNodeSkipped(int|array|null $skipMask, int $index): bool
    {
        if ($skipMask === null || ($skipMask === 0)) {
            return false;
        }
        return self::isNodeBitSet($skipMask, $index);
    }

    /**
     * Checks whether a given bitmask (static::IndexLimit-bit integer or arbitrary-width overflow structure)
     * has at least one active bit set.
     *
     * @param  int|array{primary: int, overflow: ?\SplFixedArray<int>}|null $mask
     * @return bool
    */
    public static function hasActiveMask(int|array|null $mask): bool
    {
        if (\is_int($mask)) {
            return $mask !== 0;
        }

        if (\is_array($mask)) {
            return ($mask['primary'] ?? 0) !== 0 || ($mask['overflow'] ?? null) !== null;
        }

        return false;
    }
}

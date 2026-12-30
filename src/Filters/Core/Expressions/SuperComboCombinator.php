<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Expressions;

use Closure;
use InvalidArgumentException;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Enums\Combinator;
use KrubiK\Filters\Builtin\Logic\InvertFilter;
use KrubiK\Invocation\ActionArmory;
use KrubiK\Filters\Core\TitanFilter;

use function KrubiK\Filters\{
    f_and, f_or, f_not,
    normalize_filter
};
use KrubiK\Filters\Builtin\Logic\BranchFilter;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  SuperComboCombinator  —  RC.9+  Recursive SpecialCombo Engine   ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Translates the SpecialCombo nested-array DSL into a FilterAdaptor
 * tree at COMPILE-TIME (boot / integrateNexus), never at dispatch-time.
 *
 * ── Semantic rules ────────────────────────────────────────────────
 *
 *   §1  NOT inner-policy — two-combinator prefix inside NOT arrays
 *
 *     A NOT-tagged array may carry a SECOND combinator immediately
 *     after the NOT marker.  This second combinator governs how the
 *     children are evaluated BEFORE the inversion:
 *
 *     ['~',       fA, fB]   → InvertFilter::every(fA, fB)   [default AND]
 *     ['~', 'or', fA, fB]   → InvertFilter::some(fA, fB)    [explicit OR]
 *     ['!', '|',  fA, fB]   → InvertFilter::some(fA, fB)
 *     ['!', Combinator::Every, fA, fB] → InvertFilter::every(fA, fB)
 *
 *     Inner-policy must be AND or OR; a NOT as inner-policy is silently
 *     treated as AND (double-negation handled by InvertFilter::of).
 *
 *   §2  Orphan-group policy inheritance (closest-parent approach)
 *
 *     Arrays with no leading combinator inherit the policy of their
 *     nearest ancestor that has one.
 *
 *     [Combinator::_AND, ['.fA'], ['.fB']]
 *     → AND( fA(), fB() )        ← children inherit AND
 *
 *   §3  Empty-array pruning
 *
 *     [] and [[[], []]] are silently removed.  Surviving non-empty
 *     nodes are compiled normally.
 *
 * ── Input grammar ─────────────────────────────────────────────────
 *
 *   combo node ::=
 *     FilterAdaptor              → used as-is
 *     Closure                      → called once; must return FilterAdaptor
 *     string                       → resolved via Filters\normalize_filter
 *     array:
 *       [policy?, node, node, …]   → combined with policy (or inherited)
 *       []                         → empty; silently pruned
 *
 *   policy ::= Combinator enum | '&'|'&&'|'|'|'||'|'~'|'!'|…
 *
 * ── Examples ──────────────────────────────────────────────────────
 *
 *   F::gen('&', ['|', fA, fB], ['|', fC, fD])
 *   → AND( OR(fA,fB), OR(fC,fD) )
 *
 *   ['~', 'or', '.isBanned', '.isPaid']
 *   → InvertFilter::some(isBanned, isPaid)
 *   → passes when at least one of isBanned/isPaid is false
 *
 *   ['||', fA, fB]
 *   → OR(fA, fB)
 * 
 *   ['!', '||', fA, fB]
 *   → InvertFilter::some(fA, fB)
 * 
 *   ['!', '&', fA, fB]
 *   → InvertFilter::every(fA, fB)
 *
 *   [Combinator::All, ['myFilterX', ['!', ['|'], 'isCheated', 'isBanned']]]
 *   → AND( myFilterX, InvertFilter::some(isCheated, isBanned) )
 *
 *   [Combinator::Some, ['myFilter', ['!!', [Combinator::Every], 'isCheated', 'isBanned']]]
 *   → OR( filter(), InvertFilter::every(isCheated, isBanned) )
 *   // '!!' = NOT, [Combinator::Every] = inner AND → explicit AND semantics
 *
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  SuperComboCombinator  —  RC.9+  Recursive SpecialCombo Engine         ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Translates the SpecialCombo nested-array DSL into a FilterAdaptor
 * tree at COMPILE-TIME (boot / integrateNexus), never at dispatch-time.
 *
 * ── String resolution order (RC.9+) ──────────────────────────────
 *
 *   All string nodes (including named filters) are resolved via
 *   normalize_filter() → TitanFilter, which checks:
 *
 *   1. provisioner  (FBrain::recallProvisioner)
 *   2. named op        (FBrain::recallExaminer)     ← NEW
 *   3. named calc      (FBrain::recallMutation)  ← NEW
 *   4. named source    (FBrain::recallSource)       ← NEW
 *   5. callable spec   (Class::method, Class@method …)
 *
 *   Only zero-required-argument ops/calcs/sources are accepted as bare
 *   strings.  Registered filters with mandatory args throw early.
 *
 * ── Semantic rules ────────────────────────────────────────────────
 *
 *   §1  NOT inner-policy — two-combinator prefix inside NOT arrays
 *   §2  Orphan-group policy inheritance (closest-parent approach)
 *   §3  Empty-array pruning
 *
 * ── Examples ──────────────────────────────────────────────────────
 *
 *   #[EmFilter('&', 'IsPrivate', ['|', 'IsDocument', 'HasBold'])]
 *   → AND( IsPrivate(), OR(IsDocument(), HasBold()) )
 *
 *   #[EmFilter('~', 'IsBotSender', 'IsChannel')]
 *   → NOT-AND(IsBotSender(), IsChannel())
 * 
 *   #[EmFilter('~', '|', 'IsBotSender', 'IsChannel')]
 *   → NOT-OR(IsBotSender(), IsChannel())
 *
 *   F::gen('&', ['|', 'IsPrivate', 'IsGroup'], 'HasFile')
 *   → AND(  OR( IsPrivate(), IsGroup() ),  HasFile()  )
 *
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class SuperComboCombinator
{
    private function __construct() {}

    // ── Public API ────────────────────────────────────────────────────

    /**
     * Compile f_and / f_or args (SpecialCombo-aware, no first-policy) [Internal _compile_combo_args fucntion]
     *
     * was @internal
     * @param  list<mixed>  $args
     * @return list<FilterAdaptor>
    */
    public static function compileVia(array $args, Combinator $outerPolicy): array
    {
        $flat = [];
        foreach ($args as $arg) {
            if (is_array($arg) && !TitanFilter::canBeSuperCallable($arg)) {
                $flat[] = static::compileNode($arg, null, $outerPolicy);
                continue;
            }
            $flat[] = normalize_filter($arg);
        }
        return $flat;
    }

    /**
     * Compile a flat list of arguments (as received by EmFilter, f_gen, etc.)
     * into a single FilterAdaptor.
     *
     * The FIRST element may optionally be a Combinator or resolvable string
     * (e.g. '&', '|', '~', Combinator::All) that sets the TOP-LEVEL policy.
     * Everything else is a filter descriptor or a nested combo array.
     *
     * @param  list<mixed>   $args
     * @param  Combinator    $defaultPolicy  When no explicit policy in first arg.
     * @param  string|null   $contextClass   Declaring class for '%' namespace resolution.
     * @return FilterAdaptor
    */
    public static function compile(
        array $args,
        Combinator $defaultPolicy = Combinator::Any,
        ?string $contextClass = null,
    ): FilterAdaptor {
        if (empty($args)) {
            throw new InvalidArgumentException('SuperComboCombinator: at least one filter descriptor is required.');
        }

        // Extract optional leading policy
        [$policy, $args] = self::extractLeadingCombinator($args, $defaultPolicy);
        $args = self::prune($args);

        if (empty($args)) {
            throw new InvalidArgumentException('SuperComboCombinator: no non-empty filter descriptors found.');
        }

        // Single element after policy extraction
        if (count($args) === 1) {
            // NOT policy on a single filter: delegate to combineNodes so
            // the filter is wrapped in InvertFilter — consistent with
            // compileArray()'s isNegativitor() branch.
            if ($policy->isNegativitor()) {
                return self::combineNodes($args, $policy, $contextClass);
            }
            return self::compileNode($args[0], $contextClass, $policy);
        }

        // Multiple elements: combine with policy
        return self::combineNodes($args, $policy, $contextClass);
    }

    /**
     * Compile a single "combo node" — any supported input type,
     * Propagating $inheritedPolicy downward.
     *
     * @param  Combinator  $inheritedPolicy  From closest ancestor.
    */
    public static function compileNode(
        mixed $node,
        ?string $contextClass = null,
        ?Combinator $inheritedPolicy = null,
    ): FilterAdaptor {

        // Explicit-null callers get the same behaviour as omitted-arg callers.
        // Internal callers (combineNodes, compileArray, compileVia, buildInvert)
        // always pass a concrete Combinator, so the ??= never fires on hot paths.
        $inheritedPolicy ??= Combinator::Any;

        // Already a filter
        if ($node instanceof FilterAdaptor) {
            return $node;
        }

        // Closure → call once and immediately (boot-time only)
        if ($node instanceof Closure) {
            $result = $node();
            if (!$result instanceof FilterAdaptor) {
                throw new InvalidArgumentException(
                    'SuperComboCombinator: Closure must return FilterAdaptor, got ' . get_debug_type($result) . '.'
                );
            }
            return $result;
        }

        // Nested combo array:  ['&', nodeA, nodeB]  |  [nodeA, nodeB]  |  ['~', nodeA]
        if (is_array($node)) {
            return self::compileArray($node, $contextClass, $inheritedPolicy);
        }

        // String descriptor (callable spec, possibly with '%', '/', ':' etc.)
        if (is_string($node)) {
            // Delegate to normalize_filter → TitanFilter
            // This is where named ops/calcs/sources are now resolved (RC.9+).
            return normalize_filter(
                TitanFilter::entangle($node, $contextClass),
                $contextClass,
            );
        }

        // Unknown now...
        throw new InvalidArgumentException(
            'SuperComboCombinator: unsupported node type ' . get_debug_type($node) . '. '
            . 'Expected FilterAdaptor, Closure, array combo, or string descriptor.'
        );
    }

    // ── Private ───────────────────────────────────────────────────────

    /**
     * Compile a nested array node: ['&', A, B]  |  ['|', A, B]  |  ['~', A]  |  [A, B]
     *
     * Grammar: [outerPolicy?, innerPolicy?, elem, elem, …]
     *
     * outerPolicy: Combinator|string that sets AND/OR/NOT for this group.
     * innerPolicy: present ONLY when outerPolicy is NOT — sets how NOT
     *              children are combined before inversion (AND or OR).
    */
    private static function compileArray(
        array $arr,
        ?string $contextClass,
        Combinator $inheritedPolicy,
    ): FilterAdaptor {

        // Extract leading policy from first outer element
        [$outerPolicy, $rest] = self::extractLeadingCombinator($arr, null);

        // Orphan groups inherit from ancestor
        $policy = $outerPolicy ?? $inheritedPolicy;

        // NOT family: try to read an optional second (inner) combinator
        if ($policy->isNegativitor()) {
            // Optional second combinator = inner policy
            // innerPolicy may be null (default AND), OR, or AND.
            // A NOT inner-policy is silently collapsed to AND.
            [$innerPolicy, $rest] = self::extractLeadingCombinator($rest, null);
            if ($innerPolicy !== null && $innerPolicy->isNegativitor()) {
                $innerPolicy = InvertFilter::defaultPolicy();
            }
            $rest = self::prune($rest);
            return self::buildInvert($rest, $innerPolicy, $contextClass);
        }

        $rest = self::prune($rest);
        if (empty($rest)) {
            // Empty after pruning → transparent pass-through
            return Filter::defaultTrue();
        }

        // Single node
        if (count($rest) === 1) {
            return self::compileNode($rest[0], $contextClass, $policy);
        }

        return self::combineNodes($rest, $policy, $contextClass);
    }

    /**
     * Build an InvertFilter from a NOT-tagged array's remaining children.
     *
     * @param  list<mixed>     $nodes
     * @param  Combinator|null $innerPolicy  null = default AND
    */
    private static function buildInvert(
        array $nodes,
        ?Combinator $innerPolicy,  // for inherited-policy propagation into children
        ?string $contextClass,
    ): InvertFilter {
        // Children of a NOT group default to AND for inheritance when no inner policy
        $childInherit = $innerPolicy ?? InvertFilter::defaultPolicy();

        $compiled = [];
        foreach ($nodes as $node) {
            $compiled[] = self::compileNode($node, $contextClass, $childInherit);
        }

        if (empty($compiled)) {
            throw new InvalidArgumentException('SuperComboCombinator: NOT group has no filter elements after pruning.');
        }

        // Delegate to InvertFilter::of with the inner policy (or default)
        return InvertFilter::of($innerPolicy ?? InvertFilter::defaultPolicy(), ...$compiled);
    }

    /**
     * Combine a list of nodes with AND or OR under the given Combinator policy.
     * then Propagates $policy downward as the inherited policy for children.
     *
     * NOT family wraps a single inner node that is itself an
     *     InvertFilter::all() so all children must fail.
    */
    private static function combineNodes(
        array $nodes,
        Combinator $policy,
        ?string $contextClass,
    ): FilterAdaptor {
        if ($policy->isNegativitor()) {
            // Should not normally reach here (handled in compileArray),
            // but if it does: default AND semantics, No inner policy override.
            // (so orphan sub-groups in a NOT group are ANDed by default)
            $compiled = array_map(
                // If the child is itself a Combinator-tagged array, honour its own policy.
                // Otherwise compile with AND (since "none must pass" groups naturally AND).

                static fn (mixed $n) => self::compileNode($n, $contextClass, InvertFilter::defaultPolicy()),
                $nodes,

            );

            // NOT over a list → NOT( AND(all) )
            return InvertFilter::every(...$compiled);
        }

        // Compile each child, propagating $policy as the inherited policy downward
        $compiled = array_map(
            static fn (mixed $n) => self::compileNode($n, $contextClass, $policy),
            $nodes,
        );

        if ($policy->isAnd()) {
            return f_and(...$compiled);
        }

        if ($policy->isOr()) {
            return f_or(...$compiled);
        }

        // ★ FIX: BranchFilter با CoW isolation واقعی
        //   - shortCircuit: true → dptree-standard (first-match wins)
        //   - هر node یک شاخهٔ مستقل است
        //   - nested array ها هم به‌عنوان sub-BranchFilter compile می‌شوند
        //     (چون inheritedPolicy = Branch است) → pipeline طبیعی
        if ($policy === Combinator::Branch) {
            return BranchFilter::make(
                branches: $compiled,
                shortCircuit: true,
            );
        }

        // Defensive fallback (نباید برسد چون enum backed با 4 case است)
        return f_or(...$compiled);
    }

    // ── Policy extraction ─────────────────────────────────────────────

    /**
     * Extract the optional leading Combinator|string element.
     *
     * Returns [Combinator|null, remainingArgs].
     * Returns `null` (not a Combinator::default()) when nothing was found,
     * So callers can distinguish "explicit policy" from "inherited policy".
     * 
     * If the first element of $args is a Combinator or a resolvable combinator string,
     * strip it from the array and return [Combinator, remainingArgs].
     *
     * @return array{Combinator|null, list<mixed>}
    */
    private static function extractLeadingCombinator(array $args, ?Combinator $default): array
    {
        if (empty($args)) {
            return [$default, $args];
        }

        $first = $args[0];

        // Already a Combinator enum
        if ($first instanceof Combinator) {
            return [$first, array_slice($args, 1)];
        }

        // Resolvable string: '&', '|', '~', 'and', 'or', 'not', ...
        if (is_string($first)) {
            $resolved = Combinator::tryResolve($first);
            if ($resolved !== null) {
                return [$resolved, array_slice($args, 1)];
            }
        }

        // Single-element array as inline policy marker: ['|'] or [Combinator::Any]

        // Single-element array whose only content is a Combinator?
        // e.g. ['|'] or [Combinator::Any] — used as an inline inner-policy marker
        if (
            is_array($first)
            && count($first) === 1
            && ($first[0] instanceof Combinator || is_string($first[0]))
        ) {
            $candidate = $first[0] instanceof Combinator
                ? $first[0]
                : Combinator::tryResolve($first[0]);

            if ($candidate !== null) {
                return [$candidate, array_slice($args, 1)];
            }

        }

        return [$default, $args];
    }

    // ── Pruning ───────────────────────────────────────────────────────

    /**
     * Recursively prune empty arrays from a flat list.
     *
     * An "empty" node is an array that contains nothing but other empty arrays
     * (deeply).  Non-array values and non-empty arrays are kept.
     *
     * This handles inputs like:
     *   [[], [], ['.fA'], [[[[], [], [], ['~', '.fB']]]]]]
     * The outer empties vanish; ['.fA'] and the nested NOT survive.
     *
     * @param  list<mixed>  $args
     * @return list<mixed>
    */
    private static function prune(array $args): array
    {
        $out = [];
        foreach ($args as $node) {
            if (!is_array($node)) {
                $out[] = $node;
                continue;
            }
            
            // Recursively prune the array; and if it becomes empty, discard it
            $pruned = self::pruneArray($node);
            if ($pruned !== null) {
                $out[] = $pruned;
            }
        }
        return $out;
    }

    /**
     * Recursively prune one array node.
     * Returns null when the entire subtree is empty.
     *
     * @return array|null
    */
    private static function pruneArray(array $arr): ?array
    {
        if (empty($arr)) {
            return null;
        }

        $out = [];
        foreach ($arr as $elem) {
            if (!is_array($elem)) {
                $out[] = $elem;    // scalar / object / FilterAdaptor → keep
                continue;
            }
            $pruned = self::pruneArray($elem);
            if ($pruned !== null) {
                $out[] = $pruned;
            }
        }

        return empty($out) ? null : $out;
    }
}

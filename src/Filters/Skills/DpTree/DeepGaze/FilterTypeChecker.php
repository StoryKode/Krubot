<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\DeepGaze;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\Context\ExtraInjects;

use LogicException;

/**
 * Static Dependency & Type Verifier for Krubot TitanFilter trees (`dptree::type_check`).
 *
 * Traverses composite filter ASTs (`AndFilter`, `OrFilter`, `BranchFilter`, `InvertFilter`)
 * and verifies that every required parameter type/alias of downstream filters is guaranteed
 * to be provided by upstream projections (`map`, `filter_map`, `try_map`) or initial context types.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class FilterTypeChecker
{
    /**
     * Verify the dependency safety of a Filter tree against an initial set of available types.
     *
     * @param FilterAdaptor                $rootFilter
     * @param array<int|string, mixed>|ExtraInjects $initialTypes Class names, '$paramName' keys, or a ExtraInjects
     * @param bool                           $throwOnMismatch If true, throws LogicException on missing dependency
     * @return list<string> List of violation messages (empty when 100% valid)
     *
     * @throws LogicException
    */
    public static function check(
        FilterAdaptor $rootFilter,
        array|ExtraInjects $initialTypes = [],
        bool $throwOnMismatch = true,
    ): array {
        $available = self::normalizeInitialTypes($initialTypes);
        $violations = [];

        self::verifyNode($rootFilter, $available, $violations);

        if ($throwOnMismatch && $violations !== []) {
            throw new LogicException(
                sprintf(
                    "[Krubot TitanFilters TypeCheck Failed] Found %d unsatisfied dependency violation(s):\n- %s",
                    count($violations),
                    implode("\n- ", $violations)
                )
            );
        }

        return $violations;
    }

    /**
     * @param FilterAdaptor      $node
     * @param array<string, true>  $available Passed by reference along sequential AND chains
     * @param list<string>         $violations
    */
    private static function verifyNode(
        FilterAdaptor $node,
        array &$available,
        array &$violations,
    ): void {
        if ($node instanceof Filter) {
            $sig   = $node->signature();
            $label = $node->desc()->label();
            $kind  = $node->desc()->dna();

            // 1. Check required dependencies for this node
            foreach ($sig->requiredTypes as $req) {
                if (!isset($available[$req])) {
                    $violations[] = sprintf(
                        "Filter node [%s] '%s' requires dependency '%s', but only [%s] are registered at this point in the tree.",
                        strtoupper($kind),
                        $label,
                        $req,
                        implode(', ', array_keys($available))
                    );
                }
            }

            // 2. Register provided types from this node for subsequent siblings
            foreach ($sig->providedTypes as $prov) {
                $available[$prov] = true;
            }

            // 3. Traverse composite children according to combinator semantics
            $children = $node->children();
            if ($children === []) {
                return;
            }

            if ($kind === 'and') {
                // In an AND chain, projections flow sequentially from left to right
                foreach ($children as $child) {
                    self::verifyNode($child, $available, $violations);
                }
                return;
            }

            if ($kind === 'or') {
                // In an OR chain, each branch starts with a forked copy of $available.
                // Only types provided by ALL branches are guaranteed after the OR node!
                $branchGuaranteed = null;
                foreach ($children as $child) {
                    $forked = $available;
                    self::verifyNode($child, $forked, $violations);
                    $branchGuaranteed = $branchGuaranteed === null
                        ? $forked
                        : array_intersect_key($branchGuaranteed, $forked);
                }

                if ($branchGuaranteed !== null) {
                    $available = $branchGuaranteed;
                }
                return;
            }

            // For 'branch', 'not', or custom composites: fork context so child mutations don't leak
            foreach ($children as $child) {
                $forked = $available;
                self::verifyNode($child, $forked, $violations);
            }
        }
    }

    /**
     * @param array<int|string, mixed>|ExtraInjects $initialTypes
     * @return array<string, true>
    */
    private static function normalizeInitialTypes(array|ExtraInjects $initialTypes): array
    {
        $map = [
            '$bot'            => true,
            '$message'        => true,
            '$update'         => true,
            '$context'        => true,
            '$extra_injects'  => true,
            '$filter_context' => true,
        ];

        if ($initialTypes instanceof ExtraInjects) {
            foreach ($initialTypes->registeredTypes() as $t) {
                $map[$t] = true;
            }
            return $map;
        }

        foreach ($initialTypes as $k => $v) {
            if (is_int($k) && is_string($v)) {
                $map[$v] = true;
            } elseif (is_string($k)) {
                $map['$' . ltrim($k, '$')] = true;
                if (is_object($v)) {
                    $map[$v::class] = true;
                } elseif (is_string($v) && (class_exists($v) || interface_exists($v))) {
                    $map[$v] = true;
                }
            }
        }

        return $map;
    }

    // =========================================================================
    //  Fast kind discrimination — pure O(1) after first desc() lazily caches
    // =========================================================================

    /**
     * Fast kind discriminator — reads DNA from EntityDescription.
     * Returns null for non-Filter implementations (anonymous FilterAdaptor).
    */
    private static function kindOf(FilterAdaptor $node): ?string
    {
        return $node instanceof Filter ? $node->desc()->dna() : null;
    }

    /** True when node is a logical AND combinator. */
    public static function isAnd(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'and';
    }

    /** True when node is a logical OR combinator. */
    public static function isOr(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'or';
    }

    /** True when node is a logical NOT / invert wrapper. */
    public static function isInvert(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'not';
    }

    /** True when node projects a value (single-target map). */
    public static function isMap(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'map';
    }

    /** True when node projects conditionally (filter_map). */
    public static function isFilterMap(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'filter_map';
    }

    /** True when node dispatches to multiple branches. */
    public static function isBranch(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'branch';
    }

    /** True when node wraps a callable in a try/catch guard. */
    public static function isTry(FilterAdaptor $node): bool
    {
        return self::kindOf($node) === 'try';
    }

    /**
     * True when node has children (logical combinators / branch / invert).
     * Leaf filters, projections, and try-wrappers are NOT composite.
    */
    public static function isComposite(FilterAdaptor $node): bool
    {
        return \in_array(
            self::kindOf($node),
            ['and', 'or', 'not', 'branch'],
            true,
        );
    }

    /**
     * True when node carries side effects that must run even after
     * upstream rejection — either via explicit {@see ImportantFilter}
     * opt-in, or by kind (projects data / dispatches branches / try).
    */
    public static function isImportant(FilterAdaptor $node): bool
    {
        if ($node->important()) {
            return true;
        }
        return \in_array(self::kindOf($node), [
            'map', 'filter_map', 'try_map', 'try_filter_map',
            'branch', 'try',
        ], true);
    }
}

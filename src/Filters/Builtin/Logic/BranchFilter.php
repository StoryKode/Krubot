<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin\Logic;

use KrubiK\Filters\Base\{
    ImportantFilter, FilterAdaptor
};
use KrubiK\Enums\Combinator;
use KrubiK\Filters\Core\Expressions\SuperComboCombinator;
use KrubiK\Filters\Core\Context\ExtraInjects;

use KrubiK\Invocation\Result;

use function KrubiK\Filters\normalize_filter;

use LogicException;
use InvalidArgumentException;

/**
 * Krubot TitanFilters RC.9 — Copy-on-Write Branching & Sub-Pipeline Combinator.
 *
 * Implements Rust's `dptree::branch` semantics directly inside the KrubiK Filter tree:
 * - Each branch is a compiled sequential sub-pipeline (`list<FilterAdaptor>`) or single `FilterAdaptor`.
 * - Within a branch, `ExtraInjects` produced by step N are immediately visible to step N+1
 *   (enabling `Filter -> FilterMap -> DependentFilter` chains inside a single branch).
 * - Across branches, strict Copy-on-Write (CoW) context isolation is enforced: if a branch fails
 *   at step N+1, any `ExtraInjects` mutated at step N are instantly discarded with zero memory leak.
 * - Supports First-Match (short-circuiting, standard dptree behavior) and All-Matching merge modes.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class BranchFilter extends ImportantFilter
{
    /**
     * Pre-compiled list of branch pipelines.
     * Each branch is an ordered sequence of FilterAdaptor nodes that must ALL succeed for the branch to pass.
     *
     * @var list<array{name: string|int, nodes: list<FilterAdaptor>, pure: bool, composite: FilterAdaptor}>
    */
    private array $compiledBranches = [];

    /**
     * O(1) gate-key → position-in-$compiledBranches map.
     * Rebuilt in withCompiledBranches() to stay in sync after otherwise().
     *
     * @var array<string|int, int>
    */
    private array $gateIndex = [];

    /**
     * Cached purity flag computed at compile-time.
    */
    private bool $allPure = true;

    /**
     * @param iterable<int|string, mixed> $branches        Array of branches (each can be a Filter, callable, MagicFilter, or array pipeline).
     * @param bool                        $shortCircuit    True = stop at first passing branch (dptree standard); False = evaluate all passing branches and merge ExtraInjects.
     * @param FilterAdaptor|null        $precondition    Optional shared guard filter evaluated once before entering any branch.
     * @param FilterAdaptor|null        $fallbackBranch  Optional fallback filter/pipeline if all primary branches reject.
    */
    private function __construct(
        iterable $branches = [],
        private readonly bool $shortCircuit = true,
        private readonly ?FilterAdaptor $precondition = null,
        private readonly ?FilterAdaptor $fallbackBranch = null,
    ) {
        if ($this->precondition !== null && !$this->precondition->isPure()) {
            $this->allPure = false;
        }

        if ($this->fallbackBranch !== null && !$this->fallbackBranch->isPure()) {
            $this->allPure = false;
        }

        foreach ($branches as $branchKey => $branchDefinition) {
            $this->registerBranch($branchKey, $branchDefinition);
        }
    }

    public static function init()
    {
        return new self([]);
    }
    
    public static function make(
        iterable $branches = [],
        bool $shortCircuit = true,
        ?FilterAdaptor $precondition = null,
        ?FilterAdaptor $fallbackBranch = null,
    ) {
        return new self($branches, $shortCircuit, $precondition, $fallbackBranch);
    }

    /**
     * Boot-time fluent factory for creating a BranchFilter.
     * Build a BranchFilter in ALL-MATCH mode — dptree-COW semantics.
     *
     * Every branch is walked independently; passing branch's injects merge
     * into the context; last-write-wins on key collisions.
     *
     * Array shapes (identical parsing across f_branch / F::branch / MagicFilter::branch):
     *   gates($b1, $b2)                    → 2 branches
     *   gates([$b1, $b2])                  → 2 branches (expand)
     *   gates(['n1'=>$b1,'n2'=>$b2])       → 2 named branches
     *   gates('n1'=>$b1,'n2'=>$b2)         → 2 named branches (variadic named args)
     *
     * NOTE: a top-level SpecialCombo like gates(['&', $f1, $f2]) throws —
     * '&' is not a filter. Place SpecialCombo inside a pipeline:
     *   gates('flow' => [['&', $f1, $f2], $f3])
     * or wrap as single branch:
     *   gates([['&', $f1, $f2]])
     *
     * @param mixed ...$branches Variadic list of branch definitions or a single associative array of named branches.
    */
    public static function gates(mixed ...$branches): self
    {
        // Single array arg → that array IS the branch list (expand).
        // No special-casing: SpecialCombo inside it is handled by
        // BranchFilter's compile-time pipeline compiler, never here.
        if (count($branches) === 1 && is_array($branches[0])) {
            return self::make($branches[0], shortCircuit: false);
        }
        return self::make($branches, shortCircuit: false);
    }

    /**
     * SHORT-CIRCUIT variant — dptree-standard first-match-wins.
     * Same array parsing as gates(); only differs in shortCircuit flag.
    */
    public static function scxGates(mixed ...$branches): self
    {
        if (count($branches) === 1 && is_array($branches[0])) {
            return self::make($branches[0], shortCircuit: true);
        }
        return self::make($branches, shortCircuit: true);
    }

    /**
     * Fluently appends a new isolated branch pipeline at compile-time.
     *
     * @param mixed           $branchPipeline A FilterAdaptor, callable, SpecialCombo array, or sequential list of steps.
     * @param string|int|null $name           Optional branch identifier for tracing/debugging.
    */
    public function addBranch(mixed $branchPipeline, string|int|null $name = null): self
    {
        $clone = clone $this;
        $key = $name ?? count($clone->compiledBranches);
        $clone->registerBranch($key, $branchPipeline);

        return $clone;
    }
    
    public function addGate(mixed $gatePipeline, string|int|null $name = null): self
    {
        return $this->addBranch($gatePipeline, $name);
    }

    /**
     * Retrieve a gate (branch) as a single FilterAdaptor, ready to execute.
     *
     * ── Semantics ────────────────────────────────────────────────────
     *
     *   • null key       → the FIRST-registered gate (insertion order).
     *   • matching key   → the gate at that key (string or int).
     *
     * ── Returned composite ───────────────────────────────────────────
     *
     *   • Single-step branch   → the step FilterAdaptor itself.
     *   • Multi-step pipeline  → AndFilter wrapping all steps.
     *     (All steps must pass — semantically equivalent to how
     *      BranchFilter evaluates that branch at dispatch time, and
     *      additionally handles Result/FilterAdaptor returns.)
     *
     * ── Ultra-Performant ─────────────────────────────────────────────
     *
     *   Both single and pipeline cases are pre-computed at registerBranch()
     *   boot-time. getGate() itself is:
     *     - one `===` check (null shortcut)
     *     - one array lookup ($gateIndex)
     *     - one nested array access
     *   → O(1) regardless of branch count.
     *
     * ── Complexity ───────────────────────────────────────────────────
     *
     *   O(1) time · O(1) memory (no allocation on call).
     *
     * ── Errors ───────────────────────────────────────────────────────
     *
     *   • Empty BranchFilter      → LogicException (no gates to return).
     *   • Unknown key             → InvalidArgumentException.
     *
     * @param  int|string|null  $gateKey  null = first gate; otherwise the gate key.
     * @return FilterAdaptor            Pre-computed composite for that gate.
     *
     * @throws LogicException          When the BranchFilter has no gates.
     * @throws InvalidArgumentException When $gateKey does not match any gate.
    */
    public function getGate(int|string|null $gateKey = null): FilterAdaptor
    {
        if ($gateKey === null) {
            // "the first" — insertion order, O(1)
            if ($this->compiledBranches === []) {
                throw new LogicException('BranchFilter has no gates to retrieve.');
            }
            return $this->compiledBranches[0]['composite'];
        }

        $index = $this->gateIndex[$gateKey] ?? throw new InvalidArgumentException(
            "BranchFilter has no gate [{$gateKey}]."
        );

        return $this->compiledBranches[$index]['composite'];
    }

    /**
     * Attaches a fallback branch executed only when every registered branch rejects.
    */
    public function otherwise(mixed $fallbackPipeline): self
    {
        $compiledNodes = $this->compileBranchNodes($fallbackPipeline);
        $fallbackFilter = count($compiledNodes) === 1
            ? $compiledNodes[0]
            : new self([$compiledNodes], shortCircuit: true);

        return (
            (new self(
                branches: [],
                shortCircuit: $this->shortCircuit,
                precondition: $this->precondition,
                fallbackBranch: $fallbackFilter,
            ))->withCompiledBranches($this->compiledBranches, $this->allPure && $fallbackFilter->isPure())
        );
    }

    /**
     * Hot-Path Execution: Evaluates branches with Copy-on-Write Context Isolation.
     *
     * @param mixed                $update  Inbound update object/payload.
     * @param array<string, mixed> $context Current dispatch context.
     * @return bool|array<string, mixed>
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $sharedInjects = [];

        // 1. Evaluate Shared Precondition (Root Guard of the Branch Node)
        if ($this->precondition !== null) {
            $preResult = ($this->precondition)($update, $context);
            if ($preResult === false) {
                return false;
            }

            if (is_array($preResult) && $preResult !== []) {
                $sharedInjects = $preResult;
                $context[ExtraInjects::CONTEXT_KEY] = array_replace(
                    $context[ExtraInjects::CONTEXT_KEY] ?? [],
                    $preResult
                );
            }
        }

        $anyBranchMatched = false;
        $accumulatedBranchInjects = $sharedInjects;

        // 2. Iterate Through Pre-Compiled Branches with Strict CoW Isolation
        foreach ($this->compiledBranches as $branch) {
            // PHP Copy-on-Write (CoW): Assigning $context creates a zero-cost shallow reference
            // that only allocates memory if a step inside the branch mutates $branchContext.
            $branchContext = $context;
            $branchInjects = [];
            $branchPassed = true;

            foreach ($branch['nodes'] as $stepFilter) {
                $stepResult = $stepFilter($update, $branchContext);

                if ($stepResult === false) {
                    // Hard/Soft Rejection inside the branch:
                    // Discard $branchContext and $branchInjects immediately (Zero State Pollution!)
                    $branchPassed = false;
                    break;
                }

                if (is_array($stepResult) && $stepResult !== []) {
                    // Merge step output into both the branch's local delta and its live context
                    // so subsequent steps in THIS SAME branch (e.g. a chained FilterMap) can read it!
                    $branchInjects = $branchInjects === []
                        ? $stepResult
                        : array_replace($branchInjects, $stepResult);

                    $branchContext[ExtraInjects::CONTEXT_KEY] = array_replace(
                        $branchContext[ExtraInjects::CONTEXT_KEY] ?? [],
                        $stepResult
                    );
                }
            }

            if ($branchPassed) {
                $anyBranchMatched = true;

                // Commit validated branch injects
                if ($branchInjects !== []) {
                    $accumulatedBranchInjects = $accumulatedBranchInjects === []
                        ? $branchInjects
                        : array_replace($accumulatedBranchInjects, $branchInjects);
                }

                // Standard dptree short-circuiting: First successful branch wins
                if ($this->shortCircuit) {
                    return $accumulatedBranchInjects !== [] ? $accumulatedBranchInjects : true;
                }
            }
        }

        if ($anyBranchMatched) {
            return $accumulatedBranchInjects !== [] ? $accumulatedBranchInjects : true;
        }

        // 3. Evaluate Fallback Branch if all primary branches rejected
        if ($this->fallbackBranch !== null) {
            $fallbackResult = ($this->fallbackBranch)($update, $context);
            if ($fallbackResult === false) {
                return false;
            }

            if (is_array($fallbackResult) && $fallbackResult !== []) {
                return $sharedInjects !== []
                    ? array_replace($sharedInjects, $fallbackResult)
                    : $fallbackResult;
            }

            return $sharedInjects !== [] ? $sharedInjects : true;
        }

        return false;
    }

    /**
     * Returns true only if the precondition, all branch nodes, and fallback are pure.
    */
    public function isPure(): bool
    {
        return $this->allPure;
    }

    /**
     * Introspection helper for routing diagnostics.
     *
     * @return list<string|int>
    */
    public function getBranchNames(): array
    {
        return array_column($this->compiledBranches, 'name');
    }

    /**
     * Compiles a branch definition at boot-time into a flat list of FilterAdaptor nodes.
    */
    private function registerBranch(string|int $name, mixed $branchDefinition): void
    {
        $nodes = $this->compileBranchNodes($branchDefinition);
        if ($nodes === []) {
            throw new InvalidArgumentException("Branch [{$name}] cannot be compiled from an empty definition.");
        }

        $branchPure = true;
        foreach ($nodes as $node) {
            if (!$node->isPure()) {
                $branchPure = false;
                $this->allPure = false;
                break; // stop iterator..... ??!
            }
        }

        // ★ Pre-compute the composite FilterAdaptor at boot-time.
        //   Single-step branch → the step itself (zero-alloc).
        //   Multi-step pipeline → AndFilter wrapping (semantically "all must pass").
        //   This makes getGate() an O(1) pure lookup with zero runtime construction.
        $composite = count($nodes) === 1
            ? $nodes[0]
            : AndFilter::make(...$nodes);

        $this->gateIndex[$name] = count($this->compiledBranches);
        $this->compiledBranches[] = [
            'name'  => $name,
            'nodes' => $nodes,
            'pure'  => $branchPure,
            'composite' => $composite,
        ];
    }

    /**
     * Resolves any KrubiK filter representation (FilterAdaptor, callable, SpecialCombo, sequential pipeline)
     * into a sequential array of FilterAdaptor steps at COMPILE-TIME.
     *
     * @return list<FilterAdaptor>
    */
    private function compileBranchNodes(mixed $definition): array
    {
        if ($definition instanceof FilterAdaptor) {
            return [$definition];
        }

        if (is_array($definition)) {
            // ★ SpecialCombo → compile array-item like `['&', f1, f2]` into ONE step (AndFilter / OrFilter / InvertFilter)
            if (self::isSpecialComboArray($definition)) {
                return [SuperComboCombinator::compile($definition)];
            }

            // Sequential pipeline (list) → each item is a step
            // If asequential list of pipeline steps is passed: e.g., [F::text(), f_map(...), F::user()->isAdmin()]
            if (array_is_list($definition)) {
                $compiledSteps = [];
                foreach ($definition as $step) {
                    $compiledSteps[] = $this->normalizeSingleNode($step);
                }
                return $compiledSteps;
            }
        }

        return [$this->normalizeSingleNode($definition)];
    }

    /**
     * Normalizes a single filter definition using KrubiK's SSoT `normalize_filter` / `SuperComboCombinator`.
    */
    private function normalizeSingleNode(mixed $node): FilterAdaptor
    {
        if ($node instanceof FilterAdaptor) {
            return $node;
        }

        // ★ SpecialCombo nested inside a pipeline step (level-2+)
        if (is_array($node) && self::isSpecialComboArray($node)) {
            return SuperComboCombinator::compile($node);
        }

        // Delegate to KrubiK's native normalize_filter SSoT function
        return normalize_filter($node);
    }

    /**
     * Detects whether a list array starts with a KrubiK Combinator keyword/enum (SpecialCombo syntax)
     * rather than being a sequential branch pipeline.
     *
     * @param array<mixed> $arr
    */
    public static function isSpecialComboArray(array $arr): bool
    {
        if ($arr === [] || !array_is_list($arr)) {
            return false;
        }

        $first = $arr[0];

        if ($first instanceof Combinator) {
            return true;
        }

        if (is_string($first)) {
            $lower = strtolower(trim($first));
            return in_array($lower, [
                'every', 'and', 'all', 'allof', '&', '&&',
                'some', 'or', 'any', 'anyof', '|', '||',
                'not', 'invert', '!', '~', '&', '&&',
                'branch', 'filter_map', 'map',
            ], true);
        }

        return false;
    }

    /**
     * Internal clone helper for immutable builder methods.
     *
     * @param list<array{name: string|int, nodes: list<FilterAdaptor>, pure: bool, composite: FilterAdaptor}> $branches
    */
    private function withCompiledBranches(array $branches, bool $allPure): self
    {
        $this->compiledBranches = $branches;
        $this->allPure = $allPure;

        // ★ Rebuild O(1) index (called at boot-time only — one pass per otherwise()).
        $this->gateIndex = [];
        foreach ($branches as $idx => $branch) {
            $this->gateIndex[$branch['name']] = $idx;
        }

        return $this;
    }

    public function getConditionFilter(): ?FilterAdaptor
    {
        return $this->precondition;
    }

    public function getElseFilter(): ?FilterAdaptor
    {
        return $this->fallbackBranch;
    }

    /**
     * Public accessor: is this array a SpecialCombo expression?
     * (starts with a Combinator enum OR a symbolic prefix like '&', '||', '~')
     *
     * Needed by f_branch() and any caller that needs to distinguish:
     *   - SpecialCombo single-branch definition ['&', f1, f2]  → 1 branch
     *   - List pipeline                       [f1, f2]        → 2 branches (on expand)
     *   - Named branches map                  ['a' => …, 'b' => …] → named branches
    */
    public static function isSpecialComboArra_X(array $arr): bool
    {
        return self::isSpecialComboArray($arr);
    }
}

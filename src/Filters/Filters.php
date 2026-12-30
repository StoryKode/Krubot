<?php

declare(strict_types=1);

namespace KrubiK\Filters;

use Closure;
use Illuminate\Pipeline\Pipeline;
use KrubiK\Enums\Combinator;
use KrubiK\Introspection\HandlerDescriptionPort;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Invocation\{
    ActionArmory, PrimedAction, Result
};
use KrubiK\Filters\Core\{
    FBrain, FThrough,
    TitanFilter, MagicFilter
};
use KrubiK\Filters\Core\Expressions\SuperComboCombinator;

use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter, BranchFilter
};
use KrubiK\Filters\Builtin\{
    MagicDataFilter, CallableFilter
};

use InvalidArgumentException;


/**
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/

// ─────────────────────────────────────────────────────────────────────────────
// f_gen() — The Polymorphic Filter Factory with full SpecialCombo support
// ─────────────────────────────────────────────────────────────────────────────
/**
 * The Omnipotent Generation Nexus (f_gen) - Argon-Forged Edition.
 * Handles 24+ dimensions of DSL logic (from Strings to Magic Arrays) with brutal O(1) routing.
 *
 *  signature : F::gen([Combinator|string $policy,] mixed ...$descriptors): FilterAdaptor
 *  return    : FilterAdaptor — feed one in, it passes through untouched (idempotent).
 *  arg[0]    : optional top-level policy (Combinator | string).
 *  nested [] : compiled inline as SpecialCombo sub-expressions.
 *  combine-
 *     rule    : closest-parent wins — a child inherits its nearest enclosing policy.
 *
 *  ── §1 · STRING NEXUS  //  raw payload dispatch ────────────────────────────────
 *
 *    F::gen();                                       // void payload        → DefaultTrue
 *    F::gen('IsAdmin');                              // registered name     → source/provisioner hop
 *    F::gen('FilterA | FilterB');                    // infix OR            → string intelligence
 *    F::gen('IsAdmin & (HasFile | !IsBanned)');      // DSL expression      → parens honored
 *    F::gen('IsAdmin and not IsBanned or HasFile');  // verbal form         → case-insensitive
 *
 *    operator loadout :   &  |  &&  ||  ~  !     and  or  not
 *
 *
 *  ── §2 · PREFIX MARKERS  //  mode flags ────────────────────────────────────────
 *
 *    F::gen('$ IsOwner | IsAdmin');        // $   → standard marker
 *    F::gen('$: .canDeposit & HasWallet'); // $:  → dot-resolver mode
 *    F::gen('$= IsAdmin or .isModerator'); // $=  → expression mode
 *    F::gen('=> HasFile & !IsBanned');     // =>  → arrow expression
 *
 *    handshake: exactly one space after the marker; marker is stripped,
 *    remainder is parsed as an ExpressionFilter.
 *
 *
 *  ── §3 · DOT / COLON LEAVES  //  method resolution table ──────────────────────
 *
 *    F::gen('.isOwner & .hasActivePlan'); // .method  → instance leaf (needs Nexus ctx)
 *    F::gen('`:deposit` & .isOwner');     // backtick → static :deposit, guarded
 *    F::gen('[:withdraw] | IsAdmin');     // bracket  → static :withdraw, guarded
 *    F::gen(':deposit');                  // lone :method → CallableFilter (static;
 *                                         //   class from contextClass / nearest $this)
 *
 *    guardrails (fail-fast):
 *    // F::gen('.isOwner');               // ✗ bare .method outside Nexus → throws
 *    // F::gen(':deposit & .isOwner');    // ✗ unguarded ':' is eaten → use `:m` or [:m]
 *
 *
 *  ── §4 · FQCN ROUTING  //  namespace teleport ──────────────────────────────────
 *
 *    F::gen('App/Billing/Filters:charge');   // '/' → '\'   and  ':' → '::'   (static)
 *    F::gen('App\Billing\Filters@charge');   // '@' → instance
 *    F::gen('App\Billing\Filters::charge');  // '::' → explicit static
 *    F::gen('%GamifyNexus@deposit');         // '%' → relative to contextClass
 *    F::gen('^Billing\Filters@deposit');     // '^' → root-anchored
 *    F::gen([BillingFilters::class,'charge']); // native array-callable — NOT a combo;
 *                                              //   callable-pair ≠ combo-pair
 *
 *    inside an infix expression, FQCN / callables must be shielded:
 *    F::gen('[App/Billing/Filters:charge] & .isOwner');
 *    F::gen('`%GamifyNexus@deposit` | IsAdmin');
 *    F::gen("['App\\Audit::passed'] & HasFile");
 *
 *
 *  ── §5 · POLICY  //  combinator loadout ────────────────────────────────────────
 *
 *    AND family :  All · Every · AllOf · _AND · '&' · '&&' · 'and'
 *    OR  family :  Some · AnyOf · _OR · '|' · '||' · 'or'
 *    NOT        :  Invert · _NOT · '!' · '~'   (leaf operator)
 *    None       :  '~'   (default NOT-AND — "all must fail")
 *
 *    F::gen('and', $a, $b);                 // string policy, top-level
 *    F::gen(Combinator::All,   $a, $b);     // enum policy — every alias is equivalent
 *    F::gen(Combinator::Every, $a, $b);
 *    F::gen(Combinator::_AND,  $a, $b);
 *    F::gen(Combinator::AnyOf, $a, $b);
 *    F::gen(Combinator::Some,  $a, $b);
 *
 *    F::gen($a, $b);                        // no policy → MeltMode:
 *                                           //   default OR; first MagicFilter child wins if any
 *    F::gen(Combinator::All);               // policy alone, no children → DefaultTrue
 *    // F::gen('&');                        // ✗ lone string-operator → entangle → throws
 *
 *  ── §6 · SPECIALCOMBO  //  tree composition ────────────────────────────────────
 *
 *    ['policy', child, ...] spawns an inline sub-expression.
 *    closest-parent rule: children adopt their nearest enclosing policy.
 *
 *    F::gen('&', ['|', $fA, $fB], ['|', $fC, $fD]);
 *        // AND( OR(fA,fB), OR(fC,fD) )
 *
 *    F::gen(Combinator::_AND, ['.fA'], ['.fB']);
 *        // AND( fA(), fB() )   —  ['.fA'] is a single-child group, not a policy override
 *
 *    F::gen('~', $fA, $fB);      // NOT-AND (default) : ¬a ∧ ¬b  — both must fail
 *    F::gen('~', '|', $fA, $fB); // NOT-OR            : ¬a ∨ ¬b  — at least one fails
 *
 *        rule   : '~' inverts each child, then the policy combines them.
 *        None   : Combinator::None    == this NOT-AND   → NOT( OR(...) )
 *        Invert : Combinator::Invert  == plain NOT of a single child
 *
 *    F::gen(Combinator::AllOf,
 *           [Combinator::_NOT, $fBad],
 *           [Combinator::AnyOf, $fA, $fB]);
 *        // AND( NOT(fBad), OR(fA,fB) )
 *
 *    F::gen(Combinator::Every,
 *           [Combinator::None, [$isCheated, $isBanned]],
 *           [Combinator::Some, $recentlyScored, $recentlyPurchased]
 *     );
 *     // AND( NOT(OR(isCheated,isBanned)), OR(recentlyScored,recentlyPurchased) )
 *
 *    F::gen('|',
 *           ['&', $fA, $fB],
 *           ['&', [Combinator::Invert, $fC], $fD]);
 *        // OR( AND(fA,fB), AND(NOT(fC),fD) )
 *
 *    fail-fast:
 *    // F::gen('&', '|', $a, $b);          // ✗ not a clean AND — use nested groups
 *    // F::gen('&', ['|'], $fA, $fB);      // ✗ ['|'] is a marker, not a filter
 *
 *
 *  ── §7 · OBJECTS  //  ActionArmory & pipeline handoff ──────────────────────────
 *
 *    F::gen($alreadyBuiltFilter);                // FilterAdaptor passthrough
 *    F::gen(PrimedAction::from('VerifyUser'));   // PrimedAction → ActionArmory → filter
 *
 *    F::gen('&',
 *        [PrimedAction::class, 'checkStatus'],   // ActionArmory callable
 *        Result::ok('Success')                   // Result → normalized FilterAdaptor
 *    );
 *
 * @param mixed ...$filters
 * @return FilterAdaptor
*/
if (!function_exists('KrubiK\\Filters\\f_gen')) {

    function f_gen(mixed ...$filters): FilterAdaptor
    {
        $iGenFilters = count($filters);

        if ($iGenFilters === 0) {
            return Filter::defaultTrue();
        }

        $head = $filters[0];

        // =========================================================================
        // PHASE 1: THE PURE SINGULARITY (Absolute High-Speed Bypass)
        // =========================================================================
        if ($iGenFilters === 1) {
            // ── bool → trivial pass/fail filter ────────────────────────────
            if (\is_bool($head)) {
                return $head ? Filter::defaultTrue() : Filter::alwaysFail();
            }

            // String? Entangle it directly. No normalization, no array mapping.
            if (\is_string($head)) {
                return TitanFilter::entangle($head);
            }
            
            // Already a Filter? Return it.
            if ($head instanceof FilterAdaptor) {
                return $head;
            }

            // ⚡ NEW FAST-PATH — Raw callables resolve directly to CallableFilter:
            //   • Closure
            //   • PrimedAction (via __invoke)
            //   • Invokable object
            //   • Native [Class::class, 'method'] array callable
            //   • 'functionName' (already handled above via is_string)
            //
            // Functional equivalence with explicit CallableFilter::make($head);
            // Overhead: ONE f_gen dispatch — no extra hops.
            if (\is_callable($head)) {
                return CallableFilter::make($head);
            }

            // ── PrimedAction is callable via __invoke, but be explicit for clarity
            //    in case future refactors change __invoke visibility. ──
            if ($head instanceof PrimedAction) {
                return CallableFilter::make($head);
            }

            // ── Result instance → wrap as pass-fail filter ──
            if ($head instanceof Result) {
                // Wrap → at invocation time, CallableFilter cascades via resolveToFilterOutcome.
                // Result::ok()               → true (no injects)
                // Result::ok(['x'=>5])       → ['x'=>5] (injects preserved ✓)
                // Result::ok(false)          → false (gate reject)
                // Result::err('X')           → false (gate reject + error logged)
                // Result::ok($innerFilter)   → cascades to $innerFilter (lazy reference ✓)
                return CallableFilter::make(static fn () => $head);
            }

            // ── Array that *looks like* a callable spec but isn't natively callable:
            //    ['%RelClass', 'm'], ['Class:method'], ['^Root@m'] etc.
            //    TitanFilter::canBeSuperCallable knows how to resolve these. ──
            if (\is_array($head) && TitanFilter::canBeSuperCallable($head)) {
                return CallableFilter::make($head);
            }

            // ── Fall through: array that needs combo compilation ──
        }

        // =========================================================================
        // PHASE 2: POLICY EXTRACTION (Detecting Overarching Logic)
        // =========================================================================
        $policy = null;
        $start = 0;

        if ($head instanceof Combinator) {
            $policy = $head;
            $start = 1;
        } elseif ($iGenFilters > 1 && \is_string($head)) {
            $policy = Combinator::tryResolve($head);
            if ($policy !== null) {
                $start = 1;
            }
        }

        // Edge-case: Only a policy token was passed (e.g., F::gen('&'))
        if ($start === 1 && $iGenFilters === 1) {
            return Filter::defaultTrue();
        }

        // The Negativitor Shortcut (NOT logic)
        if ($start === 1 && $policy->isNegativitor()) {
            return $iGenFilters === 2
                ? f_not($filters[1])
                : f_not(...\array_slice($filters, 1));
        }

        $remainingCount = $iGenFilters - $start;

        // =========================================================================
        // PHASE 3: SINGLE REMAINING CHILD (After peeling the policy)
        // =========================================================================
        if ($remainingCount === 1) {
            $single = $filters[$start];

            if (\is_string($single)) {
                return TitanFilter::entangle($single);
            }

            if ($single instanceof FilterAdaptor) {
                return $single;
            }

            // ⚡ Raw callables resolve directly
            if (\is_callable($single)) {
                return CallableFilter::make($single);
            }

            if ($single instanceof PrimedAction) {
                return CallableFilter::make($single);
            }

            if ($single instanceof Result) {
                return CallableFilter::make(static fn () => $single);
            }

            // Callable arrays / FQCN specs
            // Handle specific Callable Arrays like [Class::class, 'method'] or raw Closures
            if (!is_array($single) || TitanFilter::canBeSuperCallable($single)) {
                return normalize_filter($single);
            }

            // Nested Array Logic (combo)
            if ($policy !== null) {
                // If we explicitly have a policy, force it.
                return SuperComboCombinator::compile($single, $policy, null);
            }

            // If no policy, dynamically peek inside the array for a MagicFilter aura.
            $firstToken = $single[0] ?? null;
            $hasInnerPolicy = $firstToken instanceof Combinator 
                || (\is_string($firstToken) && Combinator::tryResolve($firstToken) !== null);

            if (!$hasInnerPolicy) {
                foreach ($single as $candidate) {
                    if ($candidate instanceof MagicFilter) {
                        $policy = Combinator::resolve($candidate->myMeltMode());
                        if ($policy !== null) {
                            break;
                        }
                    }
                }
            }

            $policy ??= Combinator::resolve(MagicFilter::meltMode());
            return SuperComboCombinator::compile($single, $policy, null);
        }

        // =========================================================================
        // PHASE 4: THE MULTIVERSE ARRAY MATRIX (Flattening and Direct Compilation)
        // =========================================================================
        $allPure = true;
        
        // Single-pass optimization: Resolve Callables and discover MeltMode simultaneously.
        for ($i = $start; $i < $iGenFilters; ++$i) {
            $arg = $filters[$i];

            // Opportunistic MeltMode Discovery (Only if policy is not yet decided)
            if ($policy === null && $arg instanceof MagicFilter) {
                $policy = Combinator::resolve($arg->myMeltMode());
            }

            if (\is_array($arg)) {
                // Transform Callables instantly in-place, else mark array as complex.
                if (TitanFilter::canBeSuperCallable($arg)) {
                    $filters[$i] = normalize_filter($arg);
                } else {
                    $allPure = false;
                }
            } elseif (!$arg instanceof FilterAdaptor) {

                // ⚡ NEW: convert raw callables to CallableFilter in-place
                if (\is_callable($arg) || $arg instanceof PrimedAction) {
                    $filters[$i] = CallableFilter::make($arg);
                } elseif ($arg instanceof Result) {
                    $filters[$i] = CallableFilter::make(static fn () => $arg);
                } elseif (\is_bool($arg)) {                          // ← NEW
                    $filters[$i] = $arg ? Filter::defaultTrue() : Filter::alwaysFail();
                } else {
                    $allPure = false;
                }

            }
        }

        // Absolute fallback for policy if no MagicFilter was encountered
        $policy ??= Combinator::resolve(MagicFilter::meltMode());

        // If every single item is now a pure FilterAdaptor, bypass the SuperCombo engine entirely!
        if ($allPure) {
            $children = $start === 0 ? $filters : \array_slice($filters, $start);
            
            return $policy->isAnd()
                ? f_and(...$children)
                : f_or(...$children);
        }

        // Complex matrix remains. Feed the raw, untouched layout to the Combinator Engine.
        return SuperComboCombinator::compile($filters, $policy, null);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// f_and / f_or — thin shells with SpecialCombo support in nested args (NOT first arg)
// ─────────────────────────────────────────────────────────────────────────────


if (!function_exists('KrubiK\\Filters\\f_and')) {
    /**
     * AND combinator.
     *
     * First arg: NEVER a policy (that's f_gen's job).
     * but Nested SpecialCombo arrays are compiled recursively as SpecialCombo sub-expressions.
     *
     *   f_and(filterA) ===> filterA
     *   f_and(filterA, filterB)
     *   f_and(['|', filterA, filterB], filterC)   // OR(A,B) AND C
    */
    function f_and(mixed ...$filters): AndFilter|FilterAdaptor
    {

        if(\count($filters) === 1 && $filters[0] instanceof FilterAdaptor)
            return $filters[0];

        $compiled = SuperComboCombinator::compileVia($filters, Combinator::Every);
        return AndFilter::make(...$compiled);
    }
}

if (!function_exists('KrubiK\\Filters\\f_or')) {
    /**
     * OR combinator.
     *
     * First arg: NEVER a policy (that's f_gen's job).
     * but Nested SpecialCombo arrays are compiled recursively as SpecialCombo sub-expressions.
     *
     *   f_or(filterA) ===> filterA
     *   f_or(filterA, filterB)
     *   f_or([filterA, filterB])
     *   f_or([[filterA], [filterB]])
     *   f_or([[[filterA]], [[filterB]]])
     *   & .... => OR( filterA(), filterB() )
     *   f_or(['&', fA, fB], ['&', fC, fD])   // OR(  AND(fA(), fB()),  AND(fC(), fD())  )
    */
    function f_or(mixed ...$filters): OrFilter|FilterAdaptor
    {

        if(\count($filters) === 1 && $filters[0] instanceof FilterAdaptor)
            return $filters[0];

        $compiled = SuperComboCombinator::compileVia($filters, Combinator::Some);
        return OrFilter::make(...$compiled);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// f_not() — thin shell; all intelligence in InvertFilter
// ─────────────────────────────────────────────────────────────────────────────

if (!function_exists('KrubiK\\Filters\\f_not')) {
    /**
     * NOT combinator. All logic lives in InvertFilter.
     *
     * Optional FIRST argument: Combinator|string sets the INNER policy
     * (how children are evaluated before inversion).
     * Default inner policy: AND — "none of these may pass".
     *
     *   f_not(fA)                    // single, classic NOT => Inverts Result of fA()
     *   f_not(fA, fB, fC)            // NOT[AND]: children all must fail
     *   f_not('or', fA, fB)          // NOT[OR] :  at least one children must fail
     *   f_not('|', fA, fB)           // NOT[OR]  (symbolic Direction)
     *   f_not(Combinator::_OR, fA, fB)   // NOT[OR]
     *   f_not(Combinator::Some, fA, fB)  // NOT[OR]
     *   f_not(['|', fA, fB])         // nested SpecialCombo compiled first
     *
     *   f_not(Combinator::_AND, fA, fB)    // NOT[AND]
     *   f_not(Combinator::Every, fA, fB)   // NOT[AND]
     *   f_not('&', fA, fB)                 // NOT[AND]
     *   f_not('and', fA, fB)               // NOT[AND]
    */
    function f_not(mixed ...$filters): InvertFilter
    {
        // ── bool leaf: NOT(true) = alwaysFail, NOT(false) = defaultTrue ──
        if (\count($filters) === 1 && \is_bool($filters[0])) {
            return InvertFilter::make(
                $filters[0]
                ?
                    Filter::defaultTrue()
                :
                    Filter::alwaysFail()
            );
        }

        if(\count($filters) === 1 && $filters[0] instanceof FilterAdaptor)
            return InvertFilter::make($filters[0]);

        // Extract optional inner-policy from first arg
        $innerPolicy = null;

        if (!empty($filters)) {
            $first = $filters[0];
            $resolved = null;

            if ($first instanceof Combinator) {
                $resolved = $first;
            } elseif (is_string($first)) {
                $resolved = Combinator::tryResolve($first);
            }

            if ($resolved !== null && !$resolved->isNegativitor()) {
                $innerPolicy = $resolved;
                array_shift($filters);
            } elseif ($resolved !== null && $resolved->isNegativitor()) {
                // NOT as inner-policy → treat as AND (double-NOT = AND)
                $innerPolicy = InvertFilter::defaultPolicy();
                array_shift($filters);
            }
        }

        // Compile remaining descriptors..
        // Multiple inputs → OR-combine, then invert.
        // "NOT any of these" = none of them passes = complement of OR.
        // Short-circuit: as soon as one is true, NOT(OR) = false → correct.
        $compiled = array_map(
            static fn (mixed $f) => is_array($f)
                ? SuperComboCombinator::compileNode($f, null, $innerPolicy ?? InvertFilter::defaultPolicy())
                : normalize_filter($f),
            $filters,
        );

        if (empty($compiled)) {
            throw new InvalidArgumentException('f_not() requires at least one filter.');
        }

        // Delegate to InvertFilter::of (with inner policy)
        return InvertFilter::of($innerPolicy ?? InvertFilter::defaultPolicy(), ...$compiled);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// normalize_filter_inputs — list-array spreader (unchanged, kept for BC)
// ─────────────────────────────────────────────────────────────────────────────

if (!function_exists('KrubiK\\Filters\\normalize_filter_inputs')) {
    /**
     * @param  array<mixed> $inputs
     * @return array<mixed>
    */
    function normalize_filter_inputs(array $inputs): array
    {
        $flat = [];
        foreach ($inputs as $input) {
            if (is_array($input) && !TitanFilter::canBeSuperCallable($input)) {
                foreach (normalize_filter_inputs(array_values($input)) as $nested) {
                    $flat[] = $nested;
                }
                continue;
            }
            $flat[] = $input;
        }
        return $flat;
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// normalize_filter — THE single descriptor resolver
//
// Resolution order:
//   FilterAdaptor          → as-is
//   string                   → TitanFilter (%, /, :) →
//                              then checks: provisioner → op → calc → source → callable availablity
//   callable spec (array)    → CallableFilter::make
//   other                    → InvalidArgumentException
// ─────────────────────────────────────────────────────────────────────────────

if (!function_exists('KrubiK\\Filters\\normalize_filter')) {

    function normalize_filter(mixed $item, ?string $contextClass = null): FilterAdaptor
    {
        // ── a Filter Or FilterAdaptor passed directly: no-op ───────────────────────────────
        if ($item instanceof FilterAdaptor) {
            return $item;
        }

        // ── NEW: bool → always-pass / always-fail ──────────────────────
        // `F::gen(false)`, `f_or(true, $x)`, and EmFilter closures that
        // accidentally return bool all funnel through this single point.
        // Converting here keeps the rest of the pipeline boolean-free and
        // yields semantically correct behaviour (true=pass, false=reject).
        /*if (is_bool($item)) {
            return $item ? Filter::defaultTrue() : Filter::alwaysFail();
        }*/
        if (\is_bool($item)) {
            throw new InvalidArgumentException(
                'Cannot normalize bool into Filter. ' 
                . 'A bool here usually means a router/closes was evaluated at COMPILE time '
                . 'without update context — that is a compile-time bug, not a filter.'
            );
        }

        // strings always delegated to TitanFilter::entangle()
        if (is_string($item)) {
            // transforms % prefix, mutates '/' → '\\', plus single-colon normalisation
            $normalised = TitanFilter::entangle($item, $contextClass);

            // Full resolution: provisioner → named exr/mtt/src → callable spec
            return TitanFilter::entangle($normalised, $contextClass);
        }

        // ── Callable array spec (['%Rel', 'm'], ['Class:method']) ────
        if (\is_array($item) && TitanFilter::canBeSuperCallable($item)) {
            return CallableFilter::make($item);
        }

        // ── Native callable (invokable object, native array) ─────────
        if (\is_callable($item)) { /// is_object($item) && 
            return CallableFilter::make($item);
        }

        throw new InvalidArgumentException(
            'Cannot normalize value of type ' . get_debug_type($item) . ' into a Filter. '
            . 'Accepted: FilterAdaptor, Closure, invokable object, function/method name, '
            . '"Class::method" / "Class@method" / "Class:method", '
            . '"%RelativeClass@method" (namespace-relative), '
            . '"App/Sub/Class@method" (slash-norm), '
            . '"IsPrivate" / "HasFile" / "HasGif" … (registered no-arg op/calc/source).'
        );
    }
}

if (!function_exists('KrubiK\\Filters\\f_branch')) {
    
    /**
     * Create a Copy-on-Write BranchFilter tree at compile-time.
     * Delegates without extra logic.
     *
     * ── Branch semantics (dptree-style routes, NOT logical compositions) ──
     *
     *   • Every branch is walked independently (all-match mode).
     *   • Each branch is a pipeline of FilterAdaptor steps.
     *   • Matching branch's injects merge into context.
     *   • Later matches OVERWRITE earlier ones — last-write-wins.
     *   • If a branch's step returns false → branch is discarded (CoW isolation).
     *
     * ── Ultra-DX example ──
     *
     *   f_branch(
     *       'admin_flow' => [F::user()->isAdmin(), f_map(fn ($u) => AdminPanel::load($u), 'panel')],
     *       'vip_flow'   => [F::user()->isVip(),   f_map(fn ($u) => VipDashboard::load($u), 'panel')],
     *   )
     *
     *   Eg, For an Admin-who-is-also-VIP:
     *     - admin_flow: isAdmin ✓ → AdminPanel::load($u) runs → $panel := adminData
     *     - vip_flow:   isVip   ✓ → VipDashboard::load($u) runs → $panel := vipData  (overwrites!)
     *     → final passed $panel param = vipData
     *
     * ── SpecialCombo support at EVERY level ──
     *
     *   f_branch(
     *       'complex_flow' => [
     *           ['&', 'IsAuthenticated', 'isAdmin'],   // ← SuperCombo AND compiled to AndFilter
     *           'MainAction',
     *       ],
     *       'guest_flow' => 'NotAuthenticated',
     *   )
     *
     * @param  mixed ...$branches  Variadic branch definitions OR a single array-map
     * @return BranchFilter
    */
    
    /**
     * Build a Copy-on-Write BranchFilter tree — dptree-style ROUTES, not logic.
     *
     * Semantic contract:
     *   • Every branch is walked independently (all-match).
     *   • Each branch is a pipeline: FilterAdaptor | array<FilterAdaptor>.
     *   • Passing branch's injects merge; later branches OVERWRITE earlier keys.
     *   • Failing branch's injects are discarded (CoW isolation).
     *
     * Argument shapes:
     *   f_branch($b1, $b2)                           → 2 branches
     *   f_branch([$b1, $b2])                         → 2 branches (unpack)
     *   f_branch(['a'=>$b1,'b'=>$b2])                → 2 named branches
     *
     * SuperCombo inside branches (level-2+):
     *   f_branch('admin' => [['&', 'IsAdmin', 'HasPerm'], f_map(...)])
     *                             ↑ SuperCombo compiled to AndFilter as a step
     *   f_branch([['&', f1, f2], $other])            → 2 branches, branch 0 = AND
     * 
    */

    /**
     * Global helper for creating an isolated Copy-on-Write BranchFilter tree at compile-time.
     *
     * Usage:
     *   f_branch(
     *       'admin_flow' => [F::user()->isAdmin(), f_map(fn ($u) => AdminPanel::load($u), 'panel')],
     *       'vip_flow'   => [F::user()->isVip(),   f_map(fn ($u) => VipDashboard::load($u), 'panel')],
     *   )
    */
    function f_branch(mixed ...$branches): BranchFilter
    {
        return BranchFilter::gates(...$branches);
    }
}

if (! \function_exists('KrubiK\\Filters\\f_pipe')) {
    /**
     * Start a deferred filter builder from any FilterAdaptor.
     */
    function f_pipe(FilterAdaptor $chain): FThrough
    {
        return FThrough::the($chain);
    }
}


if (! function_exists('KrubiK\\Filters\\MagicData')) {
    function MagicData(Pipeline|FilterAdaptor|Closure ...$items): MagicDataFilter
    {
        if ($items === []) {
            throw new InvalidArgumentException('MagicData() requires at least one filter or gate.');
        }

        // ── شاخهٔ جدید: Pipeline را استخراج کن ──
        if (count($items) === 1 && $items[0] instanceof Pipeline) {
            $extracted = $items[0]->thenReturn();

            if (! $extracted instanceof FilterAdaptor) {
                throw new InvalidArgumentException(
                    'Pipeline destination must return a FilterAdaptor; got ' . get_debug_type($extracted)
                );
            }

            return MagicDataFilter::make($extracted);
        }

        // ── حالت تک‌فیلتر (سریع) ──
        if (count($items) === 1 && $items[0] instanceof FilterAdaptor) {
            return MagicDataFilter::make($items[0]);
        }

        // ── حالت عمومی: seed + reduce ──
        $seed = FBrain::hasSource('event') ? F::event() : MagicFilter::root();

        $filter = array_reduce(
            $items,
            static fn(FilterAdaptor $acc, FilterAdaptor|Closure $item): FilterAdaptor =>
                $item instanceof Closure ? $item($acc) : f_and($acc, $item),
            $seed,
        );

        return MagicDataFilter::make($filter);
    }
}

// ═════════════════════════════════════════════════════════════════════════════
//  DpTree function-suite — f_map / f_fMap / f_try* / f_inspect / resolveDescParam &...
// ═════════════════════════════════════════════════════════════════════════════
require_once __DIR__ . '/Skills/DpTree/OnMagicFFuncs.php';

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core;

use KrubiK\Helpers\JackPoint;

use KrubiK\Enums\Combinator;

use KrubiK\Filters\Core\Enums\{
    MagicDNA, FalliblePolicy
};

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use KrubiK\Filters\Core\{
    FBrain, FCortex
};

use KrubiK\Filters\Core\TitanFilter;

use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter, InvertFilter, BranchFilter
};
use Closure;
use KrubiK\Invocation\{
    ActionArmory, PrimedAction, Result
};
use KrubiK\Filters\Core\Context\DynamicRef;
use KrubiK\Invocation\InvocationContext;

use KrubiK\Filters\Skills\DpTree\OnMagicFChain as MagicDpTree;

use InvalidArgumentException;
use LogicException;
use Throwable;
use UnexpectedValueException;

use function KrubiK\Filters\{
    f_gen, f_and, f_or, f_not, normalize_filter, normalize_filter_inputs
};

/**
 *   ╔═════════════════════════════════════════════════════════════╗
 *   ║  MagicFilter  —  RC.9+  Immutable Lazy Filter Expression    ║
 * A PHP 8.2+ port, sincerely inspired by the aiogram 3.33+ architecture.
 *   ╚═════════════════════════════════════════════════════════════╝
 *
 * Chain construction is O(1)/node; evaluation materialises once.
 *
 * RC.9+ additions:
 *   • MagicDNA enum for all segment types
 *   • Combinator enum for and/or/not logic
 *   • MeltMode — jQuery-style get/set for gen() policy
 *   • gen()    — polymorphic factory, root-only
 *   • and()/or()/not() — static + chain combinators
 *   • selector($inner) — value-preserving gate via MagicDNA::Selector
 *
 *   1. value() — becomes a full runtime resolver (not just an alias)
 *   2. ref() — new chain terminal: captures the chain as a DynamicRef
 *   3. resolveArguments() — handles DynamicRef in addition to MagicFilter
 *
 * ── Why value() needs rethinking ─────────────────────────────────
 *
 *   Current: value(?InvocationContext $context): mixed  = alias for resolve()
 *
 *   Problem: used in two different meanings:
 *     a) "resolve this chain RIGHT NOW against a context" (eager eval)
 *     b) "embed this chain as a runtime reference in another chain"
 *        (deferred — the SQL-style cross-field comparison use-case)
 *
 *   New:
 *     value() with NO args  → returns DynamicRef::make($this) — a deferred
 *       reference that the outer chain's resolveArguments will resolve
 *       at dispatch-time.  This is the cross-field DX:
 *
 *         F::text()->contains(F::user()->firstName->value())
 *         // text CONTAINS the runtime value of user.firstName
 *
 *     value(InvocationContext $context) with a context  → eager eval
 *       (backward-compatible alias for resolve())
 *
 * ── ref() ──────────────────────────────────────────────────────
 *
 *   An explicit, narratively clear alias for value() with no args.
 *   Communicates intent: "fetch this value at runtime".
 *
 *     F::message()->sender()->firstName()->ref()
 *     // → DynamicRef::make( F::message()->sender()->firstName() )
 *
 *   Both `ref()` and `value()` (with no args) produce the same DynamicRef.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class MagicFilter extends Filter implements FilterAdaptor
{
    // Access DpTree Powers on MagicFilter !!!
    use MagicDpTree;

    private ?self $previous = null;

    /**
     * Segment is stored as an array for O(1) construction.
     * 'type' is always a MagicDNA value string (not the enum itself)
     * so serialisation and array comparisons remain cheap.
     *
     * @var array{type:string, name:string, args:array<int|string,mixed>, inner?:self}|null
    */
    private ?array $segment = null;

    private ?string $operator = null;

    /** @var array<int|string, mixed> */
    private array $operatorArguments = [];

    /** Cached `important()` result — chain is immutable after termination. */
    private ?bool $cachedImportant = null;

    /** آیا این گره، bare-terminated است (بدون segment قبلی)؟ */
    private bool $bare = false;

    // ── MeltMode — gen() combination policy ───────────────

    /**
     * Class-level default MeltMode for gen() with multiple inputs.
     *
     * 'or'  → OrFilter  (default)
     * 'and' → AndFilter
     *
     * @var 'and'|'or'
    */
    private static string $meltModeDefault = 'or';

    /**
     * Per-instance MeltMode override.
     * null = fall back to static::$meltModeDefault.
     *
     * @var 'and'|'or'|null
    */
    private ?string $instanceMeltMode = null;

    public function __construct() {}

    public static function forge(): self
    {
        return new self();
    }

    public static function root(): self
    {
        return new self();
    }

    // ── Magic chain builders ──────────────────────────────────────────

    public function __get(string $name): self
    {
        if ($this->isRoot() && FBrain::hasSource($name)) {
            return $this->source($name);
        }
        if (FBrain::hasMutation($name)) {
            return $this->transmute($name);
        }
        return $this->attr($name);
    }

    public function __isset(string $name): bool
    {
        return true;
    }

    /** @param array<int|string, mixed> $arguments */
    public function __call(string $name, array $arguments): mixed
    {
        if ($this->operator !== null) {
            throw new LogicException('Cannot extend a terminated MagicFilter expression.');
        }

        // §6.4 gen() is root-only
        if ($name === 'gen') {
            if (!$this->isRoot()) {
                throw new LogicException('MagicFilter::gen() may only be called at the root of a chain (§6.4).');
            }
            return f_gen(...$arguments);
        }

        // §6. ->and() / ->or() / ->not() method names (also _and() / _or() / _not() aliases)
        if ($name === 'and' || $name === '_and') {
            return $this->_combineWith(Combinator::Every, $arguments);
        }
        if ($name === 'or' || $name === '_or') {
            return $this->_combineWith(Combinator::Some, $arguments);
        }
        if ($name === 'not' || $name === '_not') {
            return $this->_notDispatch($arguments);
        }

        // §7 — selector
        if ($name === 'selector' || $name === 'select') {
            $inner = $arguments[0] ?? null;
            if (!$inner instanceof self) {
                throw new LogicException('MagicFilter::selector() requires a MagicFilter argument.');
            }
            return $this->pushSegment(MagicDNA::Selector, '__selector__', [], $inner);
        }

        // Provisioners at root
        if ($this->isRoot()) {

            if(FBrain::hasSource($name))
                return $this->source($name, $arguments);
            
            $provisioner = FBrain::recallProvisioner($name);
            $provisioner ??= FBrain::recallProvisioner('_'.$name);
            if ($provisioner !== null) {
                return ActionArmory::launch(
                    $provisioner,
                    InvocationContext::gen(dna: MagicDNA::Provisioner),
                    $arguments,
                );
            }

            // ★ NEW: fallback به attr() برای args خالی — معادل F::__callStatic
            if ($arguments === []) {
                return $this->attr($name);
            }
            
            throw new LogicException('More MagicFilter Powers may only be called on a MagicFilterChain, not an empty MagicFilter. requested: ' . $name);
        }

        if (FBrain::hasMutation($name)) {
            return $this->transmute($name, ...$arguments);
        }

        if (FBrain::hasExaminer($name)) {
            return $this->terminate($name, $arguments);
        }

        return ($arguments === []) ? $this->attr($name) : $this->call($name, $arguments);
    }

    // ── Public chain API ──────────────────────────────────────────────

    /** Split a dotted path into safe, explicit path components. */
    public function path(string $path): self
    {
        $result = $this;
        foreach (explode('.', $path) as $part) {
            if ($part === '') {
                continue;
            }
            /// $result = $result->__get($part);
            $result = $this->appendPathStep($result, $part);
        }
        return $result;
    }

    /**
     * Path-only builder.
     *
     * Preserves source/mutation routing at the root, but instead of falling
     * back to `attr()` (Prop — strict), emits `Path` (cascade).
    */
    private function appendPathStep(self $node, string $part): self
    {
        if ($node->isRoot() && FBrain::hasSource($part)) {
            return $node->source($part);
        }
        if (FBrain::hasMutation($part)) {
            return $node->transmute($part);
        }
        return $node->pushSegment(MagicDNA::Path, $part);
    }

    public function attr(string|int $name): self
    {
        return $this->pushSegment(MagicDNA::Prop, (string) $name);
    }

    public function prop(string|int $name): self
    {
        return $this->attr($name);
    }

    /** Explicit method invocation; use when zero-argument calls are methods, not attributes. */
    public function call(string $name, mixed ...$arguments): self
    {
        return $this->pushSegment(MagicDNA::Method, $name, $arguments);
    }

    /** Add a registered source at the root of the expression. */
    public function src(string $name, mixed ...$arguments): self
    {
        if (!$this->isRoot()) {
            throw new LogicException('A source can only be added at the root of a MagicFilter chain.');
        }
        if (!FBrain::hasSource($name)) {
            throw new LogicException("MagicFilter source [{$name}] is not registered.");
        }

        $persist = null;
        if (\array_key_exists('persist', $arguments)) {
            $persist = $arguments['persist'];
            unset($arguments['persist']);
            if ($persist !== null && !\is_bool($persist)) {
                throw new LogicException('MagicFilter source persist must be bool or null.');
            }
        }

        return $this->pushSegment(MagicDNA::Source, $name, $arguments, null, $persist);
    }

    public function source(string $name, mixed ...$arguments): self
    {
        return $this->src($name, ...$arguments);
    }

    public function mutator(string $name, mixed ...$arguments): self
    {
        if (!FBrain::hasMutation($name)) {
            throw new LogicException("MagicFilter calculation [{$name}] is not registered.");
        }
        return $this->pushSegment(MagicDNA::Mutation, strtolower($name), $arguments);
    }

    public function transmute(string $name, mixed ...$arguments): self
    {
        return $this->mutator($name, ...$arguments);
    }

    public function examiner(string $name, mixed ...$arguments): self
    {
        if (!FBrain::hasExaminer($name)) {
            throw new LogicException("MagicFilter operator [{$name}] is not registered.");
        }
        return $this->terminate($name, $arguments);
    }

    public function qualify(string $name, mixed ...$arguments): self
    {
        return $this->examiner($name, ...$arguments);
    }

    /**
     * Custom callable predicate with value/context/bot/message/update injection.
     * Reflection is created once while building the expression, never per update.
    */
    public function func(mixed $callback, mixed ...$extraParams): self
    {
        $payload = [
            'callback' => ActionArmory::mobilize($callback),
            'extra'    => $extraParams,
        ];

        return $this->terminate(MagicDNA::Func, [$payload]);
    }

    public function checkVia(mixed $callback, mixed ...$extraParams): self
    {
        return $this->func($callback, ...$extraParams);
    }

    public function where(self $inner): self
    {
        if ($this->operator !== null) {
            throw new LogicException('Cannot extend a terminated MagicFilter expression.');
        }
        if ($this->isRoot()) {
            throw new LogicException('where() requires a preceding chain — cannot filter the root.');
        }
        return $this->pushSegment(MagicDNA::Extraction, '__where__', [], $inner);
    }

    public function extract(self $inner): self
    {
        return $this->where($inner);
    }

    public function rCombine(mixed $left, Closure $combinator): self
    {
        if ($this->operator !== null) {
            throw new LogicException('Cannot extend a terminated MagicFilter expression.');
        }
        if ($this->isRoot()) {
            throw new LogicException('rCombine() requires a preceding chain — no current value.');
        }

        return $this->pushSegment(
            name: '__rcombine__',
            type: MagicDNA::RCombinate,
            args: [$left, $combinator],
        );
    }

    // ── Selector — value-preserving nested predicate gate ────────

    /**
     * Value-preserving nested predicate gate.
     *
     * Evaluates `$inner` against the current running value.
     * On accept → pass the original value through unchanged.
     * On reject → the chain is rejected.
     *
     * This is a MagicFilter **segment**, not a standalone Filter —
     * the correct architecture per the spec document.
    */
    public function selector(self $inner): self
    {
        return $this->pushSegment(MagicDNA::Selector, '__selector__', [], $inner);
    }

    // ── §5 gen() — only at root ──────────────────────────────────────

    /**
     * Build a MagicFilter (or composed Filter) from mixed inputs.
     *
     * Allowed ONLY at the root of a chain; calling gen() mid-chain
     * would be semantically ambiguous and confusing for readers.
     *
     * @param mixed ...$filters  Any mix of FilterAdaptor, Closure,
     *                           callable string, array-callable.
    */
    public function gen(mixed ...$filters): FilterAdaptor
    {
        if (!$this->isRoot()) {
            throw new LogicException('gen() may only be called at the root of a MagicFilter chain.');
        }
        return f_gen(...$filters);
    }

    /**
     * Static: F::and(condA, condB, ...)
     * Chain : $filter->and(anotherFilter)   — appends to existing chain
     *
     * When called statically with arguments on an empty root, produces
     * an AndFilter composed of those arguments.
     *
     * When called on a non-empty chain, appends the current chain and
     * all passed arguments into a new AndFilter.
     *
     * When called with no arguments on an empty root, returns self
     * (idempotent no-op — no crash).
    */
    public function and(mixed ...$filters): AndFilter|static
    {
        return $this->_combineWith(Combinator::Every, $filters);
    }

    /**
     * Static: F::or(condA, condB, ...)
     * Chain : $filter->or(anotherFilter)
     *
     * Same semantics as and() but produces OrFilter.
    */
    public function or(mixed ...$filters): OrFilter|static
    {
        return $this->_combineWith(Combinator::Some, $filters);
    }

    /** Invert: arg → invert(arg); no-arg + non-root chain → invert(self). */
    public function not(mixed ...$args): InvertFilter
    {
        return $this->_notDispatch($args);
    }


    

    // ── Reference / Resolve ───────────────────────────────────────────

    /**
     * Ultra-DX dynamic value accessor.
     *
     * ── No-arg form (deferred / cross-field reference) ────────────────
     *
     *   F::user()->firstName->value()
     *   // → DynamicRef::make(this chain)
     *   // → when passed as argument to another chain's op/calc, it is
     *   //   resolved at dispatch-time against the same InvocationContext
     *
     *   F::text()->Contains(F::user()->firstName->value())
     *   // SQL equivalent: WHERE text CONTAINS user.first_name
     *
     * ── Context-arg form (eager / immediate evaluation) ───────────────
     *
     *   $value = F::text()->value($filterContext)
     *   // → resolves immediately; returns mixed
     *   // backward-compatible with pre-RC.9 usage
     *
     * @param InvocationContext|null $context  When null: returns a DynamicRef (deferred).
     *                                     When set:  evaluates immediately (eager).
    */
    public function value(?InvocationContext $context = null): mixed
    {
        if (func_num_args() === 0 || $context === null) {
            // Deferred mode: wrap self in a DynamicRef so the outer chain's
            // resolveArguments() can evaluate it at dispatch-time.
            return DynamicRef::link($this);
        }

        // Eager mode: evaluate immediately (backward compat)
        return $this->resolve($context);
    }

    public function fetch(InvocationContext $context): mixed
    {
        return $this->resolve($context);
    }

    

    /**
     * Narratively explicit alias for value() with no args.
     *
     * "Fetch this value at runtime from the live InvocationContext."
     *
     *   F::message()->sender()->firstName()->ref()
     *   // → DynamicRef::make(this chain)
     *
     * ref() is intentionally identical to value() with no args.
     * Choose the name that reads best in context:
     *   - value()  → emphasises what you're getting
     *   - ref()  → emphasises the runtime-resolution intent
    */
    public function ref(): DynamicRef
    {
        return DynamicRef::link($this);
    }

    /**
     * ⚡ [HYBRID_VECTOR :: HYDRATE ⊗ HYPERDRIVE]
     * ═══════════════════════════════════════════════════════════════════════
     * High-velocity terminal method bridging this AST chain directly into
     * the ambient runtime matrix. Zero closures. 3-keystroke cadence.
     *
     * Bag-aware variant: reference to fetch from the full ExtraInjects (event + injected + bot + config).
     *
     *   F::config->adminId->hyd()
     *   // → DynamicRef::hyd(this chain)
     * 
     * ░▒▓ CYBERPUNK ──────────────────────────────────────────────
     *   1. HYDRATE:
     *      Pumps ambient system plasma into an otherwise dry, dormant
     *      filter spine (injecting FSM states, bot identity, and service singletons).
     *   2. HYPERDRIVE:
     *      Breaks local update confinement, instantly warping this expression's
     *      evaluation target into the central high-security NeuroVault.
     *
     * ░▒▓ ULTRA-DX ───────────────────────────────────────────────
     *   • Fluent Terminal  : Concludes the MagicFilter AST chain and wraps `$this`
     *                        into an immutable, deferred `DynamicRef` payload.
     *   • Ergonomics       : Ultra-compact (3 chars). Effortless touch-typing flow.
     *   • Zero Boilerplate : Replaces verbose dynamic-argument closures with a
     *                        declarative, high-speed pipeline reference.
     *   • Lazy Resolution  : Zero runtime penalty during bootstrap; evaluation
     *                        is deferred until the parent assertion pipeline triggers.
     *
     * ░▒▓ EXECUTION TOPOLOGY ───────────────────────────────────────────────
     *   [MagicFilter: $this] ──> [ ->hyd() ] ──> DynamicRef(neuroVault: true)
     *                                                  │
     *                                                  └── ContextBag::fromContext()
     *
     * @example
     *
     *   // Dynamic match against bot config without manual middleware wiring ::
     *   #[EmFilter(static fn() =>
     *          F::from()->id->in(F::tenant()->bot->superAdmins->hyd())
     *   )]
     *
     *   // Dynamic equality check against runtime FSM session data in One Line! ::
     *   #[EmFilter(static fn() => F::text()->equals(F::state()->expectedHash->hyd()))]
     *
     *   // Cross-entity contextual match ::
     *   F::chat()->id->equals(F::user()->personalChannelId->hyd())
     *
     * @see \KrubiK\Filters\Core\Context\DynamicRef::neuroVault()
     * @api
    */
    public function hyd(): DynamicRef
    {
        return DynamicRef::neuroVault($this);
    }

    /**
     * Extract this non-terminated chain as a mobile value-transformer closure.
     *
     *     $t($value)            → transformed value
     *     $t(Result::ok($v))    → Result::ok($t($v), injects preserved)
     *     $t(Result::err(...))  → passthrough
     *     $t($value, $next)     → CoR continuation
     *     $value |> $t          → PHP 8.5+ native pipe
     *
     * @throws LogicException for terminated chains or filter input
    */
    public function asTransformer(): Closure
    {
        if ($this->operator !== null) {
            throw new LogicException(
                'MagicFilter::asTransformer() requires a non-terminated chain; '
                . 'terminated chains are predicates. Use ->ref() + resolve() or FP::gate().'
            );
        }

        $bare = $this->bare;
        $self = $this;

        return static function (mixed $input, ?Closure $next = null) use ($bare, $self): mixed
        {
            // ── Result lifting ──
            $wasResult = $input instanceof Result;
            $injects   = [];

            if ($wasResult) {
                if (!$input->isOk) {
                    return $input;
                }
                $injects = $input->injects;
                $input   = $input->value;
            }

            // ── Filter-mode guard ──
            if ($input instanceof FilterAdaptor) {
                throw new LogicException(
                    'MagicFilter::asTransformer() is value-mode only; '
                    . 'use FThrough or FP::gate() for filter composition.'
                );
            }

            // ── Synthesize context via the canonical factory ──
            $ctx = InvocationContext::fromValue($input);

            // ── Resolve (bare chains short-circuit to input) ──
            $value = $bare
                ? $input
                : $self->resolve($ctx, $input, $input, \is_array($input) ? $input : []);

            // ── Re-wrap in Result if input was Result ──
            if ($wasResult) {
                $value = Result::ok($value, injects: $injects);
            }

            // ── CoR continuation ──
            return $next === null ? $value : $next($value);
        };
    }

    /** FP-style alias. Short alias for {@see asTransformer()}. */
    public function lift(): Closure { return $this->asTransformer(); }

    /** Ultra-short alias. */
    public function asFn(): Closure { return $this->asTransformer(); }

    /**
     * Resolve the MagicFilter chain against an InvocationContext.
     *
     * Ultra-performance edition:
     *   • Root chain returns `null` without walking the segment list.
     *   • Empty `$args` skips `resolveArguments()` (avoids method-call overhead).
     *   • Single Prop fallback block — no duplicate access pass.
     *   • Dead Source branch removed.
     *
     * @param  ?InvocationContext $context
     * @param  mixed              $initialValue
     * @param  mixed              $update
     * @param  array              $runtimeContext
     * @return mixed
    */
    public function resolve(
        ?InvocationContext $context = null,
        mixed $initialValue = null,
        mixed $update = null,
        array $runtimeContext = [],
    ): mixed {
        // ── Fast path: root chain has no segments to walk ──
        if ($this->previous === null && $this->segment === null) {
            return null;
        }

        $segments   = $this->getSegments();
        $current    = null;
        $hasCurrent = false;

        foreach ($segments as $segment) {
            $segType = MagicDNA::from($segment['type']);
            $name    = $segment['name'];
            $args    = $segment['args'];

            // ── Selector segment: value-preserving nested predicate gate ──
            if ($segType === MagicDNA::Selector) {
                /** @var MagicFilter $inner */
                $inner = $segment['inner'];

                // Evaluate inner against the current running value.
                // We need the inner's __invoke result; treat the current
                // value as both the update and the InvocationContext source.
                $innerResult = $inner->resolve($context, $initialValue, $update, $runtimeContext);

                // Null / falsy from inner → reject (return null signals rejection
                // to the outer __invoke which will convert to false).
                // We mirror aiogram: if inner resolves truthy, preserve value;
                // otherwise return null which __invoke converts to false.
                if (!$innerResult) {
                    return null; // Outer __invoke: null → false
                }
                // Value unchanged — preserve identity.
                // $current and $hasCurrent stay as-is.
                continue;
            }

            // ── Source: launch registered source, optional persist ──
            if ($segType === MagicDNA::Source) {
                $current = FBrain::launchSource(
                    $name,
                    InvocationContext::gen(
                        dna: MagicDNA::Source,
                        initialValue: $initialValue,
                        update: $update,
                        filterContext: $context,
                        runtimeContext: $runtimeContext,
                    ),
                    $args === []
                        ? []
                        : $this->resolveArguments($args, $context, $initialValue, $update, $runtimeContext),
                    $segment['persist'] ?? null,
                );
                $hasCurrent = true;
                continue;
            }

            if ($segType === MagicDNA::Extraction) {
                $inner = $segment['inner'];
            
                if (!$hasCurrent || !is_iterable($current)) {
                    $current = null;
                    $hasCurrent = true;
                    continue;
                }
            
                $result = [];
                foreach ($current as $item) {
                    $itemCtx = InvocationContext::ignite($item);
                    if ($inner->__invoke($item, ['fc' => $itemCtx])) {
                        $result[] = $item;
                    }
                }
                $current = $result;
                $hasCurrent = true;
                continue;
            }
            
            if ($segType === MagicDNA::RCombinate) {
                [$left, $combinator] = $segment['args'];
            
                $resolvedLeft = $left instanceof self
                    ? $left->resolve(InvocationContext::ignite($hasCurrent ? $current : null))
                    : $left;
            
                $current = $combinator($resolvedLeft, $hasCurrent ? $current : null);
                $hasCurrent = true;
                continue;
            }

            // ── Mutation: apply registered calculation to running value ──
            if ($segType === MagicDNA::Mutation) {
                $handler = FBrain::recallMutation($name);
                if ($handler === null) {
                    throw new LogicException("MagicFilter calculation [{$name}] was unregistered before evaluation.");
                }
                $current = ActionArmory::launch(
                    $handler,
                    InvocationContext::gen(
                        dna: MagicDNA::Mutation,
                        value: $hasCurrent ? $current : null,
                        initialValue: $initialValue,
                        update: $update,
                        filterContext: $context,
                        runtimeContext: $runtimeContext,
                        primaryValue: true,
                    ),
                    $args === []
                        ? []
                        : $this->resolveArguments($args, $context, $initialValue, $update, $runtimeContext),
                );
                $hasCurrent = true;
                continue;
            }

            // ── MethodCall: invoke on the current object target ──
            if ($segType === MagicDNA::Method) {
                if (!$hasCurrent || !\is_object($current)) {
                    $current    = null;
                    $hasCurrent = true;
                    continue;
                }
                $current = ActionArmory::invokeMethod(
                    $current, $name,
                    InvocationContext::gen(
                        dna: MagicDNA::Method,
                        value: $current,
                        initialValue: $initialValue,
                        update: $update,
                        filterContext: $context,
                        runtimeContext: $runtimeContext,
                    ),
                    $args === []
                        ? []
                        : $this->resolveArguments($args, $context, $initialValue, $update, $runtimeContext),
                );
                $hasCurrent = true;
                continue;
            }

            // ── Path: cascade lookup from root, nested access otherwise ──
            if ($segType === MagicDNA::Path) {
                if (!$hasCurrent) {
                    if ($context === null) {
                        // last-resort: raw runtime context only
                        if (array_key_exists($name, $runtimeContext)) {
                            $current    = $runtimeContext[$name];
                            $hasCurrent = true;
                            continue;
                        }
                        throw new LogicException(
                            "MagicFilter path [{$name}] needs an InvocationContext; "
                            . 'use a registered source or pass context.'
                        );
                    }
                    $current    = $this->cascadePath($name, $context, $runtimeContext);
                    $hasCurrent = true;
                    continue;
                }
                $current = $this->access($current, $name);
                continue;
            }

            // ── Property / attribute (fallback) ───────────────────────────
            // ── First segment reads from context, next one accesses ───────
            if (!$hasCurrent) {
                if ($context === null) {
                    throw new LogicException(
                        "MagicFilter path [{$name}] needs an InvocationContext; "
                        . 'use a registered source or pass context.'
                    );
                }
                $current    = $context->hunt($name);
                $hasCurrent = true;
                continue;
            }
            $current = $this->access($current, $name);
        }

        return $current;
    }

    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $filterContext = $context['filter_context'] ?? $context['fc'] ?? null;
        if (!$filterContext instanceof InvocationContext) {
            $filterContext = null;
        }

        // ★ Bare-terminated chain: هیچ segment‌ای برای resolve وجود ندارد،
        //   پس مقدار مورد بررسی، خودِ $update است.
        //
        //   For a bare chain (`MagicFilter::forge()->examiner('Name')` or
        //   `->func(...)`) we do NOT need `filter_context` to evaluate:
        //   the handler receives `$update` via InvocationContext::gen below.
        //   Build a lightweight context on-demand for handler launch — this
        //   lets bare filters work inside `f_and(...)` / `F::and(...)`
        //   without forcing callers to inject a full filter_context.
        if ($this->bare) {
            $value = $update;
            $filterContext ??= InvocationContext::gen(
                dna: MagicDNA::Examination,
                value: $update,
                initialValue: $update,
                update: $update,
                runtimeContext: $context,
                primaryValue: true,
            );
        } else {
            // Non-bare chains (prop/path/source/mutation segments) genuinely
            // need filter_context to resolve segments — preserve old behavior.
            if ($filterContext === null) {
                return false;
            }
            $value = $this->resolve($filterContext, $update, $update, $context);
        }

        if ($this->operator === null) {
            return $value !== null && $value !== '' && $value !== false;
        }

        if ($this->operator === MagicDNA::Func->value) {
            $payload = $this->operatorArguments[0] ?? [];
            return $this->invokePredicate($value, $payload, $filterContext, $update, $context);
        }

        $handler = FBrain::recallExaminer($this->operator);
        if ($handler === null) {
            throw new LogicException("MagicFilter operator [{$this->operator}] was unregistered before evaluation.");
        }

        $arguments = $this->resolveArguments(
            $this->operatorArguments, $filterContext, $update, $update, $context,
        );
        $result = ActionArmory::launch(
            $handler,
            InvocationContext::gen(
                dna: MagicDNA::Examination,
                value: $value,
                initialValue: $update,
                update: $update,
                filterContext: $filterContext,
                runtimeContext: $context,
                primaryValue: true,
            ),
            $arguments,
        );

        if ($result instanceof Result) {
            return $result->isOk() && (bool) $result->unwrapOr(true);
        }

        if (\is_array($result)) {
            return $result;
        }

        if (!is_bool($result)) {
            throw new UnexpectedValueException(
                'A registered filter operator must return bool, array, or Result; ' . get_debug_type($result) . ' returned.'
            );
        }

        return $result;
    }

    public function isPure(): bool
    {
        if ($this->operator === MagicDNA::Func->value) {
            return false;
        }

        if ($this->operator !== null && !FBrain::examinerIsPure($this->operator)) {
            return false;
        }

        foreach ($this->getSegments() as $segment) {

            // Hydrate backed string value into MagicDNA enum instance before strict comparison
            $segType = $segment['type'] instanceof MagicDNA ? $segment['type'] : MagicDNA::from($segment['type']);

            if ($segType === MagicDNA::Path) {
                continue;
            }
            if ($segType === MagicDNA::Source && !FBrain::sourceIsPure($segment['name'])) {
                return false;
            }
            if ($segType === MagicDNA::Mutation && !FBrain::mutationIsPure($segment['name'])) {
                return false;
            }
            if ($segType === MagicDNA::Method) {
                return false;
            }
            
            if ($segType === MagicDNA::Selector) {

                // selector purity depends on inner
                $inner = $segment['inner'] ?? null;
                if ($inner instanceof self && !$inner->isPure()) {
                    return false;
                }

            }
        }

        return true;
    }

    public function isTerminated(): bool
    {
        return $this->operator !== null;
    }

    /** @return list<array{type:string,name:string,args:array<int|string,mixed>}> */
    public function getSegments(): array
    {
        $segments = [];
        $node     = $this;
        while ($node !== null) {
            if ($node->segment !== null) { $segments[] = $node->segment; }
            $node = $node->previous;
        }
        return array_reverse($segments);
    }

    public function getExaminer(): ?string          { return $this->operator; }
    public function getOperatorValue(): mixed        { return $this->operatorArguments[0] ?? null; }
    public function getOperatorArguments(): array    { return $this->operatorArguments; }

    public function __toString(): string
    {
        $path = [];
        foreach ($this->getSegments() as $segment) {
            $type = MagicDNA::from($segment['type']);
            $path[] = match ($type) {
                MagicDNA::Selector =>   '[' . (string) $segment['inner'] . ']',
                MagicDNA::Mutation =>   $segment['name'] . '()',
                MagicDNA::Path     =>   $segment['name'],   // ← مثل Prop
                default            =>   $segment['name'],
            };
        }

        $result = 'F::' . implode('->', $path);
        if ($this->operator !== null) {
            $result .= '->' . $this->operator . '(' . var_export($this->getOperatorValue(), true) . ')';
        }
        return $result;
    }

    // ── Private helpers ───────────────────────────────────────────────

    /**
     * Shared Combinator: used by and() / or() instance calls and __call().
     *
     * Behaviour:
     *  - If called on a non-root chain AND no extra $filters: invert/and/or self
     *  - If called on root with $filters: compose only $filters
     *  - If called on non-root chain with $filters: prepend self + combine all
     *
     * @param Combinator        $combinator
     * @param array<mixed>      $filters
    */
    private function _combineWith(Combinator $combinator, array $filters): AndFilter|OrFilter|self
    {
        // Flatten any list-arrays that aren't callable specs.
        $filters = normalize_filter_inputs($filters);

        // No extra filters provided — this call establishes the combinator policy.
        if ($filters === []) {

            if ($this->isRoot()) {
                // Root with no args: nothing to combine — return self.
                return $this;
            }

            // Non-root with no args: wrap self alone (rarely useful but safe).
            return $combinator->isAnd()
                ? AndFilter::make($this)
                : OrFilter::make($this);

        }

        // Collect all elements to combine.
        $elements = $this->isRoot() ? $filters : [$this, ...$filters]; // self|$this is the "first" element in the chain.

        if (count($elements) === 1) {
            // Only one element: nothing to AND/OR with.
            return normalize_filter($elements[0]);
        }

        // Delegate to the namespace-level functions which handle normalisation.
        return $combinator->isAnd()
            ? f_and(...$elements)
            : f_or(...$elements);
    }

    /**
     * used in Static: F::not(F::IsPrivate())
     * or in Chain :   F::IsPrivate()->not()   — inverts the existing chain
     *
     * When called with an argument, wraps that argument in InvertFilter
     * (ignores $this if $this is an empty root).
     *
     * When called with no argument on a non-empty chain, inverts self.
     * 
     * @param array<mixed> $args
    */
    private function _notDispatch(array $args): InvertFilter
    {
        if (count($args) > 0) {
            /// $args = normalize_filter_inputs($args); // @Todo: check redunancy
            return f_not($args);
        }
        if ($this->isRoot()) {
            throw new LogicException('not() requires an argument when called at root with no chain.');
        }
        return f_not($this);
    }

    /**
     * Push a new segment node onto the linked list.
     *
     * @param array<int|string, mixed> $args
    */
    private function pushSegment(
        string|MagicDNA $type,
        string $name,
        array $args = [],
        ?self $inner = null,
        ?bool $persist = null,
    ): self {

        if ($this->operator !== null) {
            throw new LogicException('Cannot extend an already-terminated MagicFilter expression.');
        }

        $node           = new self();
        $node->previous = $this;

        // Always store as string value for JSON-safety and BC.
        $node->segment  = [
            'type' => MagicDNA::convert($type)->value,
            'name' => $name,
            'args' => $args,
            'persist' => $persist,      // New key for the persist parameter
        ];

        if ($inner !== null) {
            $node->segment['inner'] = $inner;
        }
        return $node;
    }

    private function terminate(string|MagicDNA $operator, array $arguments): self
    {
        if ($this->operator !== null) {
            throw new LogicException('MagicFilter expression is already terminated.');
        }
        $node                    = new self();
        $node->previous          = $this;
        $node->operator          = $operator instanceof MagicDNA ? $operator->value : $operator;
        $node->operatorArguments = $arguments;
        $node->bare              = $this->isRoot();
        return $node;
    }

    public function isRoot(): bool
    {
        return $this->previous === null && $this->segment === null && $this->operator === null;
    }

    /**
     * Resolve lazy arguments (MagicFilter or DynamicRef) at dispatch-time.
     *
     * RC.9+: also handles DynamicRef instances, which carry a flag for
     * whether to resolve against InvocationContext or ExtraInjects.
     *
     * @param array<int|string, mixed> $arguments
     * @return array<int|string, mixed>
    */
    private function resolveArguments(
        array $arguments,
        ?InvocationContext $context,
        mixed $initialValue = null,
        mixed $update = null,
        array $runtimeContext = [],
    ): array {

        foreach ($arguments as $key => $argument) {
            if ($argument instanceof self) {

                // Nested MagicFilter — evaluate against same context (existing behaviour)
                $arguments[$key] = $argument->resolve($context, $initialValue, $update, $runtimeContext);
                // @todo: check it
                continue;
            }

            // ★ این‌جا DynamicRef محاسبه می‌شود ★
            if ($argument instanceof DynamicRef) {

                // DynamicRef — evaluate at dispatch-time, respecting bag flag
                if ($context === null) {
                    $arguments[$key] = null;
                    continue;
                }

                $arguments[$key] = $argument->resolve($context, $update, $runtimeContext);
                // @todo: check it
                continue;
            }
        }

        return $arguments;
    }

    private function access(mixed $target, string $key): mixed
    {
        if (is_array($target))              { return $target[$key] ?? null; }
        if ($target instanceof ArrayAccess) { return $target[$key] ?? null; }

        if (is_object($target)) {
            if (function_exists('data_get')) {
                $v = data_get($target, $key);
                if ($v !== null) { return $v; }
            } else {
                try {
                    $v = $target->{$key} ?? null;
                    if ($v !== null) { return $v; }
                } catch (Throwable) {}
            }

            if (is_callable([$target, $key])) { return $target->{$key}(); }
        }

        return null;
    }

    /** @param array<string, mixed> $payload */
    private function invokePredicate(
        mixed $value, array $payload,
        InvocationContext $context, mixed $update, array $runtimeContext,
    ): bool {
        $callback = $payload['callback'] ?? null;
        if (!$callback instanceof PrimedAction) {
            throw new LogicException('Invalid MagicFilter::func() payload.');
        }
        $extraParams = $payload['extra'] ?? [];
        $result = ActionArmory::launch(
            $callback,
            InvocationContext::gen(
                dna: MagicDNA::Predicate,
                value: $value, initialValue: $update, update: $update,
                filterContext: $context, runtimeContext: $runtimeContext,
                extras: $extraParams, primaryValue: true,
            ),
            $extraParams,
        );
        return (bool) $result;
    }

    private function cascadeBotState(string $name, ?object $bot): mixed
    {
        if ($bot === null) {
            return null;
        }

        // ── platform را از bot بگیر (منبع حقیقت) ──
        $platform = $this->resolveBotPlatform($bot);
        if ($platform === null) {
            return null;
        }

        // ── ۱. user scope: مستقیم از BotStorage (بدون Nemesis، مطابق write side) ──
        $userId = $this->resolveBotUserId($bot);
        if ($userId !== null) {
            try {
                $storage = new \KrubiK\Storage\BotStorage($platform, 'user', (string) $userId, null);
                $v = $storage->get($name);
                if ($v !== null) {
                    return $this->normalizeScalar($v);
                }
            } catch (\Throwable) {
            }
        }

        // ── ۲. ctx scope: chat_user ──
        $chatId = $this->resolveBotChatId($bot);
        if ($userId !== null && $chatId !== null) {
            try {
                $storage = new \KrubiK\Storage\BotStorage(
                    $platform, 'ctx', "{$chatId}_{$userId}", null
                );
                $v = $storage->get($name);
                if ($v !== null) {
                    return $this->normalizeScalar($v);
                }
            } catch (\Throwable) {
            }
        }

        // ── ۳. kernel-level state/fsm (legacy fallback) ──
        // Alternative state accessors
        foreach (['state', 'getState', 'fsm', 'getFsm'] as $method) {
            if (!method_exists($bot, $method)) {
                continue;
            }
            try {
                $v = $bot->{$method}($name);
                if ($v !== null) {
                    return $this->normalizeScalar($v);
                }
            } catch (\Throwable) {}
            try {
                $store = $bot->{$method}();
                if ($store !== null) {
                    $v = \KrubiK\Invocation\InvocationContext::get($store, $name);
                    if ($v !== null) {
                        return $this->normalizeScalar($v);
                    }
                }
            } catch (\Throwable) {}
        }

        // userStorage (Krubot's canonical per-user store)
        if (method_exists($bot, 'userStorage')) {
            try {
                $storage = $bot->userStorage();
                if (is_object($storage) && method_exists($storage, 'get')) {
                    $value = $storage->get($name);
                    if ($value !== null) {
                        return $value;
                    }
                }
            } catch (Throwable) {
                // storage not booted yet — fall through
            }
        }

        return null;
    }

    private function resolveBotPlatform(object $bot): ?string
    {
        if (!method_exists($bot, 'getPlatform')) {
            return null;
        }
        try {
            $p = $bot->getPlatform();
            if (is_object($p) && property_exists($p, 'value')) {
                $p = $p->value;
            }
            $p = strtolower((string) $p);

            return $p !== '' ? $p : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveBotUserId(object $bot): int|string|null
    {
        foreach (['senderId', 'getSenderId', 'userId', 'getUserId'] as $m) {
            if (!method_exists($bot, $m)) continue;
            try {
                $v = $bot->{$m}();
                if ($v !== null) return $v;
            } catch (\Throwable) {}
        }
        return null;
    }

    private function resolveBotChatId(object $bot): int|string|null
    {
        foreach (['chatId', 'getChatId'] as $m) {
            if (!method_exists($bot, $m)) continue;
            try {
                $v = $bot->{$m}();
                if ($v !== null) return $v;
            } catch (\Throwable) {}
        }
        return null;
    }

    private function normalizeScalar(mixed $v): mixed
    {
        // roundtrip از Cache: true → 1 می‌شود
        if ($v === 1 || $v === '1') return true;
        if ($v === 0 || $v === '0') return false;
        return $v;
    }
    
    private function cascadePath(
        string $name,
        InvocationContext $context,
        array $runtimeContext,
    ): mixed {
        // ۱. InvocationContext cascade
        // injected → update → message → bot → aura
        $v = $context->hunt($name);
        if ($v !== null) return $v;
    
        // ۲. runtimeContext خام
        // همان $context که به __invoke می‌رسد
        if (array_key_exists($name, $runtimeContext)) {
            return $this->normalizeScalar($runtimeContext[$name]);
        }
    
        // ۳. filterContext->injected
        $fc = $context->filterContext;
        if ($fc !== null && array_key_exists($name, $fc->injected)) {
            return $this->normalizeScalar($fc->injected[$name]);
        }
    
        // ۴. bot userStorage (canonical BotStorage path)
        //  — همان کلیدی که KIllusionist نوشته میشود
        $bot = $context->bot ?? $fc?->bot;
        if ($bot !== null) {
            try {
                $storage = $bot->userStorage(); // بدون arg → resolveStorageContext طبیعی
                $v = $storage->get($name);
                if ($v !== null) return $this->normalizeScalar($v);
            } catch (Throwable) {}
    
            // ۴-ب. کاربر مستقیم از senderId (اگر userStorage defaultKey ست نشده باشد)
            try {
                $uid = $context->getSenderId() ?? $context->hunt('senderId');
                if ($uid !== null) {
                    $storage = $bot->userStorage(null, (string) $uid);
                    $v = $storage->get($name);
                    if ($v !== null) return $this->normalizeScalar($v);
                }
            } catch (Throwable) {}
    
            // ۴-ج. state / fsm
            foreach (['state', 'getState', 'fsm', 'getFsm'] as $m) {
                if (!method_exists($bot, $m)) continue;
                try {
                    $v = $bot->{$m}($name);
                    if ($v !== null) return $this->normalizeScalar($v);
                } catch (Throwable) {}
            }
        }
    
        // ۵. ❗ آخرین سنگر — Cache مستقیم روی همه پلتفرم‌های ممکن
        // این همان جایی است که KIllusionist::syncFakeStateToStorage همیشه می‌نویسد.
        $uid = $context->getSenderId()
            ?? $context->hunt('senderId')
            ?? $context->hunt('from.id');
        if ($uid !== null) {
            $platforms = [
                'fake',                          // صریح از KIllusionist::defaultPlatform
                (string) \KrubiK\Enums\Platform::default(),  // همان BotStorage path
                'rubika', 'telegram', 'bale',    // سایر پلتفرم‌ها
            ];
            foreach (array_unique($platforms) as $p) {
                $key = "krubot:{$p}:user:{$uid}";
                $data = \Illuminate\Support\Facades\Cache::get($key);
                if (is_array($data) && array_key_exists($name, $data)) {
                    return $this->normalizeScalar($data[$name]);
                }
            }
        }
    
        return null;
    }

    // =========================================================================
    // 3. DPTREE FLUENT OPERATIONS (`map`, `inspect`, `filter`, `filter_map`)
    // =========================================================================

    /**
     * Creates a `BranchFilter` where the current `MagicFilter` acts as the shared precondition (root guard),
     * and the provided branches execute in isolated Copy-on-Write contexts only if this precondition passes.
     *
     * @param mixed ...$branches Each branch can be a FilterAdaptor, callable, or sequential pipeline array.
    */
    public function branch(mixed ...$branches): BranchFilter
    {
        /** @var FilterAdaptor $self */
        $self = $this;

        $normalizedBranches = (count($branches) === 1 && is_array($branches[0]) && !array_is_list($branches[0]))
            ? $branches[0]
            : $branches;

        return BranchFilter::make(
            branches: $normalizedBranches,
            shortCircuit: true,
            precondition: $self,
        );


        if (count($branches) === 1 && is_array($branches[0])) {
            return BranchFilter::make($branches[0], shortCircuit: false, precondition: $this);
        }
        return BranchFilter::make($branches, shortCircuit: false, precondition: $this);
    }  
    
    public function gates(mixed ...$branches): BranchFilter
    {
        return $this->branch(...$branches);
    }

    /**
     * A MagicFilter chain is "important" when it carries side effects that
     * must reach downstream consumers even after an AND-chain sibling rejects.
     *
     * Detection:
     *   • Terminal operator is `Func` (→ ->checkVia() / ->func())   → yes
     *   • Chain is impure (!isPure: Method calls, impure Sources)   → yes
     *   • Pure chains (pure prop reads / pure sources / mutations)  → no
     *
     * Result is cached: a terminated chain is immutable, so first-call
     * cost (~50–100ns for segment walk) is amortised to ~2ns thereafter.
    */
    public function important(): bool
    {
        return $this->cachedImportant ??= (
            $this->operator === MagicDNA::Func->value || !$this->isPure()
        );
    }

    /**
     * jQuery-style getter/setter for the MeltMode (instance ?? static) based
     *
     * the policy of multi-input gen() arguments combination.
     *
     * Resolution order for gen() with N>1 inputs:
     *   1. Explicit Combinator/'and'/'or' arg as first param of f_gen()
     *   2. Per-instance meltMode() of the first MagicFilter found
     *   3. MagicFilter::meltMode() (static default)
     *
     * Getter: MagicFilter::meltMode()  /  $filter->meltMode()  → 'and'|'or'
     * Setter: MagicFilter::meltMode('and') / $filter->meltMode('and') → static|$this
     *
     * @param string|Combinator|null $mode
     * @return ($mode is null ? 'and'|'or' : static|$this)
    */
    public static function meltMode(string|Combinator|null $mode = null): string|static
    {
        if ($mode === null) {
            // Called on the class itself → return class-level default.
            return self::$meltModeDefault;
        }

        $resolved = Combinator::resolve($mode);
        if ($resolved->isNegativitor()) {
            throw new InvalidArgumentException("MeltMode cannot be CMB::_NOT; use '&&' or '||'.");
        }

        // If called statically (no $this) set the class default.
        if (!isset($this)) {                         // @phpstan-ignore-line
            self::$meltModeDefault = $resolved->value;
            return static::class;                    // @phpstan-ignore-line
        }

        // Called on an instance → set per-instance override.
        return $this;  // handled in the instance wrapper below
    }

    /**
     * Instance-side MeltMode getter/setter (non-static).
     *
     * @param string|Combinator|null $mode
     * @return ($mode is null ? 'and'|'or' : $this)
    */
    public function myMeltMode(string|Combinator|null $mode = null): string|static
    {
        if ($mode === null) {
            return $this->instanceMeltMode ?? self::$meltModeDefault;
        }

        $resolved = Combinator::resolve($mode);
        if ($resolved->isNegativitor()) {
            throw new InvalidArgumentException("MeltMode cannot be CMB::_NOT.");
        }

        $this->instanceMeltMode = $resolved->value;
        return $this;
    }
}

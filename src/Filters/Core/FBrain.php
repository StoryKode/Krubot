<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core;

use LogicException;
use InvalidArgumentException;

use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Filters\Core\TitanFilter;

use KrubiK\Invocation\{
    ActionArmory, PrimedAction,
    InvocationContext, Result
};

/**
 * Boot-time definitions; evaluation uses direct hash lookups and prepared callables.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class FBrain
{
    /** @var array<string, PrimedAction> */
    protected static array $sources = [];
    /** @var array<string, array<int|string, mixed>> */
    protected static array $sourceArguments = [];
    /** @var array<string, bool> */
    protected static array $sourcePurity = [];

    protected static array $sourcePersist = [];
    /** @var array<string, true> request-scoped first-call hits */
    protected static array $sourceMemoHit = [];
    /** @var array<string, mixed> */
    protected static array $sourceMemo = [];

    /** @var array<string, bool> resolved persistence micro-cache */
    protected static array $resolvedPersistSourceCache = [];

    /** @var array<string, PrimedAction> */
    protected static array $mutations = [];
    /** @var array<string, bool> */
    protected static array $mutationPurity = [];

    /** @var array<string, PrimedAction> */
    protected static array $examiners = [];
    /** @var array<string, bool> */
    protected static array $examinerPurity = [];

    /** @var array<string, PrimedAction> */
    protected static array $routers = [];
    protected static ?PrimedAction $parameterResolver = null;

    /**
     * Cached configuration for duplicate registration strategy.
    */
    protected static ?string $duplicateStrategyCache = null;

    protected const SYMBOLIC_OPERATORS = ['=', '==', '===', '!=', '!==', '>', '>=', '<', '<=', '!', '~', '×'];

    private function __construct() {}

    /** @param array<int|string, mixed> $arguments */
    public static function uplinkSource(
        string $name,
        mixed $resolver,
        bool $replace = false,
        array $arguments = [],
        bool $pure = false,
        ?bool $persist = null,
    ): bool {
        self::assertIdentifier($name, MagicDNA::Source);
        if (!self::assertAvailableOpSegmentName($name, MagicDNA::Source) && $replace === false) // let assert run before check about $replace
            return false;

        if (!self::store(
            self::$sources,
            $name, ActionArmory::mobilize($resolver),
            $replace,
            MagicDNA::Source
        ))
            return false;

        self::$sourceArguments[$name] = $arguments;
        self::$sourcePurity[$name] = $pure;
        self::$sourcePersist[$name] = $persist;
        unset(self::$sourceMemoHit[$name], self::$sourceMemo[$name]);

        return true;
    }

    public static function hasSource(string $name): bool
    {
        return isset(self::$sources[$name]);
    }

    public static function recallSource(string $name): ?PrimedAction
    {
        return self::$sources[$name] ?? null;
    }

    public static function sourceIsPure(string $name): bool
    {
        return self::$sourcePurity[$name] ?? false;
    }

    /** @return array<int|string, mixed> */
    public static function sourceArguments(string $name): array
    {
        return self::$sourceArguments[$name] ?? [];
    }

    protected static function sourceNameExists(string $normalizedName): bool
    {
        foreach (self::$sources as $sourceName => $_resolver) {
            if (strtolower($sourceName) === strtolower($normalizedName)) {
                return true;
            }
        }
        return false;
    }

    public static function sourceNeedsInputs(string $name): bool
    {
        return (self::$sourceArguments[$name] ?? []) !== [];
    }

    /**
     * Flush the per-request source memoization vault.
     *
     * MUST be called at the very start of every processUpdate() invocation
     * (before the kernel runs). Completely zero-cost on requests that never
     * accessed a persistent source (empty array assignment = single C-level op).
     * 
     * Drop the once-per-request source memo (call at the start of each update processing).
    */
    public static function flushSourceRuntimeCache(): void
    {
        self::$resolvedPersistSourceCache = [];
        self::$sourceMemoHit = [];
        self::$sourceMemo = [];
    }

    /**
     * Force a source to become persistent with Ultra-DX chaining support.
     * 
     * @param string $name
     * @return void
    */
    public static function makePersist(string $name, bool $clearCache = true): void
    {
        self::$sourcePersist[$name] = true;

        // Invalidate resolved persist cache for O(1) recalculation on next access
        unset(self::$resolvedPersistSourceCache[$name]);

        if($clearCache) {
            // Invalidate cache for O(1) recalculation of source in the next access
            unset(self::$sourceMemoHit[$name], self::$sourceMemo[$name]);
        }

    }

    /**
     * Force a source to become temporal (transient execution) with Ultra-DX support.
     * 
     * @param string $name
     * @return void
    */
    public static function makeTemporal(string $name): void
    {
        self::$sourcePersist[$name] = false;
        // Invalidate resolved cache and purge current request memo buffer
        unset(self::$resolvedPersistSourceCache[$name], self::$sourceMemoHit[$name], self::$sourceMemo[$name]);
    }

    /**
     * Highly optimized O(1) persistence resolver with internal micro-caching.
     * 
     * @param string $name
     * @param array<int|string, mixed> $callArguments
     * @param bool|null $override
     * @return bool
    */
    public static function willPersist(string $name, array $callArguments = [], ?bool $override = null): bool
    {
        // Explicit runtime override takes absolute priority without touching caches
        if ($override !== null) {
            return $override;
        }

        // Fast path: return pre-resolved persist status if no dynamic call-time arguments are injected
        if ($callArguments === [] && isset(self::$resolvedPersistSourceCache[$name])) {
            return self::$resolvedPersistSourceCache[$name];
        }

        $explicit = self::$sourcePersist[$name] ?? null;
        if ($explicit !== null) {
            $resolved = $explicit;
        } else {
            // Heuristic evaluation: persistent if no registered or call-time arguments exist
            $needs = ((self::$sourceArguments[$name] ?? []) !== []) || ($callArguments !== []);
            $resolved = !$needs;
        }

        // Cache result if no call-time arguments interfere with future lookups
        if ($callArguments === []) {
            self::$resolvedPersistSourceCache[$name] = $resolved;
        }

        return $resolved;
    }

    /**
     * Explicit persist wins. Otherwise inputs => false, no inputs => true.
     *
     * @param array<int|string, mixed> $callArguments
     */
    public static function resolveSourcePersist(string $name, array $callArguments = [], ?bool $override = null): bool
    {
        $explicit = $override ?? (self::$sourcePersist[$name] ?? null);
        if ($explicit !== null) {
            return $explicit;
        }
        $needs = self::sourceNeedsInputs($name) || $callArguments !== [];
        return !$needs;
    }

    /**
     * Launch a source at most once per request when persist resolves true.
     * Call-time arguments override the registered defaults.
     * `KrubiK\Invocation\Result` is unwrapped to its Ok value (Err => null).
     *
     * @param array<int|string, mixed> $callArguments
     */
    public static function launchSource(
        string $name,
        InvocationContext $context,
        array $callArguments = [],
        ?bool $persist = null,
    ): mixed {
        // if($name === 'text') dd(\func_get_args());
        $bound = array_replace(self::sourceArguments($name), $callArguments);
        $doPersist = self::resolveSourcePersist($name, $callArguments, $persist);

        if ($doPersist && isset(self::$sourceMemoHit[$name])) {
            return self::$sourceMemo[$name];
        }

        $primed = self::recallSource($name);
        if ($primed === null) {
            throw new LogicException("Filter source [{$name}] was unregistered before evaluation.");
        }

        $result = ActionArmory::launch($primed, $context, $bound);
        if ($result instanceof Result) {
            $result = $result->isOk() ? $result->unwrapOr(null) : null;
        }

        if ($doPersist) {
            self::$sourceMemoHit[$name] = true;
            self::$sourceMemo[$name] = $result;
        }

        return $result;
    }

    ///// Mutators / Chain-Value Transformers

    public static function storeMutation(
        string $name,
        mixed $handler,
        bool $replace = false,
        bool $pure = true,
    ): bool {
        $name = self::normalizeNamedExaminerWasOPR($name);
        if (!self::assertAvailableOpSegmentName($name, MagicDNA::Mutation))
            return false;

        if(!self::store(
            self::$mutations,
            $name,
            self::prepareDefinition($handler, MagicDNA::Mutation),
            $replace,
            MagicDNA::Mutation
        ))
            return false;

        self::$mutationPurity[$name] = $handler instanceof TitanFilter ? self::mutationIsPure($handler->target) : $pure;

        return true;
    }

    public static function hasMutation(string $name): bool
    {
        return isset(self::$mutations[self::normalizeLookupName($name)]);
    }

    public static function recallMutation(string $name): ?PrimedAction
    {
        return self::$mutations[self::normalizeLookupName($name)] ?? null;
    }

    public static function mutationIsPure(string $name): bool
    {
        return self::$mutationPurity[self::normalizeLookupName($name)] ?? false;
    }

    public static function linkedMutation(string $target): TitanFilter
    {
        $target = self::normalizeNamedExaminerWasOPR($target);
        if (!isset(self::$mutations[$target])) {
            throw new LogicException("Linked calculation [{$target}] must be registered before its alias.");
        }
        return TitanFilter::create(MagicDNA::Mutation, $target);
    }

    public static function storeExaminer(
        string $name,
        mixed $handler,
        bool $replace = false,
        bool $pure = true,
    ): bool {
        $name = self::normalizeExaminerName($name);
        if (!self::assertAvailableOpSegmentName($name, MagicDNA::Examination) && $replace === false) // let assert run before check about $replace
            return false;
    
        $isAlias = $handler instanceof TitanFilter;
    
        if(!self::store(
            self::$examiners,
            $name,
            self::prepareDefinition($handler, MagicDNA::Examination),
            $replace,
            MagicDNA::Examination
        ))
            return false;
    
        self::$examinerPurity[$name] = $isAlias
            ? self::examinerIsPure($handler->target)
            : $pure;

        return true;
    }

    public static function hasExaminer(string $name): bool
    {
        return isset(self::$examiners[self::normalizeLookupName($name)]);
    }

    public static function recallExaminer(string $name): ?PrimedAction
    {
        return self::$examiners[self::normalizeLookupName($name)] ?? null;
    }

    public static function examinerIsPure(string $name): bool
    {
        return self::$examinerPurity[self::normalizeLookupName($name)] ?? false;
    }

    public static function linkedExaminer(string $target): TitanFilter
    {
        $target = self::normalizeExaminerName($target);
        if (!isset(self::$examiners[$target])) {
            throw new LogicException("Linked operator [{$target}] must be registered before its alias.");
        }
        return TitanFilter::create(MagicDNA::Examination, $target);
    }

    protected static function operationNameExists(string $name): bool
    {
        $normalized = strtolower($name);
        return isset(self::$mutations[$normalized]) || isset(self::$examiners[$normalized]);
    }

    ///// NamedFilters / Provisioners

    public static function uplinkProvisioner(string $name, mixed $provisioner, bool $replace = false): bool
    {
        self::assertIdentifier($name, MagicDNA::Provisioner);
        $key = strtolower($name);

        if(!self::assertAvailableOpSegmentName($name, MagicDNA::Provisioner))
            return false;

        return self::store(self::$routers, $key, self::prepareDefinition($provisioner, MagicDNA::Provisioner), $replace, MagicDNA::Provisioner);

        // prepareDefinition() unwraps TitanFilter aliases to the target's PrimedAction, falling through to ActionArmory::mobilize() for raw closures / class specs.
        // return self::store(self::$routers, $key, ActionArmory::mobilize($provisioner), $replace, MagicDNA::Provisioner);
    }

    public static function registerFactory(string $name, mixed $factory, bool $replace = false): void
    {
        self::uplinkProvisioner($name, $factory, $replace);
    }

    public static function uplinkFilter(string $name, mixed $factory, bool $replace = false): void
    {
        self::uplinkProvisioner($name, $factory, $replace);
    }

    public static function recallProvisioner(string $name): ?PrimedAction
    {
        return self::$routers[strtolower($name)] ?? null;
    }

    public static function recallFactory(string $name): ?PrimedAction
    {
        return self::recallProvisioner($name);
    }

    /**
     * Create a TitanFilter alias handle for an already-registered provisioner.
     *
     * The returned TitanFilter (dna=Provisioner) is passed to `def()` /
     * `uplinkProvisioner()`. At registration time it is unwrapped to the
     * target's PrimedAction — **same instance**, not a wrapper. Every alias
     * therefore executes the target's closure byte-for-byte with zero overhead.
     *
     *   $cortex->def('_MyAlias', FBrain::linkedProvisioner('_MyTarget'));
     *   F::_MyAlias();  // identical to F::_MyTarget()
     *
     * Mirrors the existing linkedExaminer() / linkedMutation() pattern.
     *
     * @throws LogicException if the target provisioner is not yet registered.
    */
    public static function linkedProvisioner(string $target): TitanFilter
    {
        $target = self::normalizeProvisionerName($target);
        if (!isset(self::$routers[$target])) {
            throw new LogicException("Linked provisioner [{$target}] must be registered before its alias.");
        }
        return TitanFilter::create(MagicDNA::Provisioner, $target);
    }

    protected static function normalizeProvisionerName(string $name): string
    {
        self::assertIdentifier($name, MagicDNA::Provisioner);
        return strtolower($name);
    }

    /** JackPoint::injectParam bridge. It is prepared once and receives the legacy four arguments. */
    public static function setParameterResolver(mixed $resolver): void
    {
        self::$parameterResolver = $resolver === null ? null : ActionArmory::mobilize($resolver);
    }

    public static function parameterResolver(): ?PrimedAction
    {
        return self::$parameterResolver;
    }

    protected static function prepareDefinition(mixed $handler, string|MagicDNA $kind): PrimedAction
    {
        $dna = MagicDNA::convert($kind);

        if ($handler instanceof TitanFilter) {

            if ($handler->dna !== $dna) {
                throw new LogicException("A {$handler->dna->value} alias cannot be registered as a {$dna->value}.");
            }

            // Three-way dispatch — Provisioner added alongside Examination/Mutation.
            $target = match ($dna) {
                MagicDNA::Examination => self::recallExaminer($handler->target),
                MagicDNA::Mutation    => self::recallMutation($handler->target),
                MagicDNA::Provisioner => self::recallProvisioner($handler->target),
                default               => null,
            };

            /// if ($target === null) {
            if (!$target instanceof PrimedAction) {
                throw new LogicException("Linked {$dna->value} [{$handler->target}] must be registered first.");
            }

            return $target;
        }

        return ActionArmory::mobilize($handler);
    }

    /** @param array<string, PrimedAction> $registry */
    protected static function store(array &$registry, string $name, PrimedAction $handler, bool $replace, string|MagicDNA $kind): bool
    {
        $dna = MagicDNA::convert($kind);

        if (isset($registry[$name]) && !$replace) {

            match (self::duplicationStrategy()) {
                'throw' => throw new LogicException("[Filter]_Operation {$dna->value} [{$name}] is already registered; pass replace: true to override it."),
                'ret_false' => \Illuminate\Support\Facades\Log::warning("[Filter]_Operation {$dna->value} [{$name}] is already registered."),
                default => null,
            };

            return false;
        }

        $registry[$name] = $handler;
        return true;
    }

    /**
     * General-purpose filter resolver — the runtime counterpart to the alias trio.
     *
     * Given a name, returns a ready-to-use FilterAdaptor. Resolution order:
     *   1. Exact provisioner           (e.g. '_IsImage' → LateProvisionerFilter)
     *   2. Underscore-prefixed         (e.g. 'IsImage' → '_IsImage')
     *   3. Examiner / Mutation / Source (DynamicFilter)
     *   4. Callable spec                (Class@method, CallableFilter)
     *   5. Logical expression           (f_and(…), etc.)
     *
     * Auto-underscore fallback is what makes `_IsPhoto`'s legacy `make('IsImage')`
     * resolve correctly — the `_IsImage` provisioner is registered with the
     * underscore (EntityHelperus + TitanExaminers follow that convention).
     *
     * NOTE: `make()` is a RUNTIME resolver — it re-resolves on every call.
     *       For boot-time aliasing (share a PrimedAction, zero runtime lookup),
     *       use `linkToProvisioner()` instead. That is the recommended path for
     *       `def('_Alias', …)` — see `_IsPhoto` below.
     *
     *   F::_IsPhoto()      ← alias  (1 lookup, pre-resolved at boot)
     *   $cortex->make('IsImage')  ← resolver (2+ lookups, resolved per call)
    */
    public function x_x_x_make(
        string $name,
        ?string $contextClass = null,
        ?callable $dotResolver = null,
    ): FilterAdaptor {
        return TitanFilter::getByFQCN($name, $contextClass, $dotResolver);
    }

    /**
     * Assert that an "operation segment" name is available for registration
     * under the given DNA kind (Examination | Mutation | ...).
     *
     * Every rejection path — identifier syntax, cross-registry (Examination ⇄
     * Mutation), source conflict, operation conflict — is funnelled through the
     * single duplicationStrategy() gate before any throw/report happens.
    */
    /**
     * Assert that an "operation segment" name is available for registration
     * under the given DNA kind (Examination | Mutation | ...).
     *
     * Every conflict path — cross-registry (Examination ⇄ Mutation),
     * source conflict, and operation conflict — is funnelled through the
     * single duplicationStrategy() gate before any throw/report happens.
     */
    protected static function assertAvailableOpSegmentName(string $name, string|MagicDNA $kind): bool
    {
        // ── Detect conflict (no side effects) ────────────────────────────
        $conflict  = null;
        $dna       = null;
        $exception = null;

        // ── Phase 1: Normalize kind + validate identifier ────────────────
        // Catches only known "user-facing" validation failures; bugs (TypeError,
        // etc.) intentionally bubble up rather than being swallowed by strategy.
        try {
            $dna = MagicDNA::convert($kind);
            self::assertIdentifier($name, $dna);
        } catch (InvalidArgumentException | \ValueError $e) {
            $conflict  = $e->getMessage();
            $exception = $e;   // preserved for the 'throw' branch below
        }

        // ── Phase 2: Detect registry conflicts (only if identifier is valid) ─
        if ($conflict === null) {
            // 1) Cross-registry: Examination ⇄ Mutation  (single isset probe)
            $otherRegistry = match ($dna) {
                MagicDNA::Examination => self::$mutations,
                MagicDNA::Mutation    => self::$examiners,
                default               => null,
            };

            if ($otherRegistry !== null && isset($otherRegistry[$name])) {
                $otherLabel = $dna === MagicDNA::Examination
                    ? MagicDNA::Mutation->value
                    : MagicDNA::Examination->value;

                $conflict = "[Filter]_Operation [{$name}] conflicts: "
                        . "already registered as {$otherLabel}; cannot register as {$dna->value}.";
            }
            // 2) Cross-kind: source conflict
            elseif (self::sourceNameExists($name)) {
                $conflict = "[Filter]_Operation [{$dna->value}] [{$name}] conflicts with an existing source.";
            }
            // 3) Cross-kind: operation conflict
            elseif (self::operationNameExists($name)) {
                $conflict = "[Filter]_Operation [{$dna->value}] [{$name}] conflicts with an existing operation.";
            }
            // 4) Cross-kind: frouter conflict
            elseif (self::provisionerNameExists($name)) {
                $conflict = "[Filter]_Operation [{$dna->value}] [{$name}] conflicts with an existing router.";
            }
        }

        // ── Phase 3: Free name → allowed ─────────────────────────────────
        if ($conflict === null) {
            return true;
        }

        // ── Phase 4: Single decision gate — every conflict exits here ──────────
        match (self::duplicationStrategy()) {
            // Re-throw the ORIGINAL exception (preserves type: InvalidArgumentException
            // for identifier errors, LogicException for registry conflicts).
            'throw'    => throw $exception ?? new LogicException($conflict),
            'ret_false' => report($exception ?? $conflict),
            default    => null,
        };

        return false;
    }

    /**
     * Get the duplicate registration strategy, caching the result statically.
    */
    protected static function duplicationStrategy(): string
    {
        // خواندن و کش کردن مقدار کانفیگ در استاتیک پراپ برای دفعات بعدی
        return self::$duplicateStrategyCache ??= config('krubot.filters.duplicate_register_strategy', 'ret_false');
    }

    public static function hasProvisioner(string $name): bool
    {
        return isset(self::$routers[strtolower($name)]);
    }

    protected static function provisionerNameExists(string $name): bool
    {
        return isset(self::$routers[strtolower($name)]);
    }

    protected static function normalizeNamedExaminerWasOPR(string $name): string
    {
        self::assertIdentifier($name, MagicDNA::Examination);
        return strtolower($name);
    }

    protected static function normalizeExaminerName(string $name): string
    {
        if (in_array($name, self::SYMBOLIC_OPERATORS, true)) {
            return $name;
        }
        self::assertIdentifier($name, MagicDNA::Examination);
        return strtolower($name);
    }

    protected static function normalizeLookupName(string $name): string
    {
        return in_array($name, self::SYMBOLIC_OPERATORS, true) ? $name : strtolower($name);
    }

    protected static function assertIdentifier(string $name, string|MagicDNA $kind): void
    {

        $dna = MagicDNA::convert($kind);

        if (trim($name) === '') {
            throw new \InvalidArgumentException("The {$dna->value} name cannot be empty.");
        }

        /**** if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', $name) !== 1) {
            throw new InvalidArgumentException("Invalid filter {$dna->value} name [{$name}].");
        } ****/
    }
}

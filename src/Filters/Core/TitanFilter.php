<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core;

use Closure;
use InvalidArgumentException;

use KrubiK\Filters\Core\Enums\MagicDNA;

use KrubiK\Filters\F;
use KrubiK\Filters\Core\FBrain;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor, ImportantFilter
};

use KrubiK\Filters\Core\Expressions\LogicalExpressionChip;
use KrubiK\Filters\Builtin\{
    CallableFilter, DynamicFilter, LateProvisionerFilter
};
use LogicException;

use KrubiK\Helpers\JackPoint;        // Import "JackPoint" The Tactical EventHook System

use KrubiK\Invocation\{
    InvocationContext, ArgumentMeta,
    PrimedAction, ActionArmory
};

use ReflectionClass;
use ReflectionException;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;

use Throwable;

use function KrubiK\Filters\normalize_filter;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  TitanFilter  —  RC.9+ Named Filter Resolution Brain             ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * HyperFilterResolver — single named-filter brain.
 * 
 * The single, authoritative entry-point for turning ANY string into
 * a FilterAdaptor. Used by normalize_filter(), ComboCompiler, and
 * TitanTurbine so the resolution order is identical everywhere.
 *
 * Merges, without dropping their contracts:
 * - FilterStringResolver (RC.9+ named resolution + % / : / ^ / @ / :: FQCN brain)
 * - CallableAlias (registry-time DNA alias, normalized once, never re-wrapped on the hot path)
 * - HyperFilterEngineUpdates::resolve / resolveAfterFQCN / resolveDotPrefixFilter / returnsFilterInterface
 * - HyperFilterEngine::adjureFilter FQCN + "Filter" suffix heuristic
 *
 * Invocation, argument binding, and dot-method context inference stay inside
 * ActionArmory. This class never re-implements bindArguments().
 *
 * ── Resolution order ────────────────────────────────────────────────
 *
 *   For any string that reaches this class (AFTER CallableStringResolver
 *   has already processed '%', '/', and ':' → '::'):
 *
 *   1. Dot-prefix '.methodName'
 *      → method on the Nexus class (EmFilter context only)
 *
 *   2. FBrain::recallProvisioner($name)   (custom routes / factories)
 *      e.g. 'OnButton', 'OnCommand', 'OnTextRegex'
 *      Registered via JackPoint::F()->rtx('Name', fn() => ...)
 *
 *   3. FBrain named op / calc / source  ← NEW (RC.9+)
 *      Pure no-argument filter names from the Skills registries.
 *      e.g. 'IsPrivate', 'isPrivate', 'ISPRIVATE' → same filter
 *           'Between'     ← op with required args → SKIPPED (has args)
 *           'HasFile'     ← op with no args       → wraps in closure
 *      Only ops / calcs / sources whose registered callable requires
 *      ZERO or only optional arguments after the implicit $value param
 *      are accepted.  If arguments are required, resolution fails with
 *      a descriptive error so the developer knows to use F::Name(arg).
 *
 *   4. Callable spec (Class::method / Class@method / function name)
 *      → CallableFilter::make($name)
 *
 *   5. Unresolvable → InvalidArgumentException
 *
 * ── Lookup normalisation ─────────────────────────────────────────────
 *
 *   Named filters are stored in FBrain with strtolower keys (operators)
 *   or as-registered (provisioners, sources).  We try both the raw name and
 *   its lowercased form so developers can write 'isprivate', 'IsPrivate',
 *   or 'ISPRIVATE' and get the same filter.
 *
 * ── No-arg requirement ───────────────────────────────────────────────
 *
 *   Only zero-argument (or all-optional-argument) ops/calcs/sources are
 *   usable as bare strings.  The EmFilter attribute cannot pass runtime
 *   arguments to registered callbacks, so accepting e.g. 'Between' would
 *   silently produce a filter that always gets null for its $min/$max.
 *   We detect this and throw early with a clear message.
 *
 * @narrative-identity  Κρόνος Αρβανίτης
 * @narrative-phonetic  KROH-noss ar-vah-NEE-teess /ˈkɾo.nos aɾ.vaˈni.tis/
 * @narrative-origin    The Greece →> Mount Olympus 🇬🇷🌋 (This time. NoT Tartarus;)
 * @narrative-gender    Yang ♂️
 *
 * @ethos Δὸς μοι ποῦ στῶ [F Fulcrum] καὶ κινῶ τὴν γῆν ؛; Πολύτροπος ἀνήρ , Το καλό το παλικάρι ξέρει κι άλλο μονοπάτι
 * @ethos Ἐκ πολλῶν ἕν ؛; Τα πάντα ρεί, Πάντα ἐν πᾶσιν. Πάντα ῥεῖ καὶ οὐδὲν μένει
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class TitanFilter
{
    use LogicalExpressionChip;

    /**
     * Ultra-Performant Hot-Path caches for FQCN string transformation & callable array parsing.
     * Prevents repeated regex / string manipulation on high-throughput execution loops.
     *
     * @var array<string, string>
    */
    private static array $fqcnResolutionCache = [];

    // =========================================================================
    // INSTANCE STATE & METHODS
    // =========================================================================

    public readonly MagicDNA $dna;

    /** Lowercase string value — always equals the MagicDNA case value. */
    public readonly string $kind;

    /**
     * Instanced-Side !
     * When instantiated (via `TitanFilter::create($kind, $target)`),
     * acts as a zero-overhead registry-time TitanFilter!
    */
    private function __construct(
        string|MagicDNA $kind = MagicDNA::Examination,
        public readonly string $target = '',
    ) {
        $this->dna = MagicDNA::convert($kind);
        $this->kind = $this->dna->value;
    }

    /**
     * Factory for creating a registry-time callable alias (100% BC with `CallableAliaXs::make()`).
    */
    public static function create(string|MagicDNA $kind, string $target): self
    {
        return new self($kind, $target);
    }

    /**
     * Expressive Ultra-DX alias for `create()`.
    */
    public static function alias(string|MagicDNA $kind, string $target): self
    {
        return new self($kind, $target);
    }

    /**
     * Resolves any raw filter string into a verified `Filter|FilterAdaptor`.
     *
     * @param  string                                    $name          Raw filter string
     * @param  string|null                               $contextClass  Owner class FQCN (for `%` resolution & `.method` errors)
     * @param  (callable(string): FilterAdaptor)|null  $dotResolver   Optional handler for `.methodName` syntax
    */
    public static function entangle(
        string $name,
        ?string $contextClass = null,
        ?callable $dotResolver = null,
    ): FilterAdaptor {

        // ── Ambient context fallback (one bundle fetch on cold path) ──
        if (($contextClass === null || $dotResolver === null) && F::hasContext()) {
            [$nexusClass, $nexusResolver] = F::contextBundle();
            $contextClass ??= $nexusClass;
            $dotResolver  ??= $nexusResolver;
        }

        // ── Ultra-fast whitespace normalisation ──
        // tab / CR / LF / FF / VT / multiple spaces → single space
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? $name;

        // @Todo:: merge extractLogicalExpression &* isLogicalExpression

        // Special Logical prefixes → force Logical engine after `trim(expression_markers{'$','$=','$:','=>'})`
        if (null !== ($expr = self::extractLogicalExpression($name))) {
            return self::resolveLogicalExpression($expr, $contextClass, $dotResolver);
        }

        // Classic fast path for ordinary logical operators
        if (self::isLogicalExpression($name)) {
            // Logical expressions must NOT be passed through FQCN normalisation
            // (they contain operators that would be corrupted).
            return self::resolveLogicalExpression($name, $contextClass, $dotResolver);
        }

        $name = self::resolveCallableFQCN($name, $contextClass);

        return self::getByFQCN($name, $contextClass, $dotResolver);
    }

    /**
     * Backward-compatible direct invocation for TitanFilter-Side instances, without runtime DI context.
    */
    public function __invoke(mixed ...$arguments): mixed
    {
        $strikeDirective = match ($this->kind) {
            MagicDNA::Examination->value => FBrain::recallExaminer($this->target),
            MagicDNA::Mutation->value    => FBrain::recallMutation($this->target),
            MagicDNA::Provisioner->value => FBrain::recallProvisioner($this->target),  // ← NEW
            default                       => null,
        };

        if ($strikeDirective === null) {
            throw new LogicException("Callable alias target [{$this->target}] is no longer registered.");
        }

        $ctx = null;
        // ── Provisioners are factory closures, NOT value-transformers. ──
        // All arguments pass through as-is (matching F::__callStatic dispatch);
        // InvocationContext::gen(dna: Provisioner) leaves `value` unset.
        if ($this->dna === MagicDNA::Provisioner) {
            $ctx = InvocationContext::gen(dna: MagicDNA::Provisioner);
        }
        else {

            // ── Examiners / Mutators: shift first arg as `value` ──
            $value = array_shift($arguments);
            $ctx = InvocationContext::gen($this->kind, value: $value, primaryValue: true);
        }

        return ActionArmory::launch(
            $strikeDirective,
            $ctx,
            $arguments,
        );
    }

    /**
     * Resilient null-safe resolver of `$this->kind` back to its canonical form as a `MagicDNA` enum case.
    */
    public function dna(): ?MagicDNA
    {
        return MagicDNA::tryFrom($this->kind);
    }

    // =========================================================================
    // ULTRA-DX FILTER TYPE VERIFICATION & CONTRACT ENFORCEMENT
    // =========================================================================

    /**
     * Checks whether a given value is a valid KrubiK `Filter` or `FilterAdaptor`.
    */
    public static function isFilterInstance(mixed $candidate): bool
    {
        return $candidate instanceof Filter || $candidate instanceof FilterAdaptor;
    }

    /**
     * Strictly asserts that a resolved output implements `FilterAdaptor` (or extends `Filter`).
     * Throws a descriptive `InvalidArgumentException` if the contract is violated.
    */
    public static function ensureFilterContracted(mixed $candidate, string $sourceDescription = 'resolved value'): Filter|FilterAdaptor
    {
        if ($candidate instanceof Filter || $candidate instanceof FilterAdaptor) {
            return $candidate;
        }

        $actualType = \get_debug_type($candidate);

        throw new InvalidArgumentException(
            "TitanFilter contract violation: Expected [{$sourceDescription}] to resolve to an instance of "
            . Filter::class . ' or ' . FilterAdaptor::class . ", but got [{$actualType}]."
        );
    }

    /**
     * Resolves ANY input (already a Filter/FilterAdaptor, a string filter/provisioner/callable spec,
     * a callable_array, or a Closure) and guarantees a `Filter|FilterAdaptor` return type.
     *
     * @param  string|null context-class FQCN (where to find .method & :method implementions ???)
     * @param  (callable(string): FilterAdaptor)|null  $dotResolver
    */
    public static function adjureFilter(
        mixed $input,
        ?string $contextClass = null,
        ?callable $dotResolver = null,
    ): Filter|FilterAdaptor {
        // ── a Filter Or FilterAdaptor passed directly: no-op ───────────────────────────────
        if ($input instanceof FilterAdaptor) {
            return $input;
        }

        // strings always delegated to TitanFilter::entangle()
        if (is_string($input)) {
            return self::ensureFilterContracted(
                self::entangle($input, $contextClass, $dotResolver),
                $input,
            );
        }

        // If an array callable (e.g. `['%MyClass', 'check']` or `[MyClass::class, 'check']`) is passed:
        if (is_array($input) && self::canBeSuperCallable($input, $contextClass)) {
            $callableArray = self::resolveToCallableArray($input, $contextClass, instantiate: false);
            return self::ensureFilterContracted(
                CallableFilter::make($callableArray),
                'callable_array',
            );
        }

        // ── Closures, PrimedActions & callables → CallableFilter (mirrors F::gen Behaviour in Phase 1) ────
        if ($input instanceof Closure || $input instanceof PrimedAction || is_callable($input)) {
            return self::ensureFilterContracted(
                CallableFilter::make($input),
                'callable',
            );
        }

        // ── Anything else ⚡ — raw string / array / callable descriptors
        // These arrive when #[EmFilter] arguments were stored raw
        // (e.g. `enchasedEmFilters = ['IsAdmin']`) instead of compiled.
        // adaptTitanFilter() cannot handle them (its first param is
        // typed ReflectionAttribute), so we route through the same
        // normalize_filter pipeline that addFilter() uses.
        return self::ensureFilterContracted(
            normalize_filter($input),
            \get_debug_type($input),
        );
    }

    // DX/BC-aliasy
    public static function resolveToFilter(
        mixed $input,
        ?string $contextClass = null,
        ?callable $dotResolver = null,
    ): Filter|FilterAdaptor {
        return static::adjureFilter($input, $contextClass, $dotResolver);
    }

    /**
     * Resolves `%`, `^`, and `/` inside a standalone class name (without `@` or `::`).
    */
    public static function resolveClassNameTokens(string $classSpec, ?string $contextClass = null): string
    {
        $normalized = str_replace('/', '\\', trim($classSpec));

        if (str_starts_with($normalized, '%')) {
            if ($contextClass !== null && $contextClass !== '') {
                $normalized = self::resolvePercentPrefix($normalized, $contextClass);
            } else {
                $normalized = ltrim(substr($normalized, 1), '.\\');
            }
        } elseif (str_starts_with($normalized, '^')) {
            $tail = ltrim(substr($normalized, 1), '\\');
            $normalized = ActionArmory::caretRoot() !== ''
                ? ActionArmory::caretRoot() . '\\' . $tail
                : $tail;
        }

        return ltrim($normalized, '\\');
    }

    /**
     * Applies `/`, `%`, and `^` transformations while leaving `:` intact so `normalize()`
     * can emit the exact single-colon exception message when a non-static method is addressed with `:`.
    */
    private static function preNormalizeStringTokens(string $spec, ?string $contextClass = null): string
    {
        if (str_contains($spec, '/')) {
            $spec = str_replace('/', '\\', $spec);
        }

        if (str_starts_with($spec, '%')) {
            if ($contextClass !== null && $contextClass !== '') {
                $spec = self::resolvePercentPrefix($spec, $contextClass);
            } else {
                $spec = ltrim(substr($spec, 1), '.\\');
            }
        } elseif (str_starts_with($spec, '^')) {
            $tail = ltrim(substr($spec, 1), '\\');
            $spec = ActionArmory::caretRoot() !== ''
                ? ActionArmory::caretRoot() . '\\' . $tail
                : $tail;
        }

        return $spec;
    }

    /**
     * Resolves `%` relative namespace traversal against `$contextClass`.
     *
     * Examples (when `$contextClass` = `App\Bots\Nexus\AdminNexus`):
     *   - `%Helper@run`        → `App\Bots\Nexus\Helper@run`
     *   - `%.Helper@run`       → `App\Bots\Nexus\Helper@run`
     *   - `%..Shared@run`      → `App\Bots\Shared@run`
     *   - `%...\RootCls@run`   → `App\RootCls@run`
    */
    public static function resolvePercentPrefix(string $spec, string $contextClass): string
    {
        // Strip leading `%`
        $tail = substr($spec, 1);

        // Extract the base namespace of $contextClass (everything before the last `\`)
        $cleanContext = ltrim(str_replace('/', '\\', $contextClass), '\\');
        $lastSep = strrpos($cleanContext, '\\');
        $baseParts = $lastSep !== false
            ? explode('\\', substr($cleanContext, 0, $lastSep))
            : [];

        // Consume leading `.` and `..` segments
        $i = 0;
        $len = strlen($tail);

        while ($i < $len && $tail[$i] === '.') {
            // Count consecutive dots
            $dots = 0;
            while ($i < $len && $tail[$i] === '.') {
                $dots++;
                $i++;
            }

            // Skip optional trailing `\` after dots
            if ($i < $len && $tail[$i] === '\\') {
                $i++;
            }

            // 1 dot = current namespace (no-op)
            // 2 dots = pop 1 level; N dots (N >= 2) = pop (N - 1) levels
            $pops = $dots - 1;
            for ($p = 0; $p < $pops && !empty($baseParts); $p++) {
                array_pop($baseParts);
            }
        }

        $remaining = ltrim(substr($tail, $i), '\\');
        $baseNs = implode('\\', $baseParts);

        return $baseNs !== '' ? $baseNs . '\\' . $remaining : $remaining;
    }

    /**
     * Converts a validated single-colon `Class:method` descriptor into `Class::method`.
    */
    public static function normaliseSingleColon(string $spec): string
    {
        return str_replace(':', '::', $spec);
    }

    public static function flushResolutionCache(): void
    {
        self::$fqcnResolutionCache = [];
    }    

    // ─────────────────────────────────────────────────────────────────────────
    // Helper — Single-Colon Static Method Detection
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * آیا مشخصات از نوع `:staticMethod` است؟
     * قانون: با ":" شروع شود و هیچ ":" دیگری درونش نباشد + شناسه معتبر PHP
    */
    public static function isColonStaticSpec(mixed $spec): bool
    {
        if (!\is_string($spec) || !str_starts_with($spec, ':')) {
            return false;
        }
        $method = substr($spec, 1);
        // هیچ ":" دیگری مجاز نیست + شناسه معتبر
        return $method !== ''
            && !str_contains($method, ':')
            && (bool) preg_match(ActionArmory::PHP_IDENTIFIER_REGEX, $method);
    }

    /**
     * Determine whether `$spec` is a `Class:method` single-colon descriptor.
     *
     * Rules:
     *   - Must NOT contain `::` (already a double-colon spec) or `@` (instance spec).
     *   - Must contain exactly one `:`.
     *   - Both the class part and the method part must be valid PHP identifiers
     *     (the class part may include namespace separators `\`).
     *
     * This guard ensures we never confuse arbitrary strings (e.g. URLs like
     * `http:something` where the right-hand side is not a valid method on an
     * existing class, or multi-colon strings) with a static method spec.
    */
    public static function isSingleColonSpec(string $spec): bool
    {
        // Disqualify if it already uses `::` or `@`
        if (str_contains($spec, '::') || str_contains($spec, '@')) {
            return false;
        }

        // Must contain exactly one `:`
        if (substr_count($spec, ':') !== 1) {
            return false;
        }

        [$class, $method] = explode(':', $spec, 2);
        $class = ltrim(trim($class), '\\');
        $method = trim($method);

        if ($class === '' || $method === '') {
            return false;
        }

        // Validate PHP class name (with optional namespace segments) and method identifier
        $validClass = (bool) preg_match('/^[A-Za-z_\\\\][A-Za-z0-9_\\\\]*$/D', $class);
        $validMethod = (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $method);

        return $validClass && $validMethod;
    }   

    /**
     * Quick syntactic check whether a string looks like a callable descriptor
     * (`%...`, `^...`, `Class::method`, `Class@method`, or `Class:method`).
    */
    public static function looksLikeSuperCallable(string $spec): bool
    {
        $spec = trim($spec);
        if (str_starts_with($spec, '%') || str_starts_with($spec, '^')) {
            return true;
        }

        return str_contains($spec, '::')
            || str_contains($spec, '@')
            || self::isSingleColonSpec($spec);
    } 

    /**
     * Checks whether `$callable` is a valid callable or resolvable callable descriptor.
     * Now seamlessly supports `%`, `^`, `/`, `:`, `::`, `@`, and invokable class strings!
    */
    public static function canBeSuperCallable(mixed $callable, ?string $contextClass = null): bool
    {
        if ($callable instanceof PrimedAction || $callable instanceof Closure) {
            return true;
        }

        if (is_callable($callable)) {
            return true;
        }

        // Dot-method shorthand (`.methodName`) is a valid callable specification when context can be resolved.
        if (self::isDotMethodSpec($callable)) {
            return true;
        }

        // Colon-method shorthand (`:staticMethodName`) is a valid callable specification when context can be resolved.
        if (self::isColonStaticSpec($callable)) {
            return true;
        }

        if (is_string($callable)) {
            $spec = self::resolveCallableFQCN($callable, $contextClass);

            if (str_contains($spec, '@')) {
                [$class, $method] = explode('@', $spec, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);
                return class_exists($class) && method_exists($class, $method);
            }

            if (str_contains($spec, '::')) {
                [$class, $method] = explode('::', $spec, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);
                return class_exists($class) && method_exists($class, $method);
            }

            // §2: Fallback check if single-colon wasn't converted
            if (self::isSingleColonSpec($spec)) {
                [$class, $method] = explode(':', $spec, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);
                return class_exists($class) && method_exists($class, $method);
            }

            // Invokable class name support
            $cleanClass = ltrim($spec, '\\');
            if (class_exists($cleanClass) && method_exists($cleanClass, '__invoke')) {
                return true;
            }
        }

        if (is_array($callable) && count($callable) === 2 && array_is_list($callable)) {
            [$target, $method] = $callable;
            if (is_string($target) && is_string($method)) {
                $resolvedTarget = self::resolveClassNameTokens($target, $contextClass);
                return class_exists($resolvedTarget) && method_exists($resolvedTarget, $method);
            }
            if (is_object($target) && is_string($method)) {
                return method_exists($target, $method);
            }
        }

        return false;
    }    

    /**
     * Normalises any callable input (including `%`, `^`, `/`, `:`, `::`, `@`, arrays, Closures)
     * into `[callable, ReflectionFunctionAbstract, label]`.
     *
     * @return array{0: callable, 1: ReflectionFunctionAbstract, 2: string}
    */
    public static function normalizeFilterSign(
        mixed $callable,
        ?string $label = null,
        ?string $contextClass = null,
        ?object $contextObject = null,
    ): array {
        if ($callable instanceof Closure) {
            $reflection = new ReflectionFunction($callable);

            return [$callable, $reflection, $label ?? ArgumentMeta::closureLabel($reflection)];
        }
        
        // ── Defensive: consult F-Nexus when no explicit context was given ──
        if ($contextClass === null && $contextObject === null) {
            if (F::hasContext()) { // @Todo: check about `F::within()` is supported here
                $contextClass  = F::contextClass();
                $contextObject = F::contextObject();
            }
        }

        if (is_string($callable)) {
            $rawCallable = trim($callable);

            // Dot-method shorthand: `.methodName` → resolve against context object
            if (self::isDotMethodSpec($rawCallable)) {
                $resolved = self::tryResolveDotMethod($rawCallable, $contextObject, null);
                $reflection = ActionArmory::assertMethod($resolved[0]::class, $resolved[1]);
                return [$resolved, $reflection, $label ?? ('.' . $resolved[1])];
            }

            // Colon-method shorthand: `:staticMethodName` → resolve against context class
            if (self::isColonStaticSpec($rawCallable)) {
                $resolved = self::tryResolveColonStatic($rawCallable, $contextClass, $contextObject);
                $reflection = ActionArmory::assertMethod($resolved[0], $resolved[1]);
                return [$resolved, $reflection, $label ?? (':' . $resolved[1])];
            }

            // Pre-normalize `%`, `^`, and `/` while preserving single-colon error messages if needed
            $callable = self::preNormalizeStringTokens($rawCallable, $contextClass);

            // Form 1: `Class@method` — instance (via container) or static
            if (str_contains($callable, '@')) {
                [$class, $method] = explode('@', $callable, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);
                $reflection = ActionArmory::assertMethod($class, $method);
                $target = $reflection->isStatic() ? [$class, $method] : [ActionArmory::makeInstance($class), $method];

                return [$target, $reflection, $label ?? ($class . '@' . $method)];
            }

            // Form 2: `Class::method` — static method
            if (str_contains($callable, '::')) {
                [$class, $method] = explode('::', $callable, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);
                $reflection = ActionArmory::assertMethod($class, $method);
                if (!$reflection->isStatic()) {
                    throw new InvalidArgumentException("Method [{$class}::{$method}] is not static. Use [{$class}@{$method}] for instance methods.");
                }

                return [[$class, $method], $reflection, $label ?? ($class . '::' . $method)];
            }

            // Form 3 (§2): `Class:method` — single-colon static method descriptor
            if (self::isSingleColonSpec($callable)) {
                [$class, $method] = explode(':', $callable, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);
                $reflection = ActionArmory::assertMethod($class, $method);
                if (!$reflection->isStatic()) {
                    throw new InvalidArgumentException(
                        "Method [{$class}:{$method}] is not static. Single-colon syntax is reserved for static methods; use [{$class}@{$method}] for instance methods."
                    );
                }

                return [[$class, $method], $reflection, $label ?? ($class . '::' . $method)];
            }

            // Form 4: plain function name
            if (function_exists($callable)) {
                $reflection = new ReflectionFunction($callable);

                return [$callable, $reflection, $label ?? $callable];
            }

            // Form 5: Invokable Class FQCN string (e.g., `App\Actions\MyInvokable` or `%MyInvokable`)
            $cleanClass = ltrim($callable, '\\');
            if (class_exists($cleanClass) && method_exists($cleanClass, '__invoke')) {
                $reflection = ActionArmory::assertMethod($cleanClass, '__invoke');
                $instance = ActionArmory::makeInstance($cleanClass);

                return [[$instance, '__invoke'], $reflection, $label ?? ($cleanClass . '::__invoke')];
            }
        }

        if (is_array($callable) && count($callable) === 2 && array_is_list($callable)) {
            [$target, $method] = $callable;

            if (is_string($target) && is_string($method)) {
                $resolvedTarget = self::resolveClassNameTokens($target, $contextClass);
                $reflection = ActionArmory::assertMethod($resolvedTarget, $method);
                $normalized = $reflection->isStatic()
                    ? [$resolvedTarget, $method]
                    : [ActionArmory::makeInstance($resolvedTarget), $method];

                return [$normalized, $reflection, $label ?? ($resolvedTarget . '::' . $method)];
            }

            if (is_object($target) && is_string($method)) {
                $reflection = ActionArmory::assertMethod($target::class, $method);

                return [[$target, $method], $reflection, $label ?? ($target::class . '->' . $method)];
            }
        }

        if (is_object($callable) && method_exists($callable, '__invoke')) {
            $reflection = ActionArmory::assertMethod($callable::class, '__invoke');

            return [$callable, $reflection, $label ?? ($callable::class . '::__invoke')];
        }

        if (is_callable($callable)) {
            $closure = Closure::fromCallable($callable);
            $reflection = new ReflectionFunction($closure);

            return [$closure, $reflection, $label ?? ArgumentMeta::callableLabel($callable, $reflection)];
        }

        throw new InvalidArgumentException(
            'Unsupported callable specification. Expected Closure, invokable object, [class, method], '
            . '`Class@method`, `Class::method`, `Class:method`, `%RelativeClass@method`, `^RootClass@method`, or function name.'
        );
    }

    // =========================================================================
    // Dot-Prefix Resolution & jQuery.closest()-inspired Context Discovery
    // =========================================================================

    /**
     * Determine whether the given specification is a valid `.methodName` shorthand.
    */
    public static function isDotMethodSpec(mixed $spec): bool
    {
        if (!\is_string($spec) || !str_starts_with($spec, '.')) {
            return false;
        }

        $method = substr($spec, 1);

        return $method !== '' && (bool) preg_match(ActionArmory::PHP_IDENTIFIER_REGEX, $method);
    }

    /**
     * `:methodName` → [class-string, 'methodName'] (static)
     *
     * اولویت کلاس:
     *  1. $contextClass صریح
     *  2. $contextObject::class
     *  3. inferClosestContext()?->class (فقط اگر auto-detect روشن باشد)
    */
    public static function tryResolveColonStatic(
        string $spec,
        ?string $contextClass = null,
        ?object $contextObject = null,
    ): array {
        $method = substr($spec, 1);

        if ($method === '' || str_contains($method, ':') || !preg_match(ActionArmory::PHP_IDENTIFIER_REGEX, $method)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid colon-static specification "%s". Expected ":methodName" (single leading colon, valid identifier).',
                $spec
            ));
        }

        $class = $contextClass;
        if (($class === null || $class === '') && $contextObject !== null) {
            $class = $contextObject::class;
        }
        if (($class === null || $class === '') && ActionArmory::isAutoDetectDotContextEnabled()) {
            $obj = ActionArmory::inferClosestContext($method);
            $class = $obj !== null ? $obj::class : null;
        }

        if ($class === null || $class === '') {
            throw new InvalidArgumentException(sprintf(
                'Cannot resolve colon-static "%s": no context class available. '
                . 'Pass $contextClass to prepare()/tryResolveColonStatic(), or use it inside an Attribute/Nexus.',
                $spec
            ));
        }

        $class = ltrim($class, '\\');
        $ref = ActionArmory::assertMethod($class, $method);

        if (!$ref->isStatic()) {
            throw new InvalidArgumentException(sprintf(
                'Colon-static specification "%s" resolved to non-static method %s::%s(). '
                . 'Use ".%s" for instance methods.',
                $spec, $class, $method, $method
            ));
        }

        return [$class, $method]; // PHP static callable
    }

    /**
     * Attempt to resolve a dot-prefixed method string (`.methodName`) into `[$object, 'methodName']`.
     *
     * Resolution priority for the target `$object`:
     *  1. Explicit `$contextObject` passed directly to `prepare()` / `invoke()`.
     *  2. Context object carried inside `InvocationContext` (if provided).
     *  3. Closest valid `$this` instance on the call stack via `inferClosestContext()` (when enabled).
     *
     * Note: Symbols `%` and `^` are strictly reserved for Class FQCN resolution and are rejected here.
     *
     * @param  string       $spec           Raw string starting with `.`
     * @param  object|null  $contextObject  Explicitly supplied object context
     * @param  object|null  $invocationCtx  Optional InvocationContext instance
     * @return array{0: object, 1: string}
     *
     * @throws InvalidArgumentException If the method identifier is invalid or no target object can be resolved.
    */
    public static function tryResolveDotMethod(
        string $spec,
        ?object $contextObject = null,
        ?object $invocationCtx = null,
    ): array {
        $method = substr($spec, 1);

        // Enforce strict PHP identifier rules; reject %, ^, ::, @, spaces, or empty strings.
        if ($method === '' || !preg_match(ActionArmory::PHP_IDENTIFIER_REGEX, $method)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid dot-method specification "%s". After the leading dot, a valid PHP method identifier is required (symbols like "%%" and "^" are strictly reserved for Class FQCNs).',
                $spec
            ));
        }

        $target = $contextObject;

        // Try to pull context from InvocationContext if available and no explicit object given.
        if ($target === null && $invocationCtx !== null) {
            // Support both property and method access patterns common in the codebase.
            if (isset($invocationCtx->contextObject) && \is_object($invocationCtx->contextObject)) {
                $target = $invocationCtx->contextObject;
            } elseif (method_exists($invocationCtx, 'getContextObject')) {
                $maybe = $invocationCtx->getContextObject();
                if (\is_object($maybe)) {
                    $target = $maybe;
                }
            } elseif (isset($invocationCtx->owner) && \is_object($invocationCtx->owner)) {
                $target = $invocationCtx->owner;
            }
        }

        // Experimental auto-detect via call-stack walking.
        if ($target === null && ActionArmory::isAutoDetectDotContextEnabled()) {
            $target = ActionArmory::inferClosestContext($method);
        }

        if ($target === null) {
            throw new InvalidArgumentException(sprintf(
                'Cannot resolve dot-method "%s": no context object was provided. '
                . 'Solutions: 1) Pass $contextObject to tryResolveDotMethod()/prepare(), '
                . '2) Use ActionArmory::makeDotResolver($this) when calling TitanFilter, '
                . '3) Enable experimental auto-detection with setAutoDetectDotContext(true). '
                . 'Note: Inside PHP Attributes (#[EmFilter(\'.method\')]) the Attribute processor '
                . 'should always supply a $dotResolver — auto_detect_dot_context is irrelevant there.',
                $spec
            ));
        }

        if (!method_exists($target, $method) && !method_exists($target, '__call')) {
            throw new InvalidArgumentException(sprintf(
                'Resolved context object of class "%s" does not define method "%s()" (from specification "%s").',
                $target::class,
                $method,
                $spec
            ));
        }

        return [$target, $method];
    }

    /**
     * Ultra-DX Universal Resolver: Takes ANY acceptable callable representation
     * (strings with `%`, `^`, `/`, `:`, `::`, `@`, already-valid callable_arrays,
     * invokable objects, Closures, or PreparedCallables) and resolves it into a
     * canonical, ready-to-use `callable_array` (`[object|class-string, method]`)
     * or `[Closure, '__invoke']` when strict 2-element tuple array is needed.
     *
     * @param mixed       $callable     Raw string spec, callable array, object, or Closure.
     * @param string|null $contextClass Optional calling/owner class FQCN for `%` relative resolution.
     * @param bool        $instantiate  If true, `@` (and non-static array specs) will resolve the class instance via Container.
     *                                  If false, returns `[class-string, method]` without instantiating yet.
     * @return array{0: object|class-string, 1: string}
     *
     * @throws InvalidArgumentException If the input cannot be resolved to a valid callable array.
    */
    public static function resolveToCallableArray(
        mixed $callable,
        ?string $contextClass = null,
        bool $instantiate = true,
    ): array {
        // 1. Fast-Path: Already a 2-element array `[target, method]`
        if (is_array($callable) && count($callable) === 2 && array_is_list($callable)) {
            [$target, $method] = $callable;

            if (!is_string($method) || $method === '') {
                throw new InvalidArgumentException('Callable array second element (method name) must be a non-empty string.');
            }

            // If first element is an object, validate method existence and return directly
            if (is_object($target)) {
                ActionArmory::assertMethod($target::class, $method);
                return [$target, $method];
            }

            // If first element is a string, it might contain `%`, `^`, or `/`! Normalize it first:
            if (is_string($target) && $target !== '') {
                $resolvedClass = self::resolveClassNameTokens($target, $contextClass);
                $reflection = ActionArmory::assertMethod($resolvedClass, $method);

                if ($reflection->isStatic() || !$instantiate) {
                    return [$resolvedClass, $method];
                }

                return [ActionArmory::makeInstance($resolvedClass), $method];
            }
        }

        // 2. String Descriptor (`%`, `^`, `/`, `:`, `::`, `@`, or function/invokable class name)
        if (is_string($callable)) {
            $trimmed = trim($callable);
            if ($trimmed === '') {
                throw new InvalidArgumentException('Callable string descriptor cannot be empty.');
            }

            // Normalize `%`, `^`, `/`, and single-colon `:` into canonical form
            $normalizedSpec = self::resolveCallableFQCN($trimmed, $contextClass);

            // Case 2a: `Class@method` (Instance or Static via @)
            if (str_contains($normalizedSpec, '@')) {
                [$class, $method] = explode('@', $normalizedSpec, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);

                $reflection = ActionArmory::assertMethod($class, $method);
                if ($reflection->isStatic() || !$instantiate) {
                    return [$class, $method];
                }

                return [ActionArmory::makeInstance($class), $method];
            }

            // Case 2b: `Class::method` (Note: `Class:method` was already normalized to `::` by resolveCallableFQCN()
            if (str_contains($normalizedSpec, '::')) {
                [$class, $method] = explode('::', $normalizedSpec, 2);
                $class = ltrim(trim($class), '\\');
                $method = trim($method);

                $reflection = ActionArmory::assertMethod($class, $method);
                if (!$reflection->isStatic() && $instantiate) {
                    // Graceful DX: If someone wrote `Class::method` or `Class:method` on an instance method
                    // while requesting callable_array, only strict `normalizeFilterSign()` forbids non-static, or we enforce static:
                    throw new InvalidArgumentException("Method [{$class}::{$method}] is not static. Use [{$class}@{$method}] for instance methods.");
                }

                return [$class, $method];
            }

            // Case 2c: Invokable Class FQCN (e.g. `%MyInvokableAction` or `App\Actions\DoWork`)
            $cleanClass = ltrim($normalizedSpec, '\\');
            if (class_exists($cleanClass) && method_exists($cleanClass, '__invoke')) {
                ActionArmory::assertMethod($cleanClass, '__invoke');
                return [$instantiate ? ActionArmory::makeInstance($cleanClass) : $cleanClass, '__invoke'];
            }

            // Case 2d: Global/Namespaced function string -> wrap in Closure and return [Closure, '__invoke']
            if (function_exists($normalizedSpec)) {
                return [Closure::fromCallable($normalizedSpec), '__invoke'];
            }
        }

        // 3. PrimedAction instance -> extract its underlying Closure
        if ($callable instanceof PrimedAction) {
            return [$callable->closure(), '__invoke'];
        }

        // 4. Closure instance -> `[Closure, '__invoke']` is a valid PHP callable array!
        if ($callable instanceof Closure) {
            return [$callable, '__invoke'];
        }

        // 5. Invokable Object instance
        if (is_object($callable) && method_exists($callable, '__invoke')) {
            ActionArmory::assertMethod($callable::class, '__invoke');
            return [$callable, '__invoke'];
        }

        throw new InvalidArgumentException(
            'Unsupported callable input for callable_array resolution. Expected `Class@method`, `Class::method`, `Class:method`, '
            . '`%RelativeClass@method`, `^RootClass@method`, `[ClassOrObject, method]`, invokable object/class, or Closure.'
        );
    }

    /**
     * Resolves a raw callable string descriptor by applying:
     *   - Forward-slash `/` to namespace backslash `\` conversion
     *   -  `%` relative namespace prefix resolution against `$contextClass`
     *   - `^`: Caret root-namespace prefix resolution (configurable via `configureCaretRoot`)
     *   - Single-colon `Class:method` normalisation into `Class::method`
     *
     * Equipped with an in-memory hot-path cache for zero-overhead repeated calls.
    */
    public static function resolveCallableFQCN(string $spec, ?string $contextClass = null): string
    {
        $cacheKey = ($contextClass ?? '') . "\0" . $spec;
        if (isset(self::$fqcnResolutionCache[$cacheKey])) {
            return self::$fqcnResolutionCache[$cacheKey];
        }

        $resolved = trim($spec);

        //Convert forward slashes to namespace backslashes
        if (str_contains($resolved, '/')) {
            $resolved = str_replace('/', '\\', $resolved);
        }

        // Resolve `%` relative namespace prefix
        if (str_starts_with($resolved, '%')) {
            if ($contextClass !== null && $contextClass !== '') {
                $resolved = self::resolvePercentPrefix($resolved, $contextClass);
            } else {
                $resolved = ltrim(substr($resolved, 1), '.\\');
            }
        }

        // Configurable `^` prefix support (checked BEFORE single-colon so `^Class:method` works seamlessly!)
        if (str_starts_with($resolved, '^')) {
            $tail = ltrim(substr($resolved, 1), '\\');
            $resolved = ActionArmory::caretRoot() !== ''
                ? ActionArmory::caretRoot() . '\\' . $tail
                : $tail;
        }

        // Normalise single-colon `Class:method` → `Class::method`
        if (self::isSingleColonSpec($resolved)) {
            $resolved = self::normaliseSingleColon($resolved);
        }

        // Prevent unbounded memory growth in long-running workers
        if (count(self::$fqcnResolutionCache) > 4096) {
            self::$fqcnResolutionCache = [];
        }

        return self::$fqcnResolutionCache[$cacheKey] = $resolved;
    }

    /**
     * Same as `entangle()`, but assumes `resolveCallableFQCN()` has ALREADY
     * been applied to `$name`. Avoids double-normalisation when the caller
     * has already pre-processed the string.
     *
     * Every branch is strictly verified via `ensureFilterContracted()` to guarantee
     * a valid `Filter|FilterAdaptor` return value.
     *
     * @param  (callable(string): FilterAdaptor)|null  $dotResolver
    */
    public static function getByFQCN(
        string $name,
        ?string $contextClass = null,
        ?callable $dotResolver = null,
    ): FilterAdaptor {

        // ── Ambient context fallback (one bundle fetch on cold path) ──
        if (($contextClass === null || $dotResolver === null) && F::hasContext()) {
            [$nexusClass, $nexusResolver] = F::contextBundle();
            $contextClass ??= $nexusClass;
            $dotResolver  ??= $nexusResolver;
        }

        // ── Ultra-fast whitespace normalisation ──
        // tab / CR / LF / FF / VT / multiple spaces → single space
        $name = preg_replace('/\s+/u', ' ', trim($name)) ?? $name;

        // ── Ultra-fast Logical Expression path (AND / OR / NOT + nested parentheses)
        // Only pure registered no-arg filters + Source (null/false → false). 
        // All other comparison/math operators are intentionally ignored.
        if (self::isLogicalExpression($name)) {
            return self::resolveLogicalExpression($name, $contextClass, $dotResolver);
        }

        // ── Step 1: `.methodName` dot-prefix (Nexus context only) ────────────
        // Handle dot-prefixed filter resolution and validation
        if (str_starts_with($name, '.') || str_starts_with($name, ':')) {

            if ($dotResolver === null && is_string($contextClass) && $contextClass !== '') {
                $dotResolver = ActionArmory::resolverFor($contextClass);
            }

            if ($dotResolver !== null) {
                return self::ensureFilterContracted($dotResolver($name), "dot-prefixed filter [{$name}]");
            }

            $ctx = $contextClass ?? 'global';
            throw new InvalidArgumentException(
                "Dot-prefixed filter [{$name}] cannot be resolved in [{$ctx}] context: "
                . "dot-method syntax (.methodName) is only valid inside a Nexus class definition."
            );
        }

        // ── Step 2: Registered Provisioner (LAZY) ────────────────────────────────────────
        $provisioner = FBrain::recallProvisioner($name);
        if ($provisioner !== null) {
            // ⚡ LAZY: do NOT invoke the router at compile-time.
            //
            // Calling the router here (as the old code did) invokes it with NO
            // update context, so any `IsAdmin`-style router that consults the
            // current user returns `false` and freezes this filter into an
            // always-fail singleton — permanently rejecting everyone including
            // admins.
            //
            // Instead we return a deferred filter whose __invoke re-invokes
            // the router with the REAL per-update InvocationContext.  The
            // router can then look at F::user(), F::context(), filter_context
            // etc. and return the correct verdict for each caller.

            // ⚡ DEFERRED: The router is invoked only when the filter runs, 
            // ensuring access to the correct update context.
            return LateProvisionerFilter::make($provisioner, $name);

            
            // ⚡ NEW — lazy wrap when the router eagerly returns a bool.
            //
            // A router that returns `true`/`false` at compile time is a bug:
            // it evaluates before any update context exists.  Instead of
            // silently freezing the result into defaultTrue()/alwaysFail()
            // (which turns "IsAdmin" into "always pass"), we wrap the router
            // in a lazy filter that re-invokes it per update with the proper
            // InvocationContext.  At runtime the router can then consult
            // F::user()/F::context()/filter_context and return the correct
            // verdict for each guest/admin invocation.
        }

        // ── Step 3: Registered Named Examiner / Mutator / Source ───
        $namedFilter = self::tryNamedFilter($name);
        if ($namedFilter !== null) {
            return self::ensureFilterContracted($namedFilter, "named filter [{$name}]");
        }

        // ── Step 4: Look for Registered Provisioner, defined with prefixe:'_' ────────────────────────────────────────
        $provisioner = FBrain::recallProvisioner('_'.$name);
        if ($provisioner !== null) {
            return LateProvisionerFilter::make($provisioner, $name);
        }

        // ── Step 5: Callable Specification (`Class@method`, `Class::method`, `Class:method`) ─
        if (self::canBeSuperCallable($name, $contextClass)) {
            return self::ensureFilterContracted(CallableFilter::make($name), "callable filter [{$name}]");
        }

        // ── Step 6: Nothing matched ──────────────────────────────────────────
        $ctx = $contextClass !== null ? " (in {$contextClass})" : '';
        throw new InvalidArgumentException(
            "Unknown filter or provisioner string [{$name}]{$ctx}. "
            . "Valid forms: a registered provisioner, a no-arg registered filter name (e.g. 'HasFile'), "
            . "a callable spec ('Class@method', 'Class::method', 'Class:method', '%RelativeClass@method'), "
            . "or '.methodName' inside a Nexus class. "
            . "If the filter requires arguments, use the F:: DSL instead: F::Between(1, 100)."
        );
    }

    /**
     * Attempt to resolve `$name` as a registered no-arg Examiner (op),
     * Mutation (calc), or Source (src).
     *
     * Returns `null` if `$name` is not registered in any of the three buckets.
     * Throws `InvalidArgumentException` if `$name` IS registered as an op or
     * calc but requires runtime arguments beyond the running value.
    */
    public static function tryNamedFilter(string $name): ?FilterAdaptor
    {
        $candidates = [$name];
        $lower = strtolower($name);
        if ($lower !== $name) {
            $candidates[] = $lower;
        }

        // A. Examiner (op)
        foreach ($candidates as $key) {
            $examiner = FBrain::recallExaminer($key);
            if ($examiner !== null) {
                self::assertNoRequiredArgs($examiner->reflection(), $name, MagicDNA::Examination->value);
                return self::wrapAsFilter($key, $examiner, MagicDNA::Examination);
            }
        }

        // B. Mutation (calc)
        foreach ($candidates as $key) {
            $mutation = FBrain::recallMutation($key);
            if ($mutation !== null) {
                self::assertNoRequiredArgs($mutation->reflection(), $name, MagicDNA::Mutation->value);
                return self::wrapAsFilter($key, $mutation, MagicDNA::Mutation);
            }
        }

        // C. Source (src) — sources bind their arguments at registration time
        foreach ($candidates as $key) {
            if (FBrain::hasSource($key)) {
                return self::wrapAsFilter($key, null, MagicDNA::Source);
            }
        }

        return null;
    }

    /**
     * Wrap a registered Examiner / Mutation / Source into a lightweight
     * FilterAdaptor implementation using the refactored DynamicFilter class.
     *
     * @param string             $key             The unique identifier/key for the underlying action.
     * @param PrimedAction|null  $strikeDirective The compiled strike/action directive or payload.
     * @param MagicDNA           $kind            The execution DNA type.
     * 
     * @return FilterAdaptor Returns the initialized filter implementation instance.
     */
    public static function wrapAsFilter(
        string $key,
        ?PrimedAction $strikeDirective,
        MagicDNA $kind,
    ): FilterAdaptor {
        return DynamicFilter::make($key, $strikeDirective, $kind);
    }

    /**
     * Verify that a registered op/calc has no required parameters beyond
     * position 0 (the running value). If it does, throw a helpful error
     * directing the user to misusing `F::$name(...)`.
    */
    private static function assertNoRequiredArgs(
        ReflectionFunctionAbstract $reflection,
        string $displayName,
        string $kind,
    ): void {
        $params = $reflection->getParameters();

        // Parameter 0 is the running value ($v/$update/$currentValue) — skip it
        foreach (array_slice($params, 1) as $param) {
            if (!$param->isOptional() && !$param->isVariadic() && !$param->allowsNull()) {
                throw new InvalidArgumentException(
                    "Registered {$kind} filter [{$displayName}] requires argument [\${$param->getName()}] "
                    . "and cannot be used as a bare string filter. "
                    . "Use F::{$displayName}(...) instead."
                );
            }
        }
    }

    // =========================================================================
    // BACKWARD-COMPATIBLE STATIC PROXY METHODS
    // =========================================================================
    // Any existing code calling `entangleCallableFQCN($spec, $ctx)`
    // or `self::looksLikeSuperCallable($spec)` (as previously done on
    // `HyperFStringer`) will continue to work with zero breaking changes!

    public static function prepare(mixed $callable, ?string $label = null, ?string $contextClass = null): PrimedAction
    {
        return ActionArmory::mobilize($callable, $label, $contextClass);
    }

    /**
     * Dual-check important detection:
     *   (a) Explicit `ImportantFilter` subclass   → instanceof (O(1))
     *   (b) Duck-typed `important() === true`     → any FilterAdaptor may opt-in
     *
     * Consumed by `MagicFilter::_combineWith()`, `runCompiledMethodFilters()`,
     * `AndFilter`/`OrFilter`, and any future engine that needs to know whether a
     * filter must run even after a preceding sibling in an AND-chain has soft-rejected.
     *
     * Zero allocation, no reflection, safe for the hot path (~2ns per call).
    */
    public static function isImportant(mixed $candidate): bool
    {
        if (!$candidate instanceof FilterAdaptor) {
            return false;
        }

        // Fast path: explicit opt-in subclass.
        if ($candidate instanceof ImportantFilter) {
            return true;
        }

        // Duck-typed: any FilterAdaptor overriding important() === true.
        // (method_exists is cached by Zend; second call ≈ 1ns.)
        return \method_exists($candidate, 'important') && $candidate->important() === true;
    }

    /**
     * Custom Ultra-Performant Autoloader for Krubot RC.9
     * Optimized for PHP 8.2+ and High-Concurrency Systems.
     * 
     * [Strict Mode Enabled - Direct Map Routing for Monolithic & Modular Definitors]
    */
    // Exact Base Namespace for KrubiK Filters
    private const FBOXZ_NAMESPACE = 'KrubiK\\Filters\\';
    // Cached targets mappings for `registerSkillBoxes()`
    private static ?array $skillBoxes = null;
    /**
     * Register the skill box autoloader.
     * 
     * @throws \TypeError If the provided autoloader callback is invalid or arguments mismatch.
     * @throws \RuntimeException If the autoloader fails to register into the PHP SPL stack.
    */
    public static function registerSkillBoxes(): void // deliverFilterBoxez()
    {

        spl_autoload_register(static function (string $class): void {

            if (!str_starts_with($class, TitanFilter::FBOXZ_NAMESPACE)) {
                return;
            }
            
            // Physical Root Path acording to static::FBOXZ_NAMESPACE
            // Corrected baseDir pointing to package'z `src/Filters/` (since this TitanFilter class lives in src/Filters/Core/)
            $baseDir = dirname(__DIR__) . DIRECTORY_SEPARATOR;

            $relativeClass = substr($class, strlen(TitanFilter::FBOXZ_NAMESPACE));
            $filePath = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

            // 1. Direct hit on standard file path structure
            if (\file_exists($filePath)) {
                require_once $filePath;
                return;
            }

            $defaultSkillBoxes = [

                // Strict Monolithic Routing Table supporting both string (single path) 
                // and array (multiple candidates) with clean forward-slashes.
                //
                // Using clean forward-slashes replaced dynamically for ultimate performance and readability.

                'MessageFilters' => 'Skills/Provisioners/MessageSkillBox.php',

                'ActionFilters'  => [ // arr-example for self-documenting the code.
                    'Skills/Provisioners/ActionSkillBox.php',
                    'Skills/Provisioners/Definitors/BoxToolika/ActionFilters.php',
                ],
                'RoutingFilters' => 'Skills/Provisioners/RoutingSkillBox.php',
            ];

            /**
             * Cached targets mapping retrieved dynamically from Laravel 12+ config 
             * with zero performance penalty on subsequent class lookups.
             * 
             * Config path: config('krubot.filters.skillboxes')
            */
            if (TitanFilter::$skillBoxes === null && \function_exists('config')) {
                // Fallback array if config() is not yet booted or key is missing
                TitanFilter::$skillBoxes = config('krubot.filters.skillboxes', $defaultSkillBoxes);
            }
            TitanFilter::$skillBoxes ??= $defaultSkillBoxes;

            $keys = array_keys(TitanFilter::$skillBoxes);
            for ($i = 0, $n = count($keys); $i < $n; $i++) {
                $keyword = $keys[$i];

                /**
                 * Strict Boundary Check:
                 * Ensures the keyword (e.g., 'ActionFilters') is an exact segment or valid parent segment 
                 * within the KrubiK\Filters sub-namespaces, supports deep structures (like ActionFilters\Manage\DB::Class)
                */
                if (str_contains($relativeClass, '\\' . $keyword . '\\')) {
                    $candidates = TitanFilter::$skillBoxes[$keyword];

                    // Normalize single string definition to an array seamlessly
                    if (is_string($candidates)) {
                        $candidates = [$candidates];
                    }

                    for ($j = 0, $m = count($candidates); $j < $m; $j++) {
                        $candidate = $candidates[$j];

                        // Clean replacement of slashes to perfectly match real directory-separator acording to Active OS (If it's not linux)
                        if(DIRECTORY_SEPARATOR !== '/')
                            $candidate = str_replace('/', DIRECTORY_SEPARATOR, $candidate);

                        $candidatePath = $baseDir . $candidate;
                        // If the monolithic file exists, require it once!
                        if (\file_exists($candidatePath)) {
                            require_once $candidatePath;

                            // Check if the class available (including deep sub-namespaces)
                            // Tip: Use false as second parameter to prevent infinite recursion loop
                            if (\class_exists($class, false)) {
                                return;
                            }
                        }
                    }
                }
            }

            // Only log if it strictly starts with our namespace but couldn't be resolved anywhere in the paths
            error_log("TitanFilter SkillBox Autoloader: Class [$class] not found at resolved paths");
        }, throw: true, prepend: true);
    }

    /**
     * Cache status to emulate require_once behavior across install() static calls.
    */
    public static bool $installed = false;

    /**
     * Ordered-Map of deployable skills with their active installation status.
     * Key:   FQCN of each Skill-Installer
     * Value: bool  (installation state; false until ::install()/::deploySkill() flips it)
     *
     * Lazily populated from config('titan-filter.skills') — config is a plain
     * array of FQCNs (no status). This class builds the status map internally
     * via array_fill_keys() for maximum performance.
     *
     * @var array<class-string, bool>|null
    */
    protected static ?array $deployedSkills = null;
    // after resolveSkills() it Will be Like :::
    /**
     * Ordered-Map of deployable skills with their active installation status.
     * Key: FQCN (Fully Qualified Class Name of each Skill-Installer)
     * Value: bool (Installation status; currently off until `::install()` runs installation for each of them)
     * 
     * @var array<class-string, bool>
    *-//=>
    protected static array $deployedSkills = [
        \KrubiK\Filters\Skills\Sources\MagicDataSources::class => false,
        \KrubiK\Filters\Skills\TitanExaminers::class => false,
        \KrubiK\Filters\Skills\TitanMutators::class => false,
        ...
    ]
    *****************/

    /**
     * Lazy-init the skills map from config.
     *
     * Uses the null-coalescing assignment (??=) for one-shot init; array_fill_keys()
     * builds the FQCN=>false map in a single C-level pass (fastest method possible).
     *
     * @return array<class-string, bool>
    */
    protected static function resolveSkills(): array
    {
        return static::$deployedSkills ??= \array_fill_keys(
            (array) \config('krubot.filters.skills', []),
            false
        );
    }

    /**
     * Deploys a single skill by its FQCN with robust error handling and state tracking.
     * 
     * @param class-string $skillClass
     * @return bool Returns true on successful deployment, false otherwise.
     *
     * @throws \Error Fatal errors, type errors, or call-to-undefined method/class issues.
     * @throws \Exception Standard runtime exceptions thrown during skill deployment.
     * @throws \Throwable Catch-all for any unexpected runtime exceptions or errors bubbling up.
    */
    public static function deploySkill(string $skillClass): bool
    {
        // Fast path: Check if already deployed according to the tracking array
        // Note: a `false`/failed/unknown entry is NOT treated as deployed.
        if (static::$deployedSkills[$skillClass] ?? false) {
            // @Bug: Retries for failed deployments...
            return true;
        }

        // Ensure compatible class exists before calling static method dynamically
        if (\class_exists($skillClass) && \method_exists($skillClass, 'deploySkill')) {

            $deployResult = $skillClass::deploySkill();
            $boolDeployResult = $deployResult !== false && $deployResult !== 0; // null|void acts as a silent true.
            
            // Explicitly Update state in map (supports dynamically passed FQCNs too)
            static::$deployedSkills[$skillClass] = $boolDeployResult;
            
            return $boolDeployResult;
        }

        return false;
    }

    public static function deployed(string $skillClass): bool
    {
        return isset(static::$deployedSkills[$skillClass]) && static::$deployedSkills[$skillClass] === true;
    }

    /**
     * Installs and deploys all registered skills efficiently.
     * 
     * @return int|bool Returns operation count on success, or true if already cached.
    */
    public static function install(): int|bool
    {

        if(static::$installed)
            return true;

        $ops = 0;

        // Initialize parameter resolver once
        JackPoint::F()->parameterResolver([JackPoint::class, 'injectParam']);
        $ops++;

        // Ensure map is built from config before iterating.
        $skills = static::resolveSkills();

        // Iterate through associative array and explicitly update the static array state
        foreach ($skills as $skillClass => $isDeployed) {

            // Skip if already deployed individually
            if ($isDeployed) {
                continue;
            }

            try {

                // Calling the deploySkill method which might throw some exceptions
                if (static::deploySkill($skillClass))
                    $ops++;

            } catch (Throwable $th) {
                // Handle exception gracefully (mimicking original ExtendedRouters behavior)
                if (\str_ends_with($skillClass, 'CoreSources')) {
                    dd($th);
                }
                
                report($th);
            }
        }

        // Lock installation status in static property cache
        static::$installed = true;

        return $ops;
    }
}

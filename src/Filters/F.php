<?php

declare(strict_types=1);

namespace KrubiK\Filters;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
// use KrubiK\Filters\Core\MagicFilter;

use KrubiK\Filters\Core\{
    FBrain, MagicFilter
};
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Enums\Combinator;

use KrubiK\Invocation\{
    ActionArmory, InvocationContext
};

use KrubiK\Filters\Builtin\Logic\{
    InvertFilter, AndFilter, OrFilter, BranchFilter
};

use KrubiK\Filters\Skills\DpTree\OnMagicFacade as MagicDpTree;

use KrubiK\Filters\Core\Routing\RoleSpec;

use Closure;
use BadMethodCallException;

use function KrubiK\Filters\{
    f_gen, f_and, f_or, f_not, f_branch
};

/***
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  KrubiK\Filters\F  —  RC.9  Static DSL Facade                    ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Static DSL facade.  The same namespace also exposes a constant named F
 * (a root MagicFilter instance) for the `F->` call style.
 *
 * RC.9+ additions:
 *   F::gen(...)  — polymorphic filter factory
 *   F::and(...)  — AND combinator
 *   F::or(...)   — OR combinator
 *   F::not(...)  — NOT wrapper
 *
 * All four delegate to the namespace-level f_* functions so that
 * `F::gen()` and `f_gen()` and `F->gen()` are identical in behaviour.
 * 
 * 
// ── بدون context: رفتار قبلی حفظ می‌شود ──
F::gen('.isOwner');                 // ❌ Exception (رفتار صحیح — نیاز به context)
F::gen(':deposit');                 // ❌ Exception (رفتار صحیح)

// ── با context (شیء): هر دو کار می‌کنند ──
F::primeContext($this);             // $this داخل Nexus
F::gen('.isOwner');                 // ✓ [ $this, 'isOwner' ]
F::gen(':deposit');                 // ✓ [ static::class, 'deposit' ]
F::gen('.isOwner & .hasActivePlan');// ✓ در LogicalExpression
F::gen('IsAdmin & (HasFile | !.isBanned)'); // ✓
F::gen('$: .canDeposit & HasWallet');       // ✓
F::gen('`:deposit` & .isOwner');            // ✓
F::flushContext();                          // ✨ Laxarus / Octane safe

// ── با context (فقط FQCN): :staticMethod کار می‌کند، .method نه ──
F::primeContext(MyNexus::class);
F::gen(':deposit');                 // ✓ [ MyNexus::class, 'deposit' ]
F::gen('.isOwner');                 // ❌ رفتار صحیح: نیاز به instance دارد

// ── Scoped (امن در middleware / queue jobs) ──
F::with($this, fn() => F::gen('.isOwner & .hasPlan'));

// ── پرفورمنس: context صریح > context محیطی ──
F::gen('.isOwner', ['contextObject' => $obj]) // همیشه سریع‌ترین مسیر


// ---------- #G2# ------------
F::primeContext($obj1);                                  // memo: null
F::gen('.a');                                            // memo: R1 (for $obj1)

F::with($obj2, function() {                       // save R1, set memo=null
    F::gen('.b');                                        // memo: R2 (for $obj2)

    F::with($obj3, function() {                   // save R2, set memo=null
        F::gen('.c');                                    // memo: R3 (for $obj3)
    });                                                  // restore R2, ctx=$obj2

    F::gen('.d');                                        // hits R2 ✓
});                                                      // restore R1, ctx=$obj1

F::gen('.e');                                            // hits R1 ✓

*//**
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class F
{

    use MagicDpTree;

    /**
     * Current ambient target (object instance or FQCN) for zero-arg DSL resolution of '.method' OR ':staticMethods'.
    */
    private static object|string|null $nexusContext = null;

    /**
     * Single-slot memo of the current context's resolver.
     * Built once per prime; subsequent reads are ~2ns.
     *
     * @var Closure|null
     */
    private static ?Closure $activeResolver = null;

    private function __construct() {}

    /**
     * Provisioners take precedence; otherwise a registered source or
     * ordinary attribute is returned as a lazy MagicFilter chain.
    */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        $provisioner = FBrain::recallProvisioner($name);
        if ($provisioner !== null) {
            return ActionArmory::launch(
                $provisioner,
                InvocationContext::gen(dna: MagicDNA::Provisioner),
                $arguments,
            );
        }

        // 2) Source — MUST come BEFORE underscore-provisioner fallback
        if (FBrain::hasSource($name)) {
            return MagicFilter::forge()->source($name, ...$arguments);
        }

        // 3) Underscore-prefixed provisioner fallback
        $provisioner = FBrain::recallProvisioner('_'.$name);
        if ($provisioner !== null) {
            return ActionArmory::launch(
                $provisioner,
                InvocationContext::gen(dna: MagicDNA::Provisioner),
                $arguments,
            );
        }
    
        // 4) BareOperators Era
        if ($arguments !== []) {
            throw new BadMethodCallException(
                "Unknown filter factory or source [{$name}]. Register a factory/source first, "
                . 'or use F::attr() for an attribute path.'
            );
        }

        return MagicFilter::forge()->attr($name);
    }

    public static function forge(): MagicFilter
    {
        return MagicFilter::forge();
    }

    public static function root(): MagicFilter
    {
        return MagicFilter::forge();
    }

    public static function src(string|int $name): MagicFilter
    {
        return MagicFilter::forge()->src($name);
    }

    public static function attr(string|int $name): MagicFilter
    {
        return MagicFilter::forge()->attr($name);
    }

    public static function path(string $path): MagicFilter
    {
        return MagicFilter::forge()->path($path);
    }

    // ── § F::gen() § — the polymorphic multi-input factory ────────────

    /**
     * Turn ANY mix of filter descriptors into an armed FilterAdaptor.
     * Root-only on instance side.
     *
     * @see f_gen()  for the full polymorphic input contract.
    */
    public static function gen(mixed ...$filters): FilterAdaptor
    {
        return f_gen(...$filters);
    }

    // ── and / or / not ────────────────────────────────────────────

    /**
     * Compose multiple filter descriptors with AND logic.
     * accepts any mix of descriptors.
     *
     * Identical to `f_and()` — accepts the same polymorphic inputs.
    */
    public static function and(mixed ...$filters): AndFilter
    {
        return f_and(...$filters);
    }

    /**
     * Compose multiple filter descriptors with OR logic.
     * accepts any mix of descriptors.
     *
     * Identical to `f_or()` — accepts the same polymorphic inputs.
    */
    public static function or(mixed ...$filters): OrFilter
    {
        return f_or(...$filters);
    }

    /**
     * Wrap a single filter descriptor in a logical NOT.
     *
     * Identical to `f_not()`.
    */
    public static function not(mixed ...$filters): InvertFilter
    {
        return f_not(...$filters);
    }

    /**
     * Static facade entry point for `dptree::branch`.
     *
     * Create a Copy-on-Write BranchFilter with all-match semantics
     * (dptree-style routes: every branch walked independently, last-write-wins).
     *
     * Delegates to `f_branch()` — see that helper for full DX.
    */
    public static function gates(mixed ...$gates): BranchFilter
    {
        return f_branch(...$gates);
    }

    /**
     * Alias for F::branch — kept for symmetry with BranchFilter::gates().
     * NOTE: F::gates uses the SAME all-match semantics as F::branch.
     * For short-circuit (dptree-standard first-match), use BranchFilter::gates() directly.
    */
    public static function branch(mixed ...$branches): BranchFilter
    {
        return f_branch(...$branches);
    }

    public static function scxGates(mixed ...$branches): BranchFilter
    {
        return BranchFilter::scxGates(...$branches);
    }

    /**
     * Ultra-DX role gate instead of repeat the complex `::gen()`.
     *
     *   F::roleGate('admin|is_admin')     // OR
     *   F::roleGate('admin&verified')     // AND
     *   F::roleGate(['admin', 'editor'])  // OR over list
     *   F::roleGate('admin', 'editor')    // OR over spreadz
     *
     * Resolves roles via the same canonical path as EpicEngine::authorizeAccessRequest():
     *   $bot->resolvedUser() → resolveQuantumUser() → Spatie User OR VirtualIdentity
     *
     * Dependency on the Only source of truth the `#RoleSpec` parser.
    */
    public static function roleGate(string|array ...$roles): FilterAdaptor
    {
        /*
         * @var string|array $roleSpec
         * Normalize variadic input parameters into a unified spec structure.
        */
        $roleSpec = count($roles) === 1 ? $roles[0] : $roles;

        if(\is_array($roleSpec) && \count($roleSpec) === 1 && \is_array($roleSpec[0]))
            $roleSpec = $roleSpec[0];

        // Parse "a|b" → OR, "a&b" → AND, spread|array → OR
        [$roleList, $requireAll] = RoleSpec::parse($roleSpec);

        return self::gen(static function (mixed $u, array $context = []) use ($roleList, $requireAll): bool {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;

            $user = null;

            // Defensive build: LateProvisionerFilter currently passes raw $context
            if (!$fc instanceof InvocationContext) {
                $bot = $context['bot'] ?? null;
                if (!$bot instanceof \KrubiK\Krubot) {
                    return false;
                }

                $user = $bot?->resolvedUser();

            }
            else {
                // Canonical production path — same as EpicEngine::authorizeAccessRequest()
                // $fc->bot->user() → resolveQuantumUser() → customUserResolver ?? User::findByQuantumId()
                $user = $fc->bot?->resolvedUser();
            }

            if ($user === null || !method_exists($user, 'hasAnyRole')) {
                return false;
            }

            // Eloquent User (Spatie) and VirtualIdentity both implement hasAnyRole(array|...spread)
            if ($requireAll) {
                foreach ($roleList as $role) {
                    if (!$user->hasAnyRole([$role])) {
                        return false;
                    }
                }
                return true;
            }

            return $user->hasAnyRole($roleList)
                || (method_exists($user, 'hasAnyPermission')
                    && $user->hasAnyPermission($roleList));
        });
    }

    // =========================================================================
    // CONTEXT NEXUS — Ambient resolution for `.method` / `:staticMethod` DSLs
    // =========================================================================

    /**
     * Bind an object or class-string as the ambient context.
     * Idempotent: re-priming with the SAME reference does not invalidate
     * the cached resolver.
    */
    public static function primeContext(object|string $context): void
    {
        if (self::$nexusContext !== $context) {     // identity check
            self::$nexusContext = $context;
            self::$activeResolver = null;   // invalidate memo
        }
    }

    public static function context(): object|string|null
    {
        return self::$nexusContext;
    }

    public static function hasContext(): bool
    {
        return self::$nexusContext !== null;
    }

    public static function contextClass(): ?string
    {
        $ctx = self::$nexusContext;

        return match (true) {
            \is_object($ctx) => $ctx::class,
            \is_string($ctx) => $ctx,
            default          => null,
        };
    }

    public static function contextObject(): ?object
    {
        return \is_object(self::$nexusContext) ? self::$nexusContext : null;
    }

    /** Purge context AND resolver memo — Octane / Swoole hygiene. */
    public static function flushContext(): void
    {
        self::$nexusContext   = null;
        self::$activeResolver = null;
    }

    /**
     * Ultra-fast accessor for the current context's resolver.
     * ~2ns after the first call following primeContext().
    */
    public static function dotResolver(): ?Closure
    {
        $ctx = self::$nexusContext;
        if ($ctx === null) {
            return null;
        }

        return self::$activeResolver ??= ActionArmory::resolverFor($ctx);
    }

    /**
     * One-shot bundle accessor for callers that need BOTH class and resolver.
     * Saves a redundant F::contextClass() call on hot paths.
     *
     * @return array{0: string|null, 1: Closure|null}
    */
    public static function contextBundle(): array
    {
        $ctx = self::$nexusContext;
        if ($ctx === null) {
            return [null, null];
        }

        return [
            \is_object($ctx) ? $ctx::class : $ctx,
            self::$activeResolver ??= ActionArmory::resolverFor($ctx),
        ];
    }

    /**
     * Execute a callback within an isolated, exception-safe ambient context scope.
     * Leverages PHP's native call stack to preserve and restore outer L1 resolver memos
     * across deeply nested invocations with zero heap-array allocation overhead.
     *
     * Scoped execution with automatic resolver memo restore.
     * Exception-safe: the finally block restores the previous context
     * AND its resolver memo, so nested scopes cannot corrupt each other.
     *
     * @template R
     * @param  object|string $context
     * @param  callable(): R $fn
     * @return R
    */
    public static function within(object|string $context, callable $fn): mixed
    {
        // Capture current ambient state onto the local execution stack frame
        $prevContext  = self::$nexusContext;
        $prevResolver = self::$activeResolver;

        // Only invalidate the L1 resolver memo if the context identity actually mutates
        if ($prevContext !== $context) {
            self::$nexusContext   = $context;
            self::$activeResolver = null; // Will be lazily rebuilt by dotResolver() for $context
        }

        try {
            return $fn();
        } finally {

            // Unconditionally restore outer scope state & pre-warmed memo (Exception-safe)
            self::$nexusContext   = $prevContext;
            self::$activeResolver = $prevResolver;

        }
    }

    /**
     * Ultra-DX alias for `within()`, inspired by classic ECMAScript lexical scoping.
     *
     * @template R
     * @param  object|class-string $context
     * @param  callable(): R       $fn
     * @return R
    */
    public static function with(object|string $context, callable $fn): mixed
    {
        return self::within($context, $fn);
    }

    // ── MeltMode class-level get/set via facade ───────────

    /**
     * jQuery-style MeltMode getter/setter on the class level.
     *
     * F::meltMode()        → 'and'|'or'   (getter)
     * F::meltMode('and')   → void         (setter)
     * F::meltMode('&')     → void         (symbolic setter)
    */
    public static function meltMode(string|Combinator|null $mode = null): string|null
    {
        if ($mode === null) {
            return MagicFilter::meltMode();
        }
        MagicFilter::meltMode($mode);
        return null;
    }
}

/**
 * PHP 8.1+: object-valued global/namespace constants are legal. This is the
 * constant half of the dual API; PSR-4 will not load constants by itself, so
 * this file must be included through Composer's autoload.files entry.
*/
const F = new MagicFilter();

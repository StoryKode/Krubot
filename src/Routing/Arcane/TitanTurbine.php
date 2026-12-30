<?php

declare(strict_types=1);

namespace KrubiK\Routing\Arcane;

use KrubiK\Krubot;
use KrubiK\Routing\{
    Route, RouteMeta
};
use KrubiK\Invocation\{
    ActionArmory, PrimedAction,
    InvocationContext, Result
};

use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Enums\Combinator;
use KrubiK\Filters\Skills\Provisioners\RMagic\StateFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Filters\Core\{
    FBrain, TitanFilter
};
use KrubiK\Filters\Core\Routing\GhostRouter;
use KrubiK\Filters\Core\Expressions\SuperComboCombinator;

use KrubiK\DTOs\Message;
use KrubiK\Helpers\AmethystMatrix; // ⚡ Import the Sorceress

use KrubiK\Filters\Builtin\CallableFilter;

use Closure;
use UnitEnum;
use BackedEnum;
use ReflectionAttribute;
use ReflectionClass;

use KrubiK\Filters\F as MagicF;
use const KrubiK\Filters\F as FConst;

use function KrubiK\Filters\{
    f_and, f_or, f_not, normalize_filter, normalize_filter_inputs
};

use KrubiK\Filters\Skills\Provisioners\RoutingFilters\AccessFilter;

use InvalidArgumentException;
use Throwable;
use LogicException;
use BadMethodCallException;
 
use KrubiK\Filters\Exceptions\FalliblePanicException; 

/**  
 * ╔══════════════════════════════════════════════════════════════════════════╗
 * ║  TitanTurbine  —  RC.9+  EmFilter Compile + Dispatch          ║
 * ╚══════════════════════════════════════════════════════════════════════════╝
 *
 * RC.9+ new features:
 *   §1    List-array spread in EmFilter
 *   §4    important() always-run gate
 *   §5    SpecialCombo nested-array compilation (recursive, unlimited depth)
 *   §8    '%' prefix → current namespace resolution
 *   §9    '/' → '\\' normalisation in callable strings
 *   §10   SuperComboCombinator used everywhere in the compilation path
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait TitanTurbine
{
    /**
     * ⚡ Hyper-Property: Central O(1) Compiled Method Filters Registry.
     *
     * Stores pre-compiled, zero-allocation filter execution plans indexed by a deterministic
     * compact `$handlerId` (e.g., "ClassName::methodName").
     *
     * Memory Layout (Packed Zend Arrays for PHP 8.2+ / 8.5+ CPU Cache Locality):
     * [
     *     'NexusClass::handlePay' => [
     *         'nodes'          => list<FilterAdaptor>, // Contiguous C-level packed array of filters
     *         'important_mask' => int,                   // Bitmask of filters where important() === true
     *         'pure_mask'      => int,                   // Bitmask of filters where isPure() === true
     *         'node_ids'       => list<int>,             // Pre-computed spl_object_id() for O(1) memoization
     *         'count'          => int,                   // Pre-counted length (avoids count() in hot loop)
     *         'has_important'  => bool,                  // Fast-path flag: if false, first failure breaks immediately!
     *     ],
     * ]
     *
     * @var array<string, array{
     *     nodes: list<\KrubiK\Filters\Base\FilterAdaptor>,
     *     important_mask: int,
     *     pure_mask: int,
     *     node_ids: list<int>,
     *     count: int,
     *     has_important: bool
     * }>
    */
    protected array $compiledMethodFilters = [];

    /**
     * ⚡ Per-Update Ephemeral Memoization Cache (Zero-Leak Ring Buffer).
     *
     * Prevents re-evaluating the same `$handlerId` or pure `FilterAdaptor` node multiple times
     * within the exact same incoming `$message` lifecycle on shared hostings.
     *
     * @var array{
     *     msg_oid: int,
     *     handlers: array<string, array<string, mixed>|false>,
     *     pure_nodes: array<int, mixed>
     * }
    */
    protected array $titanFilterUpdateMemo = [
        'msg_oid'    => -1,
        'handlers'   => [],
        'pure_nodes' => [],
        'payloads'   => []
    ];

    /**
     * Cached feature-gate flag to eliminate Laravel config() dot-lookup overhead during Nexus boot.
    */
    private ?bool $titanFilterRoutingEnabledCache = null;

    /**
     * Determine whether experimental filter-based route auto-registration is enabled.
     * Safely queries the Laravel configuration repository with zero-crash guarantee
     * when running in isolated unit tests or outside a booted application container.
     * 
     * Checks if experimental route synthesis from Titan Filters is active.
     * Delegates to GhostRouter while respecting local instance cache if needed.
     *
     * @return bool
    */
    protected function enabledRoutingByTitanFilters(): bool
    {
        return $this->titanFilterRoutingEnabledCache ??= GhostRouter::isExperimentalFilterRoutingEnabled();
    }

    /**
     * Synthesizes native engine Route instance(s) from a single RouteMeta descriptor.
     * Decouples route factory dispatch logic from TitanTurbine (Ultra-DX & SoC).
     *
     * @param  RouteMeta             $descriptor
     * @param  Krubot                $engine       Instance of Krubot / EpicEngine
     * @param  callable|array|string $targetAction
     * @return list<Route>
    */
    // @Todo: SYnc With Krubot API
    public static function bindRouteMetaToEngine(
        RouteMeta $descriptor,
        self $engine,
        callable|array|string $targetAction,
    ): array {

        // ── Normalize patterns (accept `patterns` array or legacy `pattern` string)
        // Support both `RouteMeta::$patterns` (array) and legacy single `$pattern` property
        $patterns = !empty($descriptor->patterns)
            ? $descriptor->patterns
            : (isset($descriptor->pattern) ? [(string) $descriptor->pattern] : []);
    
        // Filter empty / null entries — never register an empty pattern
        // — but KEEP empty strings for inline query catch-all
        $patterns = array_values(array_filter(
            $patterns,
            static fn ($p): bool => $p !== null, /// && (string) $p !== '',
        ));
    
        if ($patterns === []) {
            return [];
        }
    
        $validRoutes = [];
        $options     = $descriptor->options;
    
        // ═══════════════════════════════════════════════════════════════
        //  TYPE_SIGNAL  →  onType()  (single-string OR array)
        //  SIGNAL: onType() accepts an array of signal types — register all in ONE call
        // ═══════════════════════════════════════════════════════════════
        // Krubot's onType(string) returns Route; onType(array) returns array<Route>.
        // Pass string when single pattern for consistency with direct onType() usage.
        if ($descriptor->kind === RouteMeta::TYPE_SIGNAL) {
            $created = $engine->onType($patterns, $targetAction, $options);

            if ($created !== null) {
                $routes = \is_array($created) ? $created : [$created];
                foreach ($routes as $route) {
                    if ($route instanceof Route) {
                        $validRoutes[] = $route;
                    }
                }
            }

            return $validRoutes;
        }
    
        // ═══════════════════════════════════════════════════════════════
        //  WEB_APP / WEB_ACTION  →  onWebApp() / onWebAction()
        //  (signature has `$methods` param BEFORE `$attributes`)
        // ═══════════════════════════════════════════════════════════════
        if ($descriptor->kind === RouteMeta::TYPE_WEB_APP
            || $descriptor->kind === RouteMeta::TYPE_WEB_ACTION
        ) {
            $httpMethods = $options['http_methods'] ?? null;
            $attrOptions = $options;
            unset($attrOptions['http_methods']);   // consumed by named param, not attributes
    
            foreach ($patterns as $pattern) {
                $created = $descriptor->kind === RouteMeta::TYPE_WEB_APP
                    ? $engine->onWebApp((string) $pattern, $targetAction, $httpMethods, $attrOptions)
                    : $engine->onWebAction((string) $pattern, $targetAction, $httpMethods, $attrOptions);
    
                if ($created instanceof Route) {
                    $validRoutes[] = $created;
                }
            }
    
            return $validRoutes;
        }
    
        // ═══════════════════════════════════════════════════════════════
        //  WEB_PAGE  →  onWebPage()
        // ═══════════════════════════════════════════════════════════════
        if ($descriptor->kind === RouteMeta::TYPE_WEB_PAGE) {
            foreach ($patterns as $pattern) {
                $created = $engine->onWebPage((string) $pattern, $targetAction, $options);
                if ($created instanceof Route) {
                    $validRoutes[] = $created;
                }
            }
            return $validRoutes;
        }
    
        // All other kinds: register each pattern INDIVIDUALLY
        // (onCommand/onText/onRegEx/onAction/onInlineQuery return ?Route — one per call)
        
        // Map extracted AST route descriptor kind directly to high-speed Krubout router methods
        // Note: onType() in Krubot returns array is_array(passed $types), whereas other methods return ?Route
        
        foreach ($patterns as $pattern) {
            $patternStr = (string) $pattern;
    
            $created = match ($descriptor->kind) {
                RouteMeta::TYPE_COMMAND => $engine->onCommand($patternStr, $targetAction, $options),
                RouteMeta::TYPE_TEXT    => $engine->onText($patternStr, $targetAction, $options),
                RouteMeta::TYPE_REGEX   => $engine->onRegEx($patternStr, $targetAction, $options),

                // Both TYPE_BUTTON and TYPE_ACTION → onAction().
                // Krubot internally prefixes 'CBK::'. Strip any pre-existing prefix defensively.
                /// RouteMeta::TYPE_BUTTON  => $engine->onAction($patternStr, $targetAction, $options),
                RouteMeta::TYPE_BUTTON,
                RouteMeta::TYPE_ACTION  => $engine->onAction(
                    \str_starts_with($patternStr, 'CBK::') ? \substr($patternStr, 5) : $patternStr,
                    $targetAction,
                    $options,
                ),

                // Inline query: empty pattern → null → Krubot's catch-all (__ANY__)
                RouteMeta::TYPE_INLINE_QUERY,
                RouteMeta::TYPE_INLINE  => $engine->onInlineQuery(
                    $patternStr === '' ? null : $patternStr,
                    $targetAction,
                    $options,
                ),
                
                /// RouteMeta::TYPE_UPDATE_TYPE  => $this->onType($pattern !== '' ? $pattern : 'any', $targetAction),

                // Unknown kinds fall through to null → skipped
                /// default                      => $this->onType('any', $targetAction, $options),
                default                 => null, // Never silently register 'any' without explicit UpdateType intent
            };
    
            if ($created === null) {
                continue;
            }
    
            $routes = \is_array($created) ? $created : [$created];
            foreach ($routes as $route) {
                if ($route instanceof Route) {
                    $validRoutes[] = $route;
                }
            }
        }
    
        return $validRoutes;
    }

    /**
     * ⚡ Ultra-Fast O(1) Dispatcher for `$this->compiledMethodFilters[$handlerId]`.
     *
     * Automatically memoizes the result per `$message` instance and `$handlerId`, meaning if
     * RouteSeed Decomposition splits one method into 8 candidate routes, the method's filter tree
     * is evaluated AT MOST ONCE per incoming update!
     *
     * Evaluates a compiled method filter plan for a given handler ID with full support for:
     * - O(1) Per-Message Handler Memoization
     * - Exact-Cover Router Preverified Bitmask Elision ($fromNativeIndex)
     * - Two-Phase Execution (Important / Security Guards First)
     * - Zero-Overhead Payload Fusion (Captured Filter Data)
     *
     * @param  string                $handlerId
     * @param  Message               $message
     * @param  array<int, mixed>     $fallbackRawFilters
     * @param  bool                  $fromNativeIndex     True when dispatched via an exact native router bucket
     * @param  array<string, mixed>  &$capturedPayload    Out-parameter receiving merged filter payload data
     * @return bool|array<string, mixed>|false ExtraInjects on pass; false when the chain rejects
    */
    protected function runCompiledMethodFilters(
        string $handlerId,
        Message $message,
        array $fallbackRawFilters = [],
        bool $fromNativeIndex = false,
        array &$capturedPayload = [],
    ): bool|array {
        $this->prepareTitanFilterMemoForMessage($message);

        // 1. O(1) Per-Update Handler Result & Payload Cache Hit
        // Instant O(1) Handler-Level Cache Hit (Crucial when 1 method spawns multiple decomposed routes!)
        if (\array_key_exists($handlerId, $this->titanFilterUpdateMemo['handlers'])) {
            if ($this->titanFilterUpdateMemo['handlers'][$handlerId] === false) {
                $capturedPayload = [];
                return false;
            }

            $capturedPayload = $this->titanFilterUpdateMemo['payloads'][$handlerId] ?? [];
            return $capturedPayload;
        }

        // 2. Resolve or Lazily Compile Filter Plan (with-out structural integrity guard)
        $plan = $this->compiledMethodFilters[$handlerId] ?? null;

        $rawCount = \count($fallbackRawFilters);

        // 'source_count' stops a rebuild on every update when some raw filters are dropped.
        if ($plan === null || $rawCount > ($plan['source_count'] ?? \count($plan['nodes'] ?? []))) {
            $plan = GhostRouter::compilePlan($this->normalizeFluentFilters($fallbackRawFilters));
            $plan['source_count'] = $rawCount;
            $this->compiledMethodFilters[$handlerId] = $plan;
        }

        if (empty($plan['nodes'])) {
            /// return $this->titanFilterUpdateMemo['handlers'][$handlerId] = true;
            $this->titanFilterUpdateMemo['handlers'][$handlerId] = true;
            unset($this->titanFilterUpdateMemo['payloads'][$handlerId]);
            $capturedPayload = [];
            return [];
        }

        // 3. Execute Bitmask-Accelerated Plan
        //Execute the compiled Bitwise Plan and capture its ExtraInjects.
        $capturedPayload = [];
        $matched = $this->executeCompiledFilterPlan(
            plan: $plan,
            message: $message,
            fromNativeIndex: $fromNativeIndex,
            capturedPayload: $capturedPayload,
        );

        /////// 4. Memoize outcome and any extracted filter payloads for the current message lifecycle
        // 4. Memoize the boolean verdict separately from the public ExtraInjects result.
        $this->titanFilterUpdateMemo['handlers'][$handlerId] = $matched;

        if ($matched && $capturedPayload !== []) {
            $this->titanFilterUpdateMemo['payloads'][$handlerId] = $capturedPayload;
        }
        else {
            unset($this->titanFilterUpdateMemo['payloads'][$handlerId]);
        }

        if (!$matched) {
            $capturedPayload = [];
            return false;
        }

        return $capturedPayload;

        /// return $matched;
    }

    /**
     * Executes a pre-compiled filter plan using Bitwise Metadata Prioritization and Exact-Cover Elision.
     * 
     * Zero-Overhead Design ::
     * Masks are folded ONCE at compile time into flat int lists,
     * so the per-update loop in TitanTurbine does no bit math at all.
     *
     * Priority 1: Executes `important` (security/guard) nodes first for immediate fail-fast termination.
     * Priority 2: Executes remaining standard nodes while skipping preverified router nodes.
     *
     * @param array{
     *     nodes: list<FilterAdaptor>,
     *     important_mask: int,
     *     pure_mask: int,
     *     node_ids: list<int>,
     *     count: int,
     *     has_important: bool
     * } $plan
     * @param  Message              $message
     * @param  bool                 $fromNativeIndex
     * @param  array<string, mixed> &$capturedPayload
     * @return bool
    */
    protected function executeCompiledFilterPlan(
        array $plan,
        Message $message,
        bool $fromNativeIndex = false,
        array &$capturedPayload = [],
    ): bool {
        $nodes = $plan['nodes'] ?? [];
        if ($nodes === []) {
            return true;
        }

        // Hand-built plans without a schedule get compiled on the fly (fail closed on foreign nodes).
        if (!isset($plan['order'])) {
            $plan = GhostRouter::compilePlan($nodes);
            if ($plan['count'] !== \count($nodes)) {
                return false;
            }
            $nodes = $plan['nodes'];
        }

        $schedule = $fromNativeIndex
            ? ($plan['native_order'] ?? $plan['order'])
            : $plan['order'];

        if ($schedule === []) {
            return true;
        }

        $memoIds = $plan['memo_ids'];

        try {
            $baseContext = [
                'bot'            => $this,
                'message'        => $message,
                'filter_context' => InvocationContext::make(message: $message, bot: $this),
            ];

            foreach ($schedule as $i) {

                // Pure results are reusable only when no dynamic ExtraInjects have entered context.
                if ($capturedPayload === []) {
                    $context = $baseContext;
                    $memoId  = $memoIds[$i];
                } else {
                    $context = ExtraInjects::withContext($baseContext, $capturedPayload);
                    $memoId  = null;
                }

                $verdict = $this->evaluateCompiledPlanNode($nodes[$i], $message, $context, $memoId);

                if ($verdict === false) {
                    return false;
                }

                if (\is_array($verdict) && $verdict !== []) {
                    $capturedPayload = $capturedPayload === []
                        ? $verdict
                        : \array_replace($capturedPayload, $verdict);
                }
            }

            return true;
        } catch (Throwable $e) {
            if ($this->isPipelineHaltingException($e)) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Ultra-Performant Evaluator for a single compiled filter plan node.
     *
     * Features:
     * - O(1) Per-Message Pure Filter Instance Memoization (via spl_object_id) to prevent
     *   redundant evaluations of identical pure filters across multiple handlers on the same update.
     * - Seamless normalization of `Result` objects, boolean verdicts, and extracted associative payload arrays.
     *
     * @param  FilterAdaptor             $filter
     * @param  Message                   $message
     * @param  array<string, mixed>      $context
     * @param  int|null                  $memoId   Precomputed object ID when pure memoization is safe
     * @return bool|array<string, mixed> Returns `false` on rejection, `true` on simple pass, or non-empty `array` when payload data (`ExtraInjects`) is captured.
    */
    protected function evaluateCompiledPlanNode(
        FilterAdaptor $filter,
        Message $message,
        array $context,
        ?int $memoId = null,
    ): bool|array {

        // 1. Per-message pure-node memoization (disabled when dynamic injects are in context).
        // Check Per-Message Pure Filter Cache (Zero-Recomputation across handlers)
        if ($memoId !== null && \array_key_exists($memoId, $this->titanFilterUpdateMemo['pure_nodes'])) {
            return $this->titanFilterUpdateMemo['pure_nodes'][$memoId];
        }

        // 2. The registered plan stores FilterAdaptor instances, not descriptor arrays.
        $rawResult = $filter($message, $context);

        // 3. Normalize Output Verdict (Supports bool, Result DTO, array payload, or truthy scalar)
        $normalized = \is_bool($rawResult) ? $rawResult : $this->normalizeVerdict($rawResult);

        // 4. Store in Per-Message Pure Cache when its applicable.
        // Cache only when the caller has proven the filter runs with the base context.
        if ($memoId !== null) {
            $this->titanFilterUpdateMemo['pure_nodes'][$memoId] = $normalized;
        }

        return $normalized;
    }

    /** Non-bool verdicts only; bool is handled inline on the hot path. */
    private function normalizeVerdict(mixed $raw): bool|array
    {
        // Normalize the FilterAdaptor contract into a verdict or captured ExtraInjects.
        if ($raw instanceof Result) {
            if (!$raw->isOk()) {
                return false;
            }
            $data = $raw->data;

            return (\is_array($data) && $data !== [])
                ?
                    $data
                :
                    true;
        }

        if (\is_array($raw)) {

            // If an array has explicit result semantics (e.g. ['ok' => false]), honor it; otherwise treat as payload
            if (($raw['ok'] ?? null) === false) {
                return false;
            }

            return $raw !== [] ? $raw : true;
        }

        return (bool) $raw;
    }

    // =========================================================================
    // EmFilter compile  (boot-time, zero per-update cost)
    // =========================================================================

    /**
     * ⚡ Compile one #[EmFilter(...)] ReflectionAttribute into a FilterAdaptor.
     *
     * Called exclusively from integrateNexus() — NEVER in the per-update hot-path.
     * The compiled result is stored in Route::$enchasedEmFilters once at boot.
     *
     * Supported descriptor forms (via TitanTurbine::adaptTitanFilter):
     *   #[EmFilter(static fn(): FilterAdaptor => F::command('start'))]   ← PHP 8.5+ closure constant
     *   #[EmFilter(static fn(): FilterAdaptor => F::IsUser())]           ← PHP 8.2+ closure (compiled at boot)
     *   #[EmFilter('.methodName')]                                       ← dot-prefixed: $nexus->methodName()
     *   #[EmFilter(':staticMethodName')]                                 ← colon-prefixed: $nexus::staticMethodName()
     *   #[EmFilter('.filterA', '.filterB')]                              ← multiple → OR-chained
     *   #[EmFilter('RegisteredProvisionerName')]                         ← named provisioner
     *
     * Existing attributes (#[OnCommand], #[OnText], #[When], #[RestrictTo], etc.)
     * are completely untouched. #[EmFilter] is purely additive.
     *
     * @param ReflectionAttribute    $attr       The #[EmFilter] attribute from the manifest.
     * @param ReflectionClass|null   $nexusClass The Nexus class for dot-prefix resolution.
     * @return FilterAdaptor|null  null if compilation fails (boot warning logged).
    */
    protected function compileEmFilterAttribute(
        ReflectionAttribute $attr,
        ?ReflectionClass $nexusClass = null,
    ): ?FilterAdaptor {
        try {
            // TitanTurbine (RC.9 version) handles all descriptor forms.
            // adaptTitanFilter() uses ReflectionAttribute::getArguments() — never newInstance().
            return $this->adaptTitanFilter($attr, $nexusClass);
        } catch (Throwable $e) {

            // 🔥 TEMPORARY DIAGNOSTIC
            AmethystMatrix::warning('[Krubot TitanFilter] EmFilter compile failed.', [
                'attribute_class' => $attr->getName(),
                'error'           => $e->getMessage(),
                'trace'           => sprintf(
                    "nexus=\"%s\" attr=%s\nmessage: %s\nfile: %s:%d\ntrace:\n%s",
                    $nexusClass?->getName() ?? 'unknown',
                    $attr->getName(),
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine(),
                    $e->getTraceAsString()
                )
            ]);

            throw $e; // fail closed: never expose a route with a missing filter

            // Another Approach Would be :::

            // Boot-time compile failure: log warning, do NOT crash the whole boot.
            // A bad #[EmFilter] on one method must not prevent the rest of the Nexus from loading.
            AmethystMatrix::warning('[Krubot TitanFilter] EmFilter compile failed — route will run WITHOUT this filter.', [
                'attribute_class' => $attr->getName(),
                'error'           => $e->getMessage(),
                'nexus'           => $nexusClass?->getName() ?? 'unknown',
            ]);

            return null;
        }
    }

    // =========================================================================
    // EmFilter dispatch  (per-update hot-path)
    // =========================================================================

    /**
     * ⚡ Evaluate the compiled EmFilter AND-chain for a matched Route in the dispatch loop.
     *
     * Evaluates compiled TitanFilters on a Message during route matching.
     * Supports §4 important() gate, inline ExtraInjects propagation, and §11 Fallible/Panic short-circuiting.
     *
     * Called in processUpdateKernel() DURING matching — after pattern match + standard guards,
     * before locking $matchedRoute. This is the ONLY place EmFilters run per-update.
     *
     * AND semantics (short-circuit, fail-fast):
     *   • First filter returning false → immediately return false (route skipped, try next).
     *   • Filters returning true        → chain continues.
     *   • Filters returning array       → named data collected as ExtraInjects for handler DI.
     *   • All filters pass              → return merged ExtraInjects array (may be empty []).
     *
     * ExtraInjects are merged into $finalRouteParams BEFORE handler invocation, so
     * handler method parameters are auto-wired by name via _resolveActionDependencies().
     *
     * §4: important() gate + inline ExtraInjects propagation.
     *
     * Zero Reflection per call — all FilterAdaptor instances were compiled at boot.
     * Shared-hosting safe: no opcache invalidation, no per-request class loading.
     *
     * @param list<FilterAdaptor> $filters Compiled filter chain.
     * @param Message $message             Current update message.
     * @return array<string, mixed>|false  ExtraInjects on pass; false if any filter rejects.
     * @throws FalliblePanicException When a fallible filter triggers a hard PanicAbort.
    */
    protected function runTitanFiltersOn(array $filters, Message $message): array|false
    {

        if ($filters === []) {
            return [];
        }

        // Build a minimal, zero-allocation context bag.
        // InvocationContext is resolved lazily inside each filter via $context['filter_context'] || $context['fc'].
        // Filters that don't need InvocationContext only read 'bot' / 'message' — no overhead.
        $context = [
            'bot'     => $this,
            'message' => $message,
            'filter_context'    => InvocationContext::make(
                    message: $message,
                    bot:     $this,
                )

            // 'filter_context' is intentionally NOT pre-built here.
            // Filters that need it construct it themselves from $message (lazy, O(1)).
            // This keeps the 99% case (simple bool filters) at zero InvocationContext cost.
        ];

        $collected   = [];
        $chainPassed = true;

        // Tight for() loop — no closure overhead, no array_walk, no pipeline allocation.
        // PHP 8.2+ JIT benefits from the predictable linear loop shape.
        for ($i = 0, $n = count($filters); $i < $n; $i++) {
            $filter      = $filters[$i];

            // Support both abstract Filter and direct FilterAdaptor implementations
            // Importance is only worth asking about once the chain has already failed.
            if (!$chainPassed && !TitanFilter::isImportant($filter)) {
                continue;
            }

            $ctx = $collected !== []
                ? ExtraInjects::withContext($context, $collected)
                : $context;

            // If a TryFilter / TryFilterMap throws FalliblePanicException (PanicAbort),
            // it intentionally bubbles up out of runTitanFiltersOn() to abort the EpicEngine
            // candidate loop immediately (dptree hard short-circuit).
            $result = $filter($message, $ctx);

            if ($result instanceof Result || \is_array($result)) {
                $result = $this->normalizeVerdict($result); // a failed Result no longer passes
            }

            if ($result === false) {

                // Soft rejection: mark chain as broken, but keep iterating in case
                // a downstream `important()` filter needs to run or invert/recover.
                $chainPassed = false;
                continue;

                // AND chain broken — route is silently skipped.
                // Caller (EpicEngine dispatch loop) will 'continue' to next route candidate.
            }

            if (is_array($result)) { ///  && $result !== []
                // Named data from filter/mapper return value -> becomes handler DI params.
                // Later filters overwrite earlier ones (deliberate: more-specific wins).
                foreach ($result as $k => $v) {
                    if (\is_string($k) && $k !== '') {
                        $collected[$k] = $v;
                    }
                }
            }
        }

        return $chainPassed ? $collected : false; // [] means "all filters passed, but there was NO extra data to inject"
    }

    // =========================================================================
    // EmFilter compilation
    // =========================================================================

    /**
     * Compile a #[EmFilter(...)] attribute to a FilterAdaptor.
     *
     * Supported forms:
     *   #[EmFilter(static fn(): FilterAdaptor => F::OnCommand('start'))]  — PHP 8.2+ closure
     *   #[EmFilter(static fn(): FilterAdaptor => F::or(...))]             — composed
     *   #[EmFilter('UserResolver')]                                          — named factory
     *   #[EmFilter('.filterMethodName')]  ← RC.9 NEW: dot-prefixed method ref
     *   #[EmFilter('.filterMethodName', '.anotherMethod')]  ← multiple (AND-chained)
     *
     * Entry point for the full SpecialCombo + § normalisation pipeline:
     *   §1   list-array spread
     *   §5   SpecialCombo nested arrays with Combinator policy
     *   §8   '%' namespace-relative callable strings
     *   §9   '/' → '\\' normalisation
     *
     * The dot-prefixed form resolves a method on the current Nexus/class that
     * returns a Filter/FilterAdaptor. It can appear any number of times and
     * combines with all other forms. All descriptors in a single #[EmFilter()]
     * call are AND-chained (every one must pass).
     *
     * @param ReflectionAttribute    $attr       The EmFilter attribute.
     * @param ReflectionClass|null   $nexusClass The Nexus class for dot-ref resolution.
    */
    protected function adaptTitanFilter(
        ReflectionAttribute $attr,
        ?ReflectionClass $nexusClass = null,
    ): FilterAdaptor
    {
        $contextClass = $nexusClass?->getName();
        $args         = $attr->getArguments();
        $iGenFilters  = \count($args);

        // ── PHASE 0: EMPTY (mirrors f_gen) ────────────────────────────
        if ($iGenFilters === 0) {
            return Filter::defaultTrue();

            // throw when No args at all
            throw new InvalidArgumentException('EmFilter: at least one argument is required.');
        }

        $head = $args[0];

        // ── PHASE 1: THE PURE SINGULARITY ─────────────────────────────
        if ($iGenFilters === 1) {
            // Single nested combo array (not a callable spec) → SuperCombo

            // ── §1: single list-array (no leading policy already extracted) ─
            // e.g. #[EmFilter(['.fA', '.fB'])]  — the entire thing is wrapped in an array
            if (\is_array($head) && !TitanFilter::canBeSuperCallable($head)) {
                return SuperComboCombinator::compile(
                    $head,
                    Combinator::default(),
                    $contextClass,
                );
            }

            $resolved = $this->unsealEmFilterSingleInput($head, $contextClass);
            return $resolved ?? Filter::defaultTrue();
        }

        // ── PHASE 2: POLICY EXTRACTION ────────────────────────────────
        $policy = null;
        $start  = 0;

        // ── Extract optional leading policy ───────────
        if ($head instanceof Combinator) {
            $policy = $head;
            $start  = 1;
        } elseif (\is_string($head)) {
            $resolvedPolicy = Combinator::tryResolve($head);
            if ($resolvedPolicy !== null) {
                $policy = $resolvedPolicy;
                $start  = 1;
            }
        }

        // Bare policy token → defaultTrue
        if ($start === 1 && $iGenFilters === 1) {
            return Filter::defaultTrue();
        }

        // ── NEGATIVITOR SHORTCUT ──────────────────────────────────────
        if ($start === 1 && $policy->isNegativitor()) {
            $filters = [];
            foreach (\array_slice($args, 1) as $arg) {
                $f = $this->decipherEmFilterInput($arg, $contextClass);
                if ($f !== null) { $filters[] = $f; }
            }
            return $filters === [] ? Filter::defaultTrue() : f_not(...$filters);
        }

        $remainingCount = $iGenFilters - $start;

        // ── PHASE 3: SINGLE CHILD AFTER POLICY ────────────────────────
        if ($remainingCount === 1) {
            $resolved = $this->decipherEmFilterInput($args[$start], $contextClass);
            return $resolved ?? Filter::defaultTrue();
        }

        // ── PHASE 4: MULTIVERSE MATRIX ────────────────────────────────
        // ── Multiple descriptors: compile each, combine with policy ────
        $filters = [];
        for ($i = $start; $i < $iGenFilters; ++$i) {
            $f = $this->decipherEmFilterInput($args[$i], $contextClass);
            if ($f !== null) { $filters[] = $f; }
        }

        if ($filters === []) {
            return Filter::defaultTrue();
        }

        if (\count($filters) === 1) {
            return $filters[0];
        }

        // MeltMode NOT consulted — always Combinator::default() when no policy
        $policy ??= Combinator::default();

        return $policy->isAnd()
            ? f_and(...$filters)
            : f_or(...$filters);
    }

    /**
     * Resolve ONE EmFilter argument: could be a plain descriptor OR a SpecialCombo array.
    */
    private function decipherEmFilterInput(mixed $arg, ?string $contextClass): ?FilterAdaptor
    {
        // Nested SpecialCombo array
        if (is_array($arg) && !TitanFilter::canBeSuperCallable($arg)) {
            return SuperComboCombinator::compileNode($arg, $contextClass);
        }

        return $this->unsealEmFilterSingleInput($arg, $contextClass);
    }

   /**
     * Resolve a single non-array EmFilter descriptor into a FilterAdaptor instance or null.
     * 
     * New resolution order for string args in #[EmFilter(...)]:
     *   1. Dot-prefix '.method'           → Nexus method
     *   2. FBrain::recallProvisioner         → custom factory/route
     *   3. TitanFilter           → named op/calc/source (NEW)
     *   4. self::canBeSuperCallable → Class::method, fn, …
     *
     * Only the attribute-specific forms are handled here; everything else
     * (strings, logic expressions, dot/colon refs, callables) is TitanFilter's job.
     *
     * unsealEmFilterSingleInput always delegates to TitanFilter::adjureFilter()
     *  instead of direct-checking about FBrain::recallProvisioner + self::canBeSuperCallable &...
     *
     * @param mixed                $arg
     * @param ReflectionClass|null $nexusClass
    */
    private function unsealEmFilterSingleInput(mixed $arg, ?string $contextClass): ?FilterAdaptor
    {
        // ── PHP 8.5+: Closures in attribute constant expressions ──────────
        // This is where functions in #[EmFilter(static function(){})]s are executed;;
        if ($arg instanceof Closure) { // attribute closures are FACTORIES, not predicates
            return TitanFilter::ensureFilterContracted($arg(), 'EmFilter Inline Closure');
        }

        // ── Result monad → CallableFilter (cascades at invocation) ───
        if ($arg instanceof Result) {
            return CallableFilter::make(static fn () => $arg);
        }

        return TitanFilter::adjureFilter(
            input:          $arg,
            contextClass:   $contextClass,
            dotResolver:    ($contextClass === null) ?
                                null
                            :
                                ActionArmory::resolverFor($contextClass)
        );
    }

    // ─────────────────────────────────────────────────────────────────────
    // BUILT-IN ATTRIBUTE ADAPTERS — all go through JackPoint::F() (RC.9+)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Adapt #[OnCommand('start')] → F::OnCommand('start') via JackPoint registry.
     * RC.9: routes through MagicF instead of directly instantiating OnCommandFilter.
    */
    protected function adaptOnCommand(ReflectionAttribute $attr): FilterAdaptor
    {
        $args    = $attr->getArguments();
        $command = ltrim((string) ($args[0] ?? $args['command'] ?? $args['cmd'] ?? ''), '/');
        return normalize_filter(MagicF::OnCommand($command));
    }

    /**
     * Adapt #[OnText('hello')] → F::OnText('hello').
    */
    protected function adaptOnText(ReflectionAttribute $attr): FilterAdaptor
    {
        $args    = $attr->getArguments();
        $pattern = (string) ($args[0] ?? $args['pattern'] ?? '');
        return normalize_filter(MagicF::OnText($pattern));
    }

    /**
     * Adapt #[OnRegEx('/pattern/i')] → F::OnRegEx('/pattern/i').
    */
    protected function adaptOnRegEx(ReflectionAttribute $attr): FilterAdaptor
    {
        $args    = $attr->getArguments();
        $pattern = (string) ($args[0] ?? $args['pattern'] ?? '');
        return normalize_filter(MagicF::OnRegEx($pattern));
    }

    /** State + operator + expected value, with longest operator prefix first. */
    protected function adaptWhen(ReflectionAttribute $attr): FilterAdaptor
    {
        $args             = $attr->getArguments();
        $stateAndOperator = (string) ($args[0] ?? $args['stateAndOperator'] ?? '');
        $hasExpectedValue = array_key_exists(1, $args) || array_key_exists('expectedValue', $args);
        $expectedValue    = $args[1] ?? $args['expectedValue'] ?? null;

        // Reflection returns named variadic arguments with string keys.
        if (!$hasExpectedValue) {
            foreach ($args as $key => $value) {
                if ($key !== 0 && $key !== 'stateAndOperator') {
                    $hasExpectedValue = true;
                    $expectedValue    = $value;
                    break;
                }
            }
        }

        $operator = '=';
        $stateKey = $stateAndOperator;
        foreach (['===', '!==', '>=', '<=', '==', '!=', '>', '<', '!', '~', '×', '='] as $prefix) {
            if (str_starts_with($stateAndOperator, $prefix)) {
                $operator = $prefix;
                $stateKey = substr($stateAndOperator, strlen($prefix));
                break;
            }
        }

        $stateKey = trim($stateKey);
        $path     = $stateKey === ''
            ? 'userStorage.state'
            : (str_starts_with($stateKey, 'userStorage.') ? $stateKey : 'userStorage.' . $stateKey);

        $magic = FConst->path($path);

        // Keep the StateFilter shortcut only for the actual state field.
        if (
            ($operator === '=' || $operator === '==')
            && $path === 'userStorage.state'
            && $hasExpectedValue
            && (is_string($expectedValue) || $expectedValue instanceof UnitEnum)
        ) {
            return $expectedValue instanceof UnitEnum
                ? StateFilter::of($expectedValue)
                : StateFilter::make($expectedValue);
        }

        if (!$hasExpectedValue && ($operator === '=' || $operator === '==')) {
            return $magic->is_true();
        }

        // Delegate to TitanExaminer s
        return match ($operator) {
            '=', '==' => $magic->equals($expectedValue),
            '==='     => $magic->qualify('===', $expectedValue),
            '!', '!=' => $magic->notEquals($expectedValue),
            '!=='     => $magic->qualify('!==', $expectedValue),
            '>'       => $magic->gt($expectedValue),
            '>='      => $magic->gte($expectedValue),
            '<'       => $magic->lt($expectedValue),
            '<='      => $magic->lte($expectedValue),
            '~'       => $magic->contains($expectedValue),
            '×'       => $magic->not_contains($expectedValue),
            default   => $magic->equals($expectedValue),
        };
    }

    protected function adaptRestrictTo(ReflectionAttribute $attr): FilterAdaptor
    {
        $args  = $attr->getArguments();
        $input = $args[0] ?? $args['platformsInput'] ?? [];
        if ($input === '*' || $input === 'all') { return Filter::defaultTrue(); }
        $platforms = $this->flattenPlatforms($input);
        return $platforms === [] ? Filter::defaultTrue() : FConst->path('platform')->in_($platforms);
    }

    protected function adaptAdminIds(ReflectionAttribute $attr): FilterAdaptor
    {
        $args = $attr->getArguments();
        $ids  = [];
        foreach ($args as $item) { $this->flattenIds($item, $ids); }
        return FConst->src('senderId')->in_(array_keys($ids));
    }

    protected function adaptAccess(ReflectionAttribute $attr): FilterAdaptor
    {

        $args    = $attr->getArguments();
        $roles   = [];
        $userIds = [];

        array_walk_recursive($args, static function (mixed $item) use (&$roles, &$userIds): void {

            if ($item instanceof BackedEnum) {
                $value = (string) $item->value;
            }
            elseif ($item instanceof UnitEnum) {
                $value = $item->name;
            }
            elseif (is_string($item) || is_int($item)) {
                $value = (string) $item;
            }
            else {
                return;
            }

            if (ctype_digit($value)) { // @Todo: fix to detect more digit-chars means UserId, more alphabetic chars means RoleId
                $userIds[] = $value;
            } else {
                $roles[] = $value;
            }

        });

        $roles   = array_values(array_unique($roles));
        $userIds = array_values(array_unique($userIds));

        return AccessFilter::make($roles, $userIds);
    }

    /** ForceJoin work remains in the middleware; this adapter is a pass-through. */
    protected function adaptForceJoin(ReflectionAttribute $attr): FilterAdaptor
    {
        return Filter::defaultTrue();
    }

    // ─────────────────────────────────────────────────────────────────────
    // PRIVATE HELPERS
    // ─────────────────────────────────────────────────────────────────────

    private function flattenPlatforms(mixed $input): array
    {
        $result = [];
        $walker = function (mixed $item) use (&$result, &$walker): void {
            if (is_array($item)) { foreach ($item as $v) { $walker($v); } return; }
            if ($item instanceof BackedEnum) { $result[] = (string) $item->value; return; }
            if ($item instanceof UnitEnum)   { $result[] = $item->name;           return; }
            if (!is_string($item))           { return; }
            foreach (str_contains($item, ',') ? explode(',', $item) : [$item] as $part) {
                $part = trim($part);
                if ($part !== '') { $result[] = $part; }
            }
        };
        $walker($input);
        return array_values(array_unique($result));
    }

    /** @param array<string, bool> $ids */
    private function flattenIds(mixed $item, array &$ids): void
    {
        if (is_array($item)) { foreach ($item as $v) { $this->flattenIds($v, $ids); } return; }
        if ($item instanceof BackedEnum)           { $ids[(string) $item->value] = true; }
        elseif ($item instanceof UnitEnum)         { $ids[$item->name]            = true; }
        elseif (is_string($item) || is_int($item)) { $ids[(string) $item]         = true; }
    }

    /**
     * Compiles and registers a method's complete filter chain into `$this->compiledMethodFilters[$handlerId]`.
     *
     * @param string                $handlerId Canonical handler identifier (e.g. `Class::method`)
     * @param list<FilterAdaptor> $filters   Merged class-level ($nexusEmFilters) + method-level filters
     * @return void
    */
    protected function registerCompiledMethodFilters(string $handlerId, array $filters): void
    {
        $plan = GhostRouter::compilePlan($filters);

        if ($plan['count'] !== 0) {
            $this->compiledMethodFilters[$handlerId] = $plan;
        }
    }

    /**
     * Prepares the hyper-filter memoization buffer for the current message lifecycle.
     * Ensures O(1) buffer rotation without triggering excessive GC thrashing.
     *
     * @param mixed $message
     * @return void
    */
    protected function prepareTitanFilterMemoForMessage(mixed $message): void
    {
        // High-performance unique ID generation for the current message
        $msgOid = \is_object($message) ? \spl_object_id($message) : \crc32(\serialize($message));

        // Only rotate the memo if the message identity has changed
        // This allows O(1) cache hits across multiple internal route resolutions for a single message
        if ($this->titanFilterUpdateMemo['msg_oid'] !== $msgOid) {
            $this->titanFilterUpdateMemo = [
                'msg_oid'    => $msgOid,
                'msg'        => $message, // Pro-Trick! held on purpose :: PHP can't reuse this object id while we own it...  ;)
                'handlers'   => [],
                'pure_nodes' => [],
                'payloads'   => []
            ];
        }
    }

    /**
     * Normalize any raw fluent filter item (passed via Route::enFilter / addFilter)
     * through the exact same core adaptation pipeline used by #[EmFilter] attributes.
     *
     * @param array<int, mixed> $filters
     * @return array<int, FilterAdaptor>
    */
    protected function normalizeFluentFilters(array $filters): array
    {
        $normalized = [];

        foreach ($filters as $filter) {
            if ($filter === null) {
                continue;
            }

            // Throws on a bad descriptor: a silently dropped guard would open the route.
            $normalized[] = $filter instanceof ReflectionAttribute
                ? $this->compileEmFilterAttribute($filter)
                : TitanFilter::adjureFilter($filter);
        }

        return $normalized;
    }

    /**
     * Synthesizes native Router entries directly from a handler's compiled Titan Filters
     * and injects the Exact-Cover Preverified Bitmask into the compiled plan.
     * 
     * 
     * Synthesizes native O(1) indexed routes from compiled Krubot TitanFilter ASTs.
     * Prevents accidental catch-all ('any') route pollution from pure guard filters
     * and marks exact-cover single-descriptor plans for 1-cycle runtime elision.
     *
     * Synthesize and register router entries from compiled #[EmFilter] ASTs for methods
     * that do not declare explicit routing attributes (#[OnCommand], #[OnText], #[OnRegEx], etc.).
     *
     * Extract route descriptors from compiled #[EmFilter] ASTs and automatically register
     * corresponding engine routes when no explicit route attribute (#[OnCommand], etc.) is present.
     *
     * @param  string                 $handlerId           Unique method identifier, Format: "ClassName::methodName"
     * @param  callable|array|string  $targetAction        Target handler [Object/Class, $methodName]
     * @param  array<int, mixed>      $middlewares         Merged & Resolved class + method middleware stack for the route
     * @param  string|null            $fallbackUpdateType  Optional Fallback update type for unbounded filter ASTs (defaults to config)
     * @param  array<int, mixed>      $platformRestrictions        Merged & Resolved class + method platform restrictions stack for the route
     * @param  \Closure|null          $routeConfigurator
     * @return int Total number of routes automatically synthesized, registered and bindined
    */
    protected function registerMethodRoutesFromTitanFilters(
        string $handlerId,
        callable|array|string $targetAction,
        array $middlewares = [],
        ?string $fallbackUpdateType = null,
        ?array $platformRestrictions = null,
        ?Closure $routeConfigurator = null
    ): int {

        // Fast bailout if experimental feature flag is disabled
        if (!$this->enabledRoutingByTitanFilters()) {
            return 0;
        }

        // Extract filter nodes from Turbine's hyper-packet (`['nodes' => list<FilterAdaptor>, ...]`)
        /** @var array<int, FilterAdaptor> $packet */
        $packet = $this->compiledMethodFilters[$handlerId] ?? null;
        if ($packet === null || $packet === []) {
            return 0;
        }

        // Extract raw filter instances from compiled plan nodes for GhostRouter DAG analysis
        $compiledNodes = $packet['nodes'] ?? (\is_array($packet) ? $packet : []);
        if ($compiledNodes === []) {
            return 0;
        }

        // ─── Extract deterministic route descriptors by traversing the compiled Filter AST

        // Crucial Wisdom from ExperimentalFilterRouteSupport:
        // Pass null as fallbackUpdateType so pure permission/state guards (e.g. IsAdmin)
        // NEVER degenerate into catastrophic catch-all onType('any') routes!

        /** @var array<int, \KrubiK\Routing\RouteMeta> $descriptors */
        $descriptors = GhostRouter::fetchRouteMetaFromTitanFilters(
            filters: $compiledNodes,
            fallbackUpdateType: null
        );

        if ($descriptors === []) {
            return 0;
        }

        $registeredCount  = 0;
        $isSingleBranch = (count($descriptors) === 1);

        /// $hasMiddlewares   = $middlewares !== [];
        $hasMiddlewares = !empty($middlewares);
        $hasPlatforms = !empty($platformRestrictions);

        /** @var \KrubiK\Routing\RouteMeta $descriptor */
        foreach ($descriptors as $descriptor) {

            // Delegate route synthesis to the static factory (SoC)
            $synthesizedRoutes = static::bindRouteMetaToEngine($descriptor, $this, $targetAction);

            foreach ($synthesizedRoutes as $route) {
                if ($routeConfigurator !== null) {

                    // If EpicEngine passes its centralized configureRoute hook, delegate full config
                    $routeConfigurator($route);

                } else {

                    // Standalone Turbine path: apply middlewares and platform restrictions directly
                    if ($hasMiddlewares) {
                        $route->middleware($middlewares);
                    }
                    if ($hasPlatforms) {
                        $route->platforms($platformRestrictions);    // اعمال RestrictTo
                    }

                }

                ++$registeredCount;
            }
        }

        // Universal Preverified Bitmask Injection:
        // Works for single-branch (even if multiple routes/patterns were bound) AND multi-branch intersections!
        if ($registeredCount > 0) {
            // $this->compiledMethodFilters[$handlerId]['router_preverified_mask'] =
            //     GhostRouter::computePlanPreverifiedMask($compiledNodes, $descriptors);
            
            $this->compiledMethodFilters[$handlerId] = GhostRouter::sealPreverification(
                $this->compiledMethodFilters[$handlerId],
                GhostRouter::computePlanPreverifiedMask($compiledNodes, $descriptors),
            );
        }

        // Exact-Cover Bitmask Optimization:
        // If there is only 1 deterministic route path (no ambiguous OR branches) and top-level
        // nodes contain lossless exact router triggers, compute their skip bitmask once at boot!
        /***if ($registeredCount === 1 && $isSingleBranch) {
            $this->compiledMethodFilters[$handlerId]['router_preverified_mask'] =
                GhostRouter::computeExactRouterPreverifiedMask($compiledNodes, $descriptors[0]);
        }****/

        return $registeredCount;
    }

    /**
     * Determines in O(1) whether an exception must immediately abort the entire update dispatch
     * cycle rather than falling through to subsequent candidate routes.
    */
    private function isPipelineHaltingException(Throwable $e): bool
    {
        // Zero hard-dependency check: supports FalliblePanicException or any Halt/Abort marker
        return $e instanceof FalliblePanicException
            || ($e instanceof LogicException && !$e instanceof BadMethodCallException);
    }

}

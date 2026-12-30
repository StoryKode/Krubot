<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Context;

use KrubiK\Krubot;
use KrubiK\Filters\Base\FilterAdaptor;

use KrubiK\Invocation\{
    ActionArmory, InvocationContext, Result
};

use Traversable;
use IteratorAggregate;
use ArrayIterator;
use ArrayAccess;
use Countable;
use Generator;
use BadMethodCallException;
use InvalidArgumentException;

/**
 * ╔════════════════════════════════════════════════════════════════════════╗
 * ║  ContextDataBag  —  TitanFilters  Dispatcher Context AttrDict Bridge   ║
 * ╚════════════════════════════════════════════════════════════════════════╝
 *
 * TitanFilter's equivalent of aiogram's `AttrDict` + `MagicData` data bag.
 *
 * Unified ExtraInjects & ContextBag & AttrDict — TitanFilters Dispatcher Context & DI Tree Bridge.
 *
 * Wraps the full dispatcher context — update/event, ExtraInjects, bot,
 * aura, config, state, etc. — into a single object that MagicFilter
 * can navigate with both property-access (`->event`) and subscript
 * access (`->item('event')`) transparently.
 * Collect named values returned by filters and make them available to later filters
 * and, ultimately, to the destination handler's named parameters.
 *
 * ── Design ───────────────────────────────────────────────────────
 *
 *   Implements ArrayAccess + IteratorAggregate so MagicFilter's
 *   property walker and item() calc both work against it.
 *   Lazy: config/state are resolved only when accessed.
 *   Immutable bag: mutations via offsetSet are reflected locally only.
 * 
 * Merge policy: later successful filters overwrite earlier values with the same key.
 * Numeric keys are rejected because ExtraInjects is a named-argument channel.
 * 
 * Consolidates:
 *  1. Object-oriented `MagicData` access (`$ctx->bot`, `$ctx['bot']`, lazy `state`/`config`/`fsm`).
 *  2. `dptree`-style DI container (`fork()`, `insertAsParam()`, `registeredTypes()`).
 *  3. Static & Generator array-context helper pipeline (`collect()`, `collectWithGenerators()`, `streamPipeline()`).
 *
 * ── aiogram MagicData analogy ────────────────────────────────────
 *
 *   aiogram:
 *     data = AttrDict({'event': event, **kwargs})
 *     MagicData(F.event.from_user.id == F.config.admin_id)
 *
 *   TitanFilter Style:
 *
 *     $bag = ExtraInjects::resolveByContext($filterContext, $runtimeContext)
 *     F::bag()->event->senderId->equals(F::bag()->config('admin_id')->fetch())
 *
 *     — or via the MagicData filter shorthand:
 *     F::MagicData(F::event()->senderId->equals(F::config()->admin_id))
 *
 *     — or even...
 *     MagicData(F->event->senderId->equals(F->config->admin_id))
 *     { use function KrubiK\Filters\MagicData; }
 *
 * ── What lives in the bag ─────────────────────────────────────────
 *   event       → UniversalInboundUpdate (the raw DTO)
 *   message     → KrubiK Message entity
 *   bot         → Krubot instance
 *   aura        → RenderAura
 *   state       → userStorage.state
 *   config      → app config (via Laravel's config() helper)
 *   injected    → all ExtraInjects accumulated so far (flat bag)
 *   + any key from $runtimeContext / ExtraInjects by name
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
 *
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<string, mixed>
*/
final class ExtraInjects implements Countable, IteratorAggregate, ArrayAccess
{
    /**
     * Canonical key inside flat `$context` arrays for named filter-return injections.
    */
    public const CONTEXT_KEY = 'extra_injects';

    /**
     * Pre-allocated empty spec — O(1) fast-path for null/empty alias.
     * @var array{name: ?string, type: ?string}
    */
    private const EMPTY_INJECT_SPEC = ['name' => null, 'type' => null];

    /**
     * Process-wide cache mappingfor O(1) object auto-keying.
     * Static cache mapping FQCN O(1)-> camelCase short name (e.g. `App\DTO\UserDTO` -> `userDTO`).
     * Fast in-memory cache for short class names to avoid repeated strrpos/substr calls.
     *
     * @var array<class-string, string>
    */
    private static array $shortNameCache = [];

    /**
     * Internal dictionary storage.
     *
     * @var array<string, mixed>
    */
    private array $data;

    /**
     * @param array<string, mixed> $data
    */
    private function __construct(array $data = [])
    {
        $this->data = $data;
        $this->data[self::class] = $this;
    }

    // =========================================================================
    // SECTION 1: ExtraInjects Factories & dptree Object API
    // =========================================================================

    /**
     * Build a unified ExtraInjects from `InvocationContext` and a runtime context array.
     *
     * @param array<string, mixed> $runtimeContext
    */
    public static function resolveByContext(InvocationContext $filterContext, array $runtimeContext = []): self
    {
        // Build the base bag — event is always present.
        $bag = [
            'event'          => $filterContext->update,
            'update'         => $filterContext->update,
            'message'        => $filterContext->message,
            'bot'            => $filterContext->bot,
            'aura'           => $filterContext->aura,
            'filter_context' => $filterContext,
        ];

        // Merge ExtraInjects (highest priority for named data)
        $injected = $filterContext->injected ?? null;
        if ($injected !== null) {
            foreach ($injected as $k => $v) {
                if (is_string($k) && $k !== '') {
                    $bag[$k] = $v;
                }
            }
        }

        // Merge runtime context (from dispatch loop)
        if (isset($runtimeContext[self::CONTEXT_KEY]) && is_array($runtimeContext[self::CONTEXT_KEY])) {
            foreach ($runtimeContext[self::CONTEXT_KEY] as $k => $v) {
                if (is_string($k) && $k !== '') {
                    $bag[$k] = $v;
                }
            }
        }

        foreach ($runtimeContext as $k => $v) {
            if (is_string($k) && $k !== '') {
                $bag[$k] = $v;
            }
        }

        // 'extra_injects' bag aliased as a flat merge (already done above)
        // but keep the named key too for explicit access.
        $bag['injected'] = $filterContext->injected;

        return new self($bag);
    }

    public static function ofContext(InvocationContext $filterContext, array $runtimeContext = []): self
    {
        return static::resolveByContext($filterContext, $runtimeContext);
    }

    public static function gen(InvocationContext $filterContext, array $runtimeContext = []): self
    {
        return static::resolveByContext($filterContext, $runtimeContext);
    }

    /**
     * Build a minimal ContextBag from a plain array.
     * Useful in tests and standalone filter evaluation.
     *
     * @param array<string, mixed> $data
    */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * Shallow-clone the bag for branch-isolated sub-dispatcher execution (dptree pattern).
     * 
     * Fork the current ContextBag into an isolated shallow clone (`dptree::DependencyMap::fork`).
     * Ensures downstream branches (`BranchFilter`, `OrFilter`) can insert scoped dependencies
     * without polluting sibling branches, while binding `$clone[self::class] = $clone`.
    */
    public function fork(): self
    {
        $clone = clone $this;
        $clone->data[self::class] = $clone;

        return $clone;
    }

    /**
     * Insert a computed value into this bag under:
     *  - its explicit `$alias` (if provided),
     *  - its FQCN and camelCase short class name (if object),
     *  - or merge its named keys (if associative array).
    */
    /**
     * Insert a computed value into this bag under:
     *  - its explicit name (if provided),
     *  - its explicit FQCN (if provided),
     *  - its runtime object class + camelCase short name (if object),
     *  - or merge its named keys (if unaliased associative array).
     *
     * Accepted specs (BC-compatible):
     *   null                            — no projection (auto-key only)
     *   'orders'                        — name channel
     *   ['orders', OrderList::class]    — name + type channels
     *   ['name' => 'orders', 'type' => OrderList::class]
     *   ['type' => OrderList::class]    — type channel only
     *
     * @param string|array<int|string, string|null>|null $alias
    */
    public function insertAsParam(mixed $value, string|array|null $alias = null): self
    {
        /// self::applyInsertion($this->data, $value, $alias);

        $spec = self::decodeInjectionCommand($alias);
        self::applyInsertion($this->data, $value, $spec['name'], $spec['type']);

        return $this;
    }

    /**
     * Semantic alias for insertAsParam() — reads more naturally in DSL code.
     * Insert a computed dependency into this ExtraInjects (fluent `dptree` style).
    */
    public function insert(mixed $value, string|array|null $alias = null): self
    {
        return $this->insertAsParam($value, $alias);
    }

    /**
     * Dynamic static proxy for registeredTypes to preserve backwards compatibility.
     *
     * @param array<int, mixed> $arguments
    */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        if ($name === 'registeredTypes') {
            $context = $arguments[0] ?? null;

            if ($context instanceof self) {
                return $context->registeredTypes();
            }

            if (is_array($context)) {
                $source = (isset($context[self::CONTEXT_KEY]) && is_array($context[self::CONTEXT_KEY]))
                    ? array_replace($context, $context[self::CONTEXT_KEY])
                    : $context;

                return self::extractRegisteredTypes($source);
            }

            return [];
        }

        throw new BadMethodCallException(sprintf('Method %s::%s does not exist.', self::class, $name));
    }

    /**
     * Magic instance dispatcher.
     * Preserves `$bag->registeredTypes()` BC while letting the method be
     * callable statically via `__callStatic` (no real method blocks it).
    */
    public function __call(string $name, array $arguments): mixed
    {
        if ($name === 'registeredTypes') {
            return self::extractRegisteredTypes($this->data);
        }

        throw new \Error(sprintf('Call to undefined method %s::%s()', self::class, $name));
    }

    /**
     * Instance-level registered types for this bag.
     *
     * Return a list of all registered dependency types and named keys currently stored in the bag.
     * For object values, both the named key and the object's FQCN are reported.
     *
     * Explicit instance-level helper (kept for backwards compatibility).
     *
     * @return list<string>
    */
    public function getRegisteredTypes(): array
    {
        return self::extractRegisteredTypes($this->data);
    }

    // =========================================================================
    // SECTION 2: ExtraInjects Static Pipeline API
    // =========================================================================

    /**
     * Extract validated extra injects from a flat `$context` array.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
    */
    public static function fromContextAsArray(array $context): array
    {
        if (!array_key_exists(self::CONTEXT_KEY, $context) || $context[self::CONTEXT_KEY] === null) {
            return [];
        }

        if (!is_array($context[self::CONTEXT_KEY])) {
            throw new InvalidArgumentException(sprintf(
                'Context key "%s" must be an array of named injections, %s given.',
                self::CONTEXT_KEY,
                get_debug_type($context[self::CONTEXT_KEY]),
            ));
        }

        // Validate existing values once at the boundary.
        return self::merge([], $context[self::CONTEXT_KEY]);
    }

    /**
     * Return a copy of `$context` with merged named extra injects.
     *
     * @param array<string, mixed> $context
     * @param array<string, mixed> $extras
     * @return array<string, mixed>
    */
    public static function withContext(array $context, array $extras): array
    {
        $context[self::CONTEXT_KEY] = self::merge(self::fromContextAsArray($context), $extras);

        return $context;
    }

    /**
     * Validate and merge `$incoming` named injections into `$target`.
     *
     * @param array<string, mixed> $target
     * @param array<mixed, mixed>  $incoming
     * @return array<string, mixed>
    */
    public static function merge(array $target, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if (!is_string($key) || $key === '' || is_numeric($key)) {
                throw new InvalidArgumentException(
                    'ExtraInjects keys must be non-empty parameter names; numeric/list keys cannot be injected by name.'
                );
            }

            $target[$key] = $value;
        }

        return $target;
    }

    /**
     * Run a sequence of `FilterAdaptor` instances, accumulating associative array returns.
     * 
     * Run already-compiled filters in order, collecting named data from their results.
     * Returns false on rejection, otherwise the named values to inject into the handler.
     *
     * @param iterable<FilterAdaptor> $filters   Compiled filters; normalize them at route compilation; eg. => (KrubiK\Filters\normalize_filter($input))
     * @param array<string, mixed>      $context
     * @return array<string, mixed>|false
    */
    public static function collect(iterable $filters, mixed $event, array $context = []): array|false
    {
        $accumulated = self::fromContextAsArray($context);

        $workingCtx = $context;
        $workingCtx[self::CONTEXT_KEY] = $accumulated;

        foreach ($filters as $filter) {

            if (!$filter instanceof FilterAdaptor) {
                throw new InvalidArgumentException(
                    'ExtraInjects::collect() expects compiled FilterAdaptor instances; '
                    . 'normalize callable descriptors when compiling the route, not per update.'
                );
            }

            $result = $filter($event, $accumulated);

            if ($result === false || $result === null) {
                return false;
            }

            if ($result instanceof Result) {
                if ($result->negative(checkValue: true)) {
                    return false;
                }
                else {
                    $result = $result->umwrap();
                }
            }

            if (is_array($result) && $result !== []) {

                // Later filters can consume earlier named values through the same binder.
                $accumulated = self::merge($accumulated, $result);

                $workingCtx[self::CONTEXT_KEY] = $accumulated;
            }
        }

        return $accumulated;
    }

    /**
     * Fork a dispatcher `$context` array and insertAsParam a computed value (`dptree` style).
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
    */
    public static function forkAndInsert(array $context, mixed $computed, string|array|null $alias = null): array
    {
        $extras = self::fromContextAsArray($context);
        $spec   = self::decodeInjectionCommand($alias);

        self::applyInsertion($context, $computed, $spec['name'], $spec['type']);
        self::applyInsertion($extras, $computed, $spec['name'], $spec['type']);

        $context[self::CONTEXT_KEY] = $extras;

        return $context;
    }

    // =========================================================================
    // SECTION 3: Shared Ultra-Fast Insertion & Type Extraction Engine
    // =========================================================================

    /**
     * Insert a computed dependency into this ExtraInjects/ContextBag (fluent `dptree` style).
     *
     * Dual-channel: writes alias + explicit FQCN + runtime object class + short name.
     * Array flattening only applies when neither alias nor type is supplied
     * (preserves unaliased historical behavior).
     *
     * @param array<string, mixed> $store
    */
    private static function applyInsertion(
        array &$store,
        mixed $computed,
        ?string $alias = null,
        ?string $typeFqcn = null,
    ): void {
        if ($alias !== null && $alias !== '') {
            $store[$alias] = $computed;
        }

        if ($typeFqcn !== null && $typeFqcn !== '') {
            $store[$typeFqcn] = $computed;
        }

        if (is_object($computed)) {
            $fqcn = $computed::class;
            $store[$fqcn] = $computed;

            $short = self::$shortNameCache[$fqcn] ??= self::computeShortName($fqcn);
            if (!array_key_exists($short, $store)) {
                $store[$short] = $computed;
            }

            return;
        }

        if ($alias === null && $typeFqcn === null && is_array($computed)) {
            foreach ($computed as $k => $v) {
                if (is_string($k) && $k !== '' && !is_numeric($k)) {
                    $store[$k] = $v;
                }
            }
        }
    }

    /**
     * Compile-once inject spec. Runtime must not parse this again.
     *
     * Accepted (BC):
     * - null / ''                        no projection
     * - "orders"                         named channel only
     * - ["orders", OrderList::class]     named + typed FQCN
     * - ["name" => "orders", "type"  =>  OrderList::class]
     * - [null, OrderList::class]         typed-only
     * - ["type" => OrderList::class]     typed-only
     *
     * @param string|array<int|string, string|null>|null $injectAs
     * @return array{name: ?string, type: ?string}
    */
    public static function decodeInjectionCommand(string|array|null $injectAs): array
    {
        if ($injectAs === null) {
            return self::EMPTY_INJECT_SPEC;
        }

        if($injectAs === '') {
            throw new InvalidArgumentException(
                'Inject spec name must be a non-empty string.'
            );
        }

        if (is_string($injectAs)) {
            $name = trim($injectAs);
            if ($name === '' || is_numeric($name)) {
                throw new InvalidArgumentException(
                    'Inject spec name must be a non-empty, non-numeric string.'
                );
            }

            if(str_contains($name, '\\')) {
                return ['name' => null, 'type' => $name];
            }

            if(str_starts_with($name, 't:')) {
                $name = trim(substr($name, 2));
                if ($name !== '')
                    return ['name' => null, 'type' => $name];
            }

            if((bool) preg_match(ActionArmory::PHP_IDENTIFIER_REGEX, $name)) {
                return ['name' => $name, 'type' => null];
            }

            throw new InvalidArgumentException(
                'Inject spec name must be a valid php variable name.'
            );
        }

        $name = null;
        $type = null;
        $realName = null;
        $realType = null;

        if (isset($injectAs['name']) && is_string($injectAs['name'])) {
            $name = self::sanitizeInjectSpec($realName = $injectAs['name']);
        } elseif (isset($injectAs[0]) && is_string($injectAs[0])) {
            $name = self::sanitizeInjectSpec($realName = $injectAs[0]);
        }
        else {
            $realName = '';
        }

        if (isset($injectAs['type']) && is_string($injectAs['type'])) {
            $type = self::sanitizeInjectSpec($realType = $injectAs['type']);
        } elseif (isset($injectAs[1]) && is_string($injectAs[1])) {
            $type = self::sanitizeInjectSpec($realType = $injectAs[1]);
        }
        else {
            $realType = '';
        }

        if ($name === '') {
            $name = null;
        }
        if ($type === '') {
            $type = null;
        }

        if ($name === null) {
            if (\is_numeric($realName)) {
                throw new InvalidArgumentException('Inject spec name must not be numeric.');
            }

            if ($type === null && \is_numeric($realType)) {
                throw new InvalidArgumentException('Inject spec type must be a FQCN string.');
            }
        }

        if ($name === null && $type === null) {
            throw new InvalidArgumentException(
                'Inject spec array must contain a parameter name and/or an FQCN.'
            );
        }

        return ['name' => $name, 'type' => $type];
    }

    // High-performance sanitization function for identifier rules
    public static function sanitizeInjectSpec(string $input): string
    {
        // Rule: Remove all leading digits before the first appearance of [a-zA-Z_],
        // while keeping digits that appear after or alongside valid identifier characters.
        // Regex explanation: 
        // ^\d+ -> matches digits at the very beginning of the string
        // (?=[a-zA-Z_]) -> positive lookahead ensuring a letter or underscore follows immediately
        $sanitized = preg_replace('/^\d+(?=[a-zA-Z_])/', '', $input);
        return trim($sanitized);
    }

    /**
     * Dual-channel payload. Hash writes only — zero reflection.
     *
     * Keys written when applicable:
     * - explicit parameter name
     * - explicit FQCN (typed channel, O(1) resolver key)
     * - runtime object class + camelCase short name
     *
     * @return array<string, mixed>
    */
    public static function buildInjectionPayload(
        mixed $value,
        ?string $name = null,
        ?string $typeFqcn = null,
    ): array {
        $payload = [];

        if ($name !== null && $name !== '') {
            $payload[$name] = $value;
        }

        if ($typeFqcn !== null && $typeFqcn !== '') {
            $payload[$typeFqcn] = $value;
        }

        if (is_object($value)) {
            $fqcn = $value::class;
            $payload[$fqcn] = $value;

            $short = self::$shortNameCache[$fqcn] ??= self::computeShortName($fqcn);
            if (!array_key_exists($short, $payload)) {
                $payload[$short] = $value;
            }

            return $payload;
        }

        // Unaliased associative array keeps the historical flatten path.
        if ($name === null && $typeFqcn === null && is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && $key !== '' && !is_numeric($key)) {
                    $payload[$key] = $item;
                }
            }
        }

        return $payload;
    }

    /**
     * O(1) typed-channel read. Checks the flat bag, then extra_injects.
     * Does not scan values.
    */
    public static function lookupTyped(array $ctx, string $fqcn): mixed
    {
        if (array_key_exists($fqcn, $ctx) && is_object($ctx[$fqcn]) && is_a($ctx[$fqcn], $fqcn)) {
            return $ctx[$fqcn];
        }

        $bag = $ctx[self::CONTEXT_KEY] ?? null;
        if (
            is_array($bag)
            && array_key_exists($fqcn, $bag)
            && is_object($bag[$fqcn])
            && is_a($bag[$fqcn], $fqcn)
        ) {
            return $bag[$fqcn];
        }

        return null;
    }

    /**
     * Resolve camelCase short key for a class name in O(1) amortized time.
     *
     * @param class-string $fqcn
    */
    private static function computeShortName(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');

        return lcfirst($pos === false ? $fqcn : substr($fqcn, $pos + 1));
    }

    /**
     * Return a list of all registered dependency types and named keys currently stored in the bag.
     *
     * @param array<string, mixed> $store
     * @return list<string>
    */
    private static function extractRegisteredTypes(array $store): array
    {
        $types = [];
        foreach ($store as $key => $val) {
            if (is_string($key) && $key !== '' && !str_contains($key, '\\')) {
                $types['$' . $key] = true;
            }
            if (is_object($val)) {
                $types[$val::class] = true;
            }
        }

        return array_keys($types);
    }

    /**
     * Merge a dual-channel-ready payload directly into the bag.
     *
     * Fast-path for payloads that already contain explicit name + FQCN keys
     * (e.g. from buildInjectionPayload / normalizeFilterReturn / Result::toFilterOutcome).
     *
     * For every unique object value whose FQCN or camelCase short-name is missing,
     * those channels are backfilled exactly once — matching insert() semantics
     * without the N× redundant auto-key passes.
     *
     * Observable behavior is identical to:
     *     foreach ($payload as $k => $v) { $this->insert($v, $k); }
     * for every payload shape (scalars, arrays, objects, null, false, list arrays,
     * FQCN-only, name-only, complete dual-channel).
     *
     * @param array<int|string, mixed> $payload
    */
    public function mergePayload(array $payload): self
    {
        if ($payload === []) {
            return $this;
        }

        // ── Pass 1: write every explicit key verbatim (hash overwrite, idempotent) ─
        foreach ($payload as $k => $v) {
            if (is_string($k) && $k !== '' && !is_numeric($k)) {
                $this->data[$k] = $v;
            }
        }

        // ── Pass 2: backfill FQCN + camelCase short name once per unique object ─
        $seen = [];
        foreach ($payload as $v) {
            if (!is_object($v)) {
                continue;
            }

            $fqcn = $v::class;
            if (isset($seen[$fqcn])) {
                continue;
            }
            $seen[$fqcn] = true;

            if (!array_key_exists($fqcn, $this->data)) {
                $this->data[$fqcn] = $v;
            }

            $short = self::$shortNameCache[$fqcn] ??= self::computeShortName($fqcn);
            if (!array_key_exists($short, $this->data)) {
                $this->data[$short] = $v;
            }
        }

        return $this;
    }

    // =========================================================================
    // SECTION 4: Magic AttrDict Access, ArrayAccess, Countable & Iterator
    // (aiogram MagicFilter __get path)
    // =========================================================================

    public function __get(string $name): mixed
    {
        // 1. Direct key
        if (array_key_exists($name, $this->data)) {
            return $this->data[$name];
        }

        // Accessing the context via null coalescing to handle missing keys or null values gracefully.
        // We attempt to resolve from 'filter_context' first, then fallback to 'fc' if context fails or is missing.
        
        $filterContext = $this->data['filter_context'] ?? $this->data['fc'] ?? null;

        if ($filterContext instanceof InvocationContext) {
            $resolved = $filterContext->hunt($name);
            if ($resolved !== null) {
                return $this->data[$name] = $resolved;
            }
        }

        $bot = $this->data['bot'] ?? null;

        // 2. Lazy: 'state' → userStorage.state from bot
        if ($name === 'state' && $bot instanceof Krubot) {
            return $this->data['state'] = $bot->userStorage()->get('state', null);
        }

        // 3. Lazy: 'config' → returns a ConfigProxy for further chaining
        if ($name === 'config' && function_exists('config')) {
            return $this->data['config'] = new class {
                public function __get(string $key): mixed
                {
                    return config($key);
                }
            };
        }

        // 4. Lazy: 'fsm' / 'storage' → bot's userStorage bag
        if (($name === 'fsm' || $name === 'storage') && $bot instanceof Krubot) {
            return $this->data[$name] = $bot->userStorage();
        }

        return null;
    }

    public function __set(string $name, mixed $value): void
    {
        $this->data[$name] = $value;
    }

    public function __isset(string $name): bool
    {
        return isset($this->data[$name]) || $this->__get($name) !== null;
    }

    // =========================================================================
    // ── Support PHP ArrayAccess ─────────────────────────
    // (aiogram MagicFilter item() path)
    // =========================================================================

    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && $this->__isset($offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return is_string($offset) ? $this->__get($offset) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        // Delegate to __get for lazy properties
        if (!is_string($offset) || $offset === '') {
            throw new InvalidArgumentException('ExtraInjects keys must be non-empty strings.');
        }

        $this->data[$offset] = $value;
    }

    public function offsetUnset(mixed $offset): void
    {
        if (is_string($offset)) {
            unset($this->data[$offset]);
        }
    }

    public function count(): int
    {
        return count($this->data);
    }

    /**
     * @return Traversable<string, mixed>
    */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    /**
     * @return array<string, mixed>
    */
    public function toArray(): array
    {
        return $this->data;
    }

    // =========================================================================
    // SECTION 5: High-Performance PHP Generators & Async Pipeline Engine
    // =========================================================================

    /**
     * Run a sequence of `FilterAdaptor` instances, yielding each injected mutation lazily.
     *
     * @param iterable<FilterAdaptor> $filters
     * @param array<string, mixed>      $context
     * @return Generator<int, array<string, mixed>>
    */
    public static function neonAccumulate(iterable $filters, mixed $event, array $context = []): Generator
    {
        $accumulated = self::fromContextAsArray($context);

        $workingCtx = $context;
        $workingCtx[self::CONTEXT_KEY] = $accumulated;

        foreach ($filters as $filter) {
            $result = $filter($event, $accumulated);

            if ($result === false || $result === null) {
                return;
            }

            if ($result instanceof Result) {
                if ($result->negative(checkValue: true)) {
                    return false;
                }
                else {
                    $result = $result->umwrap();
                }
            }

            if (is_array($result) && $result !== []) {
                yield $result;

                $accumulated = self::merge($accumulated, $result);
                $workingCtx[self::CONTEXT_KEY] = $accumulated;
            }
        }
    }

    /**
     * [DX-FRIENDLY ALIAS] Standard lazy alternative to `self::collect()`.
     *
     * @param iterable<FilterAdaptor> $filters
     * @param array<string, mixed>      $context
     * @return Generator<int, array<string, mixed>>
    */
    public static function lazyCollect(iterable $filters, mixed $event, array $context = []): Generator
    {
        return self::neonAccumulate($filters, $event, $context);
    }

    /**
     * [EXPRESSIVE ALIAS] Stream injected mutation arrays in real-time.
     *
     * @param iterable<FilterAdaptor> $filters
     * @param array<string, mixed>      $context
     * @return Generator<int, array<string, mixed>>
    */
    public static function streamInjections(iterable $filters, mixed $event, array $context = []): Generator
    {
        return self::neonAccumulate($filters, $event, $context);
    }

    /**
     * Stream execution through isolated forked snapshots yielding the running mutated ExtraInjects context bag.
     *
     * @param iterable<FilterAdaptor> $filters
     * @return Generator<class-string<FilterAdaptor>, self>
    */
    public function quantumCascade(iterable $filters, mixed $event): Generator
    {
        $current = $this->fork();

        foreach ($filters as $filter) {
            $res = $filter($event, $current->data);

            if ($res === false || $res === null) {
                return;
            }

            if ($res instanceof Result) {
                if ($res->negative(checkValue: true)) {
                    return false;
                }
                else {
                    $res = $res->umwrap();
                }
            }

            /**if (is_array($res) && $res !== []) {
                foreach ($res as $k => $v) {
                    $current->insertAsParam($v, is_string($k) ? $k : null);
                }
            }**/

            // ⚡ Payload-ready merge — one bulk pass for normalized filter output,
            // zero redundant auto-key work on dual-channel payloads.
            if (is_array($res) && $res !== []) {
                $current->mergePayload($res);
            }

            yield $filter::class => $current;
        }
    }

    /**
     * Return the full internal dictionary lazily via native generator.
     *
     * @return Generator<string, mixed>
    */
    public function neuralFlow(): Generator
    {
        foreach ($this->data as $key => $value) {
            yield $key => $value;
        }
    }
}

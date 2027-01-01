<?php

namespace KrubiK\Routing;
/*
| Krubot BotEngine: The Architect's Lexicon [×vRC.9×] 🚀📜
|--------------------------------------------------------------------------
| This is **a Playground For Mastery**, a laboratory of ***Software Dev Artistry***;
| not a weapon for production's final battles.
|
| Our Bond: ***"Rebuilding The Rebellion"*** Within S.N.P. (The Foundation of Pure Power & Revel).
| Your Mandate [MIT]: Deconstruct Krubot. Command it. Master it. You are The Architect Now!
|
| *Go build something revolutionary!* 💜⚡️
*/

use Closure;
use KrubiK\Enums\Platform;
use KrubiK\Extensions\ToxicOverlord;
use KrubiK\Helpers\JackPoint;      // Import "JackPoint" - The Tactical EventHook System

use KrubiK\Enums\Combinator;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\Expressions\SuperComboCombinator;

/**
 * Class Route
 *
 * The definitive, consolidated Route object for the KrubiK Routing Engine.
 * 
 * Capabilities:
 * 1. Hybrid Middleware Management: Supports generic attributes array AND dedicated middleware stack.
 * 2. Smart Global Skipping: Allows skipping ALL global middlewares or specific classes.
 * 3. Named Routes (Registrar Bridge): Automatically updates the main Router index when named.
 * 4. Tagging System: For grouping and retrieving routes.
 * 5. Fluent Interface: Fully chainable methods.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class Route
{
    /**
     * Regular expression pattern used to match dynamic and optional "Valid" route parameters.
     * Matches patterns like {productId?} or {productId} and {_productId?}.
     * Starts with [a-zA-Z_] to align with PHP variable naming and ignore count quantifiers like {1,4} eg, while routing via OnRegEx attribute.
     * 
     * @var string
    */
    public const PARAMS_REGEX = '/\{([a-zA-Z_][a-zA-Z0-9_]*)\??\}/'; /// old value was:: '/\{([a-zA-Z0-9_]+)\??\}/'

    /**
     * The matching pattern (Regex, Command, or Exact text).
    */
    public string $pattern;

    /**
     * @var string The type of the route (e.g., Command, WebPage). See RouteMeta::TYPE_* constants.
    */
    public ?string $type = null; // Or RouteMeta::TYPE_NONE

    /**
     * The handler action (Controller array, Closure, or Invokable class string).
    */
    // public mixed $action;

    /**
     * ⚡ Multi-Action Chain (§3.5)
     *
     * Stores handlers in registration order.
     * processUpdateKernel() fans out to all handlers sequentially.
     * A single-action route stores exactly one element — zero overhead.
     *
     * @var list<mixed>
    */
    protected array $actions = [];

    /**
     * General attributes container (recipients, custom drivers, etc.).
     * Note: Middleware definitions are extracted from here to $middlewares for performance,
     * but other metadata remains here.
    */
    public array $attributes = [];

    /**
     * Dedicated middleware stack for this specific route.
     * Optimized for array operations (push/merge) and execution pipeline.
    */
    protected array $middlewares = [];

    /**
     * The list of platforms this route is restricted to.
     * An empty array signifies that the route is available on ALL platforms (no restrictions).
     * Optimized for O(1) checks during route dispatch.
     *
     * @var string[]
    */
    protected array $platforms = [];

    /**
     * Tags for categorizing routes (e.g., 'auth', 'admin-panel', 'payment').
    */
    protected array $tags = [];

    /**
     * If true, ALL global middlewares defined in the Bot are ignored for this route.
    */
    protected bool $skipAllGlobalMiddlewares = false;

    /**
     * A list of SPECIFIC global middleware classes to skip.
     * Allows fine-grained control (e.g., keep 'Log' but skip 'Auth').
    */
    protected array $skippedGlobalMiddlewares = [];

    /**
     * Name of the route (if assigned).
    */
    protected ?string $name = null;

    /**
     * The callback to register this route's name back to the main Krubot instance.
     * This creates a bridge between the Route object and the central Router index.
     * This is "hidden" from public export/serialization usually.
    */
    protected ?Closure $nameRegistrar = null;

    /**
     * 🔥 THE NEW SOURCE OF WISDOM
     * Holds the names of parameters extracted from the route's pattern.
     * e.g., for '/product/{id}/variant/{variantId?}', this will be ['id', 'variantId'].
     * This is the key to intelligent URL generation.
     *
     * @var string[]
    */
    public array $pathParameters = [];

    /**
     * ✨ THE ENRICHMENT DECREE ✨
     * If true, the routing engine will automatically append required, non-injected parameters
     * from the handler method's signature to the route's URI pattern.
     * This flag provides explicit, developer-driven control over "magic" route modifications.
     * It is set by the corresponding Attribute (e.g., WebApp, WebPage).
     * @var bool
    */
    public bool $autoEnrichPattern = false;

    /**
     * ✨ THE ACCESS DECREE ✨
     * Stores the access policy for this route, e.g., 'strict' or 'standard'.
     * This is read by the KrubikPlatformGuard to enforce identity requirements.
     *
     * @var string
    */
    protected string $accessPolicy = 'standard'; // Default to standard for safety

    /**
     * The Quantum Clearance Level 🛡️
     * Holds Spatie Roles/Permissions required for this route (O(1) Lookup).
     * Populated automatically by the Nexus Scanner.
    */
    public array $accessRoles = [];
    public array $accessUserIds = [];

    /**
     * 🚫 The Absolute Veto List
     * Holds Spatie Roles/Permissions that FORBID access to this route (O(1) Lookup).
     * Populated automatically by the Nexus Scanner from #[Block(...)] attributes.
     *
     * The Veto Law :⚔️: Block ALWAYS wins over Access. eg, {'banned' > 'is_admin'}
     * If a user carries ANY role/permission listed here, the route slams shut —
     * regardless of what #[Access(...)] says, and even for the Quantum Architect.
    */
    public array $blockRoles = [];
    public array $blockUserIds = [];

    /**
     * @var \KrubiK\Attributes\When[] Holds pre-instantiated #[When] guards.
     * This is the key to eliminating runtime reflection in the execution path.
     * The array is populated by the integrateNexus scanner.
    */
    protected array $whenGuards = [];

    /**
     * Unique identifier for the route handler used by TitanTurbine.
     * Saved for O(1) Bitmask compilation caching and per-update memoization.
    */
    public ?string $handlerId = null;

    public ?RouteMeta $meta = null;
    
    // =================================================================
    // The Central nervous system and host wetware for handling injected payloads.
    // 
    // This Route entity acts as a biological chassis, allowing foreign software (extensions) 
    // to be surgically implanted, grafted, or amputated. Beware of the toxicity level,
    // as excessive manipulation of the host's bloodstream might lead to terminal rejection.
    // =================================================================
    
    /**
     * [🩸] WETWARE VAULT (Infected Memory Core)
     * The host's hijackedEngine veins. Stores all zero-day Syringe payloads.
     * 
     * The key-value memory heap representing the host's vascular network.
     * Maps absolute crypton identifiers to their injected raw payloads.
     *
     * The internal vascular system where foreign payloads are hosted.
     * Maps a specific crypton key (identity) to its injected software.
     * 
     * @var array<string, mixed> [cryptonKey => payload]
    */
    private array $bloodstream = [];

    /**
     * [☣️] CYBERPSYCHOSIS METRIC (Registry Trauma)
     * The bio-digital stress indicator of the host.
     * Represents the total number of operations (implants/amputations) performed,
     * reflecting the system's overall instability and corruption.
     * 
     * The mutation counter (Dirty State Tracker).
     * Increments on every destructive write/unset operation. High toxicity 
     * indicates heavy state manipulation and volatile memory fragmentation.
     * 
     * @var int
    */
    public int $toxicityLevel = 0;

    /**
     * Route constructor.
     *
     * @param string $pattern The matching pattern (e.g., '/start', '/^hi$/i').
     * @param mixed $action The handler (Closure, [Class, Method], or 'Class@Method').
     * @param array $attributes Metadata (e.g., ['recipient' => 123, 'middleware' => 'auth']).
     * @param Closure|null $nameRegistrar Secret closure to register named routes in the main Router.
    */
    public function __construct(
        string $pattern,
        mixed $action,
        array $attributes = [],
        ?Closure $nameRegistrar = null
    ) {
        $this->pattern = $pattern;
        $this->action = $action;
        $this->nameRegistrar = $nameRegistrar;

        // 1. Extract Middleware for optimized handling
        // We move 'middleware' out of the generic attributes array into the dedicated property
        // to ensure type safety and easier merging later.
        if (isset($attributes['middleware'])) {
            $this->middleware($attributes['middleware']);
            unset($attributes['middleware']);
        }

        // 2. Handle 'withoutGlobalMiddleware' attribute (Compatibility Layer)
        // If the user passed ['withoutGlobalMiddleware' => true/array] in the array definition.
        if (isset($attributes['withoutGlobalMiddleware'])) {
            $val = $attributes['withoutGlobalMiddleware'];
            if ($val === true) {
                $this->skipAllGlobalMiddlewares = true;
            } elseif (is_array($val) || is_string($val)) {
                $this->skipGlobalMiddlewares((array) $val);
            }
            unset($attributes['withoutGlobalMiddleware']);
        }

        // 3. Handle 'as' attribute (Legacy naming)
        if (isset($attributes['as'])) {
            $this->name($attributes['as']);
            // We keep 'as' in attributes for backward compatibility if needed
        }

        // 4. Store remaining attributes (recipients, drivers, limits, etc.)
        $this->attributes = array_merge($this->attributes, $attributes);

        // ✨ THE Path_AWAKEN ✨
        // The Route object now analyzes itself upon creation.
        $this->extractPathParameters();
    }

    /**
     * Set a name for the route and register it in the main Router.
     * Usage: ->name('dashboard.index')
    */
    public function name(string $name): self
    {
        $previousName = $this->name;
        $this->name = $name;
        $this->attributes['as'] = $name; // Sync for legacy access.

        // Keep the embedded RouteMeta identity synchronized for modern access, if present.
        if ($this->meta !== null) {
            $this->meta = $this->meta->attr('name', $name);
        }

        // Communicate back to the Bot/Router to index this route by name
        if ($this->nameRegistrar) {
            ($this->nameRegistrar)($name, $this);
        }
        /*>if ($this->nameRegistrar !== null) {
            ($this->nameRegistrar)($this, $name, $previousName);
        }<*/

        return $this;
    }

    /**
     * Get the assigned name of the route.
    */
    public function getName(): ?string
    {
        return $this->name ?? ($this->meta?->options['name'] ?? null);
    }

    /**
     * Get the assigned Pattern of the route.
    */
    public function getPattern(): ?string
    {
        return $this->pattern;

        /***
         return $this->pattern !== ''
            ? $this->pattern
            : ($this->meta?->first() ?? '');
        **/
    }

    /**
     * Attach one or more semantic tags to the route and sync with RouteMeta.
     *
     * Tag this route for later retrieval or grouping logic.
     * Usage: ->tag('admin')
    */
    public function tag(string ...$tags): self
    {
        foreach ($tags as $tag) {
            if (!in_array($tag, $this->tags, true)) {
                $this->tags[] = $tag;
            }
        }

        // Synchronize identity tags into RouteMeta if attached
        if ($this->meta !== null) {
            $this->meta = $this->meta->tag(...$tags);
        }

        return $this;
    }

    /**
     * Check if the route has a specific tag.
     * Determine whether the route possesses a specific tag.
    */
    public function hasTag(string $tag): bool
    {
        return in_array($tag, $this->tags, true) || ($this->meta?->hasTag($tag) ?? false);
    }

    /**
     * Retrieve all tags from both the operational route and its identity metadata.
     *
     * @return list<string>
     */
    public function getTags(): array
    {
        if ($this->meta === null) {
            return $this->tags;
        }

        return array_values(array_unique([...$this->tags, ...$this->meta->tags()]));
    }

    /**
     * Add middleware(s) to this specific route.
     * Supports Chaining: ->middleware(A::class)->middleware(B::class)
     * Supports Arrays: ->middleware([A::class, B::class])
    */
    public function middleware(string|array|callable $middleware): self
    {
        $middlewares = is_array($middleware) ? $middleware : [$middleware];
        
        // Merge using array unpacking (Fast & Clean)
        $this->middlewares = [...$this->middlewares, ...$middlewares];
        
        return $this;
    }

    /**
     * Configure skipping of global middlewares.
     * 
     * - If called with no args or empty array: Skips ALL globals.
     * - If called with class names: Skips only those specific globals.
     * 
     * @param array|string $middlewares Class names to skip (optional)
    */
    public function skipGlobalMiddlewares(array|string $middlewares = []): self
    {
        $middlewares = is_array($middlewares) ? $middlewares : [$middlewares];

        if (empty($middlewares)) {
            $this->skipAllGlobalMiddlewares = true;
        } else {
            // Merge new skips with existing skips
            $this->skippedGlobalMiddlewares = array_merge(
                $this->skippedGlobalMiddlewares, 
                $middlewares
            );
        }
        return $this;
    }

    /**
     * Alias for skipGlobalMiddlewares (Laravel style naming).
    */
    public function withoutMiddleware(array|string $middlewares = []): self
    {
        return $this->skipGlobalMiddlewares($middlewares);
    }

    /**
     * Get the action handler.
     *
     * Returns the primary (first) registered action.
     * Null when no action has been registered.
     * Used by legacy / single-handler dispatch paths — full BC.
    */
    public function getAction(): mixed
    {
        return $this->actions[0] ?? null;
    }
    
    /**
     * Returns all registered actions in registration order.
     * Used by the multi-action fan-out loop in processUpdateKernel().
     *
     * @return list<mixed>
    */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * True when this route fans out to more than one handler.
     * processUpdateKernel() checks this to decide between single and fan-out dispatch.
    */
    public function hasMultipleActions(): bool
    {
        return \count($this->actions) > 1;
    }

    /**
     * Get all attributes.
     * Automatically injects the current middleware stack into the returned array
     * to ensure consumers of this method (like processUpdate) see the full picture.
    */
    public function getAttributes(): array
    {
        return array_merge($this->attributes, [
            'middleware' => $this->middlewares,
            'withoutGlobalMiddleware' => $this->skipAllGlobalMiddlewares ? true : $this->skippedGlobalMiddlewares
        ]);
    }

    /**
     * THE CORE LOGIC: Compute the final executable middleware stack.
     * 
     * Merges global middlewares with local ones, respecting all skip logic.
     * This is the brain of the middleware resolution.
     * 
     * 🔥 CRITICAL METHOD FOR processUpdate v5.1
     * Merges Global + Local middlewares correctly.
     * 
     * @param array $globalMiddlewares The list of middlewares defined globally in the Bot.
     * @return array The final ordered list of middlewares to execute.
    */
    public function getMiddlewareStack(array $globalMiddlewares = []): array
    {
        // 1. Process Globals
        $globalsToRun = [];

        if (!$this->skipAllGlobalMiddlewares) {
            if (empty($this->skippedGlobalMiddlewares)) {
                // Optimization: If no specific skips, use all globals directly
                $globalsToRun = $globalMiddlewares;
            } else {
                // Filter out specific globals
                foreach ($globalMiddlewares as $gm) {
                    // We check if the class name exists in the skipped list
                    if (!in_array($gm, $this->skippedGlobalMiddlewares)) {
                        $globalsToRun[] = $gm;
                    }
                }
            }
        }

        // 2. Merge: Global (First) -> Local Route Middlewares (Second)
        // This ensures globals run first (outer layer), then route specifics (inner layer).
        return array_merge($globalsToRun, $this->middlewares);
    }

    /**
     * Resolve or lazily generate a deterministic/unique handler ID for this route.
     * Ensures even anonymous Closure routes enjoy full Bitmask & Memoization acceleration.
     *
     * @return string
    */
    public function resolveHandlerId(): string
    {
        if ($this->handlerId !== null && $this->handlerId !== '') {
            return $this->handlerId;
        }

        if (is_string($this->action) && $this->action !== '') {
            return $this->handlerId = $this->action;
        }

        if (is_array($this->action) && isset($this->action[0], $this->action[1])) {
            $class = is_object($this->action[0]) ? get_class($this->action[0]) : (string) $this->action[0];
            return $this->handlerId = $class . '::' . $this->action[1];
        }

        if (\count($this->actions) > 1) {
            return $this->handlerId = 'route_fan_' . spl_object_id($this);
        }

        if ($this->action instanceof \Closure || is_object($this->action)) {
            return $this->handlerId = 'route_obj_' . spl_object_id($this->action) . '_' . spl_object_id($this);
        }

        return $this->handlerId = 'route_' . spl_object_id($this);
    }
    
    /**
     * Attach and synchronize a RouteMeta descriptor with this Route instance.
     * Set/clear metadata of this route.
    */
    public function setMetaData(RouteMeta $meta): self
    {

        // 1. Bi-directional synchronization of identity fields (Tags & Name)
        if (!empty($this->tags)) {
            $meta = $meta->tag(...$this->tags);
        }
        if (!empty($meta->options['tags'])) {
            $this->tags = array_values(array_unique([...$this->tags, ...$meta->options['tags']]));
        }

        if ($this->name !== null && empty($meta->options['name'])) {
            $meta = $meta->attr('name', $this->name);
        } elseif ($this->name === null && !empty($meta->options['name'])) {
            $this->name = (string) $meta->options['name'];
        }

        // 2. Synchronize route type/kind and fallback primary pattern without breaking existing state
        if ($this->type === null || $this->type === '') {
            $this->type = $meta->kind;
        }
        if ($this->pattern === '' && $meta->isNotEmpty()) {
            $this->pattern = (string) $meta->first();
            $this->extractPathParameters();
        }

        $this->meta = $meta;

        // 3. Return TheInstance for fluent chaining
        return $this;
    }

    /**
     * Retrieve the current route metadata.
     * Retrieve the attached RouteMeta instance, if any.
     * 
     * @return RouteMeta|null
    */
    public function getMetaData(): ?RouteMeta
    {
        return $this->meta;
    }

    /**
     * Clear/Reset the route metadata.
     * Detach the current RouteMeta descriptor from this route.
     * 
     * @return self
    */
    public function clearMetaData(): self
    {
        $this->meta = null;
        return $this;
    }

    /**
     * Fluent jQuery-style getter/setter for the RouteMeta descriptor.
     * jQuery-style fluent overloaded method to easy-manage the route metadata.
     * 
     * - $route->meta()           => returns ?RouteMeta
     * - $route->meta($newMeta)   => hydrates & synchronizes RouteMeta, returns $this
     *
     * - func_num_args() === 0 => Returns current RouteMeta|null
     * - $newMeta === null     => Clears metadata and returns $this
     * - otherwise             => Updates metadata and returns $this
     * 
     * @param RouteMeta|null ...$args
     * @return Route|RouteMeta|null
    */
    public function meta(?RouteMeta $newMeta = null): Route|RouteMeta|null
    {
        // Equivalent to jQuery style: getter when no arguments passed (or explicit check via func_num_args)
        if (func_num_args() === 0) {
            return $this->getMetaData();
        }

        if ($newMeta === null) {
            return $this->clearMetaData();
        }

        return $this->setMetaData($newMeta);
    }

    /**
     * ⚡ Fluent Action Manager — upgraded for Mlti-action chains.
     *
     * action(): ?callable             -> Get current
     * action(null): static            -> Erase
     * action(callable): static        -> Set
     *
     * action()          → returns current handler(s):
     *                       null          when chain is empty
     *                       mixed         when exactly one handler registered
     *                       list<mixed>   when multiple handlers registered
     * action(null)      → clears entire chain, returns $this
     * action($handler)  → sets / replaces the primary action, returns $this
     *
     * Full BC: a route with one action returns that single handler from getAction(),
     * not a wrapped array — existing consumers are unaffected.
    */
    public function action(mixed $handler = null): static|callable|array|null
    {
        // 1. Getter Mode
        if (func_num_args() === 0) {
            return match (count($this->actions)) {
                0       => null,
                1       => $this->actions[0],
                default => $this->actions
            };
        }

        // 2. Erase Mode
        if ($handler === null) {
            $this->actions   = [];
            $this->handlerId = null;
            return $this;
        }

        // 3. Setter Mode (Supports string 'Controller@method', Closures, arrays)
        // replaces primary, preserves the rest of chain.
        //
        // BC: calling ->action($h) on a fresh route sets the primary.
        // Calling it again on a multi-action route replaces index 0 only.
        if (empty($this->actions)) {
            $this->actions[] = $handler;
        } else {
            $oldHandler = $this->actions[0];
            $this->actions[0] = $handler; // replace primary, keep tail
            $this->actions[] = $oldHandler;
        }

        // invalidate compiled plan
        // Reset cached handlerId whenever action changes to force re-compilation
        $this->handlerId = null;
        return $this;
    }

    /**
     * ⚡ Append an additional handler to the multi-action fan-out chain.
     * In dispatch / ActionArmory launch path — execute all actions in registration order.
     * (same semantics as multiple listeners on one event, but it is still a single Route object)
     *
     * Usage:
     *   $route->action(PromoteUserHandlerA::class)
     *         ->appendAction(PromoteUserHandlerB::class)
     *         ->appendAction([PromoteHandler::class, 'userPromote']);
     * 
     *
     * Semantics: each handler fires in registration order against the same
     * Message / InvocationContext. Analogous to multiple listeners on one
     * event, but zero event-bus overhead — the Route IS the knowledge-base.
     *
     * §4: if any handler returns a Result::err() or false the chain stops.
     *
     * @param  mixed  $handler  Closure | [Class, 'method'] | 'Class@method' | invokable FQCN
    */
    public function appendAction(mixed $handler): static
    {
        if ($handler === null) {
            return $this;
        }
        $this->actions[] = $handler;
        $this->handlerId = null;
        return $this;
    }

    /**
     * ✨ HELPER METHOD
     * Analyzes the route's pattern and extracts all parameter placeholders.
     * This method runs only once during the object's lifecycle, ensuring peak performance.
    */
    private function extractPathParameters(): void
    {
        // This regex is greedy and finds all occurrences of {param} or {param?}.
        // It correctly handles alphanumeric and underscore characters in parameter names.
        // PlusPlaceholder names Must start with a letter or underscore;
        preg_match_all(self::PARAMS_REGEX, $this->pattern, $matches);
        
        if (!empty($matches[1])) {
            $this->pathParameters = $matches[1];
        }
    }

    /**
     * Restrict this route to specific platforms.
     * Restrict route execution to specific platforms (or '*' for all platforms).
     *
     * If this method is never called, the route is available on all platforms.
     *
     * Supports chaining: ->platforms('telegram')->platforms('bale') // Bug: '*' makes him forget his prev-memory
     * Supports arrays: ->platforms(['telegram', 'bale'])
     *
     * @param string|Platform|list<string|Platform> ...$platforms A single platform name or a spread or an array of platform names.
     * @return self
    */
    public function platforms(string|Platform|array ...$platforms): self
    {
        // Normalize every item into its canonical string value.
        $flattened = [];
        array_walk_recursive($platforms, static function (mixed $item) use (&$flattened): void {
            $flattened[] = $item;
        });

        $normalized = [];

        // Thanks to the Stringable interface on the Platform enum,
        // we can cast both strings and Platform objects to a string uniformly.
        // We also enforce lowercase for canonical storage.
        foreach ($flattened as $platform) {
            $val = $platform instanceof Platform
                ? strtolower($platform->value)
                : strtolower(trim((string) $platform));

            // Wild-card Support
            // Wildcard '*' clears all platform restrictions (allow all)
            if ($val === '*') {
                $this->platforms = [];
                if ($this->meta !== null) {
                    $this->meta = $this->meta->withoutAttr('platforms');
                }
                return $this;
            }

            if ($val !== '') {
                $normalized[] = $val;
                // Note: We silently ignore any invalid types passed in the array.
            }
        }

        // Merge new platforms with existing ones and ensure absolute uniqueness.
        // Using the spread operator is modern, clean, and fast way in PHP 8.2+
        $this->platforms = array_values(array_unique([...$this->platforms, ...$normalized]));

        if ($this->meta !== null) {
            $this->meta = $this->meta->platforms(...$this->platforms);
        }

        return $this;
    }

    /**
     * Get the list of allowed platforms for this route.
     *
     * @return string[] An array of platform names. Returns an empty array if not restricted.
    */
    public function getPlatforms(): array
    {
        return $this->platforms;
    }

    /**
     * 🔥 HYPER-PERFORMANT CHECKER
     * Checks if this route is allowed to run on a given platform.
     * This is the core logic the router's dispatcher will use.
     *
     * @param string $platform The platform name to check (e.g., 'telegram', 'rubika').
     * @return bool True if the route is allowed, false otherwise.
    */
    public function isAllowedOn(string $platform): bool
    {
        // The Covenant: An empty `platforms` array means NO restrictions. The route is universal.
        if (empty($this->platforms) || $platform === null || $platform === '') {
            return true;
        }

        // Otherwise, the platform must explicitly be in the allowed list.
        // `in_array` is highly optimized for this exact use case.
        return in_array(strtolower($platform), $this->platforms, true);
    }

    /**
     * Sets the access policy for this route.
     * 'strict': Requires an authenticated user (isGuest must be false).
     * 'standard': Allows both guests and authenticated users.
     *
     * @param string $policy The policy name ('strict' or 'standard').
     * @return self
    */
    public function accessPolicy(string $policy): self
    {
        $this->accessPolicy = ($policy === 'strict') ? 'strict' : 'standard';
        return $this;
    }

    /**
     * Gets the access policy for this route.
     *
     * @return string
    */
    public function getAccessPolicy(): string
    {
        return $this->accessPolicy;
    }
    
    /**
     * Register a runtime execution guard (fluent single-guard alias for guards()).
     * Evaluated dynamically on every incoming update/request at runtime before route execution to allow it or disallow.
     *
     * @param callable|string $guard
    */
    public function whenGuard(callable|string $guard): self
    {
        $this->whenGuards[] = $guard;
        return $this;
    }

    public function stateGuard(callable|string $guard): self
    {
        $this->whenGuards[] = $guard;
        return $this;
    }

    /**
     * Attaches pre-scanned guard attributes to this route.
     * This method is used internally by the Nexus scanner.
     *
     * @param \KrubiK\Attributes\When[] $guards An array of When attribute instances.
     * @return self
    */
    public function guards(array $guards): self
    {
        $this->whenGuards = $guards;
        return $this;
    }

    /**
     * Retrieves the attached guard attributes.
     * Used by the Dispatcher's execution engine.
     *
     * @return \KrubiK\Attributes\When[]
    */
    public function getGuards(): array
    {
        return $this->whenGuards;
    }

    /**
     * Holds the unified list of channel identifiers declared by ForceJoin attributes.
     * This sacred data will be used by the dispatcher to channel the message.
     *
     * @var string[]
    */
    public array $forceJoinChannels = [];

    /**
     * 🔥 THE JUDGE'S DECREE
     * Holds the custom failure message or Judge method name from the ForceJoin attribute.
     * This is populated by the integrateNexus scanner, respecting translate-over-raw && method-over-class precedence.
     * @var null|string
    */
    public ?string $forceJoinMessage = null;

    /**
     * 🛡️ Hyper-DX Admin Whitelist
     * Unified list of allowed admin user IDs (string-normalized for multi-platform safety).
     * Populated by the Nexus Scanner with class-level + method-level OR merge.
     * Empty array = no admin restriction (open to everyone).
     *
     * @var list<string>
    */
    public array $adminIds = [];

    /**
     *    * ⚡ RC.9: AND-chain of compiled EmFilter instances.
     *    * Populated once in integrateNexus() at boot time — never in the hot path.
     *    *
     *    * Merge order: class-level EmFilters first (fast-fail for entire Nexus),
     *    * method-level EmFilters after (per-route refinement).
     *    *
     *    * The dispatch loop calls EpicEngine::runEmFilters($route, $message)
     *    * which evaluates this AND-chain before touching middleware or the handler.
     *
     * معنا:
     *   class-level EmFilters (prepend) + method-level EmFilters
     *   همه به صورت AND در dispatch loop اجرا می‌شوند.
     *
     *   هر false → این Route pass نشد → EpicEngine Route بعدی را امتحان می‌کند
     *   (OR behavior بین Routes حفظ می‌شود چون هر Attribute = Route جداست)
     *
     * Populate: فقط یک بار در integrateNexus() — boot time.
     * Read:     در هر processUpdateKernel() که این Route candidate است.
     *
     *
     * ⚡ AND chain of #[EmFilter(...)] attributes compile-شده.
     * @var list<\KrubiK\Filters\Base\FilterAdaptor>
    */
    public array $enchasedEmFilters = [];

    /**
     * Attach one or more TitanFilters fluently.
     * Accepts compiled FilterAdaptor instances, raw Closures, callables, or filter arrays.
     * 
     * Multiple filters are combined by Combinator::default() (currently OR).
     * Explicit F::and(...) / F::or(...) / leading Combinator overrides the default.
     *
     * Multiple descriptors → SuperComboCombinator::compile() با Combinator::default() (OR)
     * Leading Combinator / '&' / '|' / '~' → override
     * String descriptors → ActionArmory از طریق normalize_filter
     *
     * Ultra-DX, Zero-overhead integration leveraging TitanFilters.
     *
     * @param mixed ...$filters
     * @return static
    */
    public function addFilter(mixed ...$filters): static
    {
        // با استفاده از spread operator پارامترها را مرج می‌کنیم. 
        // موتور توربین (SuperComboCombinator) در EpicEngine هنگام کامپایل،
        // دقیقاً همین آرایه را decipher کرده و به بهینه‌ترین شکل اجرا می‌کند.
        if ($filters === []) {
            return $this;
        }

        // Unwrap single list-array argument if passed as addFilter([$f1, $f2])
        // اگر آرایه تک بعدی پاس داده شده بود (مثلا addFilter([FilterA::class, FilterB::class]))
        if (count($filters) === 1 && is_array($filters[0]) && array_is_list($filters[0])) {
            // SuperComboCombinator allows raw closures / callables / class-strings via the same pipeline
            $filters = $filters[0];
        }

        // تک فیلتر آماده → مستقیم اضافه
        if (count($filters) === 1 && $filters[0] instanceof FilterAdaptor) {
            $this->enchasedEmFilters[] = $filters[0];
            $this->handlerId = null;
            return $this;
        }

        // TitanFilter داخل SuperCombo از طریق normalize_filter فعال می‌شود
        $compiled = SuperComboCombinator::compile(           // چند فیلتر / SpecialCombo / string / Closure → موتور اسمبلی
            array_values($filters),
            Combinator::default(),   // currently Any / OR
            null                     // contextClass for fluent dotResolving که در runtime معمولاً null است
        );

        $this->enchasedEmFilters[] = $compiled;

        // اگر قبلاً handlerId کامپایل شده بود، آن را invalidate می‌کنیم
        // تا در اولین dispatch بعدی، TitanTurbine دوباره پلن را بسازد
        //
        // Invalidate cached handlerId so next dispatch recompiles if needed
        $this->handlerId = null;     // invalidate برای re-compile lazy در dispatch    

        return $this;
    }

    public function supports(mixed ...$filters): static
    {
        return $this->addFilter(...$filters);
    }

    /**
     * 💀 WETWARE CHASSIS : BLACK ICE PROTOCOL 💀
     * =========================================================
     * The Bio-Digital State Manager and Host Wetware.
     * 
     * [ OVERRIDE INITIATED ] -> HOST NERVOUS SYSTEM COMPROMISED.
     * ENTITY: ToxicOverlord is tearing through the organic mainframe.
     * 
     * Acts as an in-memory chassis for injecting, mutating, and garbage-collecting 
     * foreign payloads (extensions). It tracks state mutations via a toxicity index.
     * 
     * Syringes are weaponized here. This class does not "manage" data;
     * it breaches, mutilates, and eviscerates the host's memory banks.
     * 
     * Warning: Direct manipulation of the $bloodstream without proper data-sanitation 
     * may lead to fatal runtime rejections.
     * =========================================================
    */

    /**
     * Hardwires a primary payload into a specific memory address (O(1) Assignment).
     * 
     * Brute-forces the injection, overwriting any pre-existing data occupying 
     * the target neuro-socket without triggering a garbage collection warning.
     *
     * @param string $cryptonKey The absolute identifier of the socket.
     * @param mixed  $malware    The raw data payload to be embedded.
     * 
     * @return self Supports fluent method chaining.
    */
    public function implantExtension(string $cryptonKey, mixed $malware): self
    {
        $this->bloodstream[$cryptonKey] = $malware;
        $this->toxicityLevel++;
        
        return $this;
    }

    /**
     * Extracts a biological sample of the stationed payload.
     * Performs a non-destructive read to extract data from a targeted coordinate.
     * 
     * Uses null-safe operators to return an empty array if the socket is clean,
     * preventing undefined index hemorrhages during runtime.
     *
     * @param string $cryptonKey The target socket to harvest from.
     * 
     * @return mixed The extracted biological sample (payload) or an empty array.
    */
    public function harvestExtension(string $cryptonKey): mixed
    {
        return $this->bloodstream[$cryptonKey] ?? [];
    }

    /**
     * Surgically splices a new parasitic payload into an existing data cluster (Deep Merge).
     * 
     * If data types collide, it forces a structural shift, encapsulating both 
     * the existing tissue and the parasite into a new composite array matrix.
     *
     * @param string $cryptonKey The socket coordinate undergoing the mutation.
     * @param mixed  $parasite   The secondary payload/data to splice.
     * 
     * @return self Supports fluent method chaining.
    */
    public function graftExtension(string $cryptonKey, mixed $parasite): self
    {
        if (!array_key_exists($cryptonKey, $this->bloodstream)) {
            $this->bloodstream[$cryptonKey] = [];
        }

        $current = $this->bloodstream[$cryptonKey];

        // Suture the tissues: native array_merge if both are arrays, 
        // otherwise brutally reconstruct the pointer into a multi-node matrix.
        if (is_array($current) && is_array($parasite)) {
            $this->bloodstream[$cryptonKey] = array_merge($current, $parasite);
        } else {
            $this->bloodstream[$cryptonKey] = [$current, $parasite];
        }

        $this->toxicityLevel++;
        
        return $this;
    }

    /**
     * Pushes a new node into the tail of an existing tissue cluster (New or Append Protocol).
     * 
     * Dynamically type-juggles scalar memory segments into array structures on the fly 
     * before injecting the sequential worm. Highly volatile but prevents data overwrite.
     *
     * @param string $cryptonKey The destination coordinate in the bloodstream.
     * @param mixed  $worm       The sequential payload node to append.
     * 
     * @return self Supports fluent method chaining.
    */
    public function pumpExtension(string $cryptonKey, mixed $worm): self
    {
        if (!isset($this->bloodstream[$cryptonKey]) || !is_array($this->bloodstream[$cryptonKey])) {
            $this->bloodstream[$cryptonKey] = (array) ($this->bloodstream[$cryptonKey] ?? []);
        }
        
        $this->bloodstream[$cryptonKey][] = $worm;
        $this->toxicityLevel++;
        
        return $this;
    }

    /**
     * Proximity scan for identifying compromised memory segments (O(1) Key Check).
     * 
     * Does not validate the integrity of the payload, only confirms if a 
     * foreign entity is actively holding the memory pointer.
     *
     * @param string $cryptonKey The coordinate to scan for contamination.
     * 
     * @return bool True if the socket is occupied, false otherwise.
    */
    public function isRadioactiveVia(string $cryptonKey): bool
    {
        return array_key_exists($cryptonKey, $this->bloodstream);
    }

    /**
     * Executes targeted garbage collection by severing a neural link (Unset operation).
     * 
     * Violently unsets the memory pointer. Even if the payload is excised, 
     * the surgical trauma mutates the host state (increments toxicity index).
     *
     * @param string $cryptonKey The exact coordinate to execute the amputation on.
     * 
     * @return self Supports fluent method chaining.
    */
    public function amputateExtension(string $cryptonKey): self
    {
        if ($this->isRadioactiveVia($cryptonKey)) {
            unset($this->bloodstream[$cryptonKey]);
            $this->toxicityLevel--;
        }
        
        return $this;
    }

    /**
     * Global State Teardown: Flushes the entire vascular network.
     * 
     * Exsanguinates the host, violently expelling all rogue scripts ("spells") 
     * and resetting the mutation counter (toxicity). Returns the architecture 
     * to a pure, unallocated blank slate.
     *
     * @return self Supports fluent method chaining.
    */
    public function expelSpells(): self
    {
        $this->bloodstream = [];
        $this->toxicityLevel = 0;
        
        return $this;
    }

    /**
     * Serializes the entire anatomy of the host for inspection.
     * 
     * Returns the raw, unadulterated state array (the full vascular map).
     * Best used for debugging, deep-scanning, or logging the final bio-digital state.
     *
     * @return array<string, mixed> The comprehensive state of the bloodstream.
    */
    public function analyzeBloodstream(): array
    {
        return $this->bloodstream;
    }

    /**
     * Extracts the isolated signatures of all active threats circulating within the host.
     * Scans the vascular map to safely retrieve only the identification markers of deployed exploits.
     *
     * @return array<int, string> A secure, sequential list of active payload identifiers.
    */
    public function deployedExploits(): array
    {
        try {

            $bloodstream = $this->analyzeBloodstream();

            // Fail-safe protocol: Validates the bloodstream data structure prior to extraction.
            /* if (!is_array($bloodstream) || empty($bloodstream)) {
                return [];
            } */

            return array_keys($bloodstream);

        } catch (\Throwable $ignoring) {
            return [];
        }
    }

    // =============================================================================
    // ★ NEW METHOD ★
    // PURPOSE:  The hot-path match gate — called by the dispatch loop for every
    //           candidate route before executing the handler.
    // =============================================================================

    /**
     * ══════════════════════════════════════════════════════════════════
     * ⚡ PLUGIN MATCH GATE — The Hot-Path O(keys) Veto Engine ⚡
     *
     * Called once per candidate route, per request, before dispatch.
     * 
     * Only iterates markers that actually exist on this route.
     *
     * Iterates only the plugins whose attributes are actually present on
     * this route (never all registered plugins) — true O(k) where k is
     * the count of plugin attributes on this specific route, typically 0–2.
     *
     * Contract:
     *   returns true  → all plugins approved; proceed to dispatch.
     *   returns false → at least one plugin vetoed; skip this route.
     *
     * ══════════════════════════════════════════════════════════════════
     *
     * @param  mixed  $message  The incoming message/context.
     * @param  Route|null  $route    The candidate route.
     * @return bool
    */
    public function survivesToxicHijack(mixed $message, ?Route $route = null): bool
    {
        $route ??= $this;

        // Fast-exit: no plugin data on this route at all.
        // The allPluginData() call returns an already-computed array ref — O(1).
        $exploitsVault = $route->deployedExploits();
        if (empty($exploitsVault)) {
            return true;// zero overhead
        }

        // Iterate only the attribute FQCNs that are present on this route.
        foreach ($exploitsVault as $cryptonKey) {

            /** @var \KrubiK\Extensions\Extension $extension */
            $extension = ToxicOverlord::traceBeacon($cryptonKey);
            if ($extension === null) {
                continue; // Plugin was unregistered after scan — skip gracefully.
            }

            if ($extension->crossmatch($route, $message) === false) {
                // Veto! Fire the event so observers (throttle loggers, etc.) can react.
                JackPoint::fire('syringe.crossmatch.incompatible', [
                    'plugin'  => $extension::class,
                    'route'   => $route,
                    'message' => $message,
                ], $this);
                return false;
            }
        }

        return true;
    }


    // =============================================================================
    // ★ NEW METHOD ★
    // PURPOSE:  Introspection — called by artisan commands and debuggers.
    // =============================================================================

    /**
     * ══════════════════════════════════════════════════════════════════
     * ⚡ PLUGIN LIST AGGREGATOR — For Introspection Tools ⚡
     *
     * Returns a flat, human-readable key→value map of everything all
     * registered plugins declared on $route.
     *
     * Used by:
     *  - php artisan krubot:routes  (extra columns per plugin)
     *  - Route debugger
     *  - JackPoint::fire('route.listed', ...) subscribers
     *
     * This is never called in the request hot-path.
     *
     * ══════════════════════════════════════════════════════════════════
     *
     * @param  Route|null $route
     * @return array<string, string>
    */
    public function collectExploitData(?Route $route = null): array
    {
        $route ??= $this;

        $exploitsVault = $route->deployedExploits();
        if (empty($exploitsVault)) {
            return [];// zero overhead
        }

        $route ??= $this;
        $result = [];

        foreach ($exploitsVault as $cryptonKey) {
            
            /** @var \KrubiK\Extensions\Extension $extension */
            $extension = ToxicOverlord::traceBeacon($cryptonKey);
            if ($extension === null) {
                continue;
            }
            // Merge — each plugin namespaces its own keys, so no collision.
            $result = array_merge($result, $extension->dossier($route));
        }

        return $result;

        /*
        return array_reduce(
            array_keys($route->analyzeBloodstream()),
            function (array $carry, string $cryptonKey) use ($route) {
                $extension = ToxicOverlord::traceBeacon($cryptonKey);
                
                return $extension 
                    ? array_merge($carry, $extension->dossier($route)) 
                    : $carry;
            },
            []
        );
       */
    }

    // =========================================================================
    // PIPELINING & CONDITIONAL EXECUTION (when, unless, pipe, tap)
    // =========================================================================

    /**
     * Fluent conditional branch execution.
     * 
     * Tap into the route instance conditionally if the given condition evaluates to true.
     * Ultra-ergonomic build-time orchestrator separating route definition from runtime guards.
     * Supports both boolean values and lazy Closure evaluation: fn(Route $route): bool.
     *
     * Apply the callback to configure the route instance if the given condition evaluates to true.
     * Distinct semantic naming to isolate build-time fluent mutation from runtime execution gates.
     * Supports both boolean values and lazy Closure evaluation: fn(Route $route): bool.
     *
     * @param (callable(self): bool)|bool|mixed $condition
     * @param callable(self, mixed): (self|void|mixed) $callback
     * @param (callable(self, mixed): (self|void|mixed))|null $default
    */
    public function tapWhen(mixed $condition, callable $callback, ?callable $default = null): self
    {
        $value = $condition instanceof Closure ? $condition($this) : $condition;

        if ($value) {
            $result = $callback($this, $value);
            return $result instanceof self ? $result : $this;
        }

        if ($default !== null) {
            $result = $default($this, $value);
            return $result instanceof self ? $result : $this;
        }

        return $this;
    }

    /**
     * Inverse conditional execution.
     *
     * Tap into the route instance conditionally if the given condition evaluates to false.
     * Properly resolves Closure conditions before negation (eliminates Closure truthiness trap).
     * 
     * Apply the callback to configure the route instance if the given condition evaluates to false.
     * Distinct semantic naming to isolate build-time fluent mutation from runtime execution gates.
     * Properly resolves Closure conditions before negation (eliminates Closure truthiness trap).
     *
     * @param (callable(self): bool)|bool|mixed $condition
     * @param callable(self, mixed): (self|void|mixed) $callback
     * @param (callable(self, mixed): (self|void|mixed))|null $default
    */
    public function tapUnless(mixed $condition, callable $callback, ?callable $default = null): self
    {
        $value = $condition instanceof Closure ? $condition($this) : $condition;

        if (!$value) {
            $result = $callback($this, $value);
            return $result instanceof self ? $result : $this;
        }

        if ($default !== null) {
            $result = $default($this, $value);
            return $result instanceof self ? $result : $this;
        }

        return $this;
    }

    /**
     * Tap inspection helper without mutating pipeline state.
     *
     * Tap into the route instance at a specific point in the fluent chain
     * for side-effects (logging, telemetry, assertions) without breaking chaining.
     *
     * @param callable(self): void $callback
    */
    public function tap(callable $callback): self
    {
        $callback($this);
        return $this;
    }

    /**
     * Pipes descriptor through an arbitrary transformer.
     *
     * Pass the route instance through an invokable pipe or transformer callback.
     * If the transformer returns void/null, the current Route instance is preserved.
     *
     * @template TPipeReturn
     * @param callable(self): TPipeReturn $pipe
     * @return TPipeReturn|self
    */
    public function pipe(callable $pipe): mixed
    {
        return $pipe($this) ?? $this;
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

use Closure;
use ReflectionClass;
use ReflectionMethod;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionUnionType;
use ReflectionIntersectionType;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use RuntimeException;

use KrubiK\Krubot;
use KrubiK\Helpers\JackPoint; // Import "JackPoint" - The Tactical EventHook System

use KrubiK\DTOs\Message;
use KrubiK\Routing\Route;           // Import Route Class ⚡
use KrubiK\Arcane\Update;           // Update-Marker to be catched in Receive(Singal::***)

/**
 * ⚡ THE TRIPLE-A ENGINE (A.A.A) v6.4
 * ⚗️ APEX ACTION ALCHEMIST ⚗️
 * 
 * Transmutates incoming chaotic payloads into strictly typed gold.
 * Infuses C-level array merging, Static Eloquent metadata caching,
 * and the Sacred 6-Layer Priority Ladder (P1..P6) into Krubot's core.
*/
/**
 * ⚗️ ─── [ A P E X · A C T I O N · A L C H E M I S T ] ─── ⚗️
 * ═══ TRIPLE-A ENGINE v3.6 · KRUBOT 2026 MATRIX · PHP 8.2+ / LARAVEL 12 ═══
 *
 * "From Raw Chaos, We Forge Pure Execution."
 * Transmutes untyped payloads into strictly-typed kinetic gold.
 *
 * 🧬 THE SACRED 6-STAGE LADDER (P1 ➔ P6):
 *  [P1] EXTRAS   ▸ High-priority instances & exact type-hints
 *  [P2] CORE     ▸ Auto-wired Krubot, Update & Message telemetry
 *  [P3] JACK     ▸ Dynamic contextual plugin injection (JackPoint)
 *  [P4] PAYLOAD  ▸ Scalar auto-casting & static-cached Eloquent binding
 *  [P5] DEFAULTS ▸ Native parameter defaults fallback
 *  [P6] QUANTUM  ▸ Graceful nullability for dangling wires
 *
 * ⚡ DUAL-DRIVE DISPATCH:
 *  • Kinetic   : Zero-friction invocation via Laravel IoC or Native C-Reflector
 *  • Discovery : Non-destructive schema introspection & route parameter dry-run
 *
 * @trait   ApexActionAlchemistEngine
 * @package KrubiK\Invocation
 * @matrix  Deterministic • High-Octane • Fail-Safe
*/
/**
 * 🌌 APEX ACTION ALCHEMIST ENGINE — THE NEURAL INVOCATION MATRIX [v6.4]
 *
 * Forged in the neon-drenched depths of the KrubiK Cyber-Sanctum, this trait is the sentient heart
 * of execution—where raw incoming signals are transmuted into hyper-typed, zero-latency invocations.
 * It bends PHP's Reflection AST and Laravel's IoC Container to its absolute will, obliterating boilerplate
 * and delivering a god-tier Developer Experience (Ultra-Hyper-DX) at C-engine velocity.
 *
 * ⚡ Cybernetic Architecture & Alchemical Capabilities:
 *   • Omniscient Target Resolution : Deconstructs Closures, 'Class@Method' strings, Invokables, and Route ASTs.
 *   • The 6-Tier Sacred Sanctum DI : Harmonizes ExtraInjects, Core Pillars, and JackPoint Neural Plugins.
 *   • Overclocked Eloquent Binding : Zero-cost static metadata caching for instant ORM hydration & scalar casting.
 *   • Dual-Core Execution Engine   : Synergizes with Laravel's `app()->call()` or falls back to bare-metal Reflection.
 *
 * @package KrubiK\Invocation
 * @author  KrubiK Cybernetics & Metaphysical Architecture Division
 */
/**
 * 🔮 APEX ACTION ALCHEMIST ENGINE — THE METAPHYSICAL AUTO-WIRING NEXUS
 *
 * Beyond the firewall of mortal frameworks lies the Alchemist Engine: a high-voltage neural dispatcher
 * engineered to bridge the void between chaotic runtime payloads and strict, deterministic method signatures.
 * When a route fires in the dark, this engine intercepts the pulse, reads the astral Reflection blueprints,
 * and injects the exact cosmic dependencies required before the CPU clock even ticks twice.
 *
 * 🧬 Neural Implants & DX Augmentations:
 *   1. Sub-Zero Payload Fusion   : Merges legacy aliases, context memory, and route params via C-level ops.
 *   2. JackPoint Cyber-Jacks     : Scope-aware plugin hooks that intercept and resolve custom parameters on the fly.
 *   3. Quantum Model Hydration   : Bypasses repetitive boot overhead with static-cached Eloquent route binding.
 *   4. Resilient Hybrid Core     : Unifies Laravel's IoC sovereignty with a battle-hardened native PHP fallback.
 *
 * @package KrubiK\Invocation
 * @version 6.4.0-Overclocked
 */
/**
 * ⚡ APEX ACTION ALCHEMIST ENGINE — HYPER-DIMENSIONAL DISPATCHER & DI CORE
 *
 * Welcome to the engine room of Krubot. This trait weaponizes PHP 8.2+ Reflection and alchemical
 * type-casting to create a frictionless, telepathic invocation pipeline. Designed for architects who
 * demand zero-compromise performance and effortless syntax, it turns every controller, closure, and
 * bot handler into a self-wiring cybernetic organism.
 *
 * 💎 Core Pillars of the Sanctum:
 *   - [Phase 0-3] Alchemical Pre-Processor : Fast-path array packing, legacy `$msg` bridging, and context fusion.
 *   - [Priority 1-6] The Sacred Ladder     : Deterministic resolution from DTO injects down to nullable fallbacks.
 *   - [Static Memory] Eloquent Accelerator : One-time reflection caching for instantaneous database model binding.
 *   - [Discovery Mode] Route AST Scanner   : Distinguishes DI objects from URL parameters without executing logic.
 *
 * @mixin \KrubiK\Krubot
 * @package KrubiK\Invocation
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait ApexActionAlchemistEngine
{
    /**
     * ⚡ THE ULTIMATE DISPATCHER v6.4
     * Dispatches the route using Laravel's Service Container (App::call) or Native PHP.
     *
     * Resolves any callable target (Closure, [Class, 'Method'], 'Class@Method', Invokable,
     * local bot method, or Route instance), merges context/aliases/routeParams + extraInjects
     * at C-engine speed, and delegates to the Universal Auto-Wirer (invokeWithAutoWiring).
     *
     * 💎 Capabilities (Merged & Enhanced):
     * 1. **Full Dependency Injection**: Injects Bot, Message, and Type-Hinted classes.
     * 2. **Smart Route Params**: Maps URL params like `{id}` directly to method arguments `$id`.
     * 3. **Context Awareness**: Injects data shared via `set()`/`setData()` into the method (Laravel only).
     * 4. **Robust Resolution**: Handles `[Class, Method]`, `'Class@Method'`, Closures, and Invokables.
     * 5. **Native Fallback**: Highly optimized fallback for non-Laravel environments.
     *
     * @param mixed $action The handler to execute (Closure, [Class, 'Method'], 'Class@Method', Invokable, Route, etc...).
     * @param Message $message The incoming message object.
     * @param array $routeParams Captured parameters from the route pattern.
     * @param array $extraInjects   Optional high-priority injects from TitanFilters / callers.
     * @return mixed Result of the executed action.
    */
    protected function callAction(mixed $action, ?Message $message = null, array $routeParams = [], array $extraInjects = []): mixed
    {
        // --- PHASE 0: SAFE MESSAGE & ROUTE RESOLUTION ---
        // Sacred Fallback: If no message is provided or explicitly passed as null, resolve from internal state
        $message ??= $this->thisMessage();

        if ($action instanceof Route) {
            $routeParams = $routeParams ?: ($action->getParams() ?? []);
            $action = $action->getAction();
        }

        // --- PHASE 1: RESOLVE CALLABLE & TARGET REFLECTION ---
        // This phase remains unchanged, its purpose is to identify the target action.
        $instance = null;
        $reflection = null;

        if (is_string($action) && str_contains($action, '@')) {
            $action = explode('@', $action, 2);
        }

        if (is_array($action) && isset($action[0], $action[1])) {
            $className = $action[0];
            $methodName = $action[1];
            $instance = is_object($className) 
                ? $className 
                : (function_exists('app') ? app($className) : new $className());
            $reflection = new ReflectionMethod($instance, $methodName);
        } elseif ($action instanceof Closure || is_callable($action)) {
            $instance = is_object($action) && !$action instanceof Closure ? $action : null;
            $reflection = new ReflectionFunction($action instanceof Closure ? $action : Closure::fromCallable($action));
        } else {
            throw new RuntimeException("Krubot Architect Error: Invalid action handler provided.");
        }

        // --- PHASE 2: ALCHEMICAL PAYLOAD & CONTEXT MERGING ---
        // Only run C-level array_replace when $extraInjects actually carries data
        // Fresh named keys in $extraInjects seamlessly enrich $routeParams without loops or duplication
        if ($extraInjects !== []) {
            $routeParams = array_replace($routeParams, $extraInjects);
        }

        // --- PHASE 3: ALCHEMICAL PAYLOAD & CONTEXT MERGING ---
        // This phase also remains unchanged, preparing the raw data for resolution.
        $contextData = property_exists($this, 'contextData') ? $this->contextData : [];

        $aliases = [
            // String Aliases for legacy or simple access
            'bot'          => $this,
            // 💎 ALCHEMICAL ALIASING: The Bridge to Legacy Dimensions
            'message'      => $message,

            // This single line solves the BindingResolutionException for legacy methods that use the parameter name `$msg` instead of type-hinting `Message $message`.
            'msg'          => $message,

            // Class Type-Hints (Enable: public function handle(Krubot $bot, Message $msg))
            self::class    => $this,
            static::class  => $this,
            Krubot::class  => $this,
            Message::class => $message, // Inject KrubiK\DTOs\Message

            // Activate Update-Marker by One Move !
            Update::class  => ((object) ($message->heart?->coreData ?? []))
        ];

        // Priority hierarchy: $aliases < $contextData < $routeParams (which now includes fresh $extraInjects)
        $payloadData = array_replace($aliases, $contextData, $routeParams); // $aliases < $cotext_data; makes it totally alive and injectable via get()/set() methods

        // 🟢 PATCH: Add support for Call Route with assoc-array $params
        // 🔥 INSERT THIS LINE HERE 🔥
        //     to Manually Inject the entire parameters array into a key named 'params'.
        $payloadData['params'] = $routeParams;

        // Merge core pillars [$this, $message] with any unique typed objects forwarded from extraInjects
        // with Fast-path array packing: zero array_values() overhead when $extraInjects is empty []
        $resolvedExtraInjects = $extraInjects === []
            ? [$this, $message]
            : [$this, $message, ...array_values($extraInjects)];

        // --- PHASE 4: DELEGATE TO THE UNIFIED INVOCATION ENGINE ---
        // The call now goes to the refactored invocation engine.
        // Core pillars [$this, $message] + any object instances inside $extraInjects for Priority 1 DI
        return $this->invokeWithAutoWiring(
            method: $reflection,
            targetInstance: $instance,
            payloadData: $payloadData,
            extraInjects: $resolvedExtraInjects
        );
    }

    /**
     * ⚡ The Universal Auto-Wirer v3.6.
     * 🚀 THE METAPHYSICAL AUTO-WIRING & INVOCATION ENGINE (REMASTERED)
     *
     * Resolves dependencies globally. Strictly types payload parameters to match method signatures.
     * This method is now a pure orchestrator, delegating resolution and execution.
     *
     * @param ReflectionMethod|ReflectionFunction $method The reflection of the target action.
     * @param ?object $targetInstance The instance of the class for method calls. (null if static/closure).
     * @param array $payloadData Payload for NAME-based injection.
     * @param array $extraInjects Payload for TYPE-based injection.
     * @return mixed The result of the invocation.
    */
    public function invokeWithAutoWiring(
        ReflectionMethod|ReflectionFunction $method,
        ?object $targetInstance = null,
        array $payloadData,
        array $extraInjects = []
    ): mixed {
        // Always run the sacred resolution logic first to gather all "blessings".

        // ⚡ THE DX FATALITY: Delegate to our Centralized Metaphysical Auto-Wirer!
        // --- THE UNIFIED DEPENDENCY RESOLUTION ---
        //
        // No more dumb call_user_func_array. No more guessing positional parameters.
        // We strictly type-cast and inject intelligently!
        // This returns an associative array of [parameterName => resolvedValue].
        $resolvedDependencies = $this->_resolveActionDependencies($method, $payloadData, $extraInjects);

        // --- STEP 2: CHOOSE THE EXECUTION PATH ---
        // Decide whether to use Laravel's powerful container or the native invoker.
        if (function_exists('app')) {
            // --- ROYAL ROAD: LEVERAGE LARAVEL'S IoC CONTAINER ---
            // The sacred payload is passed to Laravel's `call` method.
            // Laravel will use our pre-resolved parameters and will *also* resolve
            // any other dependencies (like Services, Repositories, Request object)
            // from its own container. This is the desired synergy!

            if ($method instanceof ReflectionMethod) {
                $callable = $targetInstance 
                    ? [$targetInstance, $method->getName()] 
                    : $method->getDeclaringClass()->getName() . '@' . $method->getName();
            } else {
                $callable = $method->getClosure();
            }
            
            // Let the cosmic forces of Laravel's IoC combine with our metaphysical payload.
            return app()->call($callable, $resolvedDependencies);
        }

        // --- RESILIENT PATH: NATIVE INVOCATION ---
        // If Laravel isn't present, use the native PHP invoker.
        // We must convert the associative array to a simple ordered array for invokeArgs.
        $orderedDependencies = array_values($resolvedDependencies);
        
        return $method->invokeArgs($targetInstance, $orderedDependencies);
    }

    /**
     * --- THE UNIFIED DEPENDENCY RESOLUTION ---
     *        THE SACRED SANCTUM 🏛️
     * 
     * Resolve all parameters of a reflected method into a concrete argument array.
     * 
     * This is the new, dedicated heart of our auto-wiring logic. It *always* runs.
     * It honors all sacred priorities and forges the final, definitive argument payload.
     *
     * Priority ladder (first match wins, continues to next parameter):
     *
     *   P1 · ExtraInjects  — caller-supplied objects matched by type (e.g. Answer DTOs)
     *   P2 · Core pillars  — Krubot/self, Message, Update — always available, zero cost
     *   P3 · JackPoint DI  — plugin injectors via JackPoint::injectParam()
     *                        (type-keyed first, name-keyed as fallback — scope-aware)
     *   P4 · Payload name  — $payloadData[$name] with automatic scalar casting
     *   P5 · Default value — parameter default from the method signature
     *   P6 · Nullable      — explicit null (object types deferred to app()->call())
     *
     * @param ReflectionMethod|ReflectionFunction $method The reflection of the target action.
     * @param array $payloadData The merged context and route data. (Parameters extracted from Route Regex or Action Payload.)
     * @param array $extraInjects Core objects for type-based injection, if requested. (like Answer DTOs)
     * @return array An associative array of [parameterName => resolvedValue].
     * @throws RuntimeException If a catastrophic dependency failure occurs, or a required parameter cannot be resolved.
    */
    protected function _resolveActionDependencies(
        ReflectionMethod|ReflectionFunction $method,
        array $payloadData,
        array $extraInjects = [],
        bool $discoverOnly = false // To be Utilized in The-:: enrichRoutePatternAndParams()
    ): array {

        if ($discoverOnly) {

            // نکته!!! این بلاک کد نمی‌گوید: «چطور این پارامتر را تزریق کنیم؟»
            // بلکه می‌گوید: «آیا این پارامتر چیزی است که Route باید از URL دریافت کند یا چیزی است که مکانیزم دیگری باید تأمینش کند؟»

            $routeParameters = [];
        
            foreach ($method->getParameters() as $parameter) {
                $name = $parameter->getName();
                $type = $parameter->getType();
        
                // Typed objects belong to DI, not route-space 🚫
                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    continue;
                }
        
                // Union/Intersection: enter route-space only if a builtin branch exists 🔀
                if (
                    $type instanceof ReflectionUnionType ||
                    $type instanceof ReflectionIntersectionType
                ) {
                    $hasBuiltin = false;
        
                    foreach ($type->getTypes() as $typePart) {
                        if ($typePart->isBuiltin()) {
                            $hasBuiltin = true; // One BuiltinType Enough for us!
                            break;
                        }
                    }
        
                    // Pure object compositions are dependency-only declarations 🛑
                    if (!$hasBuiltin) {
                        continue;
                    }
                }

                // بعد از اینکه پارامترهای واضحاً DI-Based را بر اساس Type آنها حذف کردیم :::        
                
                // مثلاً ممکن است چیزی مثل: public function show($userId) داشته باشی
                // & JackPoint از روی paramName/Attribute/Context تصمیم بگیرد :: این پارامتر توسط پلاگین inject شود
                if (JackPoint::injectParam($parameter, $payloadData, $this, $method) !== null) {
                    continue; // JackPoint Plugins gets the final veto before route exposure ⚡.
                }
        
                // Register the parameter and mark whether the route requires it 🧭.
                $routeParameters[$name] = !$parameter->isDefaultValueAvailable();
            }
        
            return $routeParameters;
        }

        // This is the logic you cherished, now enshrined in its own method.
        $dependencies = [];

        // ⚡ NEW: Lazy-built type-keyed payload map (only built when a typed param reaches P3.5)
        $typeKeyedPayload = null;

        foreach ($method->getParameters() as $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType();
            $typeName = ($type instanceof ReflectionNamedType) ? $type->getName() : null;

            // PRIORITY 1: High-Priority Contextual Injects (from $extraInjects by Type)
            $injected = false;
            if ($typeName && !$type->isBuiltin()) {
                foreach ($extraInjects as $inject) {
                    if (is_object($inject) && ($typeName === get_class($inject) || is_subclass_of($inject, $typeName))) {
                        $dependencies[$name] = $inject;
                        $injected = true;
                        break;
                    }
                }
            }
            if ($injected) continue;

            // PRIORITY 2: SACRED CORE INJECTIONS (The Unshakable Pillars by Type)
            // Note: We use a switch for clarity and potential future expansion.
            switch ($typeName) {
                case self::class:
                case static::class:
                case Krubot::class: // Assuming Krubot is the only King.
                    $dependencies[$name] = $this;
                    continue 2; // continue the outer foreach loop
                case Message::class:
                    $dependencies[$name] = $payloadData['msg']; // Directly use the prepared message
                    continue 2;

                // Activate Update-Marker by Two Move ! DRY-Prob-lemz...
                case Update::class:
                    $dependencies[$name] = (object) ($payloadData['msg']->heart?->coreData ?? []);
                    continue 2;
            }

            // ── PRIORITY 3: JackPoint plugin DI — scope-aware, competing resolvers. ─────────────
            // injectParam() probes TYPE injectors first, NAME injectors as fallback.
            // Returns null when no plugin claims the parameter → we fall through.
            $injected = JackPoint::injectParam($parameter, $payloadData, $this, $method);
            if ($injected !== null) {
                $dependencies[$name] = $injected;
                continue;
            }

            // ── PRIORITY 3.5: Type-Keyed Payload Injection ────────────────────────
            // Satisfies: Result::ok([User::class => $user])  →  function(User $seller)
            //         and Result::ok([SomeInterface::class => $impl]) → function(SomeInterface $x)
            // Runs AFTER JackPoint (plugins win) but BEFORE name-keyed payload,
            // so an explicit type-key beats an ambiguous name-key.
            if ($typeName !== null && !$type->isBuiltin()) {
                if ($typeKeyedPayload === null) {
                    $typeKeyedPayload = [];
                    foreach ($payloadData as $pKey => $pVal) {
                        if (
                            \is_string($pKey)
                            && \is_object($pVal)
                            && (str_contains($pKey, '\\') || $pKey === $pVal::class)
                        ) {
                            $typeKeyedPayload[$pVal::class] = $pVal;
                        }
                    }
                }
                // Exact class match (O(1))
                if (isset($typeKeyedPayload[$typeName])) {
                    $dependencies[$name] = $typeKeyedPayload[$typeName];
                    unset($typeKeyedPayload[$typeName]); // consume → one injection per key
                    continue;
                }
                // Parent/interface match (rare — only when exact missed)
                if ($typeKeyedPayload !== []) {
                    foreach ($typeKeyedPayload as $classKey => $typedObj) {
                        if (\is_a($typedObj, $typeName)) {
                            $dependencies[$name] = $typedObj;
                            unset($typeKeyedPayload[$classKey]); // consume
                            continue 2;
                        }
                    }
                }
            }

            // PRIORITY 4: Payload Data Injection (Implicit Model Binding & Scalar Casting)
            if (array_key_exists($name, $payloadData)) {
                $val = $payloadData[$name];

                // ⚡ SUPERCHARGED MODEL BINDING ⚡
                // اگر نوع پارامتر یک مدل Eloquent است و مقدار پاس داده شده یک شناسه (ID) است
                if ($typeName && !$type->isBuiltin() && is_subclass_of($typeName, \Illuminate\Database\Eloquent\Model::class)) {
                    
                    // اگر از قبل آبجکت مدل است، مستقیماً تزریق کن (Zero-cost)
                    if ($val instanceof $typeName) {
                        $dependencies[$name] = $val;
                        continue;
                    }

                    // اگر مقدار یک رشته/عدد است (مثل '12' از روت وب)
                    if (is_scalar($val) && $val !== '') {
                        
                        // 🔥 STATIC CACHE MEMORY 🔥
                        // حل دغدغه شما: متادیتای کلاس (مثل اسم PrimaryKey) فقط یک بار در طول کل چرخه عمر پردازش می‌شود.
                        static $modelMetaCache = [];
                        if (!isset($modelMetaCache[$typeName])) {
                            $dummy = new $typeName;

                            // Ultra-fast static caching of Model metadata (Primary Key & Capabilities) to save memory/CPU
                            $modelMetaCache[$typeName] = [
                                'routeKeyName' => method_exists($dummy, 'getRouteKeyName') ? $dummy->getRouteKeyName() : $dummy->getKeyName(),
                                'hasCustomResolve' => method_exists($dummy, 'resolveRouteBinding'),
                            ];
                        }

                        $meta = $modelMetaCache[$typeName];
                        $resolvedModel = null;

                        // واکشی از دیتابیس بر اساس شناسه کش شده
                        if ($meta['hasCustomResolve']) {
                            $resolvedModel = (new $typeName)->resolveRouteBinding($val);
                        } else {
                            /** @var \Illuminate\Database\Eloquent\Model $typeName */
                            $resolvedModel = $typeName::where($meta['routeKeyName'], $val)->first();
                        }

                        // اگر در دیتابیس پیدا شد، تزریق کن
                        // Inject resolved model in params
                        if ($resolvedModel) {
                            $dependencies[$name] = $resolvedModel;
                            continue;
                        }

                        // اگر پیدا نشد اما در پارامتر علامت سوال (?GamifyTimeRange) داشت، null بگذار
                        if ($parameter->allowsNull()) {
                            $dependencies[$name] = null;
                            continue;
                        }

                        // در غیر این صورت پرتاب ارور استاندارد لاراول (تبدیل به 404 در وب)
                        // Trigger proper 404 response for web or fail-gracefully for Bots
                        throw (new ModelNotFoundException)->setModel($typeName, [$val]);
                    }
                }

                // کستینگ اتوماتیک برای نوع‌های پایه (int, string, bool)
                // Automatic type casting for scalar types based on reflection.
                if ($type instanceof ReflectionNamedType && $type->isBuiltin()) {
                    $val = match ($type->getName()) {
                        'int'    => (int) $val,
                        'bool'   => filter_var($val, FILTER_VALIDATE_BOOLEAN),
                        'float'  => (float) $val,
                        'string' => (string) $val,
                        'array'  => is_array($val) ? $val : (json_decode((string) $val, true) ?? [(string) $val]),
                        default  => $val,
                    };
                }
                
                $dependencies[$name] = $val;
                continue;
            }

            // PRIORITY 5: Safe Fallbacks (Default Values & Nullables)
            if ($parameter->isDefaultValueAvailable()) {
                $dependencies[$name] = $parameter->getDefaultValue();
                continue;
            }
            if ($parameter->allowsNull()) {
                if ($typeName && !$type->isBuiltin()) {
                    continue; // Skip — let app()->call() handle this
                }
                $dependencies[$name] = null;
                continue;
            }

            // If all else fails, the universe cannot provide, and we must report it.
            throw new RuntimeException("Krubot Architect Error: Cannot resolve parameter [\${$name}] for [{$method->getName()}]. The cosmic energies are misaligned.");
        }

        return $dependencies;
    }
}

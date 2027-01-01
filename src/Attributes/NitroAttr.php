<?php

declare(strict_types=1);

namespace KrubiK\Attributes;

use stdClass;

/** ═══════════════════════════════════════════════════════════════════════
   [COMPOSITE-COMPILED-ARTIFACT]: NitroAttr
   
   The ultimate data-container. A hardened vessel forged in the kernel's 
   depths to house processed attribute payloads. 

   [CYBER-ARCHITECTURE]: It pretends to be a standard object (extends stdClass), 
   but beneath the skin, it’s a dynamic shell. When probed, it redirects calls 
   into an internal, shielded method-registry. It doesn't use standard binding; 
   it uses raw memory-pointer closures, bypassing the overhead of standard 
   object-methods for pure, ruthless execution speed.

   [LETHAL-BINDING]: The closures here are static—no `$this`, no context-bloat, 
   no slow re-binding. They are hard-coded surgical strikes that execute 
   within the kernel’s private scope. Once a method is bound, it's baked into 
   the container's DNA until the process terminates.

   @method bool  check(mixed $actual, bool $exists = true)
   @method bool  isExistenceCheck()
   @method bool  allows(int|string $userId)
   @method array merge(array $others)
   @method array toArray()
   @method array expand(array $registry)
   ═══════════════════════════════════════════════════════════════════════
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class NitroAttr extends stdClass
{
    /** 
     * @var array<string, \Closure> The black-market method-registry.
    */
    private array $__m = [];

    /**
     * [EXECUTION-TRAP]: The method dispatcher.
     * 
     * [THE-SWITCHBOARD]: When a system process calls a method on this object, 
     * it lands here. This function acts as the interface-guard, checking if the 
     * requested behavior exists in the registry. If not, it executes a 
     * `BadMethodCallException`, effectively terminating the unauthorized request. 
     * It’s fast, it’s strict, and it’s absolute.
     *
     * @param string $name
     * @param array<int, mixed> $args
     * @return mixed
     * @throws \BadMethodCallException If the requested signature is unknown to the container.
    */
    public function __call(string $name, array $args): mixed
    {
        $fn = $this->__m[$name] ?? null;
        if ($fn === null) {
            throw new \BadMethodCallException(
                "Access Denied: Method [{$name}()] is not defined for attribute type [{$this->type}]. 
                The protocol was breached."
            );
        }
        return $fn($this, ...$args);
    }

    /**
     * [BINDING-HOOK]: The kernel-level injector.
     * 
     * @internal Compiler hook — the bridge between the Bouchef and the Nitro container. 
     * Binds a static closure directly into the object's memory-space.
     * 
     * [IMPLANT-SURGERY]: This method installs the behavioral implant. It’s how the 
     * AttrBouchef wires raw data with logic before the object is deployed into 
     * the runtime environment.
     * 
     * @param string $name
     * @param \Closure $fn
     * @return static
    */
    public function __bind(string $name, \Closure $fn): static
    {
        $this->__m[$name] = $fn;
        return $this;
    }
}

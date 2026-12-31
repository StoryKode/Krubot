<?php

declare(strict_types=1);

namespace KrubiK\Testability\IllusionMetallurgy;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Arr;
use BadMethodCallException;

/**
 * Ultra-Performance Identity Container
 * Strictly read-only, zero-DB access, memory-resident.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class VirtualIdentity extends User // implements Authenticatable
{
    /** @var array<string, bool> Fast O(1) lookup table */
    private array $roleMap;

    /**
     * Override constructor to bypass Eloquent boot logic.
    */
    private function __construct(int|string $id, array $roles)
    {
        // Manually set attributes for Auth Guard compatibility
        $this->attributes = ['id' => $id];
        $this->exists = true; 
        
        // Build hash-map for O(1) role lookup
        $this->roleMap = array_fill_keys($roles, true);
    }

    public static function make(int|string $id, array $roles = []): VirtualIdentity
    {
        return new self($id, $roles);
    }

    /**
     * KILL SWITCH: Prevents Eloquent's cloning logic from executing.
     * Our state is simple and immutable (id, roles), so we don't need
     * the deep, DB-aware cloning of the parent Model. This bypasses
     * any logic that might implicitly try to get a DB connection.
    */
    public function __clone()
    {
        // This object is a read-only value-object. Do nothing.
    }

    /**
     * KILL SWITCH: Prevents any Eloquent query builder from connecting.
     */
    public function getConnection()
    {
        return null;
    }

    /**
     * KILL SWITCH: Prevents event observers from firing.
     */
    public function fireModelEvent($event, $halt = true): bool
    {
        return false;
    }

    /**
     * High-speed memory check.
     */
    public function hasAnyRole(mixed ...$roles): bool
    {
        foreach (Arr::flatten($roles) as $role) {
            if (isset($this->roleMap[(string)$role])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Explicitly disabled for identity-only usage.
     */
    public function hasAnyPermission(mixed ...$permissions): bool
    {
        return false;
    }

    /**
     * KILL SWITCH: The Absolute Zero-Access Policy.
     * 
     * Even looking at my private properties is a crime. 
     * This object does not exist to serve your dynamic curiosity.
     * 
     * @param string $name
     * @throws BadMethodCallException
    */
    public function __xget(string $name): never
    {
        throw new BadMethodCallException(
            sprintf(
                'CRITICAL SECURITY BREACH ATTEMPT: You are attempting to inspect the internal state ("%s") of a VirtualIdentity.' .
                ' Access Denied. The memory integrity of this instance is trying to be inviolable.'
                , $name
            )
        );
    }

    /**
     * Intercepts dynamic method calls and enforces strict property access boundaries.
     * 
     * WARNING: Do not approach this object with dynamic intent.
     * It is allergic to magic calls and will trigger a nuclear exception 
     * if you dare to invoke methods not explicitly defined in its divine constitution.
     * 
     * Overrides Eloquent's native dynamic behavior to guarantee zero unintended 
     * database queries or relationship resolutions.
     *
     * @param string $name      The name of the method being called.
     * @param array<int, mixed> $arguments The parameters passed to the method.
     * @return mixed Returns the identifier value if requested; otherwise throws an exception.
     * 
     * @throws BadMethodCallException If any unauthorized dynamic method or property is invoked.
    */
    public function __call($name, $arguments): never // It's a trap you wont `return` from that!
    {
        throw new BadMethodCallException(
            sprintf(
                'Security & Architecture Violation: The dynamic method call "%s(...)" is strictly prohibited on VirtualIdentity.'
                . ' Zero-DB isolation policy restricts dynamic retrieval exclusively to "NO ANY" attributes.'
                , $name
            )
        );
    }

    /**
     * Fulfills the contract required by EpicEngine's authorizeAccessRequest.
     *
     * This method is CRITICAL. It provides a direct, high-performance way to
     * get the user's ID, PREVENTING Eloquent's magic `__call` method from
     * being invoked. Without this, Eloquent would try to resolve `quantumIdentityKey()`
     * as a relationship, leading to a fatal attempt to build a database query.
     *
     * @return int|string
     */
    public function quantumIdentityKey(): int|string
    {
        return $this->getKey();
    }
}

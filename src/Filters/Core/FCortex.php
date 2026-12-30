<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core;

use KrubiK\Filters\Core\{
    FBrain, TitanFilter
};

/**
 * Fluent boot-time API for registering MagicFilter definitions.
 * Optimized for PHP 8.2+ with dynamic engine switching & jQuery-DX accessors.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class FCortex
{
    /** @var self|null Singleton core reference instance */
    protected static ?self $instance = null;

    /** 
     * Active underlying brain engine class/reference FQCN.
     * Must maintain an identical static API to FBrain.
    */
    protected static string $brainEngine = FBrain::class;

    /**
     * FCortex constructor.
     * Restricted to enforce Singleton pattern across the matrix lifecycle.
    */
    private function __construct() {}

    /**
     * Materialize or retrieve the singleton instance of FCortex.
     * 
     * @return static The active core instance.
    */
    public static function materialize(): static
    {
        return static::$instance ??= new static();
    }

    /**
     * jQuery-Style Getter/Setter for the underlying Brain Engine.
     * 
     * Usage:
     * - Get: FCortex::brain() -> returns string (current engine class)
     * - Set: FCortex::brain(SpyBrain::class) -> sets engine and returns static for chaining.
     * 
     * تغییر هسته در لحظه ::
     * FCortex::materialize()->brain(NewCustomAltBrain::class)->examine('my_op', $handler); // store it in the NewCustomAltBrain registery
     * 
     * Note:
     * JackPoint::F()->brain(AltBrain::class) will affect this static property! but It's OK for now :)
     * 
     * @param string|null $engine Optional new engine class to set.
     * @return string|static Current engine class name if getter, or static instance if setter.
    */
    public static function brain(?string $engine = null): string|static
    {
        if ($engine === null) {
            return self::$brainEngine;
        }

        self::$brainEngine = $engine;
        return static::materialize();
    }

    public function defS(
        string $name,
        mixed $resolver,
        bool $replace = false,
        array $arguments = [],
        bool $pure = false,
        ?bool $persist = null,
    ): static {
        return $this->source($name, $resolver, $replace, $arguments, $pure, $persist);
    }

    public function defO(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        return $this->examine($name, $handler, $replace, $pure);
    }

    public function defC(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        return $this->mutator($name, $handler, $replace, $pure);
    }

    public function defR(string $name, mixed $factory, bool $replace = false): static
    {
        return $this->rtx($name, $factory, $replace);
    }

    public function defF(string $name, mixed $factory, bool $replace = false): static
    {
        return $this->rtx($name, $factory, $replace);
    }

    public function def(string $name, mixed $factory, bool $replace = false): static
    {
        return $this->rtx($name, $factory, $replace);
    }

    /** @param array<int|string, mixed> $arguments */
    public function src(
        string $name,
        mixed $resolver,
        bool $replace = false,
        array $arguments = [],
        bool $pure = false,
        ?bool $persist = null,
    ): static {
        return $this->source($name, $resolver, $replace, $arguments, $pure, $persist);
    }

    /** @param array<int|string, mixed> $arguments */
    public function source(
        string $name,
        mixed $resolver,
        bool $replace = false,
        array $arguments = [],
        bool $pure = false,
        ?bool $persist = null,
    ): static {
        (self::$brainEngine)::uplinkSource($name, $resolver, $replace, $arguments, $pure, $persist);
        return $this;
    }

    /**
     * Force one or more sources to become persistent (once-per-request memoized).
     * Ultra-DX wrapper over FBrain::makePersist() with full spread + array + named-arg support.
     *
     * @param mixed ...$args Source name(s) — string, array of strings, or spread.
     *                       A trailing bool (or named `clearCache:`) is extracted
     *                       as the $clearCache flag (default true).
    */
    public function makePersist(mixed ...$args): static
    {
        $clearCache = true;

        // 1) Named arg wins (PHP 8.1+ puts named args as string keys in variadic).
        if (isset($args['clearCache'])) {
            $clearCache = (bool) $args['clearCache'];
            unset($args['clearCache']);
        }
        // 2) Otherwise trailing positional bool is treated as the flag.
        elseif ($args !== [] && is_bool($last = end($args))) {
            $clearCache = $last;
            array_pop($args);
        }

        if ($args === []) {
            return $this;
        }

        $engine = self::$brainEngine;

        foreach ($args as $name) {

            if (is_array($name)) {

                foreach ($name as $n) {
                    $engine::makePersist($n, $clearCache);
                }

            } else {

                $engine::makePersist($name, $clearCache);

            }

        }

        return $this;
    }

    /**
     * Force one or more sources to execute temporarily (transient mode).
     * Full spread + array support (no flag — behavior is single-mode).
     *
     * @param mixed ...$names Source name(s) — string, array of strings, or spread.
    */
    public function makeTemporal(mixed ...$names): static
    {
        if ($names !== []) {
            $engine = self::$brainEngine;

            foreach ($names as $name) {

                if (is_array($name)) {

                    foreach ($name as $n) {
                        $engine::makeTemporal($n);
                    }

                } else {

                    $engine::makeTemporal($name);

                }
            }

        }

        return $this;
    }

    /**
     * Fast O(1) persist-status query for a source.
     * Wrapper over FBrain::willPersist(); the engine handles micro-caching
     * and call-time-argument invalidation internally.
     *
     * @param string                   $name
     * @param array<int|string, mixed> $callArguments
     * @param bool|null                $override  Explicit runtime override (bypasses caches).
    */
    public function willPersist(string $name, array $callArguments = [], ?bool $override = null): bool
    {
        return (self::$brainEngine)::willPersist($name, $callArguments, $override);
    }

    public function resetSourceCache(): static
    {
        (self::$brainEngine)::flushSourceRuntimeCache();
        return $this;
    }
    

    public function examine(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        (self::$brainEngine)::storeExaminer($name, $handler, $replace, $pure);
        return $this;
    }

    public function qualify(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        return $this->examine($name, $handler, $replace, $pure);
    }

    public function mutator(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        (self::$brainEngine)::storeMutation($name, $handler, $replace, $pure);
        return $this;
    }

    public function mutate(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        return $this->mutator($name, $handler, $replace, $pure);
    }

    public function transmute(string $name, mixed $handler, bool $replace = false, bool $pure = true): static
    {
        return $this->mutator($name, $handler, $replace, $pure);
    }

    /**
     * Fourth definition channel: named provisioners.
     *
     * Example: $cortex->rtx('OnCommand', static fn (string $name): FilterAdaptor => ...);
     * Both F::OnCommand($name) and the F constant's F->OnCommand($name) resolve here.
    */
    public function rtx(string $name, mixed $provisioner, bool $replace = false): static
    {
        (self::$brainEngine)::uplinkProvisioner($name, $provisioner, $replace);
        return $this;
    }

    /**
     * Create a TitanFilter alias handle for an already-registered provisioner.
     *
     * Mirrors linkToExamination()/linkToMutation() — the third branch of the
     * linked-alias triad. Pass the returned TitanFilter directly to `def()`/`rtx()`:
     *
     *   $cortex->def('_IsPhoto', $cortex->linkToProvisioner('_IsImage'));
     *
     * At registration time `uplinkProvisioner` → `prepareDefinition` unwraps the
     * TitanFilter to the target's PrimedAction (**same instance, zero wrapper**).
     * Runtime `F::_IsPhoto()` therefore launches the same compiled factory as
     * `F::_IsImage()` — one PrimedAction instance shared between two names.
    */
    public function linkToProvisioner(string $name): TitanFilter
    {
        return (self::$brainEngine)::linkedProvisioner($name);
    }

    public function linkToExamination(string $name): TitanFilter
    {
        return (self::$brainEngine)::linkedExaminer($name);
    }

    public function linkToMutation(string $name): TitanFilter
    {
        return (self::$brainEngine)::linkedMutation($name);
    }

    /**
     * Gets/Sets Optional DI bridge for custom func() callbacks. Leave unset to keep the
     * evaluator independent from JackPoint/CoreSynapse runtime services.
    */
    public function parameterResolver(mixed $resolver = null): static|PrimedAction|null
    {
        if(func_num_args() === 0) {
            return (self::$brainEngine)::parameterResolver();
        }
        (self::$brainEngine)::setParameterResolver($resolver);
        return $this;
    }
}

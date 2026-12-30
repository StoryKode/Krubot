<?php

declare(strict_types=1);

namespace KrubiK\Invocation;

use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

/**
 * ArgumentMeta — Ultra-Performant Immutable Parameter Descriptor
 *
 * Pre-computes everything ActionArmory needs at prepare-time so that the
 * per-invocation argument binder never touches Reflection again.
 *
 * Designed for PHP 8.2+ / PHP 8.5 FutureProof / Laravel 12+ / Octane / Swoole.
 *
 * All heavy reflection work happens once in fromReflection().
 * Runtime methods are pure, allocation-free, and branch-predictable.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final readonly class ArgumentMeta
{
    /**
     * Built-in PHP types that are never class candidates.
     *
     * @var list<string>
    */
    private const BUILTINS = [
        'int', 'float', 'string', 'bool', 'true', 'false',
        'array', 'object', 'callable', 'iterable', 'mixed',
        'null', 'void', 'never', 'self', 'static', 'parent',
    ];

    /**
     * @param string       $name            Original parameter name (without $)
     * @param string       $normalizedName  Lower-cased name used for matching
     * @param int          $position        Zero-based position
     * @param bool         $hasDefault      Whether a default value exists
     * @param mixed        $default         The default value (or null when none)
     * @param bool         $isVariadic      ...$param
     * @param bool         $isOptional      Can be omitted at call-site
     * @param bool         $allowsNull      Type accepts null
     * @param bool         $allowsMixed     Type is mixed or contains mixed / untyped
     * @param list<string> $namedTypes      All concrete named types (FQCN + builtins)
     * @param list<string> $classTypes      Only class/interface FQCNs (no builtins)
     * @param list<string> $builtinTypes    Only builtin type names (lower-case)
     * @param bool         $untyped         True when the parameter has no type declaration
    */
    public function __construct(
        public string $name,
        public string $normalizedName,
        public int $position,
        public bool $hasDefault,
        public mixed $default,
        public bool $isVariadic,
        public bool $isOptional,
        public bool $allowsNull,
        public bool $allowsMixed,
        public array $namedTypes,
        public array $classTypes,
        public array $builtinTypes,
        private bool $untyped = false,
        public ?ReflectionParameter $reflection = null,   // ← جدید
    ) {}

    // =========================================================================
    // Factory
    // =========================================================================

    /**
     * Build a fully pre-computed ArgumentMeta from a ReflectionParameter.
     * This is the only place Reflection is touched.
    */
    public static function fromReflection(ReflectionParameter $parameter): self
    {
        $name = $parameter->getName();
        $type = $parameter->getType();

        $namedTypes   = [];
        $classTypes   = [];
        $builtinTypes = [];
        $allowsNull   = $parameter->allowsNull();
        $untyped      = $type === null;
        $allowsMixed  = false;

        if ($type !== null) {
            self::collectTypes(
                $type,
                $parameter->getDeclaringClass()?->getName(),
                $namedTypes,
                $classTypes,
                $builtinTypes,
                $allowsMixed
            );
        }

        // Untyped parameters are treated as accepting mixed
        if ($untyped) {
            $allowsMixed = true;
        }

        $hasDefault = $parameter->isDefaultValueAvailable();
        $default    = $hasDefault ? $parameter->getDefaultValue() : null;

        return new self(
            name: $name,
            normalizedName: self::normalizeName($name),
            position: $parameter->getPosition(),
            hasDefault: $hasDefault,
            default: $default,
            isVariadic: $parameter->isVariadic(),
            isOptional: $parameter->isOptional(),
            allowsNull: $allowsNull,
            allowsMixed: $allowsMixed,
            namedTypes: $namedTypes,
            classTypes: $classTypes,
            builtinTypes: $builtinTypes,
            untyped: $untyped,
            reflection: $parameter,   // ← جدید
        );
    }

    /**
     * Recursively flatten Named / Union / Intersection types into three clean lists.
     *
     * @param list<string> $namedTypes
     * @param list<string> $classTypes
     * @param list<string> $builtinTypes
    */
    private static function collectTypes(
        ReflectionType $type,
        ?string $declaringClass,
        array &$namedTypes,
        array &$classTypes,
        array &$builtinTypes,
        bool &$allowsMixed,
    ): void {
        if ($type instanceof ReflectionNamedType) {
            $name = $type->getName();

            // Resolve self / static / parent
            if ($name === 'self' && $declaringClass !== null) {
                $name = $declaringClass;
            } elseif ($name === 'static' && $declaringClass !== null) {
                $name = $declaringClass;
            } elseif ($name === 'parent' && $declaringClass !== null) {
                $parent = get_parent_class($declaringClass);
                if ($parent !== false) {
                    $name = $parent;
                }
            }

            $namedTypes[] = $name;

            if ($name === 'mixed') {
                $allowsMixed = true;
            }

            $lower = strtolower($name);
            if ($type->isBuiltin() || in_array($lower, self::BUILTINS, true)) {
                $builtinTypes[] = $lower;
            } else {
                $classTypes[] = ltrim($name, '\\');
            }

            return;
        }

        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            foreach ($type->getTypes() as $sub) {
                self::collectTypes($sub, $declaringClass, $namedTypes, $classTypes, $builtinTypes, $allowsMixed);
            }
        }
    }

    // =========================================================================
    // Name helpers
    // =========================================================================

    /**
     * Normalize a parameter / bag key for case-insensitive matching.
     * Strips leading $ and lower-cases.
    */
    public static function normalizeName(string $name): string
    {
        return strtolower(trim(ltrim($name, '$')));
    }

    // =========================================================================
    // Type queries (all allocation-free after construction)
    // =========================================================================

    /**
     * Does this parameter accept the given object instance?
    */
    public function acceptsObject(object $object): bool
    {
        if ($this->untyped || $this->allowsMixed) {
            return true;
        }

        foreach ($this->classTypes as $class) {
            if (is_a($object, $class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does this parameter accept the given object instance?
    */
    public function acceptsNamed(string $matching, mixed $testing): bool
    {

        foreach ($this->classTypes as $class) {
            if (is_a($object, $class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does this parameter accept a specific builtin type name?
     * Example: acceptsBuiltin('array'), acceptsBuiltin('string')
    */
    public function acceptsBuiltin(string $type): bool
    {
        if ($this->untyped || $this->allowsMixed) {
            return true;
        }

        return in_array(strtolower($type), $this->builtinTypes, true);
    }

    /**
     * Does the parameter have an exact named type (FQCN or builtin)?
    */
    public function isNamedType(string $type): bool
    {
        $type = ltrim($type, '\\');
        foreach ($this->namedTypes as $named) {
            if ($named === $type || strcasecmp($named, $type) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return the first class/interface FQCN for O(1) typed-channel lookup,
     * or null when the parameter has no class type.
     *
     * Use this with ExtraInjects::lookupTyped() to avoid linear is_a() scans.
    */
    public function primaryClassType(): ?string
    {
        return $this->classTypes[0] ?? null;
    }

    /**
     * Returns only the class / interface FQCNs (never builtins).
     * Used by container resolution and type-keyed injection bags.
     *
     * @return list<string>
    */
    public function classCandidateTypes(): array
    {
        return $this->classTypes;
    }

    /**
     * Whether a runtime value is compatible with this parameter.
     * Handles null, objects, scalars and arrays with zero reflection.
    */
    public function acceptsValue(mixed $value): bool
    {
        if ($value === null) {
            return $this->allowsNull || $this->untyped || $this->allowsMixed;
        }

        if ($this->untyped || $this->allowsMixed) {
            return true;
        }

        // Scalar / array fast paths
        if (is_object($value)) {
            if ($this->acceptsObject($value)) {
                return true;
            }

            return (
                $this->acceptsBuiltin('object')
                || ($this->acceptsBuiltin('iterable') && $value instanceof \Traversable)
                || ($this->acceptsBuiltin('callable') && is_callable($value))
            );
        }

        if (is_array($value)) {
            return $this->acceptsBuiltin('array')
                || $this->acceptsBuiltin('iterable')
                || ($this->acceptsBuiltin('callable') && is_callable($value));
        }

        if (is_string($value)) {
            return $this->acceptsBuiltin('string')
                || ($this->acceptsBuiltin('callable') && is_callable($value));
        }

        if (is_int($value)) {
            return $this->acceptsBuiltin('int')
                || $this->acceptsBuiltin('float');
        }

        if (is_float($value)) {
            return $this->acceptsBuiltin('float');
        }

        if (is_bool($value)) {
            return $this->acceptsBuiltin('bool')
                || ($value && $this->acceptsBuiltin('true'))
                || (!$value && $this->acceptsBuiltin('false'));
        }

        return false;
    }

    /**
     * Whether the parameter has no type declaration at all.
     * (Method form required by ActionArmory.)
    */
    public function hasNoType(): bool
    {
        return $this->untyped;
    }

    /**
     * Human-readable representation for debugging / error messages.
    */
    public function __toString(): string
    {
        $typeStr = $this->untyped
            ? 'mixed'
            : implode('|', $this->namedTypes);

        if ($this->allowsNull && !$this->untyped && !in_array('null', $this->namedTypes, true)) {
            $typeStr .= '|null';
        }

        $default  = $this->hasDefault ? ' = ' . var_export($this->default, true) : '';
        $variadic = $this->isVariadic ? '...' : '';

        return sprintf('%s %s$%s%s', $typeStr, $variadic, $this->name, $default);
    }

    public static function callableLabel(mixed $callable, ReflectionFunctionAbstract $reflection): string
    {
        if (is_string($callable)) {
            return $callable;
        }

        if (is_array($callable) && count($callable) === 2) {
            $left = is_object($callable[0]) ? $callable[0]::class : (string) $callable[0];

            return $left . '::' . $callable[1];
        }

        if (is_object($callable)) {
            return $callable::class;
        }

        return $reflection->getName();
    }

    public static function closureLabel(ReflectionFunction $reflection): string
    {
        $file = $reflection->getFileName();
        $line = $reflection->getStartLine();

        if ($file === false || $line === false) {
            return '@Closure(...)';
        }

        return sprintf('Closure@%s:%d', basename($file), $line);
    }
}

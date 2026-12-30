<?php

declare(strict_types=1);

namespace KrubiK\Filters\Base;

use KrubiK\Invocation\{
    PrimedAction, ActionArmory
};
use KrubiK\Filters\Core\Context\ExtraInjects;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * Captures the static input/output dependency signature of a Filter node at boot-time.
 * Powers `Filter::type_check()` and Mermaid diagram type annotations with zero runtime overhead.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final readonly class FilterSignature
{
    
    /** @var array<string, true> */
    private const BUILTIN_TYPES = [
        'int' => true, 'float' => true, 'string' => true, 'bool' => true,
        'true' => true, 'false' => true, 'array' => true, 'object' => true,
        'callable' => true, 'iterable' => true, 'mixed' => true,
        'null' => true, 'void' => true, 'never' => true, 'self' => true,
        'static' => true, 'parent' => true,
    ];

    /**
     * @param list<string> $requiredTypes List of class/interface types or named keys required by this node
     * @param list<string> $providedTypes List of class/interface types or named keys injected into ExtraInjects by this node
     * @param string       $nodeKind      Archetype of the node ('filter', 'map', 'filter_map', 'inspect', 'from_fn', etc.)
     * @param bool         $isAsync       Whether the underlying callable uses Fiber/async suspension
    */
    public function __construct(
        public array $requiredTypes = [],
        public array $providedTypes = [],
        public string $nodeKind = 'filter',
        public bool $isAsync = false,
    ) {}

    /**
     * Automatically inspect a Closure or PrimedAction at boot-time to extract
     * required parameter types and provided return types/aliases.
     *
     * @param Closure|PrimedAction $callable
     * @param string                   $nodeKind
     * @param string|array|null        $explicitAlias Optional explicit injection key (e.g., from `map($fn, 'user')`)
     * @param list<string>             $builtinKeys   Default context keys always available (e.g., 'bot', 'message', 'update')
    */
    public static function forgeStamp(
        mixed $callable = null,
        string $nodeKind = 'filter',
        string|array|null $explicitAlias = null,
        array $builtinKeys = ['bot', 'message', 'update', 'context', 'extra_injects', 'filter_context'],
    ): self {
        $spec = ExtraInjects::decodeInjectionCommand($explicitAlias);
    
        // ── Required types (only when a callable was actually given) ─────
        $required = [];
    
        if ($callable instanceof PrimedAction) {
            foreach ($callable->paramSlots() as $index => $slot) {

                $name = $slot['name'];    
                if ($slot['hasDefault'] || $slot['isVariadic']) {
                    continue;
                }
                if (\in_array($name, $builtinKeys, true)) {
                    continue;
                }
    
                $typeName = $slot['typeName'];
                if ($typeName !== null && !self::isBuiltinType($typeName)) {
                    // Positional update/message objects are always provided by the engine root
                    if ($index === 0 && (str_ends_with($typeName, 'Message') || str_ends_with($typeName, 'Update'))) {
                        continue;
                    }
                    $required[] = $typeName;
                } elseif ($index > 0) {
                    // Scalar or untyped non-first parameter requires a named key in ExtraInjects
                    $required[] = '$' . $name;
                }
            }
        } elseif ($callable instanceof Closure) {
            foreach ((new ReflectionFunction($callable))->getParameters() as $index => $param) {
                // The first parameter is often the positional $update / $message if untyped or typed as Message
                $name = $param->getName();
                if ($param->isOptional() || $param->isVariadic() || \in_array($name, $builtinKeys, true)) {
                    continue;
                }
                $type = $param->getType();
                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    $typeName = $type->getName();
                    if ($index === 0 && (str_ends_with($typeName, 'Message') || str_ends_with($typeName, 'Update'))) {
                        continue;
                    }
                    $required[] = $typeName;
                } elseif ($index > 0) {
                    $required[] = '$' . $name;
                }
            }
        }
    
        // ── Provided types from explicit spec ─────────────────────────────
        $provided = [];
        if ($spec['name'] !== null) {
            $provided[] = '$' . $spec['name'];
        }
        if ($spec['type'] !== null) {
            $provided[] = $spec['type'];
        }
    
        // ── Provided types from return-type auto-detection (map-like kinds) ─
        if (
            \in_array($nodeKind, ['map', 'filter_map', 'try_map', 'try_filter_map'], true)
            && ($callable instanceof PrimedAction || $callable instanceof Closure)
        ) {

            /**
             * Resolves the closure and retrieves its return type reflection.
             * 
             * @param callable $callable
             * @return \ReflectionType|null
            */
            $reflection = $callable instanceof PrimedAction
            ?
                $callable->reflection()
            :
                new ReflectionFunction($callable);

            $returnType = $reflection->getReturnType();
    
            foreach (self::extractNamedTypes($returnType) as $retTypeName) {
                if (\in_array($retTypeName, ['bool', 'array', 'mixed', 'void', 'null', 'false', 'true'], true)) {
                    continue;
                }
                $provided[] = $retTypeName;
    
                // Also register the camelCase short-name auto-key (matches MapFilter/FilterMapFilter behavior)
                $shortPos  = strrpos($retTypeName, '\\');
                $shortName = $shortPos === false ? $retTypeName : substr($retTypeName, $shortPos + 1);
                $provided[] = '$' . lcfirst($shortName);
            }
        }
    
        return new self(
            requiredTypes: array_values(array_unique($required)),
            providedTypes: array_values(array_unique($provided)),
            nodeKind: $nodeKind,
            isAsync: false,
        );
    }
    
    private static function isBuiltinType(string $type): bool
    {
        return isset(self::BUILTIN_TYPES[strtolower($type)]);
    }

    /**
     * Analyzes a callable and returns required inputs, dual-channel injects, and expected types.
     * Inspects and extracts parameter requirements and injection metadata from Filter callables.
     *
     * @param callable|array|object $target
     * @return array{
     *     parameters: array<string, string|null>,
     *     required_types: array<string, string>,
     *     required_aliases: array<string>
     * }
     */
    public static function analyze(mixed $target): array
    {
        if (is_array($target) && count($target) === 2) {
            $reflector = new ReflectionMethod($target[0], $target[1]);
        } else {
            $reflector = new ReflectionFunction($target(...));
        }

        $parameters = [];
        $requiredTypes = [];
        $requiredAliases = [];

        foreach ($reflector->getParameters() as $param) {
            $name = $param->getName();
            $type = $param->getType();
            $typeName = ($type !== null && method_exists($type, 'getName')) ? $type->getName() : null;

            $parameters[$name] = $typeName;

            if ($typeName !== null && class_exists($typeName)) {
                $requiredTypes[$name] = $typeName;
            } else {
                $requiredAliases[] = $name;
            }
        }

        return [
            'parameters' => $parameters,
            'required_types' => $requiredTypes,
            'required_aliases' => $requiredAliases,
        ];
    }

    /**
     * @return list<string>
    */
    private static function extractNamedTypes(\ReflectionType|null $type): array
    {
        if ($type === null) {
            return [];
        }

        if ($type instanceof ReflectionNamedType) {
            return [$type->getName()];
        }

        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            $names = [];
            foreach ($type->getTypes() as $inner) {
                if ($inner instanceof ReflectionNamedType) {
                    $names[] = $inner->getName();
                }
            }
            return $names;
        }

        return [];
    }
}

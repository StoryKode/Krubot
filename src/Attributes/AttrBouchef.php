<?php

declare(strict_types=1);

namespace KrubiK\Attributes;

use Attribute;
use BackedEnum;
use UnitEnum;
use Stringable;
use InvalidArgumentException;
use LogicException;
use ReflectionAttribute;
use stdClass;
use Throwable;

use Illuminate\Support\Traits\Macroable;
use Illuminate\Contracts\Validation\Rule as LegacyRule;
use Illuminate\Contracts\Validation\ValidationRule;

use App\Generated\Platform;
use KrubiK\Enums\Platform as SmartPlatform;

/**
 * Class AttrBouchef
 * PHP Attribute Boucher|+&+|Chef — compiler / dispatcher. Single source of truth for KrubiK\Attributes Ultra-Performance.
 * 
 * @narrative-identity  Monsieur Atter Busciè-Chéef
 * @narrative-phonetic  mesyuh ater bushey shef /məsjø atɛʁ buʃe ʃɛf/
 * @narrative-origin    The Italy [paternal] 🇮🇹 && The France [maternal] 🇫🇷
 * @narrative-gender    Yang ♂️
 * @ethos               Le Code est une viande fine.
 * 
 * [NEURAL-ARCHITECT]: The Core Middleware Processor.
 * The central brain of the system, operating in the deep layers of the runtime. 
 * Its sole purpose: to deconstruct high-level PHP attributes into lethal, 
 * lightweight NitroAttr data-slugs with zero-latency overhead.
 * 
 * [BUTCHER-LOGIC]: Metadata here is treated as raw, contraband cargo floating 
 * in the static memory pool. The Bouchef doesn't negotiate; it rips the wrappers, 
 * discards the bloat, and optimizes the core for instant execution. It is the 
 * surgical knife that cuts through the noise of the reflection layer.
 * 
 *  Note: Only construction-time kernels remain here;
 *  every runtime helper now lives on the NitroAttr it operates on.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class AttrBouchef
{
    use Macroable;

    /*
     * [DATA-MAP]: The Underground Registry.
     * Maps incoming FQCN signals to specific, hard-wired processing routines. 
     * If the default conversion fails, the system hooks into these mapped sectors 
     * to perform custom extraction.
     *
     * FQCN → نام متد builder در AttrBouchef.
     *
     * پیش‌فرض خالی است: نام builder به‌صورت خودکار از روی ShortClass بدست می‌آید:
     *   KrubiK\Attributes\ForceJoin  →  chopForceJoin
     *   KrubiK\Attributes\OnCommand  →  chopOnCommand
     *
     * افزودن اتریبیوت جدید = یک خط ورودی این map + یک متد xx_ (بدون لمس integrateNexus).
     *
     * فقط برای Override صریح (کلاً یا برای یک FQCN خاص) از این map استفاده کنید:
     *   ForceJoin::class => 'chopForceJoinV2',
     *
     * @var array<class-string, method-name-string>
    */
    private static array $builders = [
    ];

    /**
     * [RESOLVED-BUILDERS-CACHE]
     * FQCN → builder method name (resolved once per process, then O(1) hash hit).
     * Populated by resolveBuilder() — covers both manual ($builders) and
     * auto-derived ('chop' . ShortName) paths.
     *
     * @var array<class-string, non-empty-string>
    */
    private static array $resolvedBuilders = [];

    private static bool $registered = false;

    /**
     * Registers a prepended autoloader that resolves every KrubiK\Attributes\* class
     * from the single monolith file AttrBox.php (zero routing, zero allocation).
     *
     * @throws \TypeError If the provided autoloader callback is invalid or arguments mismatch.
     * @throws \RuntimeException If the autoloader fails to register into the PHP SPL stack.
    */
    public static function registerAttrBox(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        \spl_autoload_register(static function (string $class): void {
            // Fast prefix guard — bail immediately for any foreign namespace.
            // Single C-level string comparison, no allocation.
            if (!str_starts_with($class, __NAMESPACE__)) {
                // Derived from the current namespace at compile time — never hardcoded.
                return;
            }

            // 1) Direct file precedence: src/Attributes/<Relative>.php
            $relative = substr($class, strlen(__NAMESPACE__));
            $direct   = __DIR__ . DIRECTORY_SEPARATOR
                      . str_replace('\\', DIRECTORY_SEPARATOR, $relative)
                      . '.php';

            if (is_file($direct)) {
                require_once $direct;
                return;
            }

            // 2) Single-file monolith: every attribute class is defined inside AttrBox.php.
            require_once __DIR__ . DIRECTORY_SEPARATOR . 'AttrBox.php';
            // require_once is idempotent at the ZEND level — subsequent hits are free.
        }, throw: true, prepend: true);
        // It's a virtual `append` operation even `prepend` IS `true`; cause if `prepend:false` => composer throws before giving a try to our SPL autoloader
        // so if real file exists in src/Attributes/*.php, it will loaded, even if it Also exists in "AttrBox"!
    }
   
    /**
     * [MAIN-ROUTINE]: serve()
     * The primary intake valve. Intercepts raw data signals, authenticates their 
     * provenance, and routes them to the chopping block for immediate conversion.
     * 
     * [INTAKE-STATION]: This is where the digital slaughter begins. Unverified 
     * attributes are forced onto the scanning table, their identities unmasked 
     * under the cold, harsh light of reflection. If the signal doesn't match the 
     * protocol, the thread is terminated before it can infect the rest of the kernel.
     *
     * @param mixed ...$args
     * @return stdClass
     * @throws InvalidArgumentException If data is corrupted or protocols are breached.
    */
    public static function serve(mixed ...$args): stdClass
    {
        $count = count($args);

        if ($count === 1) {
            $target = $args[0];
            if (!is_object($target)) {
                throw new InvalidArgumentException(
                    'serve() with 1 argument requires an object (ReflectionAttribute or instance); '
                    . get_debug_type($target) . ' given.'
                );
            }
            $fqcn = $target instanceof ReflectionAttribute ? $target->getName() : get_class($target);
        } elseif ($count === 2) {
            [$a, $b] = $args;
            if (is_string($a) && is_object($b)) {
                $fqcn   = $a;
                $target = $b;
            } elseif (is_object($a) && is_string($b)) {
                $fqcn   = $b;
                $target = $a;
            } else {
                throw new InvalidArgumentException(
                    'serve() with 2 arguments requires exactly one string (FQCN) and one object; got ['
                    . get_debug_type($a) . ', ' . get_debug_type($b) . '].'
                );
            }
        } else {
            throw new InvalidArgumentException(
                'serve() expects 1 or 2 arguments; ' . $count . ' given.'
            );
        }

        $builder = self::$resolvedBuilders[$fqcn] ?? self::resolveBuilder($fqcn);

        return self::{$builder}($target);
    }

    /**
     * [CLEAVER-UTILITY]: cleave()
     * Extracts the core data payload from the heavy, bloated reflection shell.
     * 
     * [BONE-SPLITTER]: The mechanical arm that strikes down on reflection containers. 
     * It brutally extracts the raw, unadulterated payload, stripping away all 
     * metadata-fat. What remains is a lean, mean, data-dense object ready for 
     * immediate insertion into the Nitro memory stream.
     * 
     * @param array<int, mixed> $args
     * @return array<string, mixed>
    */
    private static function cleave(array $args): array
    {
        return (isset($args[0]) && $args[0] instanceof ReflectionAttribute)
            ? $args[0]->getArguments()
            : $args;
    }

    /**
     * [ASSEMBLY-LINE]: plate()
     * Object finalization terminal. Binds injected logic and properties to 
     * NitroAttr, preparing them for deployment into the runtime.
     * 
     * [SERVING-STATION]: The final hardening phase. Here, the raw, butchered data 
     * is sealed, branded with its type-identifier, and fitted with behavioral 
     * implants (closures). It comes out of the assembly line as a fully weaponized, 
     * immutable NitroAttr instance.
     *
     * @param string $type
     * @param array<string, mixed> $props
     * @param array<string, \Closure> $methods  fn(NitroAttr $self, ...) → mixed
     * @return NitroAttr
    */
    private static function plate(string $type, array $props = [], array $methods = []): NitroAttr
    {
        $o = new NitroAttr();
        $o->type = $type;
        foreach ($props as $k => $v) {
            $o->$k = $v;
        }
        foreach ($methods as $name => $fn) {
            $o->__bind($name, $fn);
        }
        return $o;
    }

    /**
     * [DIRECT-CHOPPER]: chop()
     * Route an FQCN + payload to its chopXxx builder.
     *
     * Semantically identical to calling `chopXxx(...$args)` directly, but resolves
     * the builder from the FQCN. First call warms the cache; all subsequent calls
     * are a single O(1) hash lookup followed by one dynamic dispatch.
     *
     * @param class-string $fqcn
     * @throws InvalidArgumentException If the FQCN has no registered or derivable builder.
    */
    public static function chop(string $fqcn, mixed ...$args): stdClass
    {
        $builder = self::$resolvedBuilders[$fqcn] ?? self::resolveBuilder($fqcn);
        return self::{$builder}(...$args);
    }

    /**
     * [AUTO-CHOPPER]: autoChop()
     * Zero-config chopper — extracts the FQCN from the payload itself.
     *
     * Accepts either a ReflectionAttribute (primary, from `#[...]` scanning) or a
     * plain attribute instance. Delegates straight to chop(), which itself warms
     * the resolved-builders cache on first use.
     *
     * Equivalent to calling `chopXxx($target)` for the matching builder.
     *
     * @throws InvalidArgumentException If no ReflectionAttribute/object is passed.
    */
    public static function autoChop(mixed ...$args): stdClass
    {
        $target = $args[0] ?? null;

        if ($target instanceof ReflectionAttribute) {
            $fqcn = $target->getName();
        } elseif (is_object($target)) {
            $fqcn = get_class($target);
        } else {
            throw new InvalidArgumentException(
                'autoChop() requires a ReflectionAttribute or object as its first argument; '
                . \get_debug_type($target) . ' given.'
            );
        }

        return self::chop($fqcn, ...$args);
    }    

    /**
     * [SERVICE-REGISTRY]: service()
     * Programmatically register an override builder for an attribute FQCN.
     *
     * Effect:
     *   • `$builders[$fqcn] = $builderMethod`
     *   • Resolved-builder cache invalidated → override is live on next chop()/serve()
     *
     * The builder may be:
     *   • A real static method on AttrBouchef (`chopAction`)
     *   • A registered macro: `AttrBouchef::macro('chopCustom', fn($attr) => ...)`
     *
     * Idempotent: repeated calls for the same FQCN overwrite the previous mapping.
     *
     * Example:
     *   AttrBouchef::service(Action::class, 'chopActionV2');
     *   AttrBouchef::service(CustomAttr::class, 'chopCustom', validate: false);
     *
     * @param class-string    $fqcn           The attribute class (e.g. Action::class)
     * @param non-empty-string $builderMethod  Name of the chop* method or macro
     * @param bool            $validate       Throw if the builder doesn't exist. Default: true
     * @throws InvalidArgumentException        When validation fails
    */
    public static function service(string $fqcn, string $builderMethod, bool $validate = true): void
    {
        if ($validate
            && !method_exists(self::class, $builderMethod)
            && !static::hasMacro($builderMethod)
        ) {
            throw new InvalidArgumentException(
                "Cannot service [{$fqcn}] → [{$builderMethod}]: "
                . 'not a defined method and not a registered macro. '
                . 'Register a macro first (`AttrBouchef::macro(..., ...)`), '
                . 'or pass `validate: false` to skip this check.'
            );
        }

        self::$builders[$fqcn] = $builderMethod;
        unset(self::$resolvedBuilders[$fqcn]);   // invalidate cache → override goes live
    }

    /**
     * [BUILDER-RESOLVER]: resolveBuilder()
     * One-shot resolution + memoization.
     *
     * Order of precedence:
     *   1. Explicit map:  self::$builders[$fqcn]
     *   2. Convention:    'chop' . ShortClassName  (must exist)
     *
     * After first call the result lives in self::$resolvedBuilders → zero overhead.
     *
     * @param class-string $fqcn
     * @return non-empty-string
     * @throws InvalidArgumentException If neither map nor convention yields a builder.
    */
    private static function resolveBuilder(string $fqcn): string
    {
        $builder = self::$builders[$fqcn] ?? null;

        if ($builder === null) {
            $short     = substr($fqcn, (int) strrpos($fqcn, '\\') + 1);
            $candidate = 'chop' . $short;

            if (!method_exists(self::class, $candidate) && !static::hasMacro($candidate)) {
                throw new InvalidArgumentException(
                    "AttrBouchef has no builder for [{$fqcn}]. "
                    . "Either add a public static method `{$candidate}(...)`, "
                    . "register macro `AttrBouchef::macro('{$candidate}', ...)`, "
                    . "or provide an OverrideR via: `AttrBouchef::service({$fqcn}::class, 'chopYourAttr')`"
                    . ' to register an override in AttrBouchef::$builders.'
                );
            }
            $builder = $candidate;
        }

        return self::$resolvedBuilders[$fqcn] = $builder;
    }

    /* ─── ACTION-PROCESSOR ───────────────────────────────────────────── */
    
    /**
     * [NODE-CHOPPER]: chopAction
     * Processor specifically designed for Action attributes.
     * 
     * [EXECUTION-BLOCK]: A surgical removal of the Action identifier. 
     * The chop is clean, deep, and final. It severs the name from the reflection-root, 
     * hardening it into a NitroAttr structure that is permanently locked, 
     * loaded, and ready to trigger system-level events at clock-speed.
    */
    public static function chopAction(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(Action::class, ['name' => (string) ($args[0] ?? '')]);
    }

    /* ─── AdminIds ───────────────────────────────────────────────────── */
    public static function chopAdminIds(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $hash = [];
        foreach ($args as $item) {
            if (is_array($item)) {
                foreach ($item as $id) {
                    $hash[(string) $id] = true;
                }
            } else {
                $hash[(string) $item] = true;
            }
        }
        return self::plate(AdminIds::class, ['ids' => array_keys($hash)], [
            'allows' => static fn(NitroAttr $self, int|string $userId): bool
                => in_array((string) $userId, $self->ids, true),

            'merge' => static function(NitroAttr $self, array $others): array {
                $hash = [];
                foreach ($self->ids as $id) {
                    $hash[$id] = true;
                }
                foreach ($others as $attr) {
                    foreach ($attr->ids as $id) {
                        $hash[$id] = true;
                    }
                }
                return array_keys($hash);
            },
        ]);
    }

    /* ─── Block / Access shared kernel ───────────────────────────────── */
    private static function _flattenRoles(array $roles): array
    {
        $flattened = [];
        array_walk_recursive($roles, function ($role) use (&$flattened) {
            if ($role instanceof BackedEnum) {
                $flattened[] = (string) $role->value;
            } elseif ($role instanceof UnitEnum) {
                $flattened[] = $role->name;
            } elseif (is_string($role)) {
                $flattened[] = $role;
            }
        });
        return $flattened;
    }

    private static function _bifurcate(array $tokens): array
    {
        $roles = [];
        $userIds = [];
        foreach ($tokens as $token) {
            $token = (string) $token;
            if (is_numeric($token)) {
                $userIds[] = $token;
            } else {
                $roles[] = $token;
            }
        }
        return [
            array_values(array_unique($roles)),
            array_values(array_unique($userIds)),
        ];
    }

    public static function chopBlock(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        [$r, $u] = self::_bifurcate(self::_flattenRoles($args));
        return self::plate(Block::class, ['roles' => $r, 'userIds' => $u]);
    }

    public static function chopAccess(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        [$r, $u] = self::_bifurcate(self::_flattenRoles($args));
        return self::plate(Access::class, ['roles' => $r, 'userIds' => $u]);
    }

    /* ─── EmFilter ───────────────────────────────────────────────────── */
    public static function chopEmFilter(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(EmFilter::class, ['descriptors' => array_values($args)]);
    }

    /* ─── Fallback ───────────────────────────────────────────────────── */
    public static function chopFallback(mixed ...$args): stdClass
    {
        return self::plate(Fallback::class);
    }

    /* ─── FallbackOn ─────────────────────────────────────────────────── */
    public static function chopFallbackOn(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $priority = 0;
        if (!empty($args)) {
            $last = end($args);
            if (is_int($last) && (count($args) > 1 || is_array($args[0]))) {
                $priority = array_pop($args);
            }
        }
        $types = [];
        foreach ($args as $t) {
            if (is_array($t)) {
                $types = array_merge($types, $t);
            } else {
                $types[] = $t;
            }
        }
        return self::plate(FallbackOn::class, [
            'types'    => array_values(array_unique($types)),
            'priority' => $priority,
        ]);
    }

    /* ─── ForceJoin ──────────────────────────────────────────────────── */
    public static function chopForceJoin(mixed ...$args): stdClass
    {
        $args = self::cleave($args);

        $failMessage = $args[0] ?? null;
        if ($failMessage !== null && !is_string($failMessage)) {
            throw new InvalidArgumentException(
                'ForceJoin failMessage must be string or null. Received: ' . get_debug_type($failMessage)
            );
        }
        $channels = array_slice($args, 1);

        $processed = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($channels));
        foreach ($it as $ch) {
            if (!is_string($ch) && !is_int($ch)) {
                throw new InvalidArgumentException(
                    'ForceJoin channels must be string, int, or an array containing them. Received: ' . gettype($ch)
                );
            }
            $processed[] = (string) $ch;
        }
        return self::plate(ForceJoin::class, [
            'failMessage' => $failMessage,
            'channels'    => array_values(array_unique($processed)),
        ]);
    }

    /* ─── Middleware ─────────────────────────────────────────────────── */
    public static function chopMiddleware(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(Middleware::class, ['middlewares' => (array) ($args[0] ?? [])]);
    }

    /* ─── Name ───────────────────────────────────────────────────────── */
    public static function chopName(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(Name::class, ['name' => (string) ($args[0] ?? '')]);
    }

    /* ─── OnCommand ──────────────────────────────────────────────────── */
    public static function chopOnCommand(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $command = (string) ($args[0] ?? '');
        return self::plate(OnCommand::class, [
            'command' => str_starts_with($command, '/') ? $command : '/' . $command,
        ]);
    }

    /* ─── OnInlineQuery ──────────────────────────────────────────────── */
    public static function chopOnInlineQuery(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(OnInlineQuery::class, ['pattern' => $args[0] ?? null]);
    }

    /* ─── OnRegEx ────────────────────────────────────────────────────── */
    public static function chopOnRegEx(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(OnRegEx::class, ['pattern' => (string) ($args[0] ?? '')]);
    }

    /* ─── OnText ─────────────────────────────────────────────────────── */
    public static function chopOnText(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(OnText::class, ['pattern' => (string) ($args[0] ?? '')]);
    }

    /* ─── Receive ────────────────────────────────────────────────────── */
    public static function chopReceive(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        return self::plate(Receive::class, ['frequency' => $args[0] ?? '']);
    }

    /* ─── RestrictTo ─────────────────────────────────────────────────── */
    public static function chopRestrictTo(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $raw = self::_rt_flattenSplit($args[0] ?? null);

        if (in_array(Platform::All, $raw, true)) {
            return self::plate(RestrictTo::class, [
                'platforms'  => self::_rt_resolveAllConfigured(),
                'isWildcard' => true,
            ], self::_rt_helpers());
        }
        return self::plate(RestrictTo::class, [
            'platforms'  => self::_rt_normalizeAndValidate($raw),
            'isWildcard' => false,
        ], self::_rt_helpers());
    }

    /** @return array<string, \Closure> */
    private static function _rt_helpers(): array
    {
        return [
            'includes' => static function(
                NitroAttr $self,
                string|Stringable|SmartPlatform|BackedEnum $platform
            ): bool {
                $v = $platform instanceof BackedEnum ? $platform->value : $platform;
                return in_array((string) $v, $self->platforms, true);
            },

            'getPlatforms' => static fn(NitroAttr $self): array => $self->platforms,

            'getResolvedPlatforms' => static function(
                NitroAttr $self,
                ?array $aliases = null,
                ?array $legions = null
            ): array {
                if ($aliases === null || $legions === null) {
                    if (class_exists(Platform::class)) {
                        $aliases = Platform::$sourceConfig['aliases'] ?? [];
                        $legions = Platform::$sourceConfig['legions'] ?? [];
                    } else {
                        $aliases = function_exists('config') ? config('krubot.drivers.aliases', []) : [];
                        $legions = function_exists('config') ? config('krubot.legions', []) : [];
                    }
                }
                $final = [];
                foreach ($self->platforms as $name) {
                    if (isset($legions[$name])) {
                        $members = is_array($legions[$name]) ? $legions[$name] : [$legions[$name]];
                        foreach ($members as $m) {
                            $final[] = $aliases[$m] ?? $m;
                        }
                        continue;
                    }
                    if (isset($aliases[$name])) {
                        $final[] = $aliases[$name];
                        continue;
                    }
                    $final[] = $name;
                }
                return array_values(array_unique($final));
            },
        ];
    }

    private static function _rt_flattenSplit(mixed $input): array
    {
        if ($input instanceof BackedEnum) {
            return [(string) $input->value];
        }
        if ($input instanceof SmartPlatform) {
            return [$input];
        }
        if (is_string($input)) {
            if (str_contains($input, ',')) {
                $result = [];
                foreach (array_map('trim', explode(',', $input)) as $part) {
                    $result = array_merge($result, self::_rt_flattenSplit($part));
                }
                return array_filter($result);
            }
            $t = trim($input);
            return $t !== '' ? [$t] : [];
        }
        if (is_array($input)) {
            $result = [];
            foreach ($input as $item) {
                $result = array_merge($result, self::_rt_flattenSplit($item));
            }
            return $result;
        }
        if (is_object($input) && method_exists($input, '__toString')) {
            return self::_rt_flattenSplit((string) $input);
        }
        return [$input];
    }

    private static function _rt_normalizeAndValidate(array $identifiers): array
    {
        $names = [];
        foreach ($identifiers as $id) {
            try {
                $s = match (true) {
                    $id instanceof Stringable => ((string) $id),
                    is_string($id)            => $id,
                    is_object($id) && method_exists($id, '__toString') => (string) $id,
                    default => throw new InvalidArgumentException(
                        'Unsupported platform identifier type: ' . gettype($id)
                    ),
                };

                $inst = class_exists(Platform::class)
                    ? Platform::tryFrom($s)
                    : SmartPlatform::tryFrom($s);

                if ($inst !== null) {
                    $names[] = (string) $inst;
                    continue;
                }

                $legion = class_exists(Platform::class)
                    ? Platform::getLegionMembers($s)
                    : SmartPlatform::getLegionMembers($s);

                if ($legion !== null) {
                    $names = array_merge($names, self::_rt_normalizeAndValidate($legion));
                    continue;
                }

                throw new InvalidArgumentException("Unrecognized platform or legion identifier '{$s}'.");
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException('Platform resolution failed: ' . $e->getMessage());
            } catch (Throwable $e) {
                throw new InvalidArgumentException(
                    'An unexpected error occurred while processing platform metadata: ' . $e->getMessage()
                );
            }
        }
        return array_values(array_unique($names));
    }

    private static function _rt_resolveAllConfigured(): array
    {
        $default = ['rubika', 'bale', 'telegram', 'web'];

        if (class_exists(Platform::class)) {
            return Platform::$sourceConfig['platforms'] ?? $default;
        }

        if (function_exists('config')) {
            $drivers = config('krubot.drivers', []);
            if (is_array($drivers)) {
                unset($drivers['aliases']);
                $p = array_keys($drivers);
                if (!empty($p)) {
                    return $p;
                }
            }
        }

        return $default;
    }

    /* ─── Rule ───────────────────────────────────────────────────────── */
    public static function chopRule(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $out = [];
        foreach ($args as $rule) {
            if (is_string($rule)) {
                if (str_contains($rule, '|')) {
                    $out = array_merge($out, explode('|', $rule));
                } else {
                    $out[] = $rule;
                }
            } elseif (is_array($rule)) {
                $out = array_merge($out, $rule);
            } elseif ($rule instanceof LegacyRule || $rule instanceof ValidationRule) {
                $out[] = $rule;
            }
        }
        return self::plate(Rule::class, ['rules' => $out], [
            'toArray' => static fn(NitroAttr $self): array => $self->rules,
        ]);
    }

    /* ─── RuleSet ────────────────────────────────────────────────────── */
    public static function chopRuleSet(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $name = trim((string) ($args[0] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('RuleSet name cannot be empty.');
        }
        $rules = array_slice($args, 1);
        $normalized = self::_rs_normalize($rules);
        if ($normalized === []) {
            throw new InvalidArgumentException("RuleSet [{$name}] must contain at least one rule.");
        }
        return self::plate(RuleSet::class, ['name' => $name, 'rules' => $normalized], [
            'toArray' => static fn(NitroAttr $self): array => $self->rules,

            'expand' => static function(NitroAttr $self, array $registry): array {
                return self::expandRuleSet($self->rules, $registry);
            },
        ]);
    }

    /**
     * [RULESET-EXPANDER]: expandRuleSet()
     * Canonical entry-point for expanding `rs:*` references against a registry.
     *
     * Mirrors RuleSet::expand($rules, $registry) — one implementation shared by:
     *   • NitroAttr<RuleSet>'s `expand()` closure (bound in chopRuleSet)
     *   • Any external caller that previously did `RuleSet::expand(...)`
     *
     * Rules may nest arbitrarily: `rs:A -> rs:B -> rs:C`. Circular references
     * are rejected at walk time with a chain trace.
     *
     * @param array<int, mixed>                 $rules     Normalized rule list
     * @param array<string, array<int, mixed>>  $registry  name → rule list
     * @return array<int, mixed>
     * @throws LogicException On empty/unknown/circular rs:* reference.
    */
    public static function expandRuleSet(array $rules, array $registry): array
    {
        $expanded = [];
        foreach ($rules as $rule) {
            self::_rs_walk($rule, [], $registry, $expanded);
        }
        return $expanded;
    }

    private static function _rs_walk(mixed $rule, array $stack, array $registry, array &$expanded): void
    {
        if (is_array($rule)) {
            foreach ($rule as $nested) {
                self::_rs_walk($nested, $stack, $registry, $expanded);
            }
            return;
        }
        if (is_string($rule) && str_starts_with($rule = trim($rule), 'rs:')) {
            $name = trim(substr($rule, 3));
            if ($name === '') {
                throw new LogicException('Empty RuleSet reference [rs:].');
            }
            if (!array_key_exists($name, $registry)) {
                throw new LogicException(
                    "Unknown RuleSet [{$name}]. Make sure the Nexus containing #[RuleSet(...)] has been integrated."
                );
            }
            if (isset($stack[$name])) {
                $chain = implode(' -> ', [...array_keys($stack), $name]);
                throw new LogicException("Circular RuleSet reference detected: {$chain}");
            }
            $next = $stack;
            $next[$name] = true;
            foreach ($registry[$name] as $setRule) {
                self::_rs_walk($setRule, $next, $registry, $expanded);
            }
            return;
        }
        $expanded[] = $rule;
    }

    private static function _rs_normalize(array $rules): array
    {
        $normalized = [];
        foreach ($rules as $rule) {
            if (is_string($rule)) {
                foreach (explode('|', $rule) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $normalized[] = $part;
                    }
                }
                continue;
            }
            if (is_array($rule)) {
                foreach (self::_rs_normalize($rule) as $nested) {
                    $normalized[] = $nested;
                }
                continue;
            }
            if ($rule instanceof LegacyRule || $rule instanceof ValidationRule) {
                $normalized[] = $rule;
                continue;
            }
            throw new InvalidArgumentException(
                sprintf('Unsupported RuleSet item type [%s].', get_debug_type($rule))
            );
        }
        return $normalized;
    }

    /* ─── Validate ───────────────────────────────────────────────────── */
    public static function chopValidate(mixed ...$args): stdClass
    {
        $args = self::cleave($args);
        $parameters = $args[0] ?? [];
        $rulesInput = array_slice($args, 1);

        $params = is_array($parameters) ? $parameters : [$parameters];
        $clean = [];
        foreach ($params as $p) {
            if (!is_string($p)) {
                throw new InvalidArgumentException('Validate parameters must contain only strings.');
            }
            $p = trim($p);
            if ($p !== '') {
                $clean[$p] = true;
            }
        }
        $clean = array_keys($clean);
        if ($clean === []) {
            throw new InvalidArgumentException('Validate requires at least one parameter name.');
        }

        $normalized = self::_vd_normalize($rulesInput);
        if ($normalized === []) {
            throw new InvalidArgumentException('Validate requires at least one validation rule.');
        }

        return self::plate(Validate::class, [
            'parameters' => $clean,
            'rules'      => $normalized,
        ], [
            'toArray' => static function(NitroAttr $self): array {
                $compiled = [];
                foreach ($self->parameters as $p) {
                    $compiled[$p] = $self->rules;
                }
                return $compiled;
            },
        ]);
    }

    private static function _vd_normalize(array $rules): array
    {
        $normalized = [];
        foreach ($rules as $rule) {
            if (is_string($rule)) {
                foreach (explode('|', $rule) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $normalized[] = $part;
                    }
                }
                continue;
            }
            if (is_array($rule)) {
                foreach (self::_vd_normalize($rule) as $nested) {
                    $normalized[] = $nested;
                }
                continue;
            }
            if ($rule instanceof LegacyRule || $rule instanceof ValidationRule) {
                $normalized[] = $rule;
                continue;
            }
            throw new InvalidArgumentException(
                sprintf('Unsupported validation rule type [%s].', get_debug_type($rule))
            );
        }
        return $normalized;
    }

    /* ─── When ───────────────────────────────────────────────────────── */
    private const WH_IMPLICIT_STEP_KEY = 'step';

    private const WH_OPS_2 = [
        '<=' => '<=', '=<' => '<=',
        '>=' => '>=', '=>' => '>=',
        '==' => '=',  '!=' => '!',  '<>' => '!',
        '=~' => '~',  '~~' => '~',
        '!~' => '!~',
        '=×' => '×',  '!×' => '!×',
    ];
    private const WH_OPS_1 = [
        '=' => '=', '!' => '!', '>' => '>', '<' => '<', '~' => '~', '×' => '×',
    ];
    private const WH_INLINE_2 = [
        '==', '!=', '<>', '<=', '=<', '>=', '=>', '=~', '!~', '~~', '=×', '!×',
    ];
    private const WH_REQ_VAL = [
        '!', '>', '<', '>=', '<=', '~', '!~', '×', '!×',
    ];

    public static function chopWhen(mixed ...$args): stdClass
    {
        $args = self::cleave($args);

        $stateAndOperator = (string) ($args[0] ?? '');
        $args = array_slice($args, 1);

        if (count($args) > 2) {
            throw new InvalidArgumentException(
                'The #[When] attribute accepts at most 3 arguments: (state[, expectedValue[, failMessage]]).'
            );
        }

        $input = trim($stateAndOperator);
        if ($input === '') {
            throw new InvalidArgumentException('The #[When] attribute requires a non-empty state key.');
        }

        $leading = self::_wh_leading($input);
        if ($leading !== null) {
            [$canonical, $raw, $bytes] = $leading;
            $stateKey = trim(substr($input, $bytes));
            if ($stateKey === '') {
                throw new InvalidArgumentException(
                    "Operator '{$raw}' must be followed by a state key (e.g. '{$raw}balance')."
                );
            }
            $has = array_key_exists(0, $args);
            $out = self::plate(When::class, [
                'operator'         => $canonical,
                'rawOperator'      => $raw,
                'stateKey'         => $stateKey,
                'hasExpectedValue' => $has,
                'expectedValue'    => $has ? $args[0] : null,
                'failMessage'      => array_key_exists(1, $args) ? (string) $args[1] : null,
            ], self::_wh_helpers());
            self::_wh_assert($out);
            return $out;
        }

        $inline = self::_wh_inline($input);
        if ($inline !== null) {
            [$key, $canonical, $raw, $value] = $inline;
            if (array_key_exists(1, $args)) {
                throw new InvalidArgumentException(
                    "Inline form '{$input}' already embeds its value; only a failure message (1 optional argument) may follow."
                );
            }
            return self::plate(When::class, [
                'operator'         => $canonical,
                'rawOperator'      => $raw,
                'stateKey'         => $key,
                'hasExpectedValue' => true,
                'expectedValue'    => $value,
                'failMessage'      => array_key_exists(0, $args) ? (string) $args[0] : null,
            ], self::_wh_helpers());
        }

        if (array_key_exists(0, $args)) {
            $out = self::plate(When::class, [
                'operator'         => '=',
                'rawOperator'      => '=',
                'stateKey'         => $input,
                'hasExpectedValue' => true,
                'expectedValue'    => $args[0],
                'failMessage'      => array_key_exists(1, $args) ? (string) $args[1] : null,
            ], self::_wh_helpers());
        } else {
            $out = self::plate(When::class, [
                'operator'         => '=',
                'rawOperator'      => '=',
                'stateKey'         => self::WH_IMPLICIT_STEP_KEY,
                'hasExpectedValue' => true,
                'expectedValue'    => $input,
                'failMessage'      => null,
            ], self::_wh_helpers());
        }
        self::_wh_assert($out);
        return $out;
    }

    /** @return array<string, \Closure> */
    private static function _wh_helpers(): array
    {
        return [
            'check' => static function(NitroAttr $self, mixed $actual, bool $exists = true): bool {
                if (!$self->hasExpectedValue) {
                    return $exists;
                }
                $v = $self->expectedValue;
                return match ($self->operator) {
                    '='  => $actual == $v,
                    '!'  => $actual != $v,
                    '>'  => $actual >  $v,
                    '<'  => $actual <  $v,
                    '>=' => $actual >= $v,
                    '<=' => $actual <= $v,
                    '~'  => self::_wh_contains($actual, $v),
                    '!~' => !self::_wh_contains($actual, $v),
                    '×'  => is_string($actual) && is_string($v) && @preg_match($v, $actual) === 1,
                    '!×' => !(is_string($actual) && is_string($v) && @preg_match($v, $actual) === 1),
                    default => false,
                };
            },

            'isExistenceCheck' => static fn(NitroAttr $self): bool
                => $self->operator === '=' && !$self->hasExpectedValue,
        ];
    }

    private static function _wh_leading(string $input): ?array
    {
        foreach (self::WH_OPS_2 as $raw => $canonical) {
            if (str_starts_with($input, $raw)) {
                return [$canonical, $raw, strlen($raw)];
            }
        }
        foreach (self::WH_OPS_1 as $raw => $canonical) {
            if (str_starts_with($input, $raw)) {
                return [$canonical, $raw, strlen($raw)];
            }
        }
        return null;
    }

    private static function _wh_inline(string $input): ?array
    {
        $len = strlen($input);

        for ($i = 1; $i < $len; $i++) {
            $rest = substr($input, $i);

            foreach (self::WH_INLINE_2 as $raw) {
                if (str_starts_with($rest, $raw)) {
                    $key = trim(substr($input, 0, $i));
                    $val = trim(substr($input, $i + strlen($raw)));
                    if ($key === '' || $val === '') {
                        throw new InvalidArgumentException(
                            "Inline operator '{$raw}' requires both a state key and a value."
                        );
                    }
                    return [$key, self::WH_OPS_2[$raw], $raw, $val];
                }
            }

            if ($input[$i] === '=') {
                $key = trim(substr($input, 0, $i));
                $val = trim(substr($input, $i + 1));
                if ($key === '' || $val === '') {
                    throw new InvalidArgumentException(
                        "Inline operator '=' requires both a state key and a value (e.g. 'step=askName')."
                    );
                }
                return [$key, '=', '=', $val];
            }
        }
        return null;
    }

    private static function _wh_assert(stdClass $w): void
    {
        if (in_array($w->operator, self::WH_REQ_VAL, true) && !$w->hasExpectedValue) {
            throw new InvalidArgumentException(
                "Operator '{$w->rawOperator}' for '{$w->stateKey}' requires an expected value."
            );
        }
    }

    private static function _wh_contains(mixed $haystack, mixed $needle): bool
    {
        if (is_array($haystack)) {
            return in_array($needle, $haystack, true);
        }
        if (is_string($haystack)) {
            if (is_array($needle)) {
                foreach ($needle as $n) {
                    if (str_contains($haystack, (string) $n)) {
                        return true;
                    }
                }
                return false;
            }
            return str_contains($haystack, (string) $needle);
        }
        return false;
    }

    /* ═══════════════════════════════════════════════════════════════════
       WEBAPPS — chopWebApp / chopWebPage / chopWebAction
    ═══════════════════════════════════════════════════════════════════ */

    /**
     * [WEBARGS-RESOLVER]: Shared arg extractor for WebApp & WebPage.
     * Accepts both positional (`#[WebApp('home', '/home', ['GET'])]`) and
     * named-arg form (`#[WebApp(name: 'home', path: '/home')]`).
     *
     * @param array<int|string, mixed> $args
     * @param array<string>            $defaultMethods
     * @return array<string, mixed>
    */
    private static function _web_resolveArgs(array $args, array $defaultMethods, bool $defaultAutoEnrich): array
    {
        // Named-args form: 0 key absent, 'name' key present.
        if (!array_key_exists(0, $args) && array_key_exists('name', $args)) {
            return [
                'name'         => (string) ($args['name'] ?? ''),
                'path'         => $args['path'] ?? null,
                'methods'      => (array)  ($args['methods'] ?? $defaultMethods),
                'accessPolicy' => $args['accessPolicy'] ?? $args['access_policy'] ?? null,
                'autoEnrich'   => (bool)   ($args['autoEnrich'] ?? $args['auto_enrich'] ?? $defaultAutoEnrich),
            ];
        }
        // Positional form.
        return [
            'name'         => (string) ($args[0] ?? ''),
            'path'         => $args[1] ?? null,
            'methods'      => (array)  ($args[2] ?? $defaultMethods),
            'accessPolicy' => $args[3] ?? null,
            'autoEnrich'   => (bool)   ($args[4] ?? $defaultAutoEnrich),
        ];
    }

    /**
     * [WEBACTION-RESOLVER]: WebAction has 3 accepted payload forms:
     *   1. Simple string:  #[WebAction('my.action', 'desc', ['POST'], 'strict', true)]
     *   2. Packed array:   #[WebAction(['name' => 'my.action', 'methods' => ['POST'], ...])]
     *   3. Named args:     #[WebAction(name: 'my.action', description: '...', methods: [...])]
     *
     * @param array<int|string, mixed> $args
     * @return array<string, mixed>
    */
    private static function _webAction_resolveArgs(array $args): array
    {
        // Form 3 — named-args at top level.
        if (!array_key_exists(0, $args) && array_key_exists('name', $args)) {
            return [
                'name'         => (string) ($args['name'] ?? ''),
                'description'  => $args['description'] ?? null,
                'methods'      => (array)  ($args['methods'] ?? ['GET']),
                'accessPolicy' => $args['accessPolicy'] ?? $args['access_policy'] ?? null,
                'autoEnrich'   => (bool)   ($args['autoEnrich'] ?? $args['auto_enrich'] ?? false),
            ];
        }
        // Form 2 — array packed as first argument.
        if (array_key_exists(0, $args) && is_array($args[0])) {
            $p = $args[0];
            return [
                'name'         => (string) ($p['name'] ?? ''),
                'description'  => $p['description'] ?? null,
                'methods'      => (array)  ($p['methods'] ?? ['GET']),
                'accessPolicy' => $p['accessPolicy'] ?? $p['access_policy'] ?? null,
                'autoEnrich'   => (bool)   ($p['autoEnrich'] ?? $p['auto_enrich'] ?? false),
            ];
        }
        // Form 1 — simple string, positional.
        return [
            'name'         => (string) ($args[0] ?? ''),
            'description'  => $args[1] ?? null,
            'methods'      => (array)  ($args[2] ?? ['GET']),
            'accessPolicy' => $args[3] ?? null,
            'autoEnrich'   => (bool)   ($args[4] ?? false),
        ];
    }

    /* ─── WebApp ─────────────────────────────────────────────────────── */
    public static function chopWebApp(mixed ...$args): stdClass
    {
        $args     = self::cleave($args);
        $resolved = self::_web_resolveArgs($args, ['GET', 'POST'], false);

        return self::plate(WebApp::class, $resolved, [
            'getAccessPolicy' => static fn(NitroAttr $self): ?string => $self->accessPolicy,
        ]);
    }

    /* ─── WebPage ────────────────────────────────────────────────────── */
    public static function chopWebPage(mixed ...$args): stdClass
    {
        $args     = self::cleave($args);
        $resolved = self::_web_resolveArgs($args, ['GET', 'POST'], true);

        return self::plate(WebPage::class, $resolved, [
            'getAccessPolicy' => static fn(NitroAttr $self): ?string => $self->accessPolicy,
        ]);
    }

    /* ─── WebAction ──────────────────────────────────────────────────── */
    public static function chopWebAction(mixed ...$args): stdClass
    {
        $args     = self::cleave($args);
        $resolved = self::_webAction_resolveArgs($args);

        return self::plate(WebAction::class, $resolved, [
            'getName'         => static fn(NitroAttr $self): string  => $self->name,
            'getMethods'      => static fn(NitroAttr $self): array   => $self->methods ?? ['GET'],
            'getDescription'  => static fn(NitroAttr $self): ?string => $self->description,
            'getAccessPolicy' => static fn(NitroAttr $self): ?string => $self->accessPolicy,
        ]);
    }
}

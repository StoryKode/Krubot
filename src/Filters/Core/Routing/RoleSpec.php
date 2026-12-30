<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Routing;

/**
 * Role-spec grammar SSoT.
 *
 * Single source of truth for parsing & matching role specifications.
 * Consumed by:
 *   - F::roleGate()                    (production filter)
 *   - AccessFilter                     (production filter, twin of #[Access])
 *   - KIllusionist::roleMatches()      (test harness convenience)
 *
 * Grammar:
 *   'admin'              → single role
 *   'admin|is_admin'     → OR
 *   'admin&verified'     → AND
 *   ['admin', 'editor']  → OR (arrays default to OR)
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class RoleSpec
{
    /** @var array<string, array{set: array<string,true>, all: bool}> */
    private static array $memo = [];

    /**
     * Parse a role spec into a flat list + AND/OR flag.
     *
     * @return array{0: list<string>, 1: bool}  [roleList, requireAll]
     */
    public static function parse(string|array $roles): array
    {
        $spec = self::spec($roles);
        return [array_keys($spec['set']), $spec['all']];
    }

    /**
     * Static matcher — accepts a set, list, single string, or null.
     *
     * @param array<string,true>|array<int,string>|string|null $actual
     */
    public static function matches(mixed $actual, string|array $requested): bool
    {
        $set = self::normalize($actual);
        if ($set === []) {
            return false;
        }

        $spec = self::spec($requested);
        if ($spec['set'] === []) {
            return false;
        }

        if ($spec['all']) {
            foreach ($spec['set'] as $role => $_) {
                if (!isset($set[$role])) {
                    return false;
                }
            }
            return true;
        }

        foreach ($spec['set'] as $role => $_) {
            if (isset($set[$role])) {
                return true;
            }
        }

        return false;
    }

    /** Flush memo — Octane / test teardown. */
    public static function flush(): void
    {
        self::$memo = [];
    }

    // ── private ──────────────────────────────────────────────

    /** @return array{set: array<string,true>, all: bool} */
    private static function spec(string|array $requested): array
    {
        if(\is_array($requested) && \count($requested) === 1 && \is_array($requested[0]))
            $requested = $requested[0];

        if (\is_string($requested)) {
            return self::$memo['s:' . $requested]
                ??= self::parseString($requested);
        }

        $key = 'a:' . \implode("\x1f", \array_map('strval', $requested));

        return self::$memo[$key] ??= [
            'set' => self::toSet($requested),
            'all' => false,
        ];
    }

    /** @return array{set: array<string,true>, all: bool} */
    private static function parseString(string $s): array
    {
        if (\str_contains($s, '&')) {
            return ['set' => self::toSet(\explode('&', $s)), 'all' => true];
        }
        if (\str_contains($s, '|')) {
            return ['set' => self::toSet(\explode('|', $s)), 'all' => false];
        }
        return ['set' => $s !== '' ? [$s => true] : [], 'all' => false];
    }

    /** @param mixed $actual */
    private static function normalize(mixed $actual): array
    {
        if (\is_string($actual)) {
            return $actual !== '' ? [$actual => true] : [];
        }
        if (!\is_array($actual)) {
            return [];
        }
        if (!\array_is_list($actual)) {
            return $actual;
        }
        $set = [];
        foreach ($actual as $r) {
            if (\is_string($r) && $r !== '') {
                $set[$r] = true;
            }
        }
        return $set;
    }

    /** @return array<string,true> */
    private static function toSet(array $roles): array
    {
        $set = [];
        foreach ($roles as $r) {
            $r = \trim((string) $r);
            if ($r !== '') {
                $set[$r] = true;
            }
        }
        return $set;
    }
}

/***
{



    // ── Private helpers ──────────────────────────────────────

    private static function normalizeToSet(mixed $actual): array
    {
        if (\is_string($actual)) {
            return $actual !== '' ? [$actual => true] : [];
        }

        if (!\is_array($actual)) {
            return [];
        }

        // Already a set (associative)? keep as-is — O(1) lookups
        if (!\array_is_list($actual)) {
            return $actual;
        }

        $set = [];
        foreach ($actual as $r) {
            if (\is_string($r) && $r !== '') {
                $set[$r] = true;
            }
        }
        return $set;
    }

    private static function parseRoleSpec(string|array $requested): array
    {
        if (\is_string($requested)) {
            return self::$roleSpecMemo['s:' . $requested]
                ??= self::parseStringRoleSpec($requested);
        }

        $key = 'a:' . \implode("\x1f", $requested);

        return self::$roleSpecMemo[$key] ??= [
            'set' => self::toRoleSet($requested),
            'all' => false,   // arrays default to OR
        ];
    }

    private static function parseStringRoleSpec(string $s): array
    {
        if (\str_contains($s, '&')) {
            return ['set' => self::toRoleSet(\explode('&', $s)), 'all' => true];
        }
        if (\str_contains($s, '|')) {
            return ['set' => self::toRoleSet(\explode('|', $s)), 'all' => false];
        }
        return ['set' => $s !== '' ? [$s => true] : [], 'all' => false];
    }

    private static function toRoleSet(array $roles): array
    {
        $set = [];
        foreach ($roles as $r) {
            $r = \trim((string) $r);
            if ($r !== '') {
                $set[$r] = true;
            }
        }
        return $set;
    }

    private static function roleSpecLabel(string|array $spec): string
    {
        return \is_array($spec) ? '[' . \implode('|', $spec) . ']' : $spec;
    }














// form F::
    /** @return array{0: list<string>, 1: bool} *-/
    private static function parseRoleSpec(string|array $roles): array
    {
        if (\is_array($roles)) {
            return [array_values(array_map('strval', $roles)), false];
        }
        if (str_contains($roles, '&')) {
            return [array_values(array_filter(explode('&', $roles))), true];
        }
        if (str_contains($roles, '|')) {
            return [array_values(array_filter(explode('|', $roles))), false];
        }
        return [$roles !== '' ? [$roles] : [], false];
    }
}
*****/

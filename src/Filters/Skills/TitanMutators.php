<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills;

use ArrayAccess;
use Closure;
use KrubiK\Helpers\JackPoint;
use KrubiK\Filters\Skills\SkillTools as STK;
use KrubiK\Filters\Core\MagicFilter;

use KrubiK\Invocation\InvocationContext;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  TitanMutators — THE Canonical Mutator Registry                  ║
 * ║  camelCased · Ultra-Performant · Zero-Collision                  ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Consolidates ALL mutators from:
 *   • CoreOperations                (len, lower, upper, trim, casts, …)
 *   • RuleMutators                  (normalizeCommand, extractCommandArgs, …)
 *   • ExtendedMagicFilterOperations (First, Last, Nth, Flatten, Unique, …)
 *   • MagicFilterOperations         (AccessProp, Transform, Call, DeepFind, …)
 *
 * Canonical names are camelCased. PascalCase and snake_case aliases are
 * provided via linkToMutation (zero overhead — pointer, not closure).
 *
 * ── Collision resolutions ──────────────────────────────────────────
 *   toLower/TypeOf  →  Lower (canonical) + alias toLower
 *   typeOf/TypeOf   →  typeOf (Rule rich version)
 *   First/CountVal  →  first / countVal (camelCase canonical)
 *   where/Extract   →  REMOVED (native MagicFilter::where now)
 *   RCombinate      →  REMOVED (native MagicFilter::rCombine now)
 *
 * ── Composition mutators (§9) ──────────────────────────────────────
 *   chain(callable...$steps)           — apply in sequence
 *   tap(callable $inspector)           — side-effect, return original
 *   when(callable $pred, $then, $else) — conditional mutation
 *
 * Deployment order:
 *   1. MagicDataSources::deploySkill()
 *   2. CoreSources::deploySkill()
 *   3. ExclusiveSources::deploySkill()
 *   4. TitanExaminers::deploySkill()
 *   5. TitanMutators::deploySkill()      ← این فایل
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class TitanMutators
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();
        $replaceNeeded = false;

        // ═══════════════════════════════════════════════════════════════
        // §1 — CASTS
        // ═══════════════════════════════════════════════════════════════

        // Extended cast aliases
        $cortex->mutator('intCast',   static fn (mixed $v): int   => (int)   $v, pure: true, replace: $replaceNeeded);
        $cortex->mutator('floatCast', static fn (mixed $v): float => (float) $v, pure: true, replace: $replaceNeeded);
        $cortex->mutator('boolCast',  static fn (mixed $v): bool  => (bool)  $v, pure: true, replace: $replaceNeeded);

        // StrCast — json-safe stringification
        $cortex->mutator('strCast', static function (mixed $v): string {
            // return is_scalar($v) || $v === null ? (string) $v : '';
            if ($v === null) { return ''; }
            if (is_array($v) || (is_object($v) && !method_exists($v, '__toString'))) {
                try {
                    return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                } catch (\Throwable) { return ''; }
            }
            try {
                return (string) $v;
            } catch (\Throwable) { return ''; }
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('asInt',    static fn (mixed $v): int    => (int)    $v, pure: true, replace: $replaceNeeded);
        $cortex->mutator('asFloat',  static fn (mixed $v): float  => (float)  $v, pure: true, replace: $replaceNeeded);
        $cortex->mutator('asBool',   static fn (mixed $v): bool   => (bool)   $v, pure: true, replace: $replaceNeeded);
        $cortex->mutator('asString', $cortex->linkToMutation('strCast'), pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §2 — STRING OPS
        // ═══════════════════════════════════════════════════════════════

        // ⚡ Core canonical: returns '' for non-string
        $cortex->mutator('lower', static fn (mixed $v): string =>
            is_string($v) ? STK::lower($v) : '', pure: true, replace: $replaceNeeded);
        $cortex->mutator('upper', static fn (mixed $v): string =>
            is_string($v) ? STK::upper($v) : '', pure: true, replace: $replaceNeeded);
        $cortex->mutator('trim',  static fn (mixed $v): string =>
            is_string($v) ? trim($v) : '', pure: true, replace: $replaceNeeded);

        // Extended canonical: returns null for non-string (nullable variant)
        $cortex->mutator('strLower', static fn (mixed $v): ?string =>
            is_string($v) ? STK::lower($v) : null, pure: true, replace: $replaceNeeded);
        $cortex->mutator('strUpper', static fn (mixed $v): ?string =>
            is_string($v) ? STK::upper($v) : null, pure: true, replace: $replaceNeeded);
        $cortex->mutator('strTrim', static function (mixed $v, ?string $chars = null): ?string {
            if (!is_string($v)) { return null; }
            return $chars !== null ? trim($v, $chars) : trim($v);
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('strSplit', static function (
            mixed $v, string $delimiter = '', ?int $limit = null,
        ): ?array {
            if (!is_string($v)) { return null; }
            if ($delimiter === '') { return mb_str_split($v); }
            return $limit !== null ? explode($delimiter, $v, $limit) : explode($delimiter, $v);
        }, pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §3 — COLLECTION OPS
        // ═══════════════════════════════════════════════════════════════

        // len / length — Core canonical (mb_strlen or count)
        $cortex->mutator('len', static function (mixed $v): int {
            if (is_string($v)) { return mb_strlen($v); }
            if (is_array($v) || $v instanceof \Countable) { return count($v); }
            return 0;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('first', static function (mixed $v): mixed {
            if (!is_iterable($v)) { return null; }
            foreach ($v as $item) { return $item; }
            return null;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('last', static function (mixed $v): mixed {
            if (!is_iterable($v)) { return null; }
            $last = null;
            foreach ($v as $item) { $last = $item; }
            return $last;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('nth', static function (mixed $v, int $index): mixed {
            if (!is_iterable($v)) { return null; }
            $i = 0;
            foreach ($v as $item) {
                if ($i++ === $index) { return $item; }
            }
            return null;
        }, pure: true, replace: $replaceNeeded);

        // countVal — count / mb_strlen / iterable count
        $cortex->mutator('countVal', static function (mixed $v): ?int {
            if (is_string($v))    { return mb_strlen($v); }
            if (is_countable($v)) { return count($v); }
            if (is_iterable($v))  { $n = 0; foreach ($v as $_) { $n++; } return $n; }
            return null;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('keysVal', static function (mixed $v): ?array {
            if (is_array($v))                       { return array_keys($v); }
            if ($v instanceof \stdClass)            { return array_keys((array) $v); }
            return null;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('valuesVal', static fn (mixed $v): ?array =>
            is_array($v) ? array_values($v) : null, pure: true, replace: $replaceNeeded);

        $cortex->mutator('flatten', static function (mixed $v, int $depth = 1): ?array {
            if (!is_array($v)) { return null; }
            $result = [];
            $walk = static function (array $arr, int $d) use (&$walk, &$result): void {
                foreach ($arr as $item) {
                    if (is_array($item) && $d > 0) { $walk($item, $d - 1); }
                    else { $result[] = $item; }
                }
            };
            $walk($v, $depth);
            return $result;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('unique', static fn (mixed $v): ?array =>
            is_array($v) ? array_values(array_unique($v)) : null, pure: true, replace: $replaceNeeded);

        $cortex->mutator('compact', static fn (mixed $v): ?array =>
            is_array($v) ? array_values(array_filter($v)) : null, pure: true, replace: $replaceNeeded);

        $cortex->mutator('pluck', static function (mixed $v, int|string $key): ?array {
            if (!is_iterable($v)) { return null; }
            $result = [];
            foreach ($v as $item) {
                if (is_array($item))                 { $result[] = $item[$key] ?? null; }
                elseif (is_object($item))            { $result[] = $item->{$key} ?? null; }
                elseif ($item instanceof ArrayAccess) { $result[] = $item[$key] ?? null; }
            }
            return $result;
        }, pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §4 — TYPE INSPECTION (Rule canonical — richer)
        // ═══════════════════════════════════════════════════════════════

        // ⚡ Canonical: Rule's typeOf (respects `type` field, not just get_debug_type)
        $cortex->mutator('typeOf', static function (mixed $v): string {
            if (is_object($v)) {
                $t = InvocationContext::get($v, 'type');
                return $t !== null ? (string) $t : $v::class;
            }
            if (is_array($v)) { return (string) ($v['type'] ?? 'array'); }
            return get_debug_type($v);
        }, pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §5 — STRUCTURE (access, transform, call, deepFind)
        // ═══════════════════════════════════════════════════════════════

        // AccessProp — subscript / index access
        $cortex->mutator('accessProp', static function (mixed $v, int|string $key): mixed {
            if (is_array($v))              { return $v[$key] ?? null; }
            if ($v instanceof ArrayAccess) { return $v->offsetExists($key) ? $v->offsetGet($key) : null; }
            if (is_string($v) && is_int($key)) {
                $len = strlen($v);
                $idx = $key < 0 ? $key + $len : $key;
                return ($idx >= 0 && $idx < $len) ? $v[$idx] : null;
            }
            return null;
        }, pure: true, replace: $replaceNeeded);

        // transform — apply unary callable, soft-reject on exception
        $cortex->mutator('transform', static function (mixed $v, mixed $func): mixed {
            if (!is_callable($func)) { return null; }
            try {
                return ($func instanceof Closure ? $func : Closure::fromCallable($func))($v);
            } catch (\Throwable) {
                return null;
            }
        }, pure: true, replace: $replaceNeeded);

        // call — invoke running value as callable
        $cortex->mutator('call', static function (mixed $v, mixed ...$args): mixed {
            if (!is_callable($v)) { return null; }
            return $v(...$args);
        }, pure: false, replace: true);

        // deepFind — recursive find, inject as ['key' => value] or false
        $cortex->mutator('deepFind', static function (mixed $v, string $key): bool|array {
            $found = STK::deepFind($v, $key);
            return $found !== STK::NOT_FOUND ? [$key => $found] : false;
        }, pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §6 — DOMAIN MUTATORS (RuleMutators)
        // ═══════════════════════════════════════════════════════════════

        $cortex->mutator('normalizeCommand', static function (mixed $cmd): ?string {
            if (!is_string($cmd) || $cmd === '') { return null; }
            $cmd = ltrim($cmd, "/!#.$%^&*~");
            $at  = strpos($cmd, '@');
            if ($at !== false) { $cmd = substr($cmd, 0, $at); }
            return STK::lower(trim($cmd));
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('extractCommandArgs', static function (mixed $text): array {
            if (!is_string($text) || $text === '') { return []; }
            $parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
            if (!$parts) { return []; }
            array_shift($parts);
            return $parts;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('sanitizePhone', static function (mixed $phone): ?string {
            if (!is_string($phone) || $phone === '') { return null; }
            $clean = preg_replace('/[^\d+]/', '', $phone);
            return is_string($clean) && $clean !== '' ? $clean : null;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('trimText', static fn (mixed $v): string =>
            is_string($v) ? trim($v) : '', pure: true, replace: $replaceNeeded);

        $cortex->mutator('textLengthBytes', static fn (mixed $v): int =>
            is_string($v) ? strlen($v) : 0, pure: true, replace: $replaceNeeded);

        $cortex->mutator('wordCount', static function (mixed $v): int {
            if (!is_string($v) || $v === '') { return 0; }
            $words = preg_split('/\s+/u', $v, -1, PREG_SPLIT_NO_EMPTY);
            return $words === false ? 0 : count($words);
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('commandToken', static function (mixed $text): ?string {
            if (!is_string($text) || $text === '') { return null; }
            $parts = preg_split('/\s+/u', trim($text), 2, PREG_SPLIT_NO_EMPTY);
            return $parts[0] ?? null;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('extractFileExtension', static function (mixed $file): string {
            $name = is_string($file) ? $file : InvocationContext::str(InvocationContext::get($file, 'fileName'));
            return $name !== null ? STK::lower(pathinfo($name, PATHINFO_EXTENSION)) : '';
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('fileSizeBytes', static function (mixed $file): int {
            $raw = is_scalar($file) ? (string) $file : InvocationContext::str(InvocationContext::get($file, 'size'));
            if ($raw === null || $raw === '') { return 0; }
            $num = 0;
            for ($i = 0, $n = strlen($raw); $i < $n; $i++) {
                $d = ord($raw[$i]);
                if ($d >= 48 && $d <= 57) { $num = ($num * 10) + ($d - 48); }
            }
            return $num;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('metadataTypes', static function (mixed $parts): array {
            if (!is_array($parts) && !$parts instanceof \Traversable) { return []; }
            $types = [];
            foreach ($parts as $p) {
                $t = InvocationContext::str(InvocationContext::get($p, 'type'));
                if ($t !== null) { $types[] = $t; }
            }
            return $types;
        }, pure: true, replace: $replaceNeeded);

        $cortex->mutator('parseCoordinate', static fn (mixed $v): float =>
            STK::parseGoFloat((string) $v), pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §7 — MATH (Core canonical)
        // ═══════════════════════════════════════════════════════════════

        $cortex->mutator('abs', static fn (mixed $v): float|int =>
            is_numeric($v) ? abs((float) $v) : 0, pure: true, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §8 — ALIASES (linkToMutation — zero overhead)
        // ═══════════════════════════════════════════════════════════════

        // Core & snake_case aliases (different folded names → explicit link)
        $cortex->mutator('length',      $cortex->linkToMutation('len'),       replace: true);
        $cortex->mutator('toLower',     $cortex->linkToMutation('lower'),     replace: true);
        $cortex->mutator('toLowercase', $cortex->linkToMutation('lower'),     replace: true);
        $cortex->mutator('to_lower',    $cortex->linkToMutation('lower'),     replace: true);
        $cortex->mutator('toUpper',     $cortex->linkToMutation('upper'),     replace: true);
        $cortex->mutator('toUppercase', $cortex->linkToMutation('upper'),     replace: true);
        $cortex->mutator('to_upper',    $cortex->linkToMutation('upper'),     replace: true);

        // Extended snake_case aliases
        $cortex->mutator('count_val',       $cortex->linkToMutation('countVal'),  replace: true);
        $cortex->mutator('keys_val',        $cortex->linkToMutation('keysVal'),   replace: true);
        $cortex->mutator('values_val',      $cortex->linkToMutation('valuesVal'), replace: $replaceNeeded);
        $cortex->mutator('type_of',         $cortex->linkToMutation('typeOf'),    replace: true);
        $cortex->mutator('str_lower',       $cortex->linkToMutation('strLower'),  replace: true);
        $cortex->mutator('str_upper',       $cortex->linkToMutation('strUpper'),  replace: true);
        $cortex->mutator('str_trim',        $cortex->linkToMutation('strTrim'),   replace: true);
        $cortex->mutator('str_split_calc',  $cortex->linkToMutation('strSplit'),  replace: true);
        $cortex->mutator('bool_cast',       $cortex->linkToMutation('boolCast'),  replace: true);
        $cortex->mutator('int_cast',        $cortex->linkToMutation('intCast'),   replace: true);
        $cortex->mutator('float_cast',      $cortex->linkToMutation('floatCast'), replace: $replaceNeeded);
        $cortex->mutator('str_cast',        $cortex->linkToMutation('strCast'),   replace: true);

        // MFO aliases
        $cortex->mutator('applyFunction', $cortex->linkToMutation('transform'), replace: $replaceNeeded);
        $cortex->mutator('exec',          $cortex->linkToMutation('call'),      replace: true);
        $cortex->mutator('callWith',      $cortex->linkToMutation('call'),      replace: true);

        // ═══════════════════════════════════════════════════════════════
        // §9 — COMPOSITION (meta-mutators)
        // ═══════════════════════════════════════════════════════════════

        /**
         * chain(callable ...$steps) — apply mutations in sequence.
         *
         *   F->text->chain(
         *       fn($v) => mb_strtolower($v),
         *       fn($v) => trim($v),
         *       fn($v) => ltrim($v, '/'),
         *   );
         */
        $cortex->mutator('chain', static function (mixed $v, callable ...$steps): mixed {
            foreach ($steps as $step) {
                if (is_callable($step)) { $v = $step($v); }
            }
            return $v;
        }, pure: false, replace: true);

        /**
         * tap(callable $inspector) — side-effect, return original value.
         *
         *   F->text->tap(fn($v) => logger()->debug("debug: $v"));
         */
        $cortex->mutator('tap', static function (mixed $v, callable $inspector): mixed {
            if (is_callable($inspector)) { $inspector($v); }
            return $v;
        }, pure: false, replace: true);

        /**
         * when(callable $pred, callable $then, ?callable $else) — conditional.
         *
         *   F->text->when(
         *       fn($v) => strlen($v) > 5,
         *       fn($v) => mb_strtoupper($v),
         *       fn($v) => mb_strtolower($v),
         *   );
         */
        $cortex->mutator('when', static function (
            mixed $v,
            callable $predicate,
            callable $then,
            ?callable $else = null,
        ): mixed {
            if (is_callable($predicate) && $predicate($v)) {
                return is_callable($then) ? $then($v) : $v;
            }
            return ($else !== null && is_callable($else)) ? $else($v) : $v;
        }, pure: false, replace: true);
    }

    private function __construct() {}
}
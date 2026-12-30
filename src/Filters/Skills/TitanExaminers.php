<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills;

use ArrayAccess;
use Closure;
use KrubiK\Helpers\JackPoint;
use KrubiK\Filters\Skills\SkillTools as STK;
use KrubiK\Filters\Core\MagicFilter;
use Traversable;

use KrubiK\Invocation\InvocationContext;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  TitanExaminers — THE Canonical Examiner Registry               ║
 * ║  PascalCased · Ultra-Performant · Zero-Collision                ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Consolidates ALL examiners from:
 *   • CoreOperations                (eq, contains, starts_with, ...)
 *   • RuleExaminers                 (Equals, StartsWith+flag, Between, ...)
 *   • ExtendedMagicFilterOperations (IsEmpty, InList, DivisibleBy, ...)
 *   • MagicFilterOperations         (HasProp, IsLen, Matches, JudgeVia, ...)
 *   • MessageExaminers              (UpdateTypeIs, IsRBPrivate, IsPhoto, ...)
 *
 * Deployment order:
 *   1. MagicDataSources::deploySkill()      // event / state / config / bag
 *   2. RuleSources::deploySkill()                // text / heart / chatId / ...
 *   3. TitanExaminers::deploySkill()             // ← این فایل
 *
 * Design:
 *   §1  EQUALITY & INEQUALITY
 *   §2  ORDERING
 *   §3  STRING
 *   §4  TRUTHY / NULL / TYPE
 *   §5  MEMBERSHIP
 *   §6  STRUCTURE (keys, props, deep)
 *   §7  MESSAGE / RUBIKA
 *   §8  DOMAIN (URL, geo, command, extension)
 *   §9  LEN / MATCH / JUDGE
 *   §10 INJECTION (AsParam)
 *   §11 COMPOSITION (AllOf / AnyOf / NoneOf)
 *   §12 ALIASES (linkToExamination — zero overhead)
 *
 * Canonical collision resolutions:
 *   equals      → Equals      (strict + null→'' coercion)
 *   isnotempty  → IsNotEmpty  (countable-aware)
 *   startswith  → StartsWith  (handles null + flag)
 *   endswith    → EndsWith    (handles null + flag)
 *   contains    → Contains    (string-only + flag)
 *   between     → Between     (inclusive flag)
 *   isnull      → IsNull      (PascalCase, case-folded auto-alias)
 *   isnullval   → is_null_val (via linkTo)
 *
 * Ultra-perf highlights:
 *   • IsRBPrivate/Group/Channel → str_starts_with (no preg_match)
 *   • IsDigits                  → ctype_digit (C-level, no regex)
 *   • UpdateTypeIs                → direct isset (no find_key fallback first)
 *   • HasProp/HasKey            → array_key_exists before instanceof
 *   • InSet                     → in_array strict (no cast unless needed)
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class TitanExaminers
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();
        $replaceNeeded = false;

        // ═══════════════════════════════════════════════════════════════
        // §1 — EQUALITY & INEQUALITY
        // ═══════════════════════════════════════════════════════════════

        $cortex->examine('Eq',       static fn (mixed $a, mixed $b): bool => $a === $b, replace: $replaceNeeded);
        $cortex->examine('Neq',      static fn (mixed $a, mixed $b): bool => $a !== $b, replace: $replaceNeeded);
        $cortex->examine('LooseEq',  static fn (mixed $a, mixed $b): bool => $a ==  $b, replace: $replaceNeeded);
        $cortex->examine('LooseNeq', static fn (mixed $a, mixed $b): bool => $a !=  $b, replace: $replaceNeeded);

        // Canonical: strict + null→'' coercion (Rule/Go semantics)
        $cortex->examine('Equals', static function (mixed $currentValue, mixed $expected): bool {
            if ($currentValue === null && is_string($expected)) { $currentValue = ''; }
            return STK::comparable($currentValue) === STK::comparable($expected);
        }, replace: $replaceNeeded);

        $cortex->examine('NotEquals', static function (mixed $currentValue, mixed $expected): bool {
            if ($currentValue === null && is_string($expected)) { $currentValue = ''; }
            return STK::comparable($currentValue) !== STK::comparable($expected);
        }, replace: $replaceNeeded);

        // Symbol aliases (Core)
        $cortex->examine('===', static fn (mixed $a, mixed $b): bool => $a === $b, replace: $replaceNeeded);
        $cortex->examine('!==', static fn (mixed $a, mixed $b): bool => $a !== $b, replace: $replaceNeeded);
        $cortex->examine('==',  static fn (mixed $a, mixed $b): bool => $a ==  $b, replace: $replaceNeeded);
        $cortex->examine('!=',  static fn (mixed $a, mixed $b): bool => $a !=  $b, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §2 — ORDERING
        // ═══════════════════════════════════════════════════════════════

        $cortex->examine('GreaterThan', static fn (mixed $currentValue, int|float $n): bool =>
            is_numeric($currentValue) && (float) $currentValue > $n, replace: $replaceNeeded);
        $cortex->examine('LessThan', static fn (mixed $currentValue, int|float $n): bool =>
            is_numeric($currentValue) && (float) $currentValue < $n, replace: $replaceNeeded);
        $cortex->examine('Gte', static fn (mixed $currentValue, int|float $n): bool =>
            is_numeric($currentValue) && (float) $currentValue >= $n, replace: $replaceNeeded);
        $cortex->examine('Lte', static fn (mixed $currentValue, int|float $n): bool =>
            is_numeric($currentValue) && (float) $currentValue <= $n, replace: $replaceNeeded);

        // Canonical Between: Rule 3-arg + Extended inclusive flag
        $cortex->examine('Between', static function (
            mixed $currentValue,
            int|float $min,
            int|float $max,
            bool $inclusive = true,
        ): bool {
            if (!is_numeric($currentValue)) { return false; }
            $n = (float) $currentValue;
            return $inclusive
                ? ($n >= $min && $n <= $max)
                : ($n >  $min && $n <  $max);
        }, replace: $replaceNeeded);

        // Symbol aliases
        $cortex->examine('>',  static fn (mixed $currentValue, mixed $n): bool => $currentValue >  $n, replace: $replaceNeeded);
        $cortex->examine('>=', static fn (mixed $currentValue, mixed $n): bool => $currentValue >= $n, replace: $replaceNeeded);
        $cortex->examine('<',  static fn (mixed $currentValue, mixed $n): bool => $currentValue <  $n, replace: $replaceNeeded);
        $cortex->examine('<=', static fn (mixed $currentValue, mixed $n): bool => $currentValue <= $n, replace: $replaceNeeded);

        /****
            $cortex->examine('===', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue === $checkingValue, replace: $replaceNeeded);
            $cortex->examine('!==', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue !== $checkingValue, replace: $replaceNeeded);
            $cortex->examine('==', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue == $checkingValue, replace: $replaceNeeded);
            $cortex->examine('!=', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue != $checkingValue, replace: $replaceNeeded);
            $cortex->examine('>', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue > $checkingValue, replace: $replaceNeeded);
            $cortex->examine('>=', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue >= $checkingValue, replace: $replaceNeeded);
            $cortex->examine('<', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue < $checkingValue, replace: $replaceNeeded);
            $cortex->examine('<=', static fn (mixed $currentValue, mixed $checkingValue): bool => $currentValue <= $checkingValue, replace: $replaceNeeded);
        ****/

        // ═══════════════════════════════════════════════════════════════
        // §3 — STRING (Rule canonical — handles null + caseSensitive flag)
        // ═══════════════════════════════════════════════════════════════

        $cortex->examine('StartsWith', static function (
            mixed $currentValue,
            string $prefix,
            bool $caseSensitive = true,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return false; }
            $currentValue ??= '';
            if (!$caseSensitive) {
                $currentValue = STK::lower($currentValue);
                $prefix = STK::lower($prefix);
            }
            return str_starts_with($currentValue, $prefix);
        }, replace: $replaceNeeded);

        $cortex->examine('EndsWith', static function (
            mixed $currentValue,
            string $suffix,
            bool $caseSensitive = true,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return false; }
            $currentValue ??= '';
            if (!$caseSensitive) {
                $currentValue = STK::lower($currentValue);
                $suffix = STK::lower($suffix);
            }
            return str_ends_with($currentValue, $suffix);
        }, replace: $replaceNeeded);

        $cortex->examine('Contains', static function (
            mixed $currentValue,
            string $needle,
            bool $caseSensitive = true,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return false; }
            $currentValue ??= '';
            if (!$caseSensitive) {
                $currentValue = STK::lower($currentValue);
                $needle = STK::lower($needle);
            }
            return str_contains($currentValue, $needle);
        }, replace: $replaceNeeded);

        $cortex->examine('ContainsStr',     $cortex->linkToExamination('Contains'),     replace: $replaceNeeded);

        $cortex->examine('ContainsAny', static function (
            mixed $currentValue,
            array $needles,
            bool $foldCase = false,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return false; }
            $currentValue ??= '';
            if ($foldCase) { $currentValue = STK::lower($currentValue); }
            foreach ($needles as $needle) {
                if (!is_string($needle) || $needle === '') { continue; }
                if ($foldCase) { $needle = STK::lower($needle); }
                if (str_contains($currentValue, $needle)) { return true; }
            }
            return false;
        }, replace: $replaceNeeded);

        // MatchesRegex — auto-wrap via STK::regexPattern
        $cortex->examine('MatchesRegex', static function (
            mixed $currentValue,
            string $pattern,
        ): bool {
            return ($currentValue === null || is_string($currentValue))
                && @preg_match(STK::regexPattern($pattern), $currentValue ?? '') === 1;
        }, replace: $replaceNeeded);

        $cortex->examine('TextLengthBetween', static function (
            mixed $currentValue,
            int $min = 0,
            int $max = 0,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return false; }
            $len = strlen($currentValue ?? '');
            return ($min <= 0 || $len >= $min) && ($max <= 0 || $len <= $max);
        }, replace: $replaceNeeded);

        $cortex->examine('WordCountBetween', static function (
            mixed $currentValue,
            int $min = 0,
            int $max = 0,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return false; }
            $words = preg_split('/\s+/u', $currentValue ?? '', -1, PREG_SPLIT_NO_EMPTY);
            $n = $words === false ? 0 : count($words);
            return ($min <= 0 || $n >= $min) && ($max <= 0 || $n <= $max);
        }, replace: $replaceNeeded);

        $cortex->examine('IsUpperText', static fn (mixed $currentValue): bool =>
            is_string($currentValue) && $currentValue !== '' && $currentValue === STK::upper($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsLowerText', static fn (mixed $currentValue): bool =>
            is_string($currentValue) && $currentValue !== '' && $currentValue === STK::lower($currentValue), replace: $replaceNeeded);

        // ⚡ ULTRA-PERF: ctype_digit — C-level, no regex
        $cortex->examine('IsDigits', static fn (mixed $currentValue): bool =>
            is_string($currentValue) && $currentValue !== '' && ctype_digit($currentValue), replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §4 — TRUTHY / NULL / TYPE
        // ═══════════════════════════════════════════════════════════════

        $cortex->examine('IsTruthy', static fn (mixed $currentValue): bool => (bool) $currentValue, replace: $replaceNeeded);
        $cortex->examine('IsFalsy',  static fn (mixed $currentValue): bool => !(bool) $currentValue, replace: $replaceNeeded);
        $cortex->examine('IsNull',   static fn (mixed $currentValue): bool => $currentValue === null, replace: $replaceNeeded);
        $cortex->examine('IsNotNull',  static fn (mixed $currentValue): bool => $currentValue !== null, replace: $replaceNeeded);

        $cortex->examine('IsString', static fn (mixed $currentValue): bool => is_string($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsInt',    static fn (mixed $currentValue): bool => is_int($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsFloat',  static fn (mixed $currentValue): bool => is_float($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsBool',   static fn (mixed $currentValue): bool => is_bool($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsArray',  static fn (mixed $currentValue): bool => is_array($currentValue), replace: $replaceNeeded);

        $cortex->examine('IsNumericVal', static fn (mixed $currentValue): bool => is_numeric($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsArrayVal',   static fn (mixed $currentValue): bool => is_array($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsObjectVal',  static fn (mixed $currentValue): bool => is_object($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsBoolVal',    static fn (mixed $currentValue): bool =>
            is_bool($currentValue) || $currentValue === '0' || $currentValue === '1', replace: $replaceNeeded);

        $cortex->examine('IsCallable', static fn (mixed $currentValue): bool => is_callable($currentValue), replace: $replaceNeeded);
        $cortex->examine('IsIterable', static fn (mixed $currentValue): bool => is_iterable($currentValue), replace: $replaceNeeded);
        
        $cortex->examine('IsStringVal',     $cortex->linkToExamination('IsString'),     replace: $replaceNeeded);

        // Canonical: countable-aware (Extended)
        $cortex->examine('IsEmpty', static function (mixed $currentValue): bool {
            if ($currentValue === null || $currentValue === '' || $currentValue === []) { return true; }
            if (is_countable($currentValue)) { return count($currentValue) === 0; }
            return false;
        }, replace: $replaceNeeded);

        $cortex->examine('IsNotEmpty', static function (mixed $currentValue): bool {
            if ($currentValue === null || $currentValue === '' || $currentValue === []) { return false; }
            if (is_countable($currentValue)) { return count($currentValue) > 0; }
            return true;
        }, replace: $replaceNeeded);

        // Rule's 3-way check
        $cortex->examine('HasValue', static fn (mixed $currentValue): bool =>
            $currentValue !== null && $currentValue !== '' && $currentValue !== false, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §5 — MEMBERSHIP
        // ═══════════════════════════════════════════════════════════════

        // Rule canonical: array + null→'' coercion + strict flag
        $cortex->examine('InSet', static function (
            mixed $currentValue,
            array $values,
            bool $strict = true,
        ): bool {
            if ($currentValue === null) {
                foreach ($values as $c) {
                    if (is_string($c)) { $currentValue = ''; break; }
                }
            }
            $needle = STK::comparable($currentValue);
            foreach ($values as $c) {
                $c = STK::comparable($c);
                if ($strict ? $needle === $c : $needle == $c) { return true; }
            }
            return false;
        }, replace: $replaceNeeded);

        // Core canonical: iterable-aware strict
        $cortex->examine('In', static function (mixed $currentValue, mixed $set): bool {
            $items = is_array($set)
                ? $set
                : ($set instanceof Traversable ? iterator_to_array($set, false) : [$set]);
            return in_array($currentValue, $items, true);
        }, replace: $replaceNeeded);

        $cortex->examine('NotIn', static function (mixed $currentValue, mixed $set): bool {
            $items = is_array($set)
                ? $set
                : ($set instanceof Traversable ? iterator_to_array($set, false) : [$set]);
            return !in_array($currentValue, $items, true);
        }, replace: $replaceNeeded);

        $cortex->examine('InList',    static fn (mixed $currentValue, array $list): bool => in_array($currentValue, $list, true), replace: $replaceNeeded);
        $cortex->examine('NotInList', static fn (mixed $currentValue, array $list): bool => !in_array($currentValue, $list, true), replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §6 — STRUCTURE (keys, props, deep search)
        // ═══════════════════════════════════════════════════════════════

        // MFO canonical (checkValue flag) — param names match payload dicts!
        $cortex->examine('HasProp', static function (
            mixed $currentValue,
            int|string $key,
            bool $checkValue = false,
        ): bool {
            if (is_array($currentValue)) {
                if (!array_key_exists($key, $currentValue)) { return false; }
                return $checkValue ? ($currentValue[$key] !== null) : true;
            }
            if ($currentValue instanceof ArrayAccess) { return $currentValue->offsetExists($key); }
            if (is_object($currentValue))             { return property_exists($currentValue, $key); }
            return false;
        }, replace: $replaceNeeded);

        $cortex->examine('HasKey', static function (mixed $currentValue, int|string $key): bool {
            if (is_array($currentValue))              { return array_key_exists($key, $currentValue); }
            if ($currentValue instanceof ArrayAccess) { return $currentValue->offsetExists($key); }
            return false;
        }, replace: $replaceNeeded);

        $cortex->examine('AttrExists', static fn (mixed $currentValue, string $name): bool =>
            is_object($currentValue) && property_exists($currentValue, $name), replace: $replaceNeeded);

        // DeepFound — recursive presence (Extended canonical)
        $cortex->examine('DeepFound', static function (mixed $currentValue, string $key): bool {
            $NOT_FOUND = "\0__NF__\0";
            $walk = static function (mixed $node) use (&$walk, $key, $NOT_FOUND): mixed {
                if (is_array($node)) {
                    if (array_key_exists($key, $node)) { return $node[$key]; }
                    foreach ($node as $child) {
                        if (is_array($child) || is_object($child)) {
                            $r = $walk($child);
                            if ($r !== $NOT_FOUND) { return $r; }
                        }
                    }
                    return $NOT_FOUND;
                }
                if (is_object($node)) {
                    if (property_exists($node, $key) || isset($node->{$key})) {
                        try { return $node->{$key}; } catch (\Throwable) {}
                    }
                    if ($node instanceof ArrayAccess && $node->offsetExists($key)) {
                        return $node->offsetGet($key);
                    }
                    foreach ((array) $node as $child) {
                        if (is_array($child) || is_object($child)) {
                            $r = $walk($child);
                            if ($r !== $NOT_FOUND) { return $r; }
                        }
                    }
                }
                return $NOT_FOUND;
            };
            return $walk($currentValue) !== $NOT_FOUND;
        }, replace: $replaceNeeded);

        $cortex->examine('CountBetween', static function (
            mixed $currentValue,
            int $min = 0,
            int $max = 0,
        ): bool {
            if (!is_countable($currentValue)) { return false; }
            $n = count($currentValue);
            return ($min <= 0 || $n >= $min) && ($max <= 0 || $n <= $max);
        }, replace: $replaceNeeded);

        $cortex->examine('DivisibleBy', static function (
            mixed $currentValue,
            int|float $divisor,
        ): bool {
            if (!is_numeric($currentValue) || $divisor == 0) { return false; }
            return fmod((float) $currentValue, (float) $divisor) == 0.0;
        }, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §7 — MESSAGE / RUBIKA
        // ═══════════════════════════════════════════════════════════════

        // UpdateTypeIs — non-variadic array|string (positional-binding fix)
        $cortex->examine('UpdateTypeIs', static function (
            mixed $currentValue,
            array|string $types,
        ): bool {
            $types = is_array($types) ? $types : [$types];

            // ⚡ ULTRA-PERF: direct isset first
            $type = null;
            if (is_array($currentValue))             { $type = $currentValue['type'] ?? null; }
            elseif (is_object($currentValue)) {
                if (isset($currentValue->type))      { $type = $currentValue->type; }
                elseif (method_exists($currentValue, 'find_key')) {
                    try { $type = $currentValue->find_key('type'); } catch (\Throwable) {}
                }
            }
            return $type !== null && in_array($type, $types, true);
        }, replace: $replaceNeeded);

        // InChat — non-variadic + type guard
        $cortex->examine('InChat', static function (
            mixed $currentValue,
            array|string $chatIds,
        ): bool {
            $chatIds = is_array($chatIds) ? $chatIds : [$chatIds];
            $chatId = STK::extractChatId($currentValue);
            if (!is_string($chatId) && !is_int($chatId)) { return false; }
            return in_array((string) $chatId, $chatIds, true);
        }, replace: $replaceNeeded);

        // SenderTypeIs — non-variadic
        $cortex->examine('SenderTypeIs', static function (
            mixed $currentValue,
            array|string $types,
        ): bool {
            $types = is_array($types) ? $types : [$types];
            $type = STK::deepFind($currentValue, 'sender_type');
            return $type !== STK::NOT_FOUND && in_array($type, $types, true);
        }, replace: $replaceNeeded);

        // MessageExaminers legacy examiners (folded names differ)
        // str_starts_with instead of preg_match ⚡
        $cortex->examine('IsRBPrivate', static function (mixed $currentValue): bool {
            $chatId = STK::extractChatId($currentValue);
            if (!is_string($chatId) && !is_int($chatId)) { return false; }
            return str_starts_with((string) $chatId, 'b0');
        }, replace: $replaceNeeded);

        $cortex->examine('IsRBGroup', static function (mixed $currentValue): bool {
            $chatId = STK::extractChatId($currentValue);
            if (!is_string($chatId) && !is_int($chatId)) { return false; }
            return str_starts_with((string) $chatId, 'g0');
        }, replace: $replaceNeeded);

        $cortex->examine('IsRBChannel', static function (mixed $currentValue): bool {
            $chatId = STK::extractChatId($currentValue);
            if (!is_string($chatId) && !is_int($chatId)) { return false; }
            return str_starts_with((string) $chatId, 'c0');
        }, replace: $replaceNeeded);

        $cortex->examine('IsBotSender', static fn (mixed $currentValue): bool =>
            \strtolower(STK::deepFind($currentValue, 'sender_type') ?? '') === 'bot', replace: $replaceNeeded);

        $cortex->examine('IsForward', static fn (mixed $currentValue): bool =>
            STK::deepFind($currentValue, 'forwarded_no_link') !== STK::NOT_FOUND
            || STK::deepFind($currentValue, 'forwarded_from') !== STK::NOT_FOUND, replace: $replaceNeeded);

        $cortex->examine('IsEdited', static function (mixed $currentValue): bool {
            $val = STK::deepFind($currentValue, 'is_edited');
            return $val !== STK::NOT_FOUND && (bool) $val;
        }, replace: $replaceNeeded);

        $cortex->examine('IsReplied', static function (mixed $currentValue): bool {
            $val = STK::deepFind($currentValue, 'reply_to_message_id');
            return $val !== STK::NOT_FOUND && (bool) $val;
        }, replace: $replaceNeeded);

        $cortex->examine('HasAuxData',  static fn (mixed $currentValue): bool => STK::deepFind($currentValue, 'aux_data') !== STK::NOT_FOUND, replace: $replaceNeeded);
        $cortex->examine('HasMetadata', static fn (mixed $currentValue): bool => STK::deepFind($currentValue, 'metadata') !== STK::NOT_FOUND, replace: $replaceNeeded);
        $cortex->examine('HasFile',     static fn (mixed $currentValue): bool => STK::deepFind($currentValue, 'file') !== STK::NOT_FOUND, replace: $replaceNeeded);

        // Media — mime-based
        $cortex->examine('IsPhoto', static fn (mixed $currentValue): bool =>
            STK::mimeCheck($currentValue, 'image/') && !STK::mimeCheck($currentValue, 'image/', 'image/gif'), replace: $replaceNeeded);
        $cortex->examine('IsVideo', static fn (mixed $currentValue): bool =>
            STK::mimeCheck($currentValue, 'video/'), replace: $replaceNeeded);
        $cortex->examine('IsAudio', static fn (mixed $currentValue): bool =>
            STK::mimeCheck($currentValue, 'audio/') && !STK::mimeCheck($currentValue, 'audio/', 'audio/ogg'), replace: $replaceNeeded);
        $cortex->examine('IsVoice', static fn (mixed $currentValue): bool =>
            STK::mimeCheck($currentValue, 'audio/', 'audio/ogg'), replace: $replaceNeeded);
        $cortex->examine('IsGif', static fn (mixed $currentValue): bool =>
            STK::mimeCheck($currentValue, 'image/', 'image/gif'), replace: $replaceNeeded);

        // Presence — location / sticker / contact / poll / live_location
        foreach ([
            'HasLocation'     => 'location',
            'HasSticker'      => 'sticker',
            'HasContact'      => 'contact_message',
            'HasPoll'         => 'poll',
            'HasLiveLocation' => 'live_location',
        ] as $opName => $findKey) {
            $cortex->examine($opName, static fn (mixed $currentValue): bool =>
                STK::deepFind($currentValue, $findKey) !== STK::NOT_FOUND, replace: $replaceNeeded);
        }

        // RB chat type (rule-style, take raw chatId value)
        $cortex->examine('IsRBPrivateChat', static fn (mixed $id): bool =>
            is_string($id) && str_starts_with($id, 'u0'), replace: $replaceNeeded);
        $cortex->examine('IsRBGroupChat', static fn (mixed $id): bool =>
            is_string($id) && str_starts_with($id, 'g0'), replace: $replaceNeeded);
        $cortex->examine('IsRBChannelChat', static fn (mixed $id): bool =>
            is_string($id) && str_starts_with($id, 'c0'), replace: $replaceNeeded);

        $cortex->examine('ChatTypeRBPrefix', static function (mixed $chatId, string $type): bool {
            if (!is_string($chatId)) { return false; }
            $prefix = match (strtolower($type)) {
                'user', 'private' => 'u0',
                'group'   => 'g0',
                'channel' => 'c0',
                'bot'     => 'b0',
                default   => null,
            };
            return $prefix !== null && str_starts_with($chatId, $prefix);
        }, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §8 — DOMAIN (URL, property, geo, command, extension)
        // ═══════════════════════════════════════════════════════════════

        $cortex->examine('HasUrl', static fn (mixed $text): bool =>
            is_string($text) && $text !== ''
            && preg_match('/https?:\/\/[^\s]+|www\.[^\s]+/iu', $text) === 1, replace: $replaceNeeded);

        $cortex->examine('PropertyEquals', static function (
            mixed $currentValue,
            string $property,
            mixed $expected,
        ): bool {
            return STK::comparable(InvocationContext::get($currentValue, $property))
                === STK::comparable($expected);
        }, replace: $replaceNeeded);

        $cortex->examine('MatchesAuxDataValue', static function (
            mixed $auxData,
            string $key,
            string $expected,
        ): bool {
            return match ($key) {
                'start_id'  => InvocationContext::str(InvocationContext::get($auxData, 'startId')) === $expected,
                'button_id' => InvocationContext::str(InvocationContext::get($auxData, 'buttonId')) === $expected,
                default     => false,
            };
        }, replace: $replaceNeeded);

        $cortex->examine('ButtonIDMatches', static function (
            mixed $auxData,
            string $expected,
            bool $regex = false,
        ): bool {
            $buttonID = InvocationContext::str(InvocationContext::get($auxData, 'buttonId'));
            if ($buttonID === null || $buttonID === '') { return false; }
            return $regex
                ? @preg_match(STK::regexPattern($expected), $buttonID) === 1
                : $buttonID === $expected;
        }, replace: $replaceNeeded);

        $cortex->examine('CommandMatches', static function (
            mixed $text,
            array|string $commands,
            array $prefixes = ['/'],
            bool $caseInsensitive = false,
            bool $allowNoPrefix = false,
        ): bool {
            if (!is_string($text) || $text === '') { return false; }
            $words = preg_split('/\s+/u', $text, 2, PREG_SPLIT_NO_EMPTY);
            $command = $words[0] ?? '';
            if ($command === '') { return false; }
            $commands = (array) $commands;
            $prefixes = $prefixes === [] ? ['/'] : $prefixes;
            $candidate = $caseInsensitive ? STK::lower($command) : $command;
            foreach ($commands as $expected) {
                if (!is_string($expected)) { continue; }
                $expected = $caseInsensitive ? STK::lower($expected) : $expected;
                foreach ($prefixes as $prefix) {
                    if (!is_string($prefix)) { continue; }
                    $want = $prefix . $expected;
                    if ($candidate === $want || str_starts_with($candidate, $want . '@')) {
                        return true;
                    }
                }
                if ($allowNoPrefix && ($candidate === $expected || str_starts_with($candidate, $expected . '@'))) {
                    return true;
                }
            }
            return false;
        }, replace: $replaceNeeded);

        $cortex->examine('WithinBounds', static function (
            mixed $coords,
            float $latMin,
            float $latMax,
            float $longMin,
            float $longMax,
        ): bool {
            if (!is_array($coords) || !isset($coords['lat'], $coords['lng'])) { return false; }
            return $coords['lat'] >= $latMin && $coords['lat'] <= $latMax
                && $coords['lng'] >= $longMin && $coords['lng'] <= $longMax;
        }, replace: $replaceNeeded);

        $cortex->examine('WithinRadius', static function (
            mixed $coords,
            float $targetLat,
            float $targetLon,
            float $radiusKm,
        ): bool {
            if (!is_array($coords) || !isset($coords['lat'], $coords['lng'])) { return false; }
            $latFrom = deg2rad((float) $coords['lat']);
            $lonFrom = deg2rad((float) $coords['lng']);
            $latTo   = deg2rad($targetLat);
            $lonTo   = deg2rad($targetLon);
            $latDelta = $latTo - $latFrom;
            $lonDelta = $lonTo - $lonFrom;
            $angle = 2 * asin(min(1.0, sqrt(
                (sin($latDelta / 2) ** 2)
                + cos($latFrom) * cos($latTo) * (sin($lonDelta / 2) ** 2)
            )));
            return ($angle * 6371.0) <= $radiusKm;
        }, replace: $replaceNeeded);

        $cortex->examine('HasExtension', static function (
            mixed $file,
            array|string $extensions,
        ): bool {
            $name = is_string($file) ? $file : InvocationContext::str(InvocationContext::get($file, 'fileName'));
            if ($name === null || $name === '') { return false; }
            foreach ((array) $extensions as $ext) {
                if (!is_string($ext) || $ext === '') { continue; }
                if (str_ends_with(STK::lower($name), STK::lower($ext))) {
                    return true;
                }
            }
            return false;
        }, replace: $replaceNeeded);

        $cortex->examine('HasMetadataType', static function (
            mixed $parts,
            array|string $types,
        ): bool {
            if (!is_iterable($parts)) { return false; }
        
            // ① Build lowercase hash-set ONCE — O(types) amortized over all parts.
            //    isset() on hash-map = O(1), vs in_array() = O(n).
            //    strtolower() = C-level ASCII fast-path (PHP 8.0+).
            //    Metadata types are always ASCII per Telegram/Rubika spec
            //    (Bold, Italic, Pre, Spoiler, Underline, Strike, Quote, Mono, …).
            $needles = [];
            foreach ((array) $types as $t) {
                if (is_string($t) && $t !== '') {
                    $needles[strtolower($t)] = true;
                }
            }
            if ($needles === []) { return false; }
        
            // ② Hot loop — one strtolower() per part, O(1) lookup, no per-item cast.
            foreach ($parts as $part) {
                $type = InvocationContext::str(InvocationContext::get($part, 'type'));
                if ($type !== null && isset($needles[strtolower($type)])) {
                    return true;
                }
            }
            return false;
        }, replace: $replaceNeeded);

        $cortex->examine('ContainsMetadataLink', static function (
            mixed $parts,
            string $needle,
        ): bool {
            if (!is_iterable($parts)) { return false; }
            foreach ($parts as $part) {
                $url = InvocationContext::str(InvocationContext::get($part, 'linkURL'));
                if ($url !== null && str_contains($url, $needle)) { return true; }
            }
            return false;
        }, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §9 — LEN / MATCH / JUDGE
        // ═══════════════════════════════════════════════════════════════

        // MFO canonical with PHP8-swap trick
        $cortex->examine('IsLen', static function (
            mixed $currentValue,
            int|string $expected,
            int|string $operator = '=',
        ): bool {
            if (is_string($expected) && is_int($operator)) {
                [$expected, $operator] = [$operator, $expected];
            }
            $expected = (int) $expected;
            $operator = (string) $operator;

            $len = is_string($currentValue)
                ? mb_strlen($currentValue)
                : (is_countable($currentValue) ? count($currentValue) : null);
            if ($len === null) { return false; }

            return match ($operator) {
                '=', '==' => $len === $expected,
                '!', '!=' => $len !== $expected,
                '>'       => $len >  $expected,
                '>='      => $len >= $expected,
                '<'       => $len <  $expected,
                '<='      => $len <= $expected,
                default   => $len === $expected,
            };
        }, replace: $replaceNeeded);

        $cortex->examine('Matches', static function (
            mixed $currentValue,
            string $pattern,
        ): bool {
            if (!is_string($currentValue)) { return false; }
            if (!str_starts_with($pattern, '/')) {
                $pattern = '/' . str_replace('/', '\\/', $pattern) . '/u';
            }
            return (bool) @preg_match($pattern, $currentValue);
        }, replace: $replaceNeeded);

        // MatchesAll — non-variadic array|string + (array) cast (works positionally)
        $cortex->examine('MatchesAll', static function (
            mixed $currentValue,
            array|string $patterns,
        ): bool {
            if (!is_string($currentValue)) { return false; }
            foreach ((array) $patterns as $pattern) {
                if (!is_string($pattern)) { continue; }
                if (!str_starts_with($pattern, '/')) {
                    $pattern = '/' . str_replace('/', '\\/', $pattern) . '/u';
                }
                if (!@preg_match($pattern, $currentValue)) { return false; }
            }
            return true;
        }, replace: $replaceNeeded);

        // JudgeVia — variadic keeps payload dict binding working
        $cortex->examine('JudgeVia', static function (
            mixed $currentValue,
            Closure|callable $func,
            mixed ...$fnArgs,
        ): bool {
            $resolved = [$currentValue];
            foreach ($fnArgs as $arg) {
                $resolved[] = $arg instanceof MagicFilter ? $arg->resolve($currentValue) : $arg; // @BUG: resolve() needs CTX
            }
            try {
                if (is_string($func) && function_exists($func)) {
                    return (bool) $func(...$resolved);
                }
                $callable = $func instanceof Closure ? $func : Closure::fromCallable($func);
                return (bool) $callable(...$resolved);
            } catch (\Throwable) {
                return false;
            }
        }, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §10 — INJECTION (AsParam)
        // ═══════════════════════════════════════════════════════════════

        $cortex->examine('AsParam', static function (
            mixed $currentValue,
            string $name,
        ): bool|array {
            if ($currentValue === null) { return false; }
            if (is_array($currentValue) && $currentValue === []) { return false; }
            if (is_iterable($currentValue) && !is_array($currentValue)) {
                $mat = iterator_to_array($currentValue, false);
                return $mat !== [] ? [$name => $mat] : false;
            }
            return [$name => $currentValue];
        }, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §11 — COMPOSITION (boolean combinator meta-examiners)
        // ═══════════════════════════════════════════════════════════════

        // AllOf: true iff ALL sub-examiners pass — short-circuit AND
        $cortex->examine('AllOf', static function (
            mixed $currentValue,
            array $examiners,
        ): bool {
            foreach ($examiners as $fn) {
                if (!is_callable($fn) || !$fn($currentValue)) { return false; }
            }
            return true;
        }, replace: $replaceNeeded);

        // AnyOf: true iff AT LEAST ONE sub-examiner passes — short-circuit OR
        $cortex->examine('AnyOf', static function (
            mixed $currentValue,
            array $examiners,
        ): bool {
            foreach ($examiners as $fn) {
                if (is_callable($fn) && $fn($currentValue)) { return true; }
            }
            return false;
        }, replace: $replaceNeeded);

        // NoneOf: true iff NO sub-examiner passes
        $cortex->examine('NoneOf', static function (
            mixed $currentValue,
            array $examiners,
        ): bool {
            foreach ($examiners as $fn) {
                if (is_callable($fn) && $fn($currentValue)) { return false; }
            }
            return true;
        }, replace: $replaceNeeded);

        // ═══════════════════════════════════════════════════════════════
        // §12 — BACKWARDS-COMPAT ALIASES (linkToExamination — zero cost)
        // ═══════════════════════════════════════════════════════════════
        // NOTE: Case-folding in FBrain handles `equals` → `Equals` automatically.
        //       Only DIFFERENT folded names need explicit alias registration.

        // Core lowercase aliases that fold differently from canonical:
        $cortex->examine('is_null_val',     $cortex->linkToExamination('IsNull'),     replace: true);
        $cortex->examine('is_not_null_val', $cortex->linkToExamination('IsNotNull'),    replace: true);

        $cortex->examine('KeyExists',          $cortex->linkToExamination('DeepFound'),   replace: true);
        $cortex->examine('IsUltraCallable', $cortex->linkToExamination('IsCallable'), replace: $replaceNeeded);
        $cortex->examine('is_iterable_val',    $cortex->linkToExamination('IsIterable'),  replace: true);

        $cortex->examine('InjectAs',           $cortex->linkToExamination('AsParam'),     replace: true);
        $cortex->examine('Among',               $cortex->linkToExamination('InSet'),     replace: true);

        // Core ordering aliases
        $cortex->examine('greater',          $cortex->linkToExamination('GreaterThan'), replace: $replaceNeeded);
        $cortex->examine('greater_or_equal', $cortex->linkToExamination('Gte'),         replace: true);
        $cortex->examine('less',             $cortex->linkToExamination('LessThan'),    replace: true);
        $cortex->examine('less_or_equal',    $cortex->linkToExamination('Lte'),         replace: true);
        $cortex->examine('gt',               $cortex->linkToExamination('GreaterThan'), replace: $replaceNeeded);
        $cortex->examine('gte',              $cortex->linkToExamination('Gte'),         replace: true);
        $cortex->examine('lt',               $cortex->linkToExamination('LessThan'),    replace: true);
        $cortex->examine('lte',              $cortex->linkToExamination('Lte'),         replace: true);

        // String aliases (folded names differ due to underscore)
        $cortex->examine('starts_with', $cortex->linkToExamination('StartsWith'),   replace: true);
        $cortex->examine('ends_with',   $cortex->linkToExamination('EndsWith'),     replace: true);
        $cortex->examine('regexMatches', $cortex->linkToExamination('MatchesRegex'), replace: $replaceNeeded);
        $cortex->examine('regexpMatches', $cortex->linkToExamination('MatchesRegex'), replace: $replaceNeeded);

        // not_contains — folds differently from Contains
        $cortex->examine('not_contains', static function (
            mixed $currentValue,
            string $needle,
            bool $caseSensitive = true,
        ): bool {
            if ($currentValue !== null && !is_string($currentValue)) { return true; }
            $currentValue ??= '';
            if (!$caseSensitive) {
                $currentValue = STK::lower($currentValue);
                $needle = STK::lower($needle);
            }
            return !str_contains($currentValue, $needle);
        }, replace: $replaceNeeded);

        // Type aliases (Core lowercase)
        $cortex->examine('is_string',  $cortex->linkToExamination('IsString'),     replace: true);
        $cortex->examine('is_int',     $cortex->linkToExamination('IsInt'),        replace: true);
        $cortex->examine('is_float',   $cortex->linkToExamination('IsFloat'),      replace: true);
        $cortex->examine('is_array',   $cortex->linkToExamination('IsArray'),      replace: true);
        $cortex->examine('is_bool',    $cortex->linkToExamination('IsBool'),       replace: true);
        $cortex->examine('is_numeric', $cortex->linkToExamination('IsNumericVal'), replace: $replaceNeeded);

        // Truthy aliases (Core lowercase)
        $cortex->examine('is_true',  $cortex->linkToExamination('IsTruthy'), replace: $replaceNeeded);
        $cortex->examine('is_false', $cortex->linkToExamination('IsFalsy'),  replace: true);

        // Null aliases (Core lowercase)
        $cortex->examine('not_null',  $cortex->linkToExamination('IsNotNull'), replace: $replaceNeeded);
        $cortex->examine('isntNull',  $cortex->linkToExamination('IsNotNull'), replace: $replaceNeeded);

        // Empty aliases
        $cortex->examine('is_empty',  $cortex->linkToExamination('IsEmpty'),    replace: true);
        $cortex->examine('not_empty', $cortex->linkToExamination('IsNotEmpty'), replace: $replaceNeeded);

        // Membership aliases
        $cortex->examine('not_in',  $cortex->linkToExamination('NotIn'), replace: $replaceNeeded);
        $cortex->examine('in_',     $cortex->linkToExamination('In'),    replace: true);
        $cortex->examine('_in',     $cortex->linkToExamination('In'),    replace: true);
        $cortex->examine('not_in_', $cortex->linkToExamination('NotIn'), replace: $replaceNeeded);
        $cortex->examine('_not_in', $cortex->linkToExamination('NotIn'), replace: $replaceNeeded);

        // Between alias
        $cortex->examine('is_between', $cortex->linkToExamination('Between'), replace: $replaceNeeded);

        // Length alias
        $cortex->examine('LengthIs', $cortex->linkToExamination('IsLen'), replace: $replaceNeeded);
    }

    private function __construct() {}
}
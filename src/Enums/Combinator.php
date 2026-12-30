<?php

declare(strict_types=1);

namespace KrubiK\Enums;

use ValueError;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  Combinator  —  RC.9+  Ultra-DX Filter Logic Combinator Enum     ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Backed enum (string values).  Multiple cases share the same value,
 * making them aliases at the PHP level.
 *
 * Replaces all hardcoded 'and' / 'or' / 'not' string literals with a
 * first-class, Ultra-Performant UnitEnum whose `resolve()` accepts
 * case-insensitive names AND symbolic aliases.
 *
 * ── Cases ────────────────────────────────────────────────────────
 *
 *   AND family  (value = 'and')  — main case: All
 *     Combinator::_AND  | Combinator::Every | Combinator::All | Combinator::AllOf
 *     strings: 'every','and','all','allof','&','&&'
 *
 *   OR family   (value = 'or')   — main case: Any
 *     Combinator::_OR  | Combinator::Some | Combinator::Any  | Combinator::AnyOf
 *     strings: 'some','or','any','anyof','|','||'
 *
 *   NOT family  (value = 'not')  — main case: Invert
 *     Combinator::_NOT | Combinator::None | Combinator::No | Combinator::Inv | Combinator::Invert | Combinator::InvertOf
 *     strings: 'not','none','no','inv','invert','invertof','!','!!','~'
 *
 * ── default() ────────────────────────────────────────────────────
 *   self::Any->value  →  'or'
 *
 * ── Resolution ───────────────────────────────────────────────────
 *   resolve()    → throws ValueError on unknown input
 *   tryResolve() → returns null on unknown input
 *
 * ── Usage ────────────────────────────────────────────────────────
 *
 *   Combinator::resolve('&&')    === Combinator::All
 *   Combinator::resolve('any')   === Combinator::Any
 *   Combinator::resolve('~')     === Combinator::InvertOf
 *   Combinator::resolve(Combinator::All) === Combinator::All
 *   Combinator::default()        === Combinator::Any
 *
 * PHP 8.2+ / Laravel 12+ / Krubot RC.9+
 *
 * @author DoKtor K.
 */
enum Combinator: string
{
    // ── Canonical cases (one per family, unique backed values) ───────
    case All    = 'and';
    case Any    = 'or';
    case Invert = 'not';
    case Branch = 'branch';

    // ── Constant aliases (NOT enum cases — no duplicate-value conflict) ──
    // These return the exact same singleton instance as their target case.

    // AND aliases
    public const _AND   = self::All;
    public const AllOf  = self::All;
    public const Every  = self::All;

    // OR aliases
    public const _OR    = self::Any;
    public const AnyOf  = self::Any;
    public const Some   = self::Any;

    // NOT aliases
    public const _NOT    = self::Invert;
    public const InvertOf = self::Invert;
    public const Inv      = self::Invert;
    public const No       = self::Invert;
    public const None     = self::Invert;

    // BRANCH aliases
    public const _BRANCH = self::Branch;
    public const Tree    = self::Branch;

    // ── Symbolic alias map ────────────────────────────────────────────
    //
    // UnitEnum values cannot hold these (they're not valid identifiers),
    // so we handle them in resolve() via a fast static lookup table.
    //
    // '&' '&&'        → 'and'
    // '|' '||'        → 'or'
    // '!' '!!' '~'    → 'not'

    // ── API ───────────────────────────────────────────────────────────

    /**
     * System default when no combinator is specified → OR.
     *
     * @return self
    */
    public static function default(): self
    {
        return self::Any;
    }

    /**
     * Resolve any accepted input to a Combinator instance.
     *
     * Priority:
     *   1. Combinator instance      → returned as-is (O(1) zero cost)
     *   2. Symbolic strings         → O(1) match({'&','&&' → And; '|','||' → Or; '~','!','!!' → Not})
     *   3. Lowercase value match    → 'and'|'or'|'not'  via tryFrom()
     *   4. Underscore-prefixed try  → '_and'|'_or'|'_not'
     *   5. Case-insensitive string matching any case NAME or value
     *
     * @throws ValueError  When the input cannot be resolved.
    */
    public static function resolve(string|self $input): self
    {
        if ($input instanceof self) {
            return $input;
        }

        // Fast symbol lookup (O(1) via match).
        $fastLookup = match ($input) {
            '&', '&&'       => self::All,
            '|', '||'       => self::Any,
            '!', '!!', '~'  => self::Invert,
            '>*', '*>'      => self::Branch,
            default         => null
        };

        if ($fastLookup !== null) {
            return $fastLookup;
        }

        // Try backed-enum from() (case value) then case-insensitive name scan.
        $lower = strtolower($input);

        // value match: 'and' | 'or' | 'not'
        // works for 'and', 'or', 'not' (the core values).
        $byValue = self::tryFrom($lower);
        if ($byValue !== null) {
            return $byValue;
        }

        // underscore-prefixed value: '_and' | '_or' | '_not'
        $byPrefixedValue = self::tryFrom('_'.$lower);
        if ($byPrefixedValue !== null) {
            return $byPrefixedValue;
        }

        // ── 2. Const-alias map via PHP 8.2 match ──────────────────────
        //        Non-case aliases declared via `public const`.
        //        self::cases() returns only the 4 backed cases, so
        //        const-aliases must be resolved through this map.
        //
        //        Pure opcodes — no static init, no isset, no heap allocation.
        //        Non-case aliases (const) live ONLY here because
        //        self::cases() returns just the 4 backed cases.
        if (null !== ($byAlias = match ($lower) {
            // AND family
            'every', 'allof'                 => self::All,
            // OR family
            'some', 'anyof'                  => self::Any,
            // NOT family
            'none', 'no', 'inv', 'invertof'  => self::Invert,
            // BRANCH family
            'branch', 'tree'                 => self::Branch,
            // Underscore-prefixed aliases
            '_and'                           => self::All,
            '_or'                            => self::Any,
            '_not'                           => self::Invert,
            '_branch'                        => self::Branch,
            default                          => null,
        })) {
            return $byAlias;
        }

        // case-insensitive name scan (handles 'Every', 'Some', 'None', 'all', 'allof', 'anyof', 'none', 'inv', 'invert', ...)
        foreach (self::cases() as $case) {
            $loweredName = strtolower($case->name);
            if ($loweredName === $lower || $loweredName === ('_'.$lower)) {
                return $case;
            }
        }

        throw new ValueError(
            "Cannot resolve [{$input}] to a Combinator. "
            . "Valid values: 'and','all','allof','&','&&' | 'or','any','anyof','|','||' | 'not','none','no','inv','invert','!','!!','~'."
        );

        throw new ValueError(
            "Cannot resolve [{$input}] to a Combinator. "
            . "AND: 'and','all','allof','every','&','&&' | "
            . "OR: 'or','any','anyof','some','|','||' | "
            . "NOT: 'not','invert','invertof','inv','no','none','!','!!','~'."
        );
    }

    /**
     * Try to resolve; Like resolve() but returns null on failure (no throw).
    */
    public static function tryResolve(string|self $input): ?self
    {
        try {
            return self::resolve($input);
        } catch (ValueError) {
            return null;
        }
    }

    /**
     * True when this combinator is in the AND family.
    */
    public function isAnd(): bool
    {
        return $this->value === 'and';
    }

    /**
     * True when this combinator is in the OR family.
    */
    public function isOr(): bool
    {
        return $this->value === 'or';
    }

    /**
     * True when this combinator is in the NOT family.
    */
    public function isNot(): bool
    {
        return $this->value === 'not';
    }

    // Hyper-DX Alias for more Observability.
    public function isNegativitor(): bool  {
        return $this->value === 'not'; // ||| $this->isNot();
    }
}

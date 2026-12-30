<?php

namespace KrubiK\Attributes;

use Attribute;
use InvalidArgumentException;

/**
 * ─────────────────────────────────────────────────────────────────────────────
 *  #[When] — Krubot ×RC.8× / "The Architect's Lexicon"
 * ─────────────────────────────────────────────────────────────────────────────
 *  A final, unambiguous, rock-solid conditional attribute for methods.
 *
 *  Supports THREE declaration styles:
 *
 *   1)  Operator-PREFIX form (works with 1- AND 2-char operators):
 *          #[When('>balance', 100)]         balance > 100
 *          #[When('>=balance', 100)]        balance >= 100
 *          #[When('<=age', 18)]             age <= 18
 *          #[When('!=state', 'done')]       state != 'done'
 *          #[When('==mode', 'debug')]       mode == 'debug'
 *          #[When('~body', 'hello')]        body contains 'hello'
 *          #[When('!~body', 'spam')]        body does NOT contain 'spam'
 *          #[When('×email', '/^.+@.+\..+$/')]  email matches regex
 *
 *   2)  INLINE form (operator embedded between key and value):
 *          #[When('step=askName')]          step == 'askName'
 *          #[When('step==askName')]         step == 'askName'
 *          #[When('step!=askName')]         step != 'askName'
 *          #[When('count>=3')]              count >= 3
 *          #[When('body~hello')]            body contains 'hello'
 *
 *   3)  PLAIN form (existence check):
 *          #[When('step')]                  state 'step' exists
 *          #[When('step', 'askName')]       step == 'askName'
 *          #[When('step', 'askName', 'Msg')] step == 'askName' or fail('Msg')
 *
 *  All 1-char operators keep working. All 2-char operators are checked FIRST,
 *  so `<=`, `>=`, `==`, `!=`, `<>`, `=~`, `!~`, `=×`, `!×`, `~~` are safe.
 *
 *  Byte-level comparisons are used (`str_starts_with` + `strlen`) so even
 *  multibyte operators like `×` (U+00D7, 2 bytes in UTF-8) work correctly.
 * ─────────────────────────────────────────────────────────────────────────────
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class When
{
    public readonly string  $operator;
    public readonly string  $rawOperator;     // what the author actually wrote
    public readonly string  $stateKey;
    public readonly mixed   $expectedValue;
    public readonly bool    $hasExpectedValue;
    public readonly ?string $failMessage;

    /** کلید حالتِ ضمنی برای فرم تک‌آرگومانیِ When(...) */
    private const IMPLICIT_STEP_KEY = 'step';

    /** 2-char operators — checked FIRST (longest-match wins). */
    private const OPERATORS_2 = [
        '<=' => '<=',
        '=<' => '<=',     // alias
        '>=' => '>=',
        '=>' => '>=',     // alias
        '==' => '=',
        '!=' => '!',
        '<>' => '!',      // SQL-style not-equal
        '=~' => '~',
        '~~' => '~',      // alias
        '!~' => '!~',
        '=×' => '×',
        '!×' => '!×',
    ];

    /** 1-char operators — fallback when 2-char lookup misses. */
    private const OPERATORS_1 = [
        '=' => '=',
        '!' => '!',
        '>' => '>',
        '<' => '<',
        '~' => '~',
        '×' => '×',
    ];

    /** 2-char operators that may appear INLINE (`keyOPvalue`). */
    private const INLINE_OPERATORS_2 = [
        '==', '!=', '<>', '<=', '=<', '>=', '=>', '=~', '!~', '~~', '=×', '!×',
    ];

    /** Canonical operators that cannot appear without an explicit value. */
    private const REQUIRES_VALUE = [
        '!', '>', '<', '>=', '<=', '~', '!~', '×', '!×',
    ];

    public function __construct(string $stateAndOperator, mixed ...$args)
    {
        if (count($args) > 2) {
            throw new InvalidArgumentException(
                'The #[When] attribute accepts at most 3 arguments: '
                . '(state[, expectedValue[, failMessage]]).'
            );
        }

        $input = trim($stateAndOperator);
        if ($input === '') {
            throw new InvalidArgumentException(
                'The #[When] attribute requires a non-empty state key.'
            );
        }

        // ───────────── Path A: operator-PREFIX form ─────────────
        //    '>balance'  '>=balance'  '!=active'  '=step'  '×pattern'
        $leading = $this->detectLeadingOperator($input);
        if ($leading !== null) {
            [$canonical, $raw, $bytes] = $leading;

            $stateKey = trim(substr($input, $bytes));
            if ($stateKey === '') {
                throw new InvalidArgumentException(
                    "Operator '{$raw}' must be followed by a state key (e.g. '{$raw}balance')."
                );
            }

            $this->operator         = $canonical;
            $this->rawOperator      = $raw;
            $this->stateKey         = $stateKey;
            $this->hasExpectedValue = array_key_exists(0, $args);
            $this->expectedValue    = $this->hasExpectedValue ? $args[0] : null;
            $this->failMessage      = array_key_exists(1, $args) ? (string) $args[1] : null;

            $this->assertValueRequirementMet();
            return;
        }

        // ───────────── Path B: INLINE form ─────────────
        //    'step=askName'  'count>=3'  'step!=done'
        $inline = $this->detectInlineOperator($input);
        if ($inline !== null) {
            [$key, $canonical, $raw, $value] = $inline;

            if (array_key_exists(1, $args)) {
                throw new InvalidArgumentException(
                    "Inline form '{$input}' already embeds its value; "
                    . 'only a failure message (1 optional argument) may follow.'
                );
            }

            $this->operator         = $canonical;
            $this->rawOperator      = $raw;
            $this->stateKey         = $key;
            $this->hasExpectedValue = true;
            $this->expectedValue    = $value;
            $this->failMessage      = array_key_exists(0, $args) ? (string) $args[0] : null;
            return;
        }

        // ───────────── Path C: PLAIN form ─────────────
        if (array_key_exists(0, $args)) {
            // When('step', 'askName'[, 'msg'])  →  صریح
            $this->operator         = '=';
            $this->rawOperator      = '=';
            $this->stateKey         = $input;
            $this->hasExpectedValue = true;
            $this->expectedValue    = $args[0];
            $this->failMessage      = array_key_exists(1, $args) ? (string) $args[1] : null;
        } else {
            // When('askName')  →  ضمنی: stateKey='step', expected='askName'   ⚡
            $this->operator         = '=';
            $this->rawOperator      = '=';
            $this->stateKey         = self::IMPLICIT_STEP_KEY;   // 'step'
            $this->hasExpectedValue = true;
            $this->expectedValue    = $input;
            $this->failMessage      = null;
        }

        $this->assertValueRequirementMet();
    }

    /**
     * Detect a LEADING operator (2-char first, then 1-char).
     *
     * @return array{0:string,1:string,2:int}|null  [canonical, rawBytes, byteLength]
     */
    private function detectLeadingOperator(string $input): ?array
    {
        foreach (self::OPERATORS_2 as $raw => $canonical) {
            if (str_starts_with($input, $raw)) {
                return [$canonical, $raw, strlen($raw)];
            }
        }
        foreach (self::OPERATORS_1 as $raw => $canonical) {
            if (str_starts_with($input, $raw)) {
                return [$canonical, $raw, strlen($raw)];
            }
        }
        return null;
    }

    /**
     * Detect an INLINE operator (key OP value), scanning left-to-right.
     * 2-char inline operators take priority over the single `=`.
     *
     * @return array{0:string,1:string,2:string,3:string}|null  [key, canonical, raw, value]
     */
    private function detectInlineOperator(string $input): ?array
    {
        $len = strlen($input);

        for ($i = 1; $i < $len; $i++) {
            $rest = substr($input, $i);

            // 2-char inline operators
            foreach (self::INLINE_OPERATORS_2 as $raw) {
                if (str_starts_with($rest, $raw)) {
                    $key = trim(substr($input, 0, $i));
                    $val = trim(substr($input, $i + strlen($raw)));

                    if ($key === '' || $val === '') {
                        throw new InvalidArgumentException(
                            "Inline operator '{$raw}' requires both a state key and a value."
                        );
                    }
                    return [$key, self::OPERATORS_2[$raw], $raw, $val];
                }
            }

            // single '=' inline (legacy form)
            if ($input[$i] === '=') {
                $key = trim(substr($input, 0, $i));
                $val = trim(substr($input, $i + 1));

                if ($key === '' || $val === '') {
                    throw new InvalidArgumentException(
                        "Inline operator '=' requires both a state key and a value "
                        . "(e.g. 'step=askName')."
                    );
                }
                return [$key, '=', '=', $val];
            }
        }
        return null;
    }

    private function assertValueRequirementMet(): void
    {
        if (in_array($this->operator, self::REQUIRES_VALUE, true) && !$this->hasExpectedValue) {
            throw new InvalidArgumentException(
                "Operator '{$this->rawOperator}' for '{$this->stateKey}' requires an expected value."
            );
        }
    }

    /* ────────────────────────── Convenience helpers ───────────────────────── */

    /** Is this a mere existence-check (`#[When('step')]`)? */
    public function isExistenceCheck(): bool
    {
        return $this->operator === '=' && !$this->hasExpectedValue;
    }

    /**
     * Evaluate the condition against an actual runtime value.
     * (Optional — consumers may implement their own evaluation.)
     */
    public function check(mixed $actual, bool $exists = true): bool
    {
        if (!$this->hasExpectedValue) {
            return $exists;
        }

        $v = $this->expectedValue;

        return match ($this->operator) {
            '='  => $actual == $v,
            '!'  => $actual != $v,
            '>'  => $actual >  $v,
            '<'  => $actual <  $v,
            '>=' => $actual >= $v,
            '<=' => $actual <= $v,
            '~'  => self::containsLike($actual, $v),
            '!~' => !self::containsLike($actual, $v),
            '×'  => is_string($actual) && is_string($v) && @preg_match($v, $actual) === 1,
            '!×' => !(is_string($actual) && is_string($v) && @preg_match($v, $actual) === 1),
            default => false,
        };
    }

    private static function containsLike(mixed $haystack, mixed $needle): bool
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
}
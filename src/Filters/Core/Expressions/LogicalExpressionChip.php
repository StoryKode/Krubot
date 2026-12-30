<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Expressions;

use Closure;
use InvalidArgumentException;
use KrubiK\Filters\Core\Base\FilterAdaptor;
use KrubiK\Filters\Core\Enums\MagicDNA;

use KrubiK\Filters\Core\{
    FBrain, TitanFilter
};

use KrubiK\Filters\Builtin\{
    DynamicFilter, ExpressionFilter, CallableFilter
};

use KrubiK\Filters\F;
use KrubiK\Invocation\{
    ActionArmory, Result
};

use function KrubiK\Filters\normalize_filter;

/**
 * ===============================================================================
 * LogicalExpressionChip Trait — Ultra-Performant Boolean Filter Expression Engine
 * ===============================================================================
 *
 * Supports infinite nested parentheses + AND / OR / NOT with the following operators:
 *   AND :  &   &&   and
 *   OR  :  |   ||   or
 *   NOT :  !   ~    not
 *
 * Leaf types allowed inside expressions:
 *   1. Pure registered no-arg filter names          →  IsAdmin
 *   2. Dot-method shorthand                         →  .validateAccess
 *   3. Complex callable specs (FQCN, %, ^, :, @…)   →  ONLY when enclosed in
 *      one of the configurable delimiters:
 *         [ ... ]     ' ... '     ` ... `
 *
 * All other operators (math, comparison, etc.) are intentionally ignored.
 * Source leaves evaluate to false when they return null or false.
 *
 * Hyper-Optimised:
 *   - Single-pass tokenizer
 *   - Recursive descent (innermost parentheses first)
 *   - Compiled Closure
 *   - Static expression cache (Octane / Swoole / RoadRunner safe with flush)
 *   - Zero unnecessary allocations on the hot path
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait LogicalExpressionChip
{
    /**
     * Configurable delimiters that protect complex callable specs inside
     * logical expressions.  Change these at boot time for Ultra-DX.
     *
     * Default: square brackets, single quotes, backticks.
     *
     * @var list<array{0: string, 1: string}>
    */
    protected static array $logicalProtectedDelimiters = [
        ['[', ']'],
        ['`', '`'],
    ];

    /**
     * Static cache of compiled logical expressions.
     * Key = normalised expression string.
     * Value = ready-to-use ExpressionFilter instance.
     *
     * Extremely effective on long-running workers (Octane, Swoole, RoadRunner).
     *
     * @var array<string, ExpressionFilter>
    */
    private static array $logicalExpressionCache = [];

    /**
     * Maximum number of entries kept in the logical expression cache
     * to prevent unbounded memory growth in long-running processes.
    */
    private static int $logicalCacheMaxSize = 512;

    /**
     * Override the protected delimiters (call once at application boot).
     *
     * @param list<array{0: string, 1: string}> $delimiters
    */
    public static function configureLogicalProtectedDelimiters(array $delimiters): void
    {
        self::$logicalProtectedDelimiters = $delimiters;
        // Changing delimiters invalidates the cache
        self::$logicalExpressionCache = [];
    }

    /**
     * Configure the maximum size of the logical expression cache.
    */
    public static function configureLogicalCacheMaxSize(int $maxSize): void
    {
        self::$logicalCacheMaxSize = max(32, $maxSize);
    }

    /**
     * Flush the logical expression cache (useful in tests or after massive registry changes).
    */
    public static function flushLogicalExpressionCache(): void
    {
        self::$logicalExpressionCache = [];
    }

    /**
     * Fast detection whether the string is a logical filter expression.
     * Uses the cheapest possible checks (strpbrk + word-boundary aware).
    */
    private static function isLogicalExpression(string $expr): bool
    {
        // Cheap character presence check first
        // Already normalised by caller
        if (strpbrk($expr, '&|!~()') !== false) {
            return true;
        }

        // Word-form operators (must be whole words)
        return (bool) preg_match(
            '/(?:^|[\s(])(?:and|or|not)(?:[\s)]|$)/i',
            $expr
        );
    }

    /**
     * Detects and strips the special Logical-Expression prefixes.
     *
     * Recognised starters (after whitespace normalisation):
     *   "$ "   |  "$: "  |  "$= "  |  "=> "
     *
     * @return string|null  The expression after the prefix, or null if no prefix found.
    */
    public static function extractLogicalExpression(mixed $input): ?string
    {
        if (!is_string($input)) {
            return null;
        }

        /***
         * More-DX, Less-Performance, what do we do ?!
        if (!preg_match('/^(?:\$[:=]|=>|\$)\s+/u', $s)) {
            return null;
        }
        return trim(substr($s, 2));
        ***/

        // Already whitespace-normalised by the caller, but be safe
        $s = preg_replace('/\s+/u', ' ', trim($input)) ?? trim($input);

        // Fast prefix check (ordered by likelihood / length)
        return match (true) {
            str_starts_with($s, '$: '),
            str_starts_with($s, '$= '),
            str_starts_with($s, '=> '),
            str_starts_with($s, '$ ')   => trim(substr($s, 2)),
            default                     => null,
        };
    }

    /**
     * Compile a logical filter expression into a single high-performance ExpressionFilter.
     * Results are cached by normalised expression string.
    */
    private static function resolveLogicalExpression(
        string $expr,
        ?string $contextClass = null,
        ?callable $dotResolver = null,
    ): DynamicFilter|ExpressionFilter|FilterAdaptor {
        // Normalise for cache key (trim + collapse internal whitespace)
        $cacheKey = preg_replace('/\s+/', ' ', trim($expr)) ?? $expr;

        if (isset(self::$logicalExpressionCache[$cacheKey])) {
            return self::$logicalExpressionCache[$cacheKey];
        }

        $tokens = self::tokenizeLogical($expr);
        $pos = 0;
        $compiled = self::parseOrExpr($tokens, $pos, $contextClass, $dotResolver);

        if ($pos < count($tokens)) {
            throw new InvalidArgumentException(
                "Unexpected token [{$tokens[$pos]}] in logical filter expression [{$expr}]."
            );
        }

        $filter = ExpressionFilter::make($compiled, $expr);

        // Bounded cache (simple FIFO-ish eviction when limit reached)
        if (count(self::$logicalExpressionCache) >= self::$logicalCacheMaxSize) {
            // Remove the oldest entry (first key)
            $firstKey = array_key_first(self::$logicalExpressionCache);
            if ($firstKey !== null) {
                unset(self::$logicalExpressionCache[$firstKey]);
            }
        }

        self::$logicalExpressionCache[$cacheKey] = $filter;

        return self::ensureFilterContracted($filter, "logical expression [{$expr}]");
    }

    /**
     * Single-pass Ultra-Performant tokenizer.
     * Supports protected complex specs + dot-methods + plain names.
     *
     * @return list<string>
    */
    private static function tokenizeLogical(string $expr): array
    {
        $tokens = [];
        $len = strlen($expr);
        $i = 0;
        $delimiters = self::$logicalProtectedDelimiters;

        while ($i < $len) {
            $ch = $expr[$i];

            // Whitespace → skip
            if ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r") {
                $i++;
                continue;
            }

            // Parentheses
            if ($ch === '(' || $ch === ')') {
                $tokens[] = $ch;
                $i++;
                continue;
            }

            // Multi-char / single-char operators
            if ($ch === '&') {
                $tokens[] = '&';
                $i += ($i + 1 < $len && $expr[$i + 1] === '&') ? 2 : 1;
                continue;
            }
            if ($ch === '|') {
                $tokens[] = '|';
                $i += ($i + 1 < $len && $expr[$i + 1] === '|') ? 2 : 1;
                continue;
            }
            if ($ch === '!' || $ch === '~') {
                $tokens[] = '!';
                $i++;
                continue;
            }

            // Protected complex callable specs: [ ... ]  ' ... '  ` ... `
            $matchedDelimiter = false;
            foreach ($delimiters as [$open, $close]) {
                $openLen = strlen($open);
                if (substr($expr, $i, $openLen) === $open) {
                    $closePos = strpos($expr, $close, $i + $openLen);
                    if ($closePos === false) {
                        throw new InvalidArgumentException(
                            "Unclosed protected delimiter [{$open}] in logical expression."
                        );
                    }
                    // Keep the whole protected token (including delimiters)
                    $tokens[] = substr($expr, $i, $closePos + strlen($close) - $i);
                    $i = $closePos + strlen($close);
                    $matchedDelimiter = true;
                    break;
                }
            }
            if ($matchedDelimiter) {
                continue;
            }

            // Identifier / keyword / dot-method (starts with letter, _, or .)
            if ($ch === '.' || preg_match('/[a-zA-Z_\x80-\xff]/', $ch)) {
                $start = $i;
                $i++;
                while ($i < $len && preg_match('/[a-zA-Z0-9_\x80-\xff]/', $expr[$i])) {
                    $i++;
                }
                $word = substr($expr, $start, $i - $start);
                $lower = strtolower($word);

                // Normalise word operators
                $tokens[] = match ($lower) {
                    'and' => '&',
                    'or'  => '|',
                    'not' => '!',
                    default => $word,
                };
                continue;
            }

            // Any other character is intentionally ignored
            $i++;
        }

        return $tokens;
    }

    // ── Recursive Descent Parser ──────────────────────────────────────────────

    /**
     * @param list<string> $tokens
    */
    private static function parseOrExpr(
        array $tokens,
        int &$pos,
        ?string $contextClass,
        ?callable $dotResolver,
    ): Closure {
        $left = self::parseAndExpr($tokens, $pos, $contextClass, $dotResolver);

        while ($pos < count($tokens) && $tokens[$pos] === '|') {
            $pos++;
            $right = self::parseAndExpr($tokens, $pos, $contextClass, $dotResolver);

            // capture
            $leftExpr = $left;
            $rightExpr = $right;

            $left = static function (mixed $update, array $context, array &$injects = []) use ($leftExpr, $rightExpr): bool {

                /// return $left($update, $context) || $right($update, $context);

                if ($leftExpr($update, $context, $injects))
                    return true;   // short-circuit

                return $rightExpr($update, $context, $injects);

            };
        }

        return $left;
    }

    /**
     * @param list<string> $tokens
    */
    private static function parseAndExpr(
        array $tokens,
        int &$pos,
        ?string $contextClass,
        ?callable $dotResolver,
    ): Closure {
        $left = self::parseNotExpr($tokens, $pos, $contextClass, $dotResolver);

        while ($pos < count($tokens) && $tokens[$pos] === '&') {
            $pos++;
            $right = self::parseNotExpr($tokens, $pos, $contextClass, $dotResolver);

            // capture
            $leftExpr = $left;
            $rightExpr = $right;

            $left = static function (mixed $update, array $context, array &$injects = []) use ($leftExpr, $rightExpr): bool {

                /// return $left($update, $context) && $right($update, $context);

                if (!$leftExpr($update, $context, $injects))
                    return false;   // short-circuit

                return $rightExpr($update, $context, $injects);

            };

        }

        return $left;
    }

    /**
     * @param list<string> $tokens
    */
    private static function parseNotExpr(
        array $tokens,
        int &$pos,
        ?string $contextClass,
        ?callable $dotResolver,
    ): Closure {
        if ($pos < count($tokens) && $tokens[$pos] === '!') {
            $pos++;
            $inner = self::parseNotExpr($tokens, $pos, $contextClass, $dotResolver);
            return static function (mixed $update, array $context, array &$injects = []) use ($inner): bool {
                $temp = [];   // NOT: injects از درون NOT هرگز منتشر نمی‌شوند
                return !$inner($update, $context, $temp);
            };
        }

        return self::parsePrimary($tokens, $pos, $contextClass, $dotResolver);
    }

    /**
     * @param list<string> $tokens
    */
    private static function parsePrimary(
        array $tokens,
        int &$pos,
        ?string $contextClass,
        ?callable $dotResolver,
    ): Closure {
        if ($pos >= count($tokens)) {
            throw new InvalidArgumentException('Unexpected end of logical filter expression.');
        }

        $token = $tokens[$pos];

        // Parenthesised sub-expression
        if ($token === '(') {
            $pos++;
            $inner = self::parseOrExpr($tokens, $pos, $contextClass, $dotResolver);
            if ($pos >= count($tokens) || $tokens[$pos] !== ')') {
                throw new InvalidArgumentException('Missing closing parenthesis in logical filter expression.');
            }
            $pos++;
            return $inner;
        }

        // Unexpected operator
        if ($token === ')' || $token === '&' || $token === '|' || $token === '!') {
            throw new InvalidArgumentException("Unexpected operator [{$token}] where a filter leaf was expected.");
        }

        $pos++; // consume the leaf token
        $leafFilter = self::resolveLeafFilter($token, $contextClass, $dotResolver);

        // Compile leaf into a pure bool-returning Closure
        return static function (mixed $update, array $context, array &$injects = []) use ($leafFilter): bool {
            $raw = $leafFilter($update, $context);
            return static::evaluateLeafResult($raw, $update, $context, $injects);
        };
    }

    /**
     * Ultra-fast circular-safe evaluation of any leaf return value.
     *
     * Handles the full cycle:
     *   Filter  → invoke → (Filter | Result | scalar)
     *   Result  → unwrap value → (Filter | scalar)
     *   ... recursively until a final scalar/bool decision is reached.
     *
     * Safety: hard depth limit to prevent infinite loops (malicious or buggy filters).
     * Performance: zero allocation on the common path (bool / null / Result without nested Filter).
    */
    private static function evaluateLeafResult(
        mixed $raw,
        mixed $update,
        array $context,
        array &$injects,    // ⚡ NEW: by-reference collector
        int $maxDepth = 16,
    ): bool {

        // نرمال‌سازی رسمی KrubiK (Result + bool + null + array + FilterAdaptor را پوشش می‌دهد)
        $outcome = Result::resolveToFilterOutcome(
            $raw,
            $update,
            $context,
            $injects,
            $maxDepth,
        );
    
        if ($outcome === false) { /// || $outcome === null
            return false;
        }
    
        // Array → collect injects
        if (\is_array($outcome)) {
            foreach ($outcome as $k => $v) {
                $injects[$k] = $v;
            }
        }
    
        // ── 3. Final scalar decision ────────────────────────────────────
        // Not === `false` +-→> then pass
        return true;
    }

    /**
     * Resolve a single leaf token to a FilterAdaptor.
     *
     * Handles three cases:
     *   1. Protected complex spec   → strip delimiters then treat as callable
     *   2. Dot-method (.method)     → via $dotResolver or ActionArmory
     *   3. Plain name               → classic tryNamedFilter / router / callable path
    */
    private static function resolveLeafFilter(
        string $token,
        ?string $contextClass,
        ?callable $dotResolver,
    ): DynamicFilter|ExpressionFilter|FilterAdaptor {

        // ── Defensive: consult F-Nexus when no explicit context was given ──
        if (($contextClass === null || $dotResolver === null) && F::hasContext()) {
            [$nexusClass, $nexusResolver] = F::contextBundle();
            $contextClass ??= $nexusClass;
            $dotResolver  ??= $nexusResolver;
        }

        // ── 1. Protected complex callable (strip the configured delimiters) ──
        foreach (self::$logicalProtectedDelimiters as [$open, $close]) {
            $openLen = strlen($open);
            $closeLen = strlen($close);
            if (
                strlen($token) > $openLen + $closeLen
                && str_starts_with($token, $open)
                && str_ends_with($token, $close)
            ) {
                $inner = substr($token, $openLen, -$closeLen);
                if (TitanFilter::canBeSuperCallable($inner, $contextClass) || ActionArmory::isDotMethodSpec($inner)) {
                    return self::ensureFilterContracted(
                        CallableFilter::make($inner),
                        "protected callable [{$inner}]"
                    );
                }
                // Fallback: try the classic leaf path on the inner content
                return self::resolveLeafFilter($inner, $contextClass, $dotResolver);
            }
        }

        // ── 2. Colon-method shorthand (:staticMethodName) ────────────────────
        if (str_starts_with($token, ':')) {
            if ($dotResolver !== null) {
                // اگر resolver جامع (makeContextResolver) داده شده، همان کافی است
                return $dotResolver($token);
            }
            // fallback مستقیم
            $resolved = ActionArmory::tryResolveColonStatic($token, $contextClass, null);
            return \KrubiK\Filters\Builtin\CallableFilter::make($resolved);
        }

        // ── 3. Dot-method shorthand (.methodName) ────────────────────────────
        if (str_starts_with($token, '.')) {
            if ($dotResolver !== null) {
                return self::ensureFilterContracted($dotResolver($token), "dot-prefixed filter [{$token}]");
            }
            if (ActionArmory::isDotMethodSpec($token)) {
                return self::ensureFilterContracted(
                    CallableFilter::make($token),
                    "dot-method [{$token}]"
                );
            }
            throw new InvalidArgumentException(
                "Dot-prefixed filter [{$token}] cannot be resolved outside a Nexus context "
                . "and no \$dotResolver was provided."
            );
        }

        // ── 4. Classic single-filter resolution path ─────────────────────────
        $provisioner = FBrain::recallProvisioner($token);
        if ($provisioner !== null) {
            $result = ActionArmory::launch(
                $provisioner,
                InvocationContext::gen(dna: MagicDNA::Provisioner),
            );
            return self::ensureFilterContracted(normalize_filter($result), "provisioner [{$token}]");
        }

        $named = self::tryNamedFilter($token);
        if ($named !== null) {
            return self::ensureFilterContracted($named, "named filter [{$token}]");
        }

        $provisioner = FBrain::recallProvisioner('_'.$token);
        if ($provisioner !== null) {
            $result = ActionArmory::launch(
                $provisioner,
                InvocationContext::gen(dna: MagicDNA::Provisioner),
            );
            return self::ensureFilterContracted(normalize_filter($result), "provisioner [{$token}]");
        }

        if (TitanFilter::canBeSuperCallable($token, $contextClass)) {
            return self::ensureFilterContracted(CallableFilter::make($token), "callable filter [{$token}]");
        }

        throw new InvalidArgumentException(
            "Unknown leaf filter [{$token}] inside logical expression. "
            . "Allowed: registered no-arg filters, dot-methods (.method), "
            . "or complex specs enclosed in " . self::describeProtectedDelimiters() . "."
        );
    }

    /**
     * Human-readable description of the currently configured protected delimiters.
    */
    private static function describeProtectedDelimiters(): string
    {
        $parts = [];
        foreach (self::$logicalProtectedDelimiters as [$open, $close]) {
            $parts[] = $open . '…' . $close;
        }
        return implode(', ', $parts);
    }
}

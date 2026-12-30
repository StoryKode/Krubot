<?php
declare(strict_types=1);

namespace KrubiK\Filters\Core;

use Closure;
use LogicException;
use InvalidArgumentException;
use UnexpectedValueException;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Container\Container;

use KrubiK\Filters\Base\FilterAdaptor;

use function KrubiK\Filters\f_and;

/**
 * Deferred, branchable FILTER builder.
 * Laravel 12+ | PHP 8.2+ Pipeline opt-in
 *
 * Closures edit the current filter; ready filters compose via f_and().
 * Native MagicFilter continuation is performed inside FP stages, never rebuilt here.
 * Public API is immutable (clone-on-write).
 *
 * onto(...): new builder
 * onto(..., ret: true) | run() | commit() | thenReturn(): final FilterAdaptor
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class FThrough
{
    /** @var list<Closure|FilterAdaptor> */
    private array $stages = [];

    private function __construct(private readonly FilterAdaptor $chain) {}

    public static function the(FilterAdaptor $chain) {
        return new self($chain);
    }

    /** @return self|FilterAdaptor ret absent/false keeps the builder chainable. */
    public function onto(mixed ...$gates): self|FilterAdaptor
    {
        [$stages, $ret] = self::normalizeGates($gates);
        $builder = $this->append($stages);
        return $ret === true ? $builder->compose() : $builder;
    }

    /** Always finalize; a valid ret: false is accepted but cannot change the type. */
    public function run(mixed ...$gates): FilterAdaptor
    {
        [$stages] = self::normalizeGates($gates);
        return $this->append($stages)->compose();
    }

    public function commit(mixed ...$gates): FilterAdaptor
    {
        return $this->run(...$gates);
    }

    public function thenReturn(mixed ...$gates): FilterAdaptor
    {
        return $this->run(...$gates);
    }

    public function pending(): int
    {
        return \count($this->stages);
    }

    /** Empty-buffer branch with the same base filter. */
    /** Return an empty-buffer branch with the SAME original base filter. */
    public function flush(): self
    {
        $copy = clone $this;
        $copy->stages = [];
        return $copy;
    }

    /**
     * Laravel interop only. Composition stays deferred until then/thenReturn.
     * This is a filter-composition pipeline, not a runtime value pipeline.
     */
    /**
     * Explicit Laravel interop. Composition stays deferred until then/thenReturn.
     * Each adapter advances $next exactly once, even for unary editor closures.
     * This is a filter-composition pipeline, NOT a runtime Result/value pipeline.
     */
    public function toPipeline(mixed ...$gates): Pipeline
    {
        if (! \class_exists(Pipeline::class) || ! \class_exists(Container::class)) {
            throw new LogicException('FThrough::toPipeline requires illuminate/pipeline + container.');
        }
        [$stages] = self::normalizeGates($gates);
        $builder = $this->append($stages);

        $pipes = [];
        foreach ($builder->stages as $stage) {
            $pipes[] = static function (FilterAdaptor $current, Closure $next) use ($stage): mixed {
                return $next(self::apply($current, $stage));
            };
        }

        return Container::getInstance()
            ->make(Pipeline::class)
            ->send($builder->chain)
            ->through($pipes);
    }

    // ── internals ────────────────────────────────────────────────────

    /** @param list<Closure|FilterAdaptor> $stages */
    private function append(array $stages): self
    {
        if ($stages === []) {
            return $this;
        }
        $copy = clone $this;
        foreach ($stages as $s) {
            $copy->stages[] = $s;
        }
        return $copy;
    }

    private function compose(): FilterAdaptor
    {
        $current = $this->chain;
        foreach ($this->stages as $stage) {
            $current = self::apply($current, $stage);
        }
        return $current;
    }

    private static function apply(FilterAdaptor $current, Closure|FilterAdaptor $stage): FilterAdaptor
    {
        // FP::Name() → Closure که MagicFilter را ادامه می‌دهد
        $out = $stage instanceof Closure ? $stage($current) : f_and($current, $stage);
        if (! $out instanceof FilterAdaptor) {
            throw new UnexpectedValueException(
                'FThrough stage must return FilterAdaptor; got ' . \get_debug_type($out)
            );
        }
        return $out;
    }

    /**
     * Validate the complete batch before any editor/factory is called.
     * Return flags: named > last positional > first positional; middle/nested
     * flags are invalid. Unknown named arguments and invalid named ret throw.
     *
     * @return array{0: list<Closure|FilterAdaptor>, 1: ?bool}
    */
    private static function normalizeGates(array $gates): array
    {
        $namedRet = null;
        if (\array_key_exists('ret', $gates)) {
            $namedRet = self::parseRet($gates['ret']);
            if ($namedRet === null) {
                throw new InvalidArgumentException('Named ret must be bool, int, finite float, or "1"/"0".');
            }
            unset($gates['ret']);
        }
        if (! \array_is_list($gates)) {
            throw new InvalidArgumentException('Only the named argument "ret" is supported.');
        }

        $flat = [];
        $firstRet = $lastRet = null;
        $lastIndex = \count($gates) - 1;

        foreach ($gates as $i => $item) {
            if ($item instanceof Closure || $item instanceof FilterAdaptor) {
                $flat[] = $item;
            } elseif (\is_array($item)) {
                self::flatten($item, $flat, 0);
            } else {
                $flag = self::parseRet($item);
                if ($flag === null || ($i !== 0 && $i !== $lastIndex)) {
                    throw new InvalidArgumentException(
                        'Gate must be Closure, FilterAdaptor, or array; ret flags only at boundaries.'
                    );
                }
                $i === 0 ? $firstRet = $flag : $lastRet = $flag;
            }
        }

        return [$flat, $namedRet ?? $lastRet ?? $firstRet];
    }

    /**
     * By-reference array flattening.
     * Prevents array_merge memory allocation and duplicate stack contexts.
     * 
     * Recursively flattens nested arrays of gates by reference directly into the target buffer.
     * Completely eliminates memory allocations from array_merge.
     *
     * @param array<mixed> $items
     * @param array<int, Closure|FilterAdaptor> $flat Passed by reference (&$flat)
    */
    private static function flatten(array $items, array &$flat, int $depth): void
    {
        if ($depth >= 128) {
            throw new InvalidArgumentException('Nested gates exceed 128-level limit.');
        }
        foreach ($items as $item) {
            if ($item instanceof Closure || $item instanceof FilterAdaptor) {
                $flat[] = $item;
            } elseif (\is_array($item)) {
                self::flatten($item, $flat, $depth + 1);
            } else {
                throw new InvalidArgumentException(
                    'Nested gate must be Closure, FilterAdaptor, or array; got '
                    . \get_debug_type($item)
                );
            }
        }
    }

    /**
     * Tri-State Evaluator (?bool).
     * Extracts and evaluates the zval type info in a single CPU cycle block.
     * Parses return flag in a single shot.
     * 
     * Returns `bool` if valid flag, or `null` if it's NOT a valid flag.
     * Eliminates double validation and Zend VM function call overhead.
     * 
     * Intentionally prefixed global funcs with "\", so we even skip php namespace resolution phase!
    */
    private static function parseRet(mixed $v): ?bool
    {
        if (\is_bool($v)) {
            return $v;
        }

        if (\is_int($v)) {
            // Legacy numeric rule retained: >= 1 means true; all other finite numbers false.
            return $v >= 1;
        }

        if (\is_float($v)) {
            // Must be finite (not NaN or INF)
            return \is_finite($v) ? $v >= 1.0 : null;
        }

        if (\is_string($v)) {
            if ($v === '1') return true;
            if ($v === '0') return false;
            return null;
        }

        return null;
    }
}

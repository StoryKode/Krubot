<?php
declare(strict_types=1);

namespace KrubiK\Filters;

use Closure;
use InvalidArgumentException;
use LogicException;
use UnexpectedValueException;

use KrubiK\Filters\Base\FilterAdaptor;

use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Filters\Core\{
    FBrain, MagicFilter
};

use KrubiK\Invocation\{
    ActionArmory, InvocationContext, Result
};

/**
 * FP — Deferred filter composition + explicit runtime stages.
 * PHP 8.2+ / Laravel 12+ / PHP 8.5 pipe |> FutureProof
 *
 * MagicFilter input  → native chain continuation (no f_and)
 * Other FilterAdaptor → f_and
 * Scalar/object value → Examiner/Mutator via FBrain + ActionArmory
 * Result::err         → short-circuit; injects are carried on Ok
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class FP
{
    private function __construct() {}

    // ── Primary surface ──────────────────────────────────────────────

    public static function __callStatic(string $name, array $args): Closure
    {
        return self::named($name, ...$args);
    }

    /** Default path for every FP::XXX(...). */
    /** Registry / facade name. Prefer this when a helper name collides. */
    public static function named(string $name, mixed ...$args): Closure
    {
        self::assertName($name);

        return self::stage(static function (mixed $input) use ($name, $args): mixed {
            // ★ مسیر طلایی: ادامهٔ بومی MagicFilter
            if ($input instanceof MagicFilter) {
                return self::asFilter($input->{$name}(...$args), "MagicFilter::{$name}");
            }

            if ($input instanceof FilterAdaptor) {
                return self::combine($input, self::resolveFilter($name, $args));
            }

            // value-mode
            $handler = FBrain::recallExaminer($name);
            $dna = MagicDNA::Examination;
            if ($handler === null) {
                $handler = FBrain::recallMutation($name);
                $dna = MagicDNA::Mutation;
            }
            if ($handler !== null) {
                return ActionArmory::launch(
                    $handler,
                    InvocationContext::gen(
                        dna: $dna,
                        value: $input,
                        initialValue: $input,
                        update: $input,              // ← NEW — این چیزی است که به $v تزریق می‌شود
                        primaryValue: true,
                    ),
                    $args,
                );
            }

            $resolved = F::{$name}(...$args);
            return $resolved instanceof FilterAdaptor
                ? $resolved($input, [])
                : $resolved;
        });
    }

    /** @param array<int|string, mixed> $args */
    public static function registered(string $name, array $args, bool $examiner): Closure
    {
        self::assertName($name);
        return self::stage(static function (mixed $input) use ($name, $args, $examiner): mixed {
            $handler = $examiner
                ? FBrain::recallExaminer($name)
                : FBrain::recallMutation($name);
            if ($handler === null) {
                throw new LogicException(
                    'Unregistered ' . ($examiner ? 'examiner' : 'mutator') . " [{$name}]."
                );
            }

            if ($input instanceof FilterAdaptor) {
                $native = $input instanceof MagicFilter ? $input : MagicFilter::forge();
    
                // ★ API صریح، نه __call — تا روی ریشهٔ خالی هم کار کند.
                $filter = $examiner
                    ? $native->examiner($name, ...$args)
                    : $native->mutator($name, ...$args);
    
                return $input instanceof MagicFilter
                    ? self::asFilter($filter, "registered {$name}")
                    : self::combine($input, self::asFilter($filter, "registered {$name}"));
            }

            if (false && false && $input instanceof FilterAdaptor) {

                $native = $input instanceof MagicFilter ? $input : MagicFilter::forge();

                $filter = $examiner
                ?
                    $native->{$name}(...$args)   // terminate via __call
                    // $native->examiner($name, ...$args)
                :
                    $native->transmute($name, ...$args);

                return $input instanceof MagicFilter
                    ? self::asFilter($filter, "registered {$name}")
                    : self::combine($input, self::asFilter($filter, "registered {$name}"));
            }

            return ActionArmory::launch(
                $handler,
                InvocationContext::gen(
                    dna: $examiner ? MagicDNA::Examination : MagicDNA::Mutation,
                    value: $input,
                    initialValue: $input,
                    update: $input,              // ← NEW — این چیزی است که به $v تزریق می‌شود
                    primaryValue: true,
                ),
                $args,
            );
        });
    }

    /** Result lifting and Laravel continuation belong here, not in MagicFilter. */
    private static function stage(Closure $operation): Closure
    {
        return static function (mixed $input, ?Closure $next = null) use ($operation): mixed {
            if ($input instanceof Result) {
                if (! $input->isOk) {
                    return $input;
                }
                $out = self::carry($input, $operation($input->value));
            } else {
                $out = $operation($input);
            }
            if ($out instanceof Result && ! $out->isOk) {
                return $out;
            }
            return $next === null ? $out : $next($out);
        };
    }

    private static function carry(Result $prev, mixed $out): Result
    {
        if ($out instanceof Result) {
            if ($prev->injects === []) {
                return $out;
            }

            // Later stages override earlier injection keys, including on Err.
            $injects = \array_replace($prev->injects, $out->injects);
            return $out->isOk
                ? Result::ok($out->value, injects: $injects)
                : Result::err($out->error, injects: $injects);

        }
        return $out === $prev->value
            ? $prev
            : Result::ok($out, injects: $prev->injects);
    }

    /** Force registered Examiner dispatch, including when names collide with helpers. */
    /** Explicit Examiner only (name collision / force). */
    public static function examine(string $name, mixed ...$args): Closure
    {
        return self::registered($name, $args, examiner: true);
    }

    /** Force registered Mutator dispatch; filter inputs keep native segment semantics. */
    /** Explicit Mutator only (name collision / force). */
    public static function transmute(string $name, mixed ...$args): Closure
    {
        return self::registered($name, $args, examiner: false);
    }

    /** Explicit facade delegation, without native continuation or registry dispatch. */
    public static function delegate(
        string $name,
        array $args = [],
        bool $evaluateValues = true,
        bool $strict = false,
    ): Closure {
        self::assertName($name);
        return self::stage(static function (mixed $input) use ($name, $args, $evaluateValues, $strict): mixed {
            if ($input instanceof FilterAdaptor) {
                return self::combine($input, self::asFilter(F::{$name}(...$args), "F::{$name}"));
            }
            if ($strict) {
                throw new InvalidArgumentException('FP::delegate requires FilterAdaptor in strict mode.');
            }
            if (! $evaluateValues) {
                return $input;
            }
            $resolved = F::{$name}(...$args);
            return $resolved instanceof FilterAdaptor ? $resolved($input, []) : $resolved;
        });
    }

    /**
     * FP::gate($ready) — ساخت stage از FilterAdaptor یا Closure آماده
     * Ready filter or zero-arg factory in filter-mode;
     * invoke / map in value-mode.
     */
    /**
     * Ready filter: compose in filter-mode; invoke in value-mode.
     * Legacy Closure form: zero-argument factory in filter-mode, mapper in value-mode.
     * Prefer factory(), via(), or map() when the role should be unambiguous.
     */
    public static function gate(FilterAdaptor|Closure $ready, array $context = []): Closure
    {
        return self::stage(static function (mixed $input) use ($ready, $context): mixed {
            if ($input instanceof FilterAdaptor) {
                $filter = $ready instanceof FilterAdaptor ? $ready : $ready();
                return self::combine($input, self::asFilter($filter, 'FP::gate'));
            }
            return $ready instanceof FilterAdaptor
                ? $ready($input, $context)
                : $ready($input);
        });
    }

    /** Lazy filter factory only (never a value mapper). */
    public static function factory(Closure $factory, mixed ...$args): Closure
    {
        return self::stage(static function (mixed $input) use ($factory, $args): FilterAdaptor {
            if (! $input instanceof FilterAdaptor) {
                throw new LogicException('FP::factory requires FilterAdaptor input.');
            }
            return self::combine($input, self::asFilter($factory(...$args), 'FP::factory'));
        });
    }

    /** Explicit chain editor. The callback receives and must return a filter. */
    public static function via(Closure $editor): Closure
    {
        return self::stage(static function (mixed $input) use ($editor): FilterAdaptor {
            return self::asFilter(
                $editor(self::asFilter($input, 'FP::via input')),
                'FP::via output'
            );
        });
    }

    /** Runtime-only transform; accidental eager evaluation of a filter is rejected. */
    public static function map(Closure $mapper): Closure
    {
        return self::stage(static function (mixed $value) use ($mapper): mixed {
            self::valueOnly($value, 'map');
            return $mapper($value);
        });
    }

    /** Runtime-only observer; payload preserved (Err from observer wins). */
    /** Runtime-only observer; the original payload is preserved. */
    public static function tap(Closure $observer): Closure
    {
        return self::stage(static function (mixed $value) use ($observer): mixed {
            self::valueOnly($value, 'tap');
            $seen = $observer($value);
            return ($seen instanceof Result && ! $seen->isOk) ? $seen : $value;
        });
    }

    /**
     * Runtime-only value-preserving guard.
     *
     * Runtime-only, value-preserving guard. Predicate contract: bool|array|Result.
     * Non-empty array is an injection bag; an Ok Result retains its injection bag.
     *
     * Predicate: bool | array (inject bag) | Result.
    */
    public static function guard(
        FilterAdaptor|Closure $predicate,
        mixed $error = false,
        array $context = [],
    ): Closure {
        return self::stage(static function (mixed $value) use ($predicate, $error, $context): mixed {
            self::valueOnly($value, 'guard');
            $verdict = $predicate instanceof FilterAdaptor
                ? $predicate($value, $context)
                : $predicate($value);

            if ($verdict instanceof Result) {
                return $verdict->isOk
                    ? Result::ok($value, injects: $verdict->injects)
                    : Result::err($error, injects: $verdict->injects);
            }
            if (\is_array($verdict)) {
                return $verdict !== []
                    ? Result::ok($value, injects: $verdict)
                    : Result::err($error);
            }
            if (! \is_bool($verdict)) {
                throw new UnexpectedValueException('FP::guard predicate must return bool, array, or Result.');
            }
            return $verdict ? $value : Result::err($error);
        });
    }

    /** Sequential application with real Err short-circuit. */
    /** Sequential runner with real Err short-circuiting; false/null remain data. */
    public static function run(mixed $input, Closure ...$stages): mixed
    {
        foreach ($stages as $stage) {
            if ($input instanceof Result && ! $input->isOk) {
                break;
            }
            $wasFilter = $input instanceof FilterAdaptor;
            $input = $stage($input);
            if ($wasFilter) {
                self::asFilter($input, 'FP::run stage');
            }
        }
        return $input;
    }

    /**
     * Compile middleware once (stages call $next).
     * Destination runs only at the end; Err short-circuits.
     *
     * @param  iterable<Closure>  $stages
     */
    /**
     * Compile continuation middleware once, reuse it without rebuilding the tails.
     * Stages must call $next to advance (all ordinary FP stages do). A raw unary
     * editor belongs in via(); unlike run(), this API honours middleware unwind.
     * The optional external Laravel continuation is called only at the destination.
     *
     * @param iterable<Closure> $stages
     */
    public static function through(iterable $stages, ?Closure $destination = null): Closure
    {
        $list = [];
        foreach ($stages as $stage) {
            if (! $stage instanceof Closure) {
                throw new InvalidArgumentException('FP::through expects Closure stages.');
            }
            $list[] = $stage;
        }
        $destination ??= static fn (mixed $in): mixed => $in;

        $next = static function (mixed $input, ?Closure $after = null) use ($destination): mixed {
            if ($input instanceof Result && ! $input->isOk) {
                return $input;
            }
            $out = $destination($input);
            return ($after === null || ($out instanceof Result && ! $out->isOk))
                ? $out
                : $after($out);
        };

        for ($i = \count($list) - 1; $i >= 0; --$i) {
            $stage = $list[$i];
            $tail  = $next;
            $next  = static function (mixed $input, ?Closure $after = null) use ($stage, $tail): mixed {
                if ($input instanceof Result && ! $input->isOk) {
                    return $input;
                }
                $cont = $after === null
                    ? $tail
                    : static fn (mixed $out): mixed => $tail($out, $after);
                return $stage($input, $cont);
            };
        }
        return $next;
    }

    /** Explicit successful-payload extraction; Err stays terminal, injects are dropped. */
    public static function unwrap(): Closure
    {
        return self::values(static fn (mixed $v): mixed => $v);
    }

    /** Raw-value boundary. Unlike ordinary stages this deliberately drops Ok metadata. */
    public static function values(Closure $operation): Closure
    {
        return static function (mixed $input, ?Closure $next = null) use ($operation): mixed {
            if ($input instanceof Result) {
                if (! $input->isOk) {
                    return $input;
                }
                $input = $input->value;
            }
            $out = $operation($input);
            if ($out instanceof Result) {
                if (! $out->isOk) {
                    return $out;
                }
                $out = $out->value;
            }
            return $next === null ? $out : $next($out);
        };
    }

    public static function box(): Closure
    {
        return self::stage(static fn (mixed $v): Result => Result::ok($v));
    }

    public static function identity(): Closure
    {
        return self::stage(static fn (mixed $v): mixed => $v);
    }

    /** Explicitly lossy adapter. Err -> false; Ok -> payload; injects are discarded. */
    /** Lossy bridge to legacy bool world (Err → false, injects dropped). */
    public static function legacy(Closure $stage): Closure
    {
        return static function (mixed $input, ?Closure $next = null) use ($stage): mixed {
            if ($input instanceof Result) {
                if (! $input->isOk) {
                    return false;
                }
                $input = $input->value;
            }
            $out = $stage($input);
            if ($out instanceof Result) {
                $out = $out->isOk ? $out->value : false;
            }
            return $next === null ? $out : $next($out);
        };
    }

    // ── Internals ────────────────────────────────────────────────────

    private static function resolveFilter(string $name, array $args): FilterAdaptor
    {
        // F::__callStatic handles provisioners/sources, NOT registered mutators/examiners.
        // API صریح examiner()/mutator() روی ریشهٔ خالی مجاز است؛
        // مسیر magic __call عمداً guard دارد و اینجا نباید از آن عبور کنیم.
        //
        // F::__callStatic handles provisioners/sources, NOT registered mutators/examiners.
        if (FBrain::hasExaminer($name)) {
            return self::asFilter(
                MagicFilter::forge()->examiner($name, ...$args),
                "examiner [{$name}]",
            );
        }
        if (FBrain::hasMutation($name)) {
            return self::asFilter(
                MagicFilter::forge()->mutator($name, ...$args),
                "mutator [{$name}]",
            );
        }
        return self::asFilter(F::{$name}(...$args), "F::{$name}");
    }

    private static function combine(FilterAdaptor $left, FilterAdaptor $right): FilterAdaptor
    {
        return self::asFilter(f_and($left, $right), 'f_and');
    }

    private static function asFilter(mixed $candidate, string $source): FilterAdaptor
    {
        if (! $candidate instanceof FilterAdaptor) {
            throw new UnexpectedValueException(
                $source . ' must return FilterAdaptor; got ' . \get_debug_type($candidate)
            );
        }
        return $candidate;
    }

    private static function valueOnly(mixed $value, string $op): void
    {
        if ($value instanceof FilterAdaptor) {
            throw new LogicException(
                "FP::{$op} is runtime-only; use named()/via()/gate() to compose filters."
            );
        }
    }

    private static function assertName(string $name): void
    {
        if (\trim($name) === '') {
            throw new InvalidArgumentException('FP operation name cannot be empty.');
        }
    }
}

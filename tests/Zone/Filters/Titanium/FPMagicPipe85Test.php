<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\{
    Test, Group
};
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use ReflectionClass;
use KrubiK\Filters\FP;
use KrubiK\Filters\Core\FBrain;
use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\Result;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  🐉  FP × PHP 8.5  |>
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 *  F# multi-line pipe chains with Elixir continuation style:
 *
 *      $result = '  Hello  '
 *          |> trim(...)
 *          |> $lower
 *          |> FP::uppeRx85()
 *          |> $bang;
 *
 *  · Source expression opens the chain.
 *  · Every continuation anchors on |> — one stage per line.
 *  · Greppable, diff-friendly, review-friendly.
 *
 *  ▸ +33 tests · all use the PHP Pipe operator.
 *  ▸ Requires PHP 8.5+   (for the native |> operator)
 *  ▸ Ready for Laravel 12+
*/
#[Group('php85')]
#[Group('KIllusionist')]
final class FPMagicPipe85Test extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $cortex = JackPoint::F();

        $cortex->examine(
            'isString85',
            fn($v) => is_string($v),
            replace: false,
            pure: true,
        );
        $cortex->examine(
            'isEmail85',
            fn($v) => is_string($v) && $v[0] !== '#' && filter_var($v, FILTER_VALIDATE_EMAIL) !== false,
            replace: false,
            pure: true,
        );
        $cortex->mutator(
            'uppeRx85',
            fn(string $v) => strtoupper($v),
            replace: false,
            pure: true,
        );
        $cortex->mutator(
            'trimSharp85',
            fn(string $v) => '#' . trim($v),
            replace: false,
            pure: true,
        );
    }

    // ═══════════════════════════════════════════════════════════════
    // §1 — MAP · single-stage · chain · slug · inline · result-aware
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function map_single_stage(): void
    {
        $upper = FP::map(fn($v) => strtoupper($v));

        $result = 'hello'
            |> $upper;

        self::assertSame('HELLO', $result);
    }

    #[Test]
    public function map_chain_of_three(): void
    {
        $trim  = FP::map(fn($v) => trim($v));
        $lower = FP::map(fn($v) => strtolower($v));
        $bang  = FP::map(fn($v) => $v . '!');

        $result = '  HELLO  '
            |> $trim
            |> $lower
            |> $bang;

        self::assertSame('hello!', $result);
    }

    #[Test]
    public function map_slugify_title(): void
    {
        $trim    = FP::map(fn($v) => trim($v));
        $lower   = FP::map(fn($v) => strtolower($v));
        $slugify = FP::map(fn($v) => preg_replace('/[^a-z0-9]+/', '-', $v));
        $untrim  = FP::map(fn($v) => trim($v, '-'));

        $slug = '  Hello World!  '
            |> $trim
            |> $lower
            |> $slugify
            |> $untrim;

        self::assertSame('hello-world', $slug);
    }

    #[Test]
    public function map_inline_closure(): void
    {
        $result = 5 |> (fn($v) => $v + 1);

        self::assertSame(6, $result);
    }

    #[Test]
    public function map_preserves_injects_on_ok_result(): void
    {
        $upper = FP::map(fn($v) => strtoupper($v));

        $result = Result::ok('hello', injects: ['src' => 'test'])
            |> $upper;

        self::assertInstanceOf(Result::class, $result);
        self::assertSame('HELLO', $result->value);
        self::assertSame(['src' => 'test'], $result->injects);
    }

    #[Test]
    public function map_preserves_type_of_operation(): void
    {
        $double = FP::map(fn($v) => array_map(fn($x) => $x * 2, $v));
        $sum    = FP::map(fn($v) => array_sum($v));

        $result = [3, 1, 2]
            |> $double
            |> $sum;

        self::assertSame(12, $result);
    }

    // ═══════════════════════════════════════════════════════════════
    // §2 — GUARD · pass · err · short-circuit · arrays · Result
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function guard_passes_value(): void
    {
        $guard = FP::guard(fn($v) => $v === 'hello', error: 'nope');

        $result = 'hello'
            |> $guard;

        self::assertSame('hello', $result);
    }

    #[Test]
    public function guard_returns_err(): void
    {
        $guard = FP::guard(fn($v) => $v === 'hello', error: 'nope');

        $result = 'world'
            |> $guard;

        self::assertInstanceOf(Result::class, $result);
        self::assertFalse($result->isOk);
        self::assertSame('nope', $result->error);
    }

    #[Test]
    public function guard_short_circuits_downstream(): void
    {
        $ran = false;

        $guard = FP::guard(fn($v) => false, error: 'stop');
        $map   = FP::map(function($v) use (&$ran) {
            $ran = true;
            return $v;
        });

        $result = 'hello'
            |> $guard
            |> $map;

        self::assertFalse($result->isOk);
        self::assertSame('stop', $result->error);
        self::assertFalse($ran);
    }

    #[Test]
    public function guard_array_injects_ok(): void
    {
        $guard = FP::guard(fn($v) => ['marker' => 'ok']);

        $result = 'hello'
            |> $guard;

        self::assertTrue($result->isOk);
        self::assertSame(['marker' => 'ok'], $result->injects);
    }

    #[Test]
    public function guard_empty_array_err(): void
    {
        $guard = FP::guard(fn($v) => [], error: 'empty');

        $result = 'hello'
            |> $guard;

        self::assertFalse($result->isOk);
        self::assertSame('empty', $result->error);
    }

    #[Test]
    public function guard_result_predicate(): void
    {
        $guard = FP::guard(fn($v) => Result::ok($v, injects: ['a' => 1]));

        $result = 'hello'
            |> $guard;

        self::assertTrue($result->isOk);
        self::assertSame(['a' => 1], $result->injects);
    }

    // ═══════════════════════════════════════════════════════════════
    // §3 — EXAMINE · TRANSMUTE · registry-driven dispatch
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function examine_registered(): void
    {
        $passed = 'hello'
            |> FP::isString85();

        self::assertTrue((bool) $passed);
    }

    #[Test]
    public function examine_fails_wrong_type(): void
    {
        $passed = 411
            |> FP::isString85();

        self::assertFalse((bool) $passed);
    }

    #[Test]
    public function examine_validates_email_in_pipeline(): void
    {
        $valid = 'user@example.com'
            |> trim(...)
            |> FP::isEmail85();

        $invalid = 'not-an-email'
            |> trim(...)
            |> FP::isEmail85();

        $oldValid = 'admin@example.com'
            |> FP::trimSharp85()            // Prepends a '#' so it's not a valid email anymore
            |> FP::isEmail85();

        self::assertTrue((bool) $valid);
        self::assertFalse((bool) $invalid);
        self::assertFalse((bool) $oldValid);
    }

    #[Test]
    public function transmute_registered(): void
    {
        $result = 'world'
            |> FP::uppeRx85();

        self::assertSame('WORLD', $result);
    }

    #[Test]
    public function transmute_trim_then_upper(): void
    {
        $result = '  hello  '
            |> FP::trimSharp85()
            |> FP::uppeRx85();

        self::assertSame('#HELLO', $result);
    }

    #[Test]
    public function named_auto_dispatch(): void
    {
        $result = 'hi'
            |> FP::named('uppeRx85');

        self::assertSame('HI', $result);
    }

    // ═══════════════════════════════════════════════════════════════
    // §4 — THROUGH · precompiled pipelines & Result-aware tails
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function through_pipeline_reusable(): void
    {
        $pipeline = FP::through([
            FP::map(fn($v) => trim($v)),
            FP::map(fn($v) => strtoupper($v)),
        ]);

        $results = array_map(
            fn(string $s) => $s |> $pipeline,
            ['  a  ', '  b  ', '  c  '],
        );

        self::assertSame(['A', 'B', 'C'], $results);
    }

    #[Test]
    public function through_compiles_pipeline_once(): void
    {
        $pipeline = FP::through([
            FP::map(fn($v) => trim($v)),
            FP::map(fn($v) => strtolower($v)),
        ]);

        self::assertInstanceOf(\Closure::class, $pipeline);

        $result = '  HELLO  '
            |> $pipeline;

        self::assertSame('hello', $result);
    }

    #[Test]
    public function through_destination_wraps_result(): void
    {
        $pipeline = FP::through(
            [FP::map(fn($v) => trim($v))],
            destination: fn($v) => Result::ok($v, injects: ['done' => true]),
        );

        $result = '  hello  '
            |> $pipeline;

        self::assertTrue($result->isOk);
        self::assertSame('hello', $result->value);
        self::assertSame(['done' => true], $result->injects);
    }

    #[Test]
    public function through_short_circuits_in_pipe(): void
    {
        $ran = false;

        $pipeline = FP::through([
            FP::guard(fn($v) => false, error: 'blocked'),
            FP::map(function($v) use (&$ran) {
                $ran = true;
                return $v;
            }),
        ]);

        $result = 'hello'
            |> $pipeline;

        self::assertFalse($result->isOk);
        self::assertSame('blocked', $result->error);
        self::assertFalse($ran);
    }

    #[Test]
    public function through_batch_validate(): void
    {
        $pipeline = FP::through(
            [
                FP::map(fn($v) => trim($v)),
                FP::guard(fn($v) => $v !== '', error: 'empty'),
            ],
            destination: fn($v) => Result::ok($v),
        );

        $trimmed = '  hello  '
            |> $pipeline;
        $empty = ''
            |> $pipeline;
        $world = '  world  '
            |> $pipeline;

        self::assertSame('hello', $trimmed->value);
        self::assertSame('empty', $empty->error);
        self::assertSame('world', $world->value);
    }

    // ═══════════════════════════════════════════════════════════════
    // §5 — TAP · side-effect observation without flow interruption
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function tap_preserves_value(): void
    {
        $seen = null;
        $tap = FP::tap(function($v) use (&$seen) {
            $seen = $v;
        });

        $result = 'hello'
            |> $tap;

        self::assertSame('hello', $result);
        self::assertSame('hello', $seen);
    }

    #[Test]
    public function tap_in_middle_of_pipe(): void
    {
        $log = [];
        $tap = FP::tap(function($v) use (&$log) {
            $log[] = $v;
        });

        $result = '  hello  '
            |> FP::map(fn($v) => trim($v))
            |> $tap
            |> FP::map(fn($v) => strtoupper($v));

        self::assertSame('HELLO', $result);
        self::assertSame(['hello'], $log);
    }

    // ═══════════════════════════════════════════════════════════════
    // §6 — PATTERNS · realistic pipelines as living examples
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function pattern_email_validate(): void
    {
        $pipeline = FP::through(
            [
                FP::map(fn($v) => trim($v)),
                FP::map(fn($v) => strtolower($v)),
                FP::guard(
                    fn($v) => filter_var($v, FILTER_VALIDATE_EMAIL) !== false,
                    error: 'bad_email',
                ),
            ],
            destination: fn($v) => Result::ok($v),
        );

        $valid = '  Alice@Example.COM  '
            |> $pipeline;
        $invalid = 'not-an-email'
            |> $pipeline;

        self::assertSame('alice@example.com', $valid->value);
        self::assertSame('bad_email', $invalid->error);
    }

    #[Test]
    public function pattern_command_parser(): void
    {
        $pipeline = FP::through(
            [
                FP::map(fn($v) => trim($v)),
                FP::map(fn($v) => preg_replace('/\s+/', ' ', $v)),
                FP::guard(fn($v) => str_starts_with($v, '/'), error: 'not_command'),
                FP::map(fn($v) => substr($v, 1)),
                FP::map(fn($v) => explode(' ', $v)),
                FP::guard(fn($parts) => count($parts) >= 2, error: 'missing_target'),
                FP::map(fn($parts) => [
                    'cmd'    => $parts[0],
                    'target' => $parts[1],
                ]),
            ],
            destination: fn($v) => Result::ok($v),
        );

        $valid = '/ban @alice'
            |> $pipeline;
        $invalid = 'not a command'
            |> $pipeline;

        self::assertSame(
            ['cmd' => 'ban', 'target' => '@alice'],
            $valid->value,
        );
        self::assertSame('not_command', $invalid->error);
    }

    #[Test]
    public function pattern_numeric_pipeline(): void
    {
        $pipeline = FP::through(
            [
                FP::map(fn($v) => trim((string) $v)),
                FP::guard(fn($v) => is_numeric($v), error: 'not_numeric'),
                FP::map(fn($v) => (int) $v),
                FP::guard(fn($v) => $v > 0, error: 'not_positive'),
            ],
            destination: fn($v) => Result::ok($v),
        );

        $valid = '42'
            |> $pipeline;
        $nonNumeric = 'abc'
            |> $pipeline;
        $negative = '-5'
            |> $pipeline;

        self::assertSame(42, $valid->value);
        self::assertSame('not_numeric', $nonNumeric->error);
        self::assertSame('not_positive', $negative->error);
    }

    #[Test]
    public function pattern_guard_then_tap_combination(): void
    {
        $seen = [];

        $guard = FP::guard(fn($v) => $v === 'hello', error: 'not_hello');
        $tap   = FP::tap(function($v) use (&$seen) {
            $seen[] = $v;
        });

        $result = 'hello'
            |> $guard
            |> $tap;

        self::assertSame('hello', $result);
        self::assertSame(['hello'], $seen);
    }

    // ═══════════════════════════════════════════════════════════════
    // §7 — NATIVE FUNCTIONS · first-class callable in pipe
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function pipe_native_first_class_callable(): void
    {
        $result = 'hello'
            |> strtoupper(...);

        self::assertSame('HELLO', $result);
    }

    #[Test]
    public function pipe_native_chain(): void
    {
        $result = '  hello  '
            |> trim(...)
            |> strtoupper(...);

        self::assertSame('HELLO', $result);
    }

    #[Test]
    public function pipe_mixes_fp_and_native(): void
    {
        $trim = FP::map(fn($v) => trim($v));

        $result = '  hello  '
            |> $trim
            |> strtoupper(...);

        self::assertSame('HELLO', $result);
    }

    #[Test]
    public function native_pipe_equivalent_to_direct_call(): void
    {
        $stage = FP::map(fn($v) => strtoupper($v));

        $viaPipe   = 'hello'
            |> $stage;

        $viaDirect = $stage('hello');

        self::assertSame($viaPipe, $viaDirect);
    }

    // ═══════════════════════════════════════════════════════════════
    // §8 — INJECT CARRY · metadata survives Ok AND Err
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function injects_carry_through_ok(): void
    {
        $upper = FP::map(fn($v) => strtoupper($v));

        $result = Result::ok('hello', injects: ['a' => 1])
            |> $upper
            |> $upper;

        self::assertSame('HELLO', $result->value);
        self::assertSame(['a' => 1], $result->injects);
    }

    #[Test]
    public function injects_carry_through_err(): void
    {
        $guard = FP::guard(fn($v) => false, error: 'blocked');

        $result = Result::ok('hello', injects: ['tracking' => 'abc'])
            |> $guard;

        self::assertFalse($result->isOk);
        self::assertSame(['tracking' => 'abc'], $result->injects);
    }

    #[Test]
    public function injects_merge_on_ok_result(): void
    {
        $guard = FP::guard(fn($v) => ['b' => 2]);

        $result = Result::ok('hello', injects: ['a' => 1])
            |> $guard;

        self::assertTrue($result->isOk);
        self::assertSame(['a' => 1, 'b' => 2], $result->injects);
    }
}
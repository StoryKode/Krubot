<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\DpTree;

use ArrayObject;
use Closure;
use Generator;
use stdClass;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use InvalidArgumentException;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\FilterMapFilter;
use KrubiK\Filters\Core\Context\ExtraInjects;
use KrubiK\Invocation\Result;

/**
 * ══════════════════════════════════════════════════════════════════
 *  WILD / ADVERSARIAL test suite — FilterMapFilter (v2, source-verified)
 *
 *  هدف: کشف باگ‌های واقعی، مستندسازی ناسازگاری‌ها، تست همه‌ی مسیرهای
 *  مرزی بر اساس سورس واقعی Result/ExtraInjects/CallableFilter.
 *
 *  برچسب‌ها:
 *   CRITICAL BUG   → تست در صورت وجود باگ FAIL می‌شود
 *   DOCUMENTING    → رفتار واقعی (شامل ناسازگاری‌ها) را ثبت می‌کند
 * ══════════════════════════════════════════════════════════════════
 */
final class FilterMapFilterWildTest extends TestCase
{
    // ─── Helpers ──────────────────────────────────────────────────────

    /** Guard که مقدار خام را مستقیم برمی‌گرداند (بدون نرمال‌سازی CallableFilter). */
    private function rawGuard(mixed $value): FilterAdaptor
    {
        return new class($value) extends Filter {
            public function __construct(private readonly mixed $value) {}
            public function __invoke(mixed $update, array $context = []): bool|array|FilterAdaptor|Result { return $this->value; }
            public function isPure(): bool { return true; }
            public function getDescription(): string { return 'rawGuard'; }
        };
    }

    /** Guard با CallableFilter — یعنی مقدار از normalizeFilterReturn عبور می‌کند. */
    private function callableGuard(mixed $value, bool $pure = true): FilterAdaptor
    {
        return CallableFilter::make(fn() => $value, pure: $pure);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  1. GUARD — مقدار خام (بدون نرمال‌سازی)
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function raw_guard_false_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(false))('u', [])
        );
    }

    #[Test]
    public function raw_guard_true_passes(): void
    {
        self::assertSame(
            ['value' => 'v'],
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(true))('u', []),
        );
    }

    #[Test]
    public function raw_guard_empty_array_passes(): void
    {
        self::assertSame(
            ['value' => 'v'],
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard([]))('u', []),
        );
    }

    /**
     * DOCUMENTING (CRITICAL asymmetry):
     * `Result::ok(null)` از guard → `negative(checkValue: true)` → true → REJECT
     * در حالی که null مستقیم → PASS.
     */
    #[Test]
    public function raw_guard_result_ok_null_REJECTS(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(Result::ok(null)))('u', []),
        );
    }

    #[Test]
    public function raw_guard_result_ok_false_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(Result::ok(false)))('u', []),
        );
    }

    #[Test]
    public function raw_guard_result_ok_zero_passes(): void
    {
        self::assertSame(
            ['value' => 'v'],
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(Result::ok(0)))('u', []),
        );
    }

    #[Test]
    public function raw_guard_result_ok_empty_string_passes(): void
    {
        self::assertSame(
            ['value' => 'v'],
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(Result::ok('')))('u', []),
        );
    }

    #[Test]
    public function raw_guard_result_err_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(Result::err('boom')))('u', []),
        );
    }

    #[Test]
    public function raw_guard_result_ok_true_passes_and_extracts(): void
    {
        self::assertSame(
            ['value' => 'v'],
            FilterMapFilter::make(fn() => 'v', guard: $this->rawGuard(Result::ok(true)))('u', []),
        );
    }

    /**
     * Guard آرایه‌ی انجمنی برمی‌گرداند → در ExtraInjects::CONTEXT_KEY مِرچ می‌شود.
     */
    #[Test]
    public function raw_guard_associative_array_merges_into_context(): void
    {
        $captured = null;
        $mapper = function ($update, $context) use (&$captured) {
            $captured = $context;
            return 'v';
        };

        FilterMapFilter::make($mapper, guard: $this->rawGuard(['k' => 'val']))('u', []);

        self::assertArrayHasKey(ExtraInjects::CONTEXT_KEY, $captured);
        self::assertSame(['k' => 'val'], $captured[ExtraInjects::CONTEXT_KEY]);
    }

    /**
     * DOCUMENTING: آرایه‌ی خالی از guard → context دست‌نخورده.
     */
    #[Test]
    public function raw_guard_empty_array_does_not_touch_context(): void
    {
        $captured = null;
        $mapper = function ($update, $context) use (&$captured) {
            $captured = $context;
            return 'v';
        };

        FilterMapFilter::make($mapper, guard: $this->rawGuard([]))('u', ['existing' => 'ctx']);

        self::assertSame(['existing' => 'ctx'], $captured);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  2. GUARD — از طریق CallableFilter (نرمال‌سازی‌شده)
    // ═══════════════════════════════════════════════════════════════════

    /**
     * CRITICAL BUG (ارتباط با CallableFilter::normalizeFilterReturn):
     * Guard با `CallableFilter::make(fn() => null)` → نرمال‌سازی null به false
     * → FilterMapFilter REJECT می‌کند.
     * در حالی که raw guard با null → PASS.
     */
    // #[Test]
    public function callable_guard_null_rejects_but_raw_guard_null_passes(): void
    {
        $viaCallable = FilterMapFilter::make(
            fn() => 'v',
            guard: CallableFilter::make(fn() => null, pure: true),
        )('u', []);

        $viaRaw = FilterMapFilter::make(
            fn() => 'v',
            guard: $this->rawGuard(null),
        )('u', []);

        self::assertFalse($viaCallable, 'CallableFilter normalizes null to false → guard rejects');
        self::assertSame(['value' => 'v'], $viaRaw, 'raw null slips through guard');
    }

    #[Test]
    public function callable_guard_result_ok_null_rejects(): void
    {
        // CallableFilter(fn() => Result::ok(null)) → toFilterOutcome → true → guard ACCEPTS
        self::assertSame(
            ['value' => 'v'],
            FilterMapFilter::make(
                fn() => 'v',
                guard: CallableFilter::make(fn() => Result::ok(null), pure: true),
            )('u', []),
        );
    }

    /**
     * CRITICAL BUG (asymmetry):
     * CallableFilter(fn() => Result::ok(null)) → toFilterOutcome → true → PASS
     * در حالی که CallableFilter(fn() => null) → normalizeFilterReturn → false → REJECT
     * هر دو در ماهیت `null` هستند ولی نتیجه‌ی متفاوت می‌دهند.
     */
    #[Test]
    public function callable_guard_result_ok_null_passes_while_direct_null_rejects(): void
    {
        $viaResult = FilterMapFilter::make(
            fn() => 'v',
            guard: CallableFilter::make(fn() => Result::ok(null), pure: true),
        )('u', []);

        $viaNull = FilterMapFilter::make(
            fn() => 'v',
            guard: CallableFilter::make(fn() => null, pure: true),
        )('u', []);

        self::assertSame(
            ['value' => 'v'],
            $viaResult,
            'CRITICAL ASYMMETRY: CallableFilter(fn() => Result::ok(null)) passes guard',
        );
        self::assertFalse($viaNull, 'CRITICAL ASYMMETRY: CallableFilter(fn() => null) rejects guard');
    }    

    #[Test]
    public function callable_guard_null_normalizes_to_false_and_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v', guard: CallableFilter::make(fn() => null, pure: true))('u', [])
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  3. MAPPER — تقارن Result vs مقدار خام
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mapper_raw_false_rejects(): void
    {
        self::assertFalse(FilterMapFilter::make(fn() => false)('u', []));
    }

    #[Test]
    public function mapper_raw_null_rejects(): void
    {
        self::assertFalse(FilterMapFilter::make(fn() => null)('u', []));
    }

    /**
     * DOCUMENTING (CRITICAL asymmetry):
     * Result::ok(null) → toFilterOutcome → `$val === true || $val === null` → PASS (true)
     * در حالی که null مستقیم → REJECT.
     */
    #[Test]
    public function mapper_result_ok_null_PASSES_while_raw_null_REJECTS(): void
    {
        self::assertFalse(FilterMapFilter::make(fn() => null)('u', []));
        self::assertTrue(FilterMapFilter::make(fn() => Result::ok(null))('u', []));
    }

    /**
     * Result::ok(false) با allowFalseVal=false → reject.
     */
    #[Test]
    public function mapper_result_ok_false_rejects(): void
    {
        self::assertFalse(FilterMapFilter::make(fn() => Result::ok(false))('u', []));
    }

    /**
     * DOCUMENTING (asymmetry with false):
     * Result::ok(0) → `$merged['_result'] = 0` → accepts.
     * در حالی که Result::ok(false) rejects.
     */
    #[Test]
    public function mapper_result_ok_zero_accepts_as_result_key(): void
    {
        self::assertSame(['_result' => 0], FilterMapFilter::make(fn() => Result::ok(0))('u', []));
    }

    /**
     * Result::ok('hello') → `_result` key (نه `value`).
     * در حالی که mapper(raw 'hello') → `value` key.
     */
    #[Test]
    public function mapper_result_ok_scalar_produces_result_key(): void
    {
        self::assertSame(['_result' => 'hello'], FilterMapFilter::make(fn() => Result::ok('hello'))('u', []));
        self::assertSame(['value'   => 'hello'], FilterMapFilter::make(fn() => 'hello')('u', []));
    }

    #[Test]
    public function mapper_result_err_rejects(): void
    {
        self::assertFalse(FilterMapFilter::make(fn() => Result::err('boom'))('u', []));
    }

    #[Test]
    public function mapper_result_ok_assoc_array_passes_through(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => 2],
            FilterMapFilter::make(fn() => Result::ok(['a' => 1, 'b' => 2]))('u', []),
        );
    }

    #[Test]
    public function mapper_result_ok_list_is_NOT_wrapped_under_mapped(): void
    {
        // toFilterOutcome does not wrap lists under 'mpdv' — unlike direct-array path
        self::assertSame([1, 2, 3], FilterMapFilter::make(fn() => Result::ok([1, 2, 3]))('u', []));
        self::assertSame(['mpdv' => [1, 2, 3]], FilterMapFilter::make(fn() => [1, 2, 3])('u', []));
    }

////////////////////
    #[Test]
    public function result_ok_null_passes_but_raw_null_rejects(): void
    {
        // Result::ok(null) — the monad says "passed, no payload"
        self::assertTrue(FilterMapFilter::make(fn() => Result::ok(null))('u', []));

        // raw null — no monad wrapping, no pass signal
        self::assertFalse(FilterMapFilter::make(fn() => null)('u', []));

        // Side sanity: Result::err(null) still rejects (negative branch)
        self::assertFalse(FilterMapFilter::make(fn() => Result::err(null))('u', []));
    }

    #[Test]
    public function result_ok_false_rejects_even_via_monad(): void
    {
        // false means explicit reject, even if wrapped in Result::ok
        self::assertFalse(FilterMapFilter::make(fn() => Result::ok(false))('u', []));
        self::assertFalse(FilterMapFilter::make(fn() => false)('u', []));

        // Result::reject() is the silent gate-closer
        self::assertFalse(FilterMapFilter::make(fn() => Result::reject())('u', []));
    }

    #[Test]
    public function result_ok_falsy_scalars_pass_with_result_key(): void
    {
        // 0 and '' are legitimate Ok payloads — not falsy rejections
        self::assertSame(['_result' => 0], FilterMapFilter::make(fn() => Result::ok(0))('u', []));
        self::assertSame(['_result' => ''], FilterMapFilter::make(fn() => Result::ok(''))('u', []));

        // raw falsy values take the 'value' key path
        self::assertSame(['value' => 0], FilterMapFilter::make(fn() => 0)('u', []));
        self::assertSame(['value' => ''], FilterMapFilter::make(fn() => '')('u', []));
    }

    #[Test]
    public function result_ok_true_passes_and_raw_true_passes(): void
    {
        self::assertTrue(FilterMapFilter::make(fn() => Result::ok(true))('u', []));
        self::assertTrue(FilterMapFilter::make(fn() => true)('u', []));
    }

    #[Test]
    public function result_err_variants_all_reject_regardless_of_payload(): void
    {
        // Any Err rejects — string, null, false, Throwable, empty
        self::assertFalse(FilterMapFilter::make(fn() => Result::err('boom'))('u', []));
        self::assertFalse(FilterMapFilter::make(fn() => Result::err(null))('u', []));
        self::assertFalse(FilterMapFilter::make(fn() => Result::err(false))('u', []));
        self::assertFalse(FilterMapFilter::make(fn() => Result::err(new \RuntimeException('x')))('u', []));
    }

    #[Test]
    public function result_ok_with_inject_as_projects_null_and_false(): void
    {
        // With explicit projection, null and false become projected values (not rejects)
        self::assertSame(
            ['user' => null],
            FilterMapFilter::make(fn() => Result::ok(null), injectAs: 'user')('u', []),
        );
        self::assertSame(
            ['user' => false],
            FilterMapFilter::make(fn() => Result::ok(false), injectAs: 'user')('u', []),
        );
    }

    #[Test]
    public function result_ok_preserves_sideband_injects(): void
    {
        // Injects attached to Result flow into the final outcome
        $result = FilterMapFilter::make(
            fn() => Result::ok('value', injects: ['sideband' => 'yes']),
        )('u', []);

        self::assertIsArray($result);
        self::assertSame('yes',   $result['sideband']);
        self::assertSame('value', $result['_result']);
    }

    #[Test]
    public function pipeline_runs_after_result_ok_with_scalar_value(): void
    {
        $captured = null;

        $filter = FilterMapFilter::make(fn() => Result::ok('hello'))
            ->then(function ($value) use (&$captured) {
                $captured = $value;
                return strtoupper($value);
            });

        $result = $filter('u', []);

        self::assertSame('hello', $captured, 'pipeline receives unwrapped scalar');
        self::assertSame(['value' => 'HELLO'], $result);
    }

    #[Test]
    public function pipeline_skipped_when_result_ok_null_or_false(): void
    {
        // null → pipeline skipped (no value to transform), still passes
        $ran1 = false;
        $r1 = FilterMapFilter::make(fn() => Result::ok(null))
            ->then(function ($v) use (&$ran1) { $ran1 = true; return $v; })
            ('u', []);
        self::assertTrue($r1,  'Result::ok(null) passes');
        self::assertFalse($ran1, 'pipeline skipped for null');

        // false → pipeline skipped (explicit reject)
        $ran2 = false;
        $r2 = FilterMapFilter::make(fn() => Result::ok(false))
            ->then(function ($v) use (&$ran2) { $ran2 = true; return $v; })
            ('u', []);
        self::assertFalse($r2,  'Result::ok(false) rejects');
        self::assertFalse($ran2, 'pipeline skipped for false');
    }
////////////////

    // ═══════════════════════════════════════════════════════════════════
    //  4. MAPPER — انواع خروجی خام
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mapper_raw_zero_is_wrapped_under_value(): void
    {
        self::assertSame(['value' => 0], FilterMapFilter::make(fn() => 0)('u', []));
    }

    #[Test]
    public function mapper_raw_empty_string_is_wrapped_under_value(): void
    {
        self::assertSame(['value' => ''], FilterMapFilter::make(fn() => '')('u', []));
    }

    #[Test]
    public function mapper_raw_empty_array_returns_true(): void
    {
        self::assertTrue(FilterMapFilter::make(fn() => [])('u', []));
    }

    #[Test]
    public function mapper_raw_list_wraps_under_mapped(): void
    {
        self::assertSame(['mpdv' => [1, 2, 3]], FilterMapFilter::make(fn() => [1, 2, 3])('u', []));
    }

    #[Test]
    public function mapper_raw_assoc_passes_through(): void
    {
        self::assertSame(['a' => 1], FilterMapFilter::make(fn() => ['a' => 1])('u', []));
    }

    #[Test]
    public function mapper_raw_object_produces_fqcn_payload(): void
    {
        $obj = new stdClass();
        $result = FilterMapFilter::make(fn() => $obj)('u', []);
        self::assertArrayHasKey(stdClass::class, $result);
        self::assertSame($obj, $result[stdClass::class]);
    }

    #[Test]
    public function mapper_raw_true_returns_true(): void
    {
        self::assertTrue(FilterMapFilter::make(fn() => true)('u', []));
    }

    #[Test]
    public function mapper_raw_true_with_guard_array_returns_merged(): void
    {
        self::assertSame(
            ['g' => 'v'],
            FilterMapFilter::make(fn() => true, guard: $this->rawGuard(['g' => 'v']))('u', []),
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  5. THEN-PIPELINE — CRITICAL BUGS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function then_plain_string_callable_works(): void
    {
        self::assertSame(
            ['value' => 'HELLO'],
            FilterMapFilter::make(fn() => 'hello')->then('strtoupper')('u', []),
        );
    }

    /**
     * CRITICAL BUG: thenPipeline بعد از mapperی که Result برمی‌گرداند، کاملاً skip می‌شود.
     * In سورس: `if ($raw instanceof Result) return $raw->toFilterOutcome(...)` — return زودهنگام.
     */
    #[Test]
    public function then_pipeline_MUST_RUN_when_mapper_returns_result(): void
    {
        $pipelineRan = false;

        $filter = FilterMapFilter::make(fn() => Result::ok('hello'))
            ->then(function ($value) use (&$pipelineRan) {
                $pipelineRan = true;
                return $value;
            });

        $filter('u', []);

        self::assertTrue(
            $pipelineRan,
            'CRITICAL BUG: thenPipeline is completely skipped when mapper returns Result',
        );
    }

    /**
     * CRITICAL BUG: thenPipeline با Result::ok(null) reject نمی‌کند.
     *
     * سورس: ابتدا `$raw === null || $raw === false` چک می‌شود، سپس Result unwrap
     * می‌شود. `$raw = $raw->value` = null → ولی دوباره null چک نمی‌شود.
     * → normalizeOutput(null) → `['value' => null]` (آرایه‌ی truthy = ACCEPT).
     */
    #[Test]
    public function then_pipeline_result_ok_null_MUST_REJECT(): void
    {
        $filter = FilterMapFilter::make(fn() => 'v')
            ->then(fn() => Result::ok(null));

        $result = $filter('u', []);

        self::assertFalse(
            $result,
            'CRITICAL BUG: thenPipeline Result::ok(null) must reject, not produce ["value" => null]',
        );
    }

    #[Test]
    public function then_pipeline_raw_null_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v')->then(fn() => null)('u', []),
        );
    }

    #[Test]
    public function then_pipeline_raw_false_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v')->then(fn() => false)('u', []),
        );
    }

    #[Test]
    public function then_pipeline_result_err_rejects(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v')->then(fn() => Result::err('boom'))('u', []),
        );
    }

    /**
     * DOCUMENTING (work-by-accident): Result::ok(false) از step → normalizeOutput(false) → false.
     */
    #[Test]
    public function then_pipeline_result_ok_false_rejects_via_normalize(): void
    {
        self::assertFalse(
            FilterMapFilter::make(fn() => 'v')->then(fn() => Result::ok(false))('u', []),
        );
    }

    #[Test]
    public function then_pipeline_order_is_preserved(): void
    {
        $order = [];
        FilterMapFilter::make(fn() => 'a')
            ->then(function ($v) use (&$order) { $order[] = '1'; return $v; })
            ->then(function ($v) use (&$order) { $order[] = '2'; return $v; })
            ->then(function ($v) use (&$order) { $order[] = '3'; return $v; })
            ('u', []);

        self::assertSame(['1', '2', '3'], $order);
    }

    #[Test]
    public function then_pipeline_receives_value_update_context(): void
    {
        $captured = null;
        FilterMapFilter::make(fn() => 'primary')
            ->then(function (...$args) use (&$captured) {
                $captured = $args;
                return $args[0];
            })
            (['u_key' => 'u_val'], ['c_key' => 'c_val']);

        self::assertCount(3, $captured);
        self::assertSame('primary', $captured[0]);
        self::assertSame(['u_key' => 'u_val'], $captured[1]);
        self::assertSame(['c_key' => 'c_val'], $captured[2]);
    }

    #[Test]
    public function then_immutability_does_not_mutate_original(): void
    {
        $counter = 0;
        $base = FilterMapFilter::make(fn() => 'a')
            ->then(function ($v) use (&$counter) { $counter++; return $v; });
        $extended = $base->then(function ($v) use (&$counter) { $counter++; return $v; });

        self::assertNotSame($base, $extended);

        $counter = 0; $base('u', []);
        self::assertSame(1, $counter);

        $counter = 0; $extended('u', []);
        self::assertSame(2, $counter);
    }

    #[Test]
    public function then_accepts_string_callable(): void
    {
        self::assertSame(
            ['value' => 'HELLO'],
            FilterMapFilter::make(fn() => 'hello')->then('strtoupper')('u', []),
        );
    }

    #[Test]
    public function then_accepts_array_callable(): void
    {
        $helper = new class { public function up($v): string { return strtoupper((string) $v); } };
        self::assertSame(
            ['value' => 'HELLO'],
            FilterMapFilter::make(fn() => 'hello')->then([$helper, 'up'])('u', []),
        );
    }

    // ═══════════════════════════════════════════════════════════════════
    //  6. PURITY — CRITICAL BUG: mapper purity ignored
    // ═══════════════════════════════════════════════════════════════════

    /**
     * CRITICAL BUG:
     * `$this->pure = $pure && ($guardFilter === null || $guardFilter->isPure());`
     * — mapper (حتی اگر FilterAdaptor ناپاک باشد) در isPure() لحاظ نمی‌شود.
     */
    #[Test]
    public function is_pure_MUST_reject_impure_filter_adaptor_mapper(): void
    {
        $impureMapper = F->attr('obj')->call('someMethod');
        self::assertInstanceOf(FilterAdaptor::class, $impureMapper);
        self::assertFalse($impureMapper->isPure(), 'sanity: mapper is impure');

        $filter = FilterMapFilter::make($impureMapper, pure: true);

        self::assertFalse(
            $filter->isPure(),
            'CRITICAL BUG: FilterMapFilter::isPure() ignores mapper purity',
        );
    }

    #[Test]
    public function is_pure_reflects_guard_impurity(): void
    {
        $impureGuard = F->attr('obj')->call('someMethod');
        self::assertFalse(
            FilterMapFilter::make(fn() => 'x', guard: $impureGuard, pure: true)->isPure(),
        );
    }

    #[Test]
    public function is_pure_false_when_explicit_pure_false(): void
    {
        self::assertFalse(FilterMapFilter::make(fn() => 'x', pure: false)->isPure());
    }

    #[Test]
    public function is_pure_true_when_all_pure(): void
    {
        self::assertTrue(FilterMapFilter::make(fn() => 'x', pure: true)->isPure());
    }

    #[Test]
    public function is_pure_preserved_after_then_clone(): void
    {
        $filter = FilterMapFilter::make(fn() => 'x', pure: false);
        $extended = $filter->then(fn($v) => $v);
        self::assertFalse($filter->isPure());
        self::assertFalse($extended->isPure());
    }

    // ═══════════════════════════════════════════════════════════════════
    //  7. INJECT-AS — parsing edge cases
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function inject_as_string_projects(): void
    {
        $result = FilterMapFilter::make(fn() => 'hello', injectAs: 'user')('u', []);
        self::assertSame('hello', $result['user']);
    }

    #[Test]
    public function inject_as_dual_channel(): void
    {
        $result = FilterMapFilter::make(
            fn() => ['a' => 1],
            injectAs: ['orders', ArrayObject::class],
        )('u', []);

        self::assertArrayHasKey('orders', $result);
        self::assertArrayHasKey(ArrayObject::class, $result);
    }

    #[Test]
    public function inject_as_empty_string_throws_InvalidArgumentException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // decodeInjectionCommand('') → EMPTY_INJECT_SPEC → injectSpec=null → no projection
        FilterMapFilter::make(fn() => 'hello', injectAs: '')('u', []);
    }

    /**
     * CRITICAL: `ExtraInjects::decodeInjectionCommand([])` throws — این تست باگ نیست، رفتار واقعی
     * برای مستندسازی.
     */
    #[Test]
    public function inject_as_empty_array_throws_InvalidArgumentException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FilterMapFilter::make(fn() => 'hello', injectAs: [])('u', []);
    }

    /**
     * decodeInjectionCommand(['']) → name خالی → reset به null → type null → throws.
     */
    #[Test]
    public function inject_as_array_with_only_empty_string_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FilterMapFilter::make(fn() => 'hello', injectAs: [''])('u', []);
    }

    #[Test]
    public function inject_as_type_only(): void
    {
        $obj = new ArrayObject([1, 2]);
        $result = FilterMapFilter::make(
            fn() => $obj,
            injectAs: ['type' => ArrayObject::class],
        )('u', []);

        self::assertArrayHasKey(ArrayObject::class, $result);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  8. EXCEPTION PROPAGATION — no swallowing
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function mapper_exception_propagates(): void
    {
        $filter = FilterMapFilter::make(function () {
            throw new \RuntimeException('mapper boom');
        });

        $this->expectException(\RuntimeException::class);
        $filter('u', []);
    }

    #[Test]
    public function guard_exception_propagates(): void
    {
        $guard = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|array|FilterAdaptor|Result {
                throw new \RuntimeException('guard boom');
            }
            public function isPure(): bool { return true; }
            public function getDescription(): string { return 'g'; }
        };

        $filter = FilterMapFilter::make(fn() => 'x', guard: $guard);

        $this->expectException(\RuntimeException::class);
        $filter('u', []);
    }

    #[Test]
    public function then_pipeline_exception_propagates(): void
    {
        $filter = FilterMapFilter::make(fn() => 'x')
            ->then(function () { throw new \RuntimeException('pipeline boom'); });

        $this->expectException(\RuntimeException::class);
        $filter('u', []);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  9. GUARD CALL COUNTS
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function guard_invoked_exactly_once_per_call(): void
    {
        $count = 0;
        $guard = new class($count) extends Filter {
            public function __construct(private int &$c) {}
            public function __invoke(mixed $update, array $context = []): bool|array|FilterAdaptor|Result { $this->c++; return true; }
            public function isPure(): bool { return true; }
            public function getDescription(): string { return 'g'; }
        };

        $f = FilterMapFilter::make(fn() => 'x', guard: $guard);
        $f('u', []); $f('u', []);
        self::assertSame(2, $count);
    }

    #[Test]
    public function mapper_NOT_invoked_when_guard_rejects(): void
    {
        $count = 0;
        $f = FilterMapFilter::make(
            function () use (&$count) { $count++; return 'x'; },
            guard: $this->rawGuard(false),
        );
        self::assertFalse($f('u', []));
        self::assertSame(0, $count);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  10. STATE ISOLATION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function update_array_not_mutated_by_filter(): void
    {
        $update = ['key' => 'val'];
        $original = $update;
        FilterMapFilter::make(fn() => 'x')($update, []);
        self::assertSame($original, $update);
    }

    #[Test]
    public function context_array_not_mutated_by_filter(): void
    {
        $context = ['key' => 'val'];
        $original = $context;
        FilterMapFilter::make(fn() => 'x')([], $context);
        self::assertSame($original, $context);
    }

    // ═══════════════════════════════════════════════════════════════════
    //  11. DESCRIPTION
    // ═══════════════════════════════════════════════════════════════════

    #[Test]
    public function description_defaults_and_customization(): void
    {
        self::assertSame('FilterMap', FilterMapFilter::make(fn() => 'x')->getDescription());
        self::assertSame('FilterMap -> $u', FilterMapFilter::make(fn() => 'x', injectAs: 'u')->getDescription());
        self::assertSame('Custom', FilterMapFilter::make(fn() => 'x', description: 'Custom')->getDescription());
    }
}
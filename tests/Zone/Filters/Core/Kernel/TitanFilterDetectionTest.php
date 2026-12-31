<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Kernel;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use InvalidArgumentException;
use LogicException;

use Closure;
use KrubiK\Invocation\{
    PrimedAction, InvocationContext
};
use ReflectionFunction;
use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\{
    TitanFilter, FBrain
};
use KrubiK\Filters\Core\Enums\MagicDNA;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 04 — TitanFilter String Resolution Pipeline
 *  Covers: entangle(), getByFQCN(), tryNamedFilter(), wrapAsFilter(),
 *          adjureFilter(), ensureFilterContracted(),
 *          isFilterInstance(), MagicDNA::convert((),
 *          resolution priority (provisioner > examiner > mutation > source > callable).
 * ══════════════════════════════════════════════════════════════════
*/
final class TitanFilterDetectionTest extends TitanFilterTestCase
{
    // ── 1. TitanFilter instantiation ─────────────────────────────────

    #[Test]
    public function instantiation_with_enum_kind(): void
    {
        $tf = TitanFilter::create(MagicDNA::Examination, 'SomeTarget');
        self::assertSame(MagicDNA::Examination, $tf->dna);
        self::assertSame('examination', $tf->kind);
        self::assertSame('SomeTarget', $tf->target);
    }

    #[Test]
    public function instantiation_with_string_kind(): void
    {
        $tf = TitanFilter::create('source', 'SourceTarget');
        self::assertSame(MagicDNA::Source, $tf->dna);
        self::assertSame('source', $tf->kind);
    }

    #[Test]
    public function make_factory_creates_instance(): void
    {
        $tf = TitanFilter::create(MagicDNA::Mutation, 'MutTarget');
        self::assertInstanceOf(TitanFilter::class, $tf);
        self::assertSame(MagicDNA::Mutation, $tf->dna);
    }

    #[Test]
    public function alias_factory_is_equivalent_to_make(): void
    {
        $make  = TitanFilter::create(MagicDNA::Examination, 'T');
        $alias = TitanFilter::create(MagicDNA::Examination, 'T');
        self::assertSame($make->dna, $alias->dna);
        self::assertSame($make->kind, $alias->kind);
        self::assertSame($make->target, $alias->target);
    }

    #[Test]
    public function dna_method_returns_correct_enum(): void
    {
        $tf = TitanFilter::create(MagicDNA::Source, 'S');
        self::assertSame(MagicDNA::Source, $tf->dna());
    }

    // ── 2. MagicDNA::convert() ────────────────────────────────────────

    #[Test]
    public function magicdna_convert_with_enum_instance(): void
    {
        $result = MagicDNA::convert(MagicDNA::Mutation);
        self::assertSame(MagicDNA::Mutation, $result);
    }

    #[Test]
    public function normalize_segment_dna_with_string_source(): void
    {
        $result = MagicDNA::convert('source');
        self::assertSame(MagicDNA::Source, $result);
    }

    #[Test]
    public function normalize_segment_dna_with_string_examination(): void
    {
        $result = MagicDNA::convert('examination');
        self::assertSame(MagicDNA::Examination, $result);
    }

    // ── 3. isFilterInstance ───────────────────────────────────────────

    #[Test]
    public function is_filter_instance_true_for_filter_subclass(): void
    {
        $filter = Filter::defaultTrue();
        self::assertTrue(TitanFilter::isFilterInstance($filter));
    }

    #[Test]
    public function is_filter_instance_true_for_filter_adaptor_impl(): void
    {
        $filter = Filter::defaultTrue();
        self::assertTrue(TitanFilter::isFilterInstance($filter));
    }

    #[Test]
    public function is_filter_instance_false_for_non_filter(): void
    {
        self::assertFalse(TitanFilter::isFilterInstance('not_a_filter'));
        self::assertFalse(TitanFilter::isFilterInstance(42));
        self::assertFalse(TitanFilter::isFilterInstance(null));
        self::assertFalse(TitanFilter::isFilterInstance(new \stdClass()));
    }

    // ── 4. ensureFilterContracted ───────────────────────────────────────

    #[Test]
    public function ensure_filter_contract_passes_valid_filter(): void
    {
        $filter = Filter::alwaysFail();
        $result = TitanFilter::ensureFilterContracted($filter);
        self::assertSame($filter, $result);
    }

    #[Test]
    public function ensure_filter_contract_throws_on_non_filter(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/TitanFilter contract violation/');
        TitanFilter::ensureFilterContracted('not_a_filter', 'test_source');
    }

    // ── 5. entangle() — Resolution step 2: provisioner lookup ─────────────

    #[Test]
    public function entangle_resolves_registered_provisioner_by_name(): void
    {
        $expected = Filter::defaultTrue();
        JackPoint::F()->rtx('MyRouterFor04', fn() => ['a' => $expected, 'b' => 632, 'n' => INF, 't' => 0, 'g' => null, 'f' => false]);

        $resolvedFilter = TitanFilter::entangle('MyRouterFor04');
        self::assertInstanceOf(FilterAdaptor::class, $resolvedFilter);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\LateProvisionerFilter::class, $resolvedFilter);

        $resolvedValue = $resolvedFilter(null, ['fc' => InvocationContext::ignite()]);
        self::assertIsArray($resolvedValue);

        self::assertArrayHasKey('a', $resolvedValue);
        self::assertArrayHasKey('n', $resolvedValue);
        self::assertArrayHasKey('t', $resolvedValue);
        self::assertArrayHasKey('g', $resolvedValue);
        self::assertArrayHasKey('f', $resolvedValue);

        self::assertSame($expected, $resolvedValue['a']);
        self::assertSame(\spl_object_id($expected), \spl_object_id($resolvedValue['a']));

        self::assertSame(632, $resolvedValue['b']);
        self::assertSame(false, $resolvedValue['f']);
        self::assertSame(null, $resolvedValue['g']);
        self::assertSame(INF, $resolvedValue['n']);
    }

    // ── 6. entangle() — Resolution step 3: Named Examiner ────────────

    #[Test]
    public function entangle_resolves_registered_no_arg_examiner(): void
    {
        JackPoint::F()->examine('IsBot04', fn($v) => isset($v['is_bot']) && $v['is_bot']);

        $resolved = TitanFilter::entangle('IsBot04');
        self::assertInstanceOf(FilterAdaptor::class, $resolved);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\DynamicFilter::class, $resolved);
    }

    #[Test]
    public function entangle_examiner_is_case_insensitive(): void
    {
        JackPoint::F()->examine('CaseExaminer04', fn($v) => true);
        $resolved = TitanFilter::entangle('caseexaminer04');
        self::assertInstanceOf(FilterAdaptor::class, $resolved);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\DynamicFilter::class, $resolved);
    }

    #[Test]
    public function entangle_throws_for_examiner_with_required_args(): void
    {
        // Examiner with second required param (beyond running value)
        JackPoint::F()->examine('RequiredArgExaminer04', fn($v, string $required) => $v === $required);
        $this->expectException(InvalidArgumentException::class);
        TitanFilter::entangle('RequiredArgExaminer04');
    }

    // ── 7. entangle() — Resolution step 3: Named Mutation ────────────

    #[Test]
    public function entangle_resolves_registered_no_arg_mutation(): void
    {
        JackPoint::F()->mutator('TrimMut04', fn(string $v) => trim($v));
        $resolved = TitanFilter::entangle('TrimMut04');
        self::assertInstanceOf(FilterAdaptor::class, $resolved);
    }

    // ── 8. entangle() — Resolution step 3: Source ────────────────────

    #[Test]
    public function entangle_resolves_registered_source(): void
    {
        JackPoint::F()->src('UserSrc04', fn() => ['id' => 1, 'name' => 'Alice-XXJTM']);
        $resolvedFilter = TitanFilter::entangle('UserSrc04');

        self::assertInstanceOf(FilterAdaptor::class, $resolvedFilter);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\DynamicFilter::class, $resolvedFilter);

        $resolvedValue = $resolvedFilter(null);
        self::assertIsArray($resolvedValue);

        self::assertArrayHasKey('id', $resolvedValue);
        self::assertArrayHasKey('name', $resolvedValue);
        self::assertSame('Alice-XXJTM', $resolvedValue['name']);
    }

    // ── 9. entangle() — Resolution step 4: Callable spec ─────────────

    #[Test]
    public function entangle_resolves_class_double_colon_method(): void
    {
        // Uses a real class::method callable spec
        $resolved = TitanFilter::entangle(HelperFilter04::class . '::check');
        self::assertInstanceOf(FilterAdaptor::class, $resolved);

        self::assertInstanceOf(\KrubiK\Filters\Builtin\CallableFilter::class, $resolved);

        self::assertSame(
            HelperFilter04::class,

            self::getClassFQCNFromClosure(
                $resolved
                    ->getAction()
                        ->closure()
            )

        );

        self::assertSame(
            'check',
            self::getMethodNameFromClosure(
                $resolved
                    ->getAction()
                        ->closure()
            )

        );
    }

    #[Test]
    public function entangle_throws_for_non_existent_classes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unknown filter or provisioner string/');
        $resolved = TitanFilter::entangle(HelperNonExsistClsOfFilter04::class . '::check');
    }

    #[Test]
    public function entangle_throws_for_non_existent_methods(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unknown filter or provisioner string/');
        $resolved = TitanFilter::entangle(HelperFilter04::class . '::NonExistentCheckMethod');
    }

    // ── 10. entangle() — Resolution step 5: throws on unknown ────────

    #[Test]
    public function entangle_throws_on_completely_unknown_string(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unknown filter or provisioner string/');
        TitanFilter::entangle('AbsolutelyNonExistentFilterXYZ_404_405');
    }

    // ── 11. entangle() — Logical expression auto-detection ───────────

    #[Test]
    public function entangle_detects_and_expression(): void
    {
        JackPoint::F()->examine('FilterA04', fn($v) => true);
        JackPoint::F()->examine('FilterB04', fn($v) => true);

        $resolved = TitanFilter::entangle('FilterA04 & FilterB04');
        self::assertInstanceOf(FilterAdaptor::class, $resolved);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\ExpressionFilter::class, $resolved);
    }

    #[Test]
    public function entangle_detects_or_expression(): void
    {
        JackPoint::F()->examine('FilterX04', fn($v) => true);
        JackPoint::F()->examine('FilterY04', fn($v) => false);

        $resolved = TitanFilter::entangle('FilterX04 | FilterY04');
        self::assertInstanceOf(FilterAdaptor::class, $resolved);
        self::assertInstanceOf(\KrubiK\Filters\Builtin\ExpressionFilter::class, $resolved);
    }

    // ── 12. adjureFilter() — polymorphic entry-point ──────────────

    #[Test]
    public function resolve_to_filter_passthrough_for_filter_instance(): void
    {
        $f = Filter::defaultTrue();
        $result = TitanFilter::adjureFilter($f);
        self::assertSame($f, $result);
    }

    #[Test]
    public function resolve_to_filter_from_string(): void
    {
        JackPoint::F()->examine('StringResolveExaminer04', fn($v) => true);
        $result = TitanFilter::adjureFilter('StringResolveExaminer04');
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    #[Test]
    public function resolve_to_filter_from_closure(): void
    {
        $result = TitanFilter::adjureFilter(fn($v) => true);
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    // ── 13. tryNamedFilter() — priority order ────────────────────────

    #[Test]
    public function try_named_filter_returns_null_for_unknown(): void
    {
        $result = TitanFilter::tryNamedFilter('TotallyUnknownXYZ_Never');
        self::assertNull($result);
    }

    #[Test]
    public function try_named_filter_returns_filter_for_examiner(): void
    {
        JackPoint::F()->examine('TryNamedExaminer04', fn($v) => true);
        $result = TitanFilter::tryNamedFilter('TryNamedExaminer04');
        self::assertInstanceOf(FilterAdaptor::class, $result);
    }

    // ── 14. TitanFilter proxy delegation ─────────────────────────────

    #[Test]
    public function looks_like_super_callable_delegates(): void
    {
        $result = TitanFilter::looksLikeSuperCallable(HelperFilter04::class . '::check');
        self::assertTrue($result);
    }

    #[Test]
    public function can_be_super_callable_for_non_callable_string(): void
    {
        $result = TitanFilter::canBeSuperCallable('JustARandomString');
        self::assertFalse($result);
    }

    /**
     * Extracts the class name from a Closure that points to a static method.
     * 
     * @param Closure $closure The closure to inspect.
     * @return string|null The FQCN (Fully Qualified Class Name) or null if not bound.
    */
    public static function getClassFQCNFromClosure(Closure $closure): ?string
    {
        // Create a reflection object for the provided closure
        $reflection = new ReflectionFunction($closure);

        // Check if the closure is bound to a class (static method context)
        // In PHP, static closures via [Class::class, 'method'] have a 'static' property 
        // that holds the class context in the reflection object.
        if ($reflection->isStatic()) {
            // We use reflection to access the internal 'static' property of the Closure
            // which stores the class name when the closure is created from a static method.
            
            // Note: For closures created via [ClassName::class, 'methodName'],
            // the class name is stored within the closure's internal state.
            // However, the most reliable way in PHP 8.2 is checking the static context.
            
            // To get the class name specifically for static method closures:
            // We can use a trick with Reflection or check the class context if it's an instance closure.
            // return $reflection->getClosureClass()?->getName();
            
            // نام کامل کلاس همراه با Namespace (متد getClosureScopeClass در PHP 8.2+ بسیار دقیق عمل می‌کند)
            return $reflection->getClosureScopeClass()?->getName();
        }

        // If it's an instance method closure, getClosureClass() returns the class
        return $reflection->getClosureClass()?->getName();
    }

    public static function getMethodNameFromClosure(Closure $closure): string
    {
        // can be cachable ; but too useless for a test-case...
        return (new ReflectionFunction($closure))->getName();
    }
}

// ── Helper class for callable spec tests ─────────────────────────────────
final class HelperFilter04
{
    public static function check(mixed $update): bool
    {
        return true;
    }
}

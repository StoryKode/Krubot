<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Builtin\Basis;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Builtin\DynamicFilter;
use KrubiK\Filters\Core\FBrain;
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Invocation\{
    PrimedAction, Result
};

final class DynamicFilterTest extends TitanFilterTestCase
{
    #[Test]
    public function DynamicFilter_class_exists(): void
    {
        $this->assertTrue(class_exists(DynamicFilter::class));
    }

    #[Test]
    public function DynamicFilter_implements_FilterAdaptor(): void
    {
        $ref = new \ReflectionClass(DynamicFilter::class);
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function has_invoke(): void
    {
        $this->assertTrue(method_exists(DynamicFilter::class, '__invoke'));
    }

    #[Test]
    public function is_pure(): void
    {
        $this->assertTrue(method_exists(DynamicFilter::class, 'isPure'));
    }

    #[Test]
    public function important(): void
    {
        $this->assertTrue(method_exists(DynamicFilter::class, 'important'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  DynamicFilter — Examination DNA
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function dynamic_filter_examination_passes_on_true(): void
    {
        FBrain::storeExaminer('DynExam09True', fn($v) => true);
        $primed = FBrain::recallExaminer('DynExam09True');
        $f      = DynamicFilter::make('DynExam09True', $primed, MagicDNA::Examination);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function dynamic_filter_examination_rejects_on_false(): void
    {
        FBrain::storeExaminer('DynExam09False', fn($v) => false);
        $primed = FBrain::recallExaminer('DynExam09False');
        $f      = DynamicFilter::make('DynExam09False', $primed, MagicDNA::Examination);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function dynamic_filter_examination_with_data_comparison(): void
    {
        FBrain::storeExaminer('DynExam09IsString', fn($v) => is_string($v) && strlen($v) > 2);
        $primed = FBrain::recallExaminer('DynExam09IsString');
        $f      = DynamicFilter::make('DynExam09IsString', $primed, MagicDNA::Examination);
        $this->assertFilterPasses($f, 'hello');
        $this->assertFilterRejects($f, 'hi');
        $this->assertFilterRejects($f, 42);
    }

    // ═══════════════════════════════════════════════════════════════
    //  DynamicFilter — Mutation DNA
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function dynamic_filter_mutation_passes_non_null_result(): void
    {
        FBrain::storeMutation('DynMut09NonNull', fn($v) => strtoupper($v));
        $primed = FBrain::recallMutation('DynMut09NonNull');
        $f      = DynamicFilter::make('DynMut09NonNull', $primed, MagicDNA::Mutation);
        $this->assertFilterPasses($f, 'hello');
    }

    #[Test]
    public function dynamic_filter_mutation_rejects_empty_string_result(): void
    {
        FBrain::storeMutation('DynMut09EmptyStr', fn($v) => '');
        $primed = FBrain::recallMutation('DynMut09EmptyStr');
        $f      = DynamicFilter::make('DynMut09EmptyStr', $primed, MagicDNA::Mutation);
        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function dynamic_filter_mutation_rejects_null_result(): void
    {
        FBrain::storeMutation('DynMut09Null', fn($v) => null);
        $primed = FBrain::recallMutation('DynMut09Null');
        $f      = DynamicFilter::make('DynMut09Null', $primed, MagicDNA::Mutation);
        $this->assertFilterRejects($f, 'anything');
    }

    // ═══════════════════════════════════════════════════════════════
    //  DynamicFilter — Source DNA
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function dynamic_filter_source_passes_non_null_source(): void
    {
        FBrain::uplinkSource('DynSrc09', fn() => ['user_id' => 1]);
        $f = DynamicFilter::make('DynSrc09', null, MagicDNA::Source);
        $this->assertFilterPasses($f, 'update');
    }

    #[Test]
    public function dynamic_filter_source_rejects_null_source(): void
    {
        FBrain::uplinkSource('DynSrc09Null', fn() => null);
        $f = DynamicFilter::make('DynSrc09Null', null, MagicDNA::Source);
        $this->assertFilterRejects($f, 'update');
    }

    #[Test]
    public function dynamic_filter_source_rejects_false_source(): void
    {
        FBrain::uplinkSource('DynSrc09False', fn() => false);
        $f = DynamicFilter::make('DynSrc09False', null, MagicDNA::Source);
        $this->assertFilterRejects($f, 'update');
    }

    // ═══════════════════════════════════════════════════════════════
    //  DynamicFilter::wrapAsFilter() alias
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function wrap_as_filter_alias_behaves_identically(): void
    {
        FBrain::storeExaminer('DynWrapExam09', fn($v) => $v > 10);
        $primed = FBrain::recallExaminer('DynWrapExam09');

        $via_make = DynamicFilter::make('DynWrapExam09', $primed, MagicDNA::Examination);
        $via_wrap = DynamicFilter::wrapAsFilter('DynWrapExam09', $primed, MagicDNA::Examination);

        $this->assertFilterPasses($via_make, 15);
        $this->assertFilterPasses($via_wrap, 15);
        $this->assertFilterRejects($via_make, 5);
        $this->assertFilterRejects($via_wrap, 5);
    }

    #[Test]
    public function dynamic_filter_examination_rejects_empty_string_result(): void
    {
        FBrain::storeExaminer('DynExam09EmptyStr', fn($v) => '');
        $primed = FBrain::recallExaminer('DynExam09EmptyStr');
        $f      = DynamicFilter::make('DynExam09EmptyStr', $primed, MagicDNA::Examination);
        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function dynamic_filter_examination_rejects_zero_result(): void
    {
        FBrain::storeExaminer('DynExam09Zero', fn($v) => 0);
        $primed = FBrain::recallExaminer('DynExam09Zero');
        $f      = DynamicFilter::make('DynExam09Zero', $primed, MagicDNA::Examination);
        $this->assertFilterRejects($f, 'anything');
    }

    #[Test]
    public function dynamic_filter_mutation_passes_zero_result(): void
    {
        FBrain::storeMutation('DynMut09Zero', fn($v) => 0);
        $primed = FBrain::recallMutation('DynMut09Zero');
        $f      = DynamicFilter::make('DynMut09Zero', $primed, MagicDNA::Mutation);
        $this->assertFilterPasses($f, 'anything');
    }

    #[Test]
    public function dynamic_filter_mutation_passes_zero_string_result(): void
    {
        FBrain::storeMutation('DynMut09ZeroStr', fn($v) => '0');
        $primed = FBrain::recallMutation('DynMut09ZeroStr');
        $f      = DynamicFilter::make('DynMut09ZeroStr', $primed, MagicDNA::Mutation);
        $this->assertFilterPasses($f, 'anything');
    }
}

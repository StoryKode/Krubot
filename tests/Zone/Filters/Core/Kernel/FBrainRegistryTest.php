<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Kernel;

use LogicException;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Core\{
    TitanFilter, FBrain
};
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Invocation\PrimedAction;
use ReflectionClass;

/**
 * Tests for FBrain — the central registry of sources, examiners, mutations, provisioners.
 * Focuses on public API surface and basic registration contracts.
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 03 — FBrain Registry
 *  Covers: uplinkSource, storeExaminer, storeMutation, uplinkProvisioner,
 *          hasSource/hasExaminer/hasMutation/hasProvisioner,
 *          recallSource/recallExaminer/recallMutation/recallProvisioner,
 *          name conflicts, replace semantics, purity flags,
 *          persistence resolution, source memoisation flush.
 * ══════════════════════════════════════════════════════════════════
*/
final class FBrainRegistryTest extends TestCase
{
    #[Test]
    public function fbrain_class_exists(): void
    {
        $this->assertTrue(class_exists(FBrain::class));
    }

    #[Test]
    public function has_source_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'hasSource'));
    }

    #[Test]
    public function recall_source_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'recallSource'));
    }

    #[Test]
    public function uplink_source_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'uplinkSource'));
    }

    #[Test]
    public function flush_source_runtime_cache_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'flushSourceRuntimeCache'));
    }

    #[Test]
    public function make_persist_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'makePersist'));
    }

    #[Test]
    public function source_is_pure_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'sourceIsPure'));
    }

    #[Test]
    public function source_arguments_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'sourceArguments'));
    }

    #[Test]
    public function source_needs_inputs_method(): void
    {
        $this->assertTrue(method_exists(FBrain::class, 'sourceNeedsInputs'));
    }

    #[Test]
    public function fbrain_is_not_instantiable_via_public(): void
    {
        $ref = new ReflectionClass(FBrain::class);
        $ctor = $ref->getConstructor();
        $this->assertTrue($ctor === null || $ctor->isPrivate() || $ctor->isProtected());
    }

    #[Test]
    public function flush_is_callable_without_error(): void
    {
        // Should not throw
        FBrain::flushSourceRuntimeCache();
        $this->assertTrue(true);
    }

    #[Test]
    public function has_source_unknown_returns_false(): void
    {
        $this->assertFalse(FBrain::hasSource('__definitely_not_registered_xyz__'));
    }

    #[Test]
    public function recall_source_unknown_returns_null(): void
    {
        $this->assertNull(FBrain::recallSource('__definitely_not_registered_xyz__'));
    }

    // ── 1. Source registration & retrieval ───────────────────────────

    #[Test]
    public function uplink_source_stores_callable(): void
    {
        FBrain::uplinkSource('MySource', fn() => 42);
        self::assertTrue(FBrain::hasSource('MySource'));
        self::assertInstanceOf(PrimedAction::class, FBrain::recallSource('MySource'));
    }

    #[Test]
    public function has_source_returns_false_for_unregistered(): void
    {
        self::assertFalse(FBrain::hasSource('NonExistentSource_XYZ'));
    }

    #[Test]
    public function recall_source_returns_null_for_missing(): void
    {
        self::assertNull(FBrain::recallSource('MissingSource_XYZ'));
    }

    #[Test]
    public function source_purity_stored_correctly(): void
    {
        FBrain::uplinkSource('PureSource', fn() => true, pure: true);
        self::assertTrue(FBrain::sourceIsPure('PureSource'));
    }

    #[Test]
    public function source_purity_defaults_to_false(): void
    {
        FBrain::uplinkSource('ImpureSource', fn() => true);
        self::assertFalse(FBrain::sourceIsPure('ImpureSource'));
    }

    #[Test]
    public function source_arguments_stored_correctly(): void
    {
        FBrain::uplinkSource('ArgSource', fn($v, $x) => $x, arguments: ['chatId' => 99]);
        self::assertSame(['chatId' => 99], FBrain::sourceArguments('ArgSource'));
    }

    #[Test]
    public function source_arguments_defaults_to_empty(): void
    {
        FBrain::uplinkSource('NoArgSource', fn() => true);
        self::assertSame([], FBrain::sourceArguments('NoArgSource'));
    }

    #[Test]
    public function source_registration_disallows_duplicate_without_replace(): void
    {
        self::assertTrue(FBrain::uplinkSource('DupSource', fn() => 1));
        self::assertFalse(FBrain::uplinkSource('DupSource', fn() => 2));
    }

    #[Test]
    public function source_registration_allows_replace_flag(): void
    {
        self::assertTrue(FBrain::uplinkSource('ReplaceableSource', fn() => 1));
        self::assertTrue(FBrain::uplinkSource('ReplaceableSource', fn() => 2, replace: true));
        self::assertTrue(FBrain::hasSource('ReplaceableSource'));
    }

    // ── 2. Examiner registration & retrieval ─────────────────────────

    #[Test]
    public function store_examiner_stores_callable(): void
    {
        FBrain::storeExaminer('IsAdult', fn(int $age) => $age >= 18);
        self::assertTrue(FBrain::hasExaminer('IsAdult'));
        self::assertInstanceOf(PrimedAction::class, FBrain::recallExaminer('IsAdult'));
    }

    #[Test]
    public function examiner_name_is_case_insensitive_on_lookup(): void
    {
        FBrain::storeExaminer('IsVip', fn() => true);
        self::assertTrue(FBrain::hasExaminer('isvip'));
        self::assertTrue(FBrain::hasExaminer('ISVIP'));
        self::assertNotNull(FBrain::recallExaminer('IsVip'));
    }

    #[Test]
    public function examiner_purity_true_by_default(): void
    {
        FBrain::storeExaminer('PureExaminer', fn() => true);
        self::assertTrue(FBrain::examinerIsPure('PureExaminer'));
    }

    #[Test]
    public function examiner_duplicate_retFalse_without_replace(): void
    {
        self::assertTrue(FBrain::storeExaminer('DupExaminer', fn() => true));
        self::assertFalse(FBrain::storeExaminer('DupExaminer', fn() => false));
    }

    #[Test]
    public function examiner_replace_flag_works(): void
    {
        FBrain::storeExaminer('ReplacedExaminer', fn() => true);
        FBrain::storeExaminer('ReplacedExaminer', fn() => false, replace: true);
        self::assertTrue(FBrain::hasExaminer('ReplacedExaminer'));
    }

    // ── 3. Mutation registration & retrieval ─────────────────────────

    #[Test]
    public function store_mutation_stores_callable(): void
    {
        FBrain::storeMutation('ToUpper', fn(string $v) => strtoupper($v), replace: true);
        self::assertTrue(FBrain::hasMutation('ToUpper'));
        self::assertNotNull(FBrain::recallMutation('ToUpper'));
    }

    #[Test]
    public function mutation_name_lookup_is_case_insensitive(): void
    {
        FBrain::storeMutation('TrimValue', fn(string $v) => trim($v));
        self::assertTrue(FBrain::hasMutation('trimvalue'));
        self::assertTrue(FBrain::hasMutation('TRIMVALUE'));
    }

    #[Test]
    public function mutation_purity_flag_stored_correctly(): void
    {
        FBrain::storeMutation('ImpureMut', fn() => rand(), pure: false);
        self::assertFalse(FBrain::mutationIsPure('ImpureMut'));
    }

    #[Test]
    public function mutation_purity_defaults_to_true(): void
    {
        FBrain::storeMutation('DefaultPureMut', fn($v) => $v);
        self::assertTrue(FBrain::mutationIsPure('DefaultPureMut'));
    }

    // ── 4. Provisioner (uplinkProvisioner) registration ────────────────────────

    #[Test]
    public function uplink_filter_registers_provisioner(): void
    {
        FBrain::uplinkProvisioner('MyRouter', fn() => null);
        self::assertTrue(FBrain::hasProvisioner('MyRouter'));
        self::assertNotNull(FBrain::recallProvisioner('MyRouter'));
    }

    #[Test]
    public function provisioner_lookup_is_case_insensitive(): void
    {
        FBrain::uplinkProvisioner('ChatFilter', fn() => null);
        self::assertNotNull(FBrain::recallProvisioner('chatfilter'));
        self::assertNotNull(FBrain::recallProvisioner('CHATFILTER'));
    }

    #[Test]
    public function provisioner_duplicate_retFalse_without_replace(): void
    {
        self::assertTrue(FBrain::uplinkProvisioner('DupRouter', fn() => null));
        self::assertFalse(FBrain::uplinkProvisioner('DupRouter', fn() => null));
    }

    // ── 5. Cross-name conflicts ───────────────────────────────────────

    #[Test]
    public function source_conflicts_with_existing_examiner(): void
    {
        self::assertTrue(FBrain::storeExaminer('ConflictName', fn() => true));
        self::assertFalse(FBrain::uplinkSource('ConflictName', fn() => 42));
    }

    #[Test]
    public function examiner_conflicts_with_existing_mutation(): void
    {
        self::assertTrue(FBrain::storeMutation('CrossConflict', fn($v) => $v));
        self::assertFalse(FBrain::storeExaminer('CrossConflict', fn() => true));
    }

    #[Test]
    public function mutation_conflicts_with_existing_examiner(): void
    {
        self::assertTrue(FBrain::storeExaminer('MutExConflict', fn() => true));
        self::assertFalse(FBrain::storeMutation('MutExConflict', fn($v) => $v));
    }

    // ── 6. Source persistence resolution ─────────────────────────────

    #[Test]
    public function will_persist_true_for_no_arg_source(): void
    {
        FBrain::uplinkSource('PersistSrc', fn() => 'value');
        self::assertTrue(FBrain::willPersist('PersistSrc'));
    }

    #[Test]
    public function will_persist_false_for_arg_source(): void
    {
        FBrain::uplinkSource('ArgPersistSrc', fn($v, $x) => $x, arguments: ['x' => 1]);
        self::assertFalse(FBrain::willPersist('ArgPersistSrc'));
    }

    #[Test]
    public function make_persist_forces_source_to_persist(): void
    {
        FBrain::uplinkSource('ForcePersistSrc', fn($v, $x) => $x, arguments: ['x' => 1]);
        FBrain::makePersist('ForcePersistSrc');
        self::assertTrue(FBrain::willPersist('ForcePersistSrc'));
    }

    #[Test]
    public function make_temporal_forces_source_to_not_persist(): void
    {
        FBrain::uplinkSource('ForceTemporalSrc', fn() => 'value');
        FBrain::makeTemporal('ForceTemporalSrc');
        self::assertFalse(FBrain::willPersist('ForceTemporalSrc'));
    }

    #[Test]
    public function will_persist_explicit_override(): void
    {
        FBrain::uplinkSource('OverrideSrc', fn() => 'v');
        // Explicit override = false overrides the auto-resolve
        self::assertFalse(FBrain::willPersist('OverrideSrc', override: false));
        self::assertTrue(FBrain::willPersist('OverrideSrc', override: true));
    }

    // ── 7. Source memoization flush ─────────────────────────────────

    #[Test]
    public function flush_source_runtime_cache_does_not_throw(): void
    {
        FBrain::uplinkSource('FlushTestSrc', fn() => 'v');
        // Should not throw
        FBrain::flushSourceRuntimeCache();
        self::assertTrue(FBrain::hasSource('FlushTestSrc'));
    }

    // ── 8. linkedExaminer / linkedMutation aliases ────────────────────

    #[Test]
    public function linked_examiner_creates_titan_filter_alias(): void
    {
        FBrain::storeExaminer('OriginalExaminer', fn() => true);
        $alias = FBrain::linkedExaminer('OriginalExaminer');
        self::assertInstanceOf(TitanFilter::class, $alias);
        self::assertSame(MagicDNA::Examination, $alias->dna);
    }

    #[Test]
    public function linked_examiner_throws_if_target_not_registered(): void
    {
        $this->expectException(LogicException::class);
        FBrain::linkedExaminer('NonExistentExaminerXYZ');
    }

    #[Test]
    public function linked_mutation_creates_titan_filter_alias(): void
    {
        FBrain::storeMutation('OriginalMutation', fn($v) => $v);
        $alias = FBrain::linkedMutation('OriginalMutation');
        self::assertInstanceOf(TitanFilter::class, $alias);
        self::assertSame(MagicDNA::Mutation, $alias->dna);
    }

    // ── 9. Source needs-inputs detection ─────────────────────────────

    #[Test]
    public function source_needs_inputs_true_when_args_registered(): void
    {
        FBrain::uplinkSource('NeedsInputSrc', fn($v, $a) => $a, arguments: ['a' => 1]);
        self::assertTrue(FBrain::sourceNeedsInputs('NeedsInputSrc'));
    }

    #[Test]
    public function source_needs_inputs_false_when_no_args(): void
    {
        FBrain::uplinkSource('NoInputSrc', fn() => true);
        self::assertFalse(FBrain::sourceNeedsInputs('NoInputSrc'));
    }
}

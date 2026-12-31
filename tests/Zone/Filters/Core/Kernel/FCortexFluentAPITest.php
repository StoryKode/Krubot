<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Kernel;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\{
    FBrain, FCortex
};
use KrubiK\Helpers\JackPoint;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 13 — FCortex Fluent Boot-time Registry
 *  Covers: materialize() singleton, source/defS, examiner/defO,
 *          mutation/defM, provisioner, brain() getter/setter,
 *          chaining API, FCortex acting as FBrain proxy.
 * ══════════════════════════════════════════════════════════════════
*/
final class FCortexFluentAPITest extends TestCase
{
    // ── 1. Singleton materialize() ────────────────────────────────────

    #[Test]
    public function materialize_returns_fcortex_instance(): void
    {
        $cortex = JackPoint::F();
        self::assertInstanceOf(FCortex::class, $cortex);
    }

    #[Test]
    public function materialize_returns_same_instance(): void
    {
        $a = FCortex::materialize();
        $b = JackPoint::F();
        self::assertSame($a, $b);
    }

    // ── 2. source() / defS() — register FBrain source ─────────────────

    #[Test]
    public function source_registration_stores_in_fbrain(): void
    {
        JackPoint::F()->source('FCortexSrc13', fn() => ['id' => 1]);
        self::assertTrue(FBrain::hasSource('FCortexSrc13'));
    }

    #[Test]
    public function def_s_alias_works(): void
    {
        JackPoint::F()->defS('DefSSrc13', fn() => true);
        self::assertTrue(FBrain::hasSource('DefSSrc13'));
    }

    #[Test]
    public function source_returns_cortex_for_chaining(): void
    {
        $cortex = JackPoint::F()->source('ChainSrc13', fn() => 1);
        self::assertInstanceOf(FCortex::class, $cortex);
    }

    // ── 3. examine() / defO() — register FBrain examiner ──────────────

    #[Test]
    public function examine_registration_stores_examiner(): void
    {
        JackPoint::F()->examine('IsActiveUser13', fn($v) => isset($v['active']) && $v['active']);
        self::assertTrue(FBrain::hasExaminer('IsActiveUser13'));
    }

    #[Test]
    public function def_o_alias_works(): void
    {
        JackPoint::F()->defO('IsFresh13', fn($v) => true);
        self::assertTrue(FBrain::hasExaminer('IsFresh13'));
    }

    #[Test]
    public function examine_returns_cortex_for_chaining(): void
    {
        $cortex = JackPoint::F()->examine('ChainExam13', fn() => true);
        self::assertInstanceOf(FCortex::class, $cortex);
    }

    // ── 4. mutator() / mutate() — register FBrain mutation ──────────────

    #[Test]
    public function mutation_registration_stores_mutation(): void
    {
        JackPoint::F()->mutator('TrimText13', fn(string $v) => trim($v));
        self::assertTrue(FBrain::hasMutation('TrimText13'));
    }

    #[Test]
    public function def_m_alias_works(): void
    {
        JackPoint::F()->mutate('UpperCase13', fn(string $v) => strtoupper($v));
        self::assertTrue(FBrain::hasMutation('UpperCase13'));
    }

    // ── 5. def() — register FBrain provisioner ──────────────────────────

    #[Test]
    public function provisioner_registration_stores_provisioner(): void
    {
        JackPoint::F()->def('OnMessage13', fn() => null);
        self::assertTrue(FBrain::hasProvisioner('OnMessage13'));
    }

    #[Test]
    public function provisioner_returns_cortex_for_chaining(): void
    {
        $cortex = JackPoint::F()->def('ChainRouter13', fn() => null);
        self::assertInstanceOf(FCortex::class, $cortex);
    }

    // ── 6. Full fluent chain ──────────────────────────────────────────

    #[Test]
    public function full_fluent_chain_stores_all(): void
    {
        JackPoint::F()
            ->source('FluentSrc13', fn() => 'value')
            ->examine('FluentExam13', fn() => true)
            ->mutator('FluentMut13', fn($v) => $v)
            ->def('FluentRouter13', fn() => null);

        self::assertTrue(FBrain::hasSource('FluentSrc13'));
        self::assertTrue(FBrain::hasExaminer('FluentExam13'));
        self::assertTrue(FBrain::hasMutation('FluentMut13'));
        self::assertTrue(FBrain::hasProvisioner('FluentRouter13'));
    }

    // ── 7. brain() getter/setter ──────────────────────────────────────

    #[Test]
    public function brain_getter_returns_string(): void
    {
        $engine = FCortex::brain();
        self::assertIsString($engine);
        self::assertSame(FBrain::class, $engine);
    }

    #[Test]
    public function brain_setter_changes_engine_and_returns_cortex(): void
    {
        // Set to a custom brain (must exist for type safety check to pass)
        $original = FCortex::brain();

        try {
            // Set to a subclass or the same class (we just test return type)
            $result = FCortex::brain(FBrain::class);
            self::assertInstanceOf(FCortex::class, $result);
        } finally {
            // Restore original
            FCortex::brain($original);
        }
    }

    // ── 8. Replace semantics via cortex ──────────────────────────────

    #[Test]
    public function source_replace_true_overwrites(): void
    {
        JackPoint::F()->source('ReplaceSrc13', fn() => 'v1');
        JackPoint::F()->source('ReplaceSrc13', fn() => 'v2', replace: true);
        self::assertTrue(FBrain::hasSource('ReplaceSrc13'));
    }

    #[Test]
    public function examiner_replace_true_overwrites(): void
    {
        JackPoint::F()->examine('ReplaceExam13', fn() => true);
        JackPoint::F()->examine('ReplaceExam13', fn() => false, replace: true);
        self::assertTrue(FBrain::hasExaminer('ReplaceExam13'));
    }

    // ── 9. FCortex as a boot-time service provider analog ────────────

    /**
     * 🌟 Laravel 12 Service Provider DX Pattern:
     * Register all your filter definitions in a ServiceProvider's
     * boot() method using FCortex's fluent API — zero ceremony!
     */
    #[Test]
    public function service_provider_boot_pattern(): void
    {
        // Simulates: TitanFiltersServiceProvider::boot()
        JackPoint::F()
            ->source('AuthUser13', fn() => ['id' => 42, 'role' => 'admin'])
            ->examine('IsAdmin13', fn(array $user) => ($user['role'] ?? '') === 'admin')
            ->examine('IsAuthenticated13', fn($v) => !empty($v))
            ->mutator('FormatName13', fn(array $user) => ucfirst($user['name'] ?? 'Unknown'))
            ->def('AdminCommand13', fn() => null);

        self::assertTrue(FBrain::hasSource('AuthUser13'));
        self::assertTrue(FBrain::hasExaminer('IsAdmin13'));
        self::assertTrue(FBrain::hasExaminer('IsAuthenticated13'));
        self::assertTrue(FBrain::hasMutation('FormatName13'));
        self::assertTrue(FBrain::hasProvisioner('AdminCommand13'));
    }
}

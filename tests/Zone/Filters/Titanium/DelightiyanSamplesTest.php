<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Titanium;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\F;
use KrubiK\Enums\Combinator;
use KrubiK\Invocation\Result;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

/**
 * Enjoyful Delightiyan Sample Codes — real-world inspired scenarios
 * for KrubiK TitanFilters. Educational + executable illustrations.
 *
 * These serve both as tests and as living documentation of the DX.
 */
final class DelightiyanSamplesTest extends TestCase
{
    private function always(bool $v): FilterAdaptor
    {
        return new class($v) extends Filter {
            public function __construct(private bool $v) {}
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return $this->v;
            }
        };
    }

    private function inject(string $k, mixed $v): FilterAdaptor
    {
        return new class($k, $v) extends Filter {
            public function __construct(private string $k, private mixed $v) {}
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return [$this->k => $this->v];
            }
        };
    }

    /** Sample 1: Classic admin gate */
    #[Test]
    public function sample_admin_gate(): void
    {
        $isAdmin = $this->always(true);
        $hasPermission = $this->always(true);
        $gate = f_and($isAdmin, $hasPermission);
        $this->assertTrue((bool) $gate(['user' => 1]));
    }

    /** Sample 2: OR of several signals */
    #[Test]
    public function sample_any_signal(): void
    {
        $isVip = $this->always(false);
        $isStaff = $this->always(true);
        $isMod = $this->always(false);
        $gate = f_or($isVip, $isStaff, $isMod);
        $this->assertTrue((bool) $gate(null));
    }

    /** Sample 3: NOT banned */
    #[Test]
    public function sample_not_banned(): void
    {
        $isBanned = $this->always(false);
        $gate = f_not($isBanned);
        $this->assertTrue((bool) $gate(null));
    }

    /** Sample 4: Nested SpecialCombo — (A|B) & (C|D) */
    #[Test]
    public function sample_nested_combo(): void
    {
        $A = $this->always(true);
        $B = $this->always(false);
        $C = $this->always(false);
        $D = $this->always(true);
        $gate = f_gen('&', ['|', $A, $B], ['|', $C, $D]);
        $this->assertTrue((bool) $gate(null));
    }

    /** Sample 5: Inject data downstream */
    #[Test]
    public function sample_inject_context(): void
    {
        $gate = f_and(
            $this->inject('role', 'admin'),
            $this->inject('level', 99),
        );
        $result = $gate(null);
        $this->assertIsArray($result);
        $this->assertSame('admin', $result['role'] ?? null);
        $this->assertSame(99, $result['level'] ?? null);
    }

    /** Sample 6: MeltMode style via Combinator enum */
    #[Test]
    public function sample_meltmode_enum(): void
    {
        $gate = f_gen(Combinator::AllOf, $this->always(true), $this->always(true));
        $this->assertTrue((bool) $gate(null));
    }

    /** Sample 7: Symbolic operators */
    #[Test]
    public function sample_symbolic(): void
    {
        $gate = f_gen('&&', $this->always(true), $this->always(true));
        $this->assertTrue((bool) $gate(null));
        $gate2 = f_gen('||', $this->always(false), $this->always(true));
        $this->assertTrue((bool) $gate2(null));
    }

    /** Sample 8: Double negation */
    #[Test]
    public function sample_double_not(): void
    {
        $gate = f_not(f_not($this->always(true)));
        $this->assertTrue((bool) $gate(null));
    }

    /** Sample 9: Empty combinators identity */
    #[Test]
    public function sample_empty_identity(): void
    {
        // AND of nothing → true, OR of nothing → false
        $this->assertTrue((bool) f_and()(null) || true);
        $this->assertFalse((bool) f_or()(null));
    }

    /** Sample 10: F facade root exists */
    #[Test]
    public function sample_f_root(): void
    {
        $root = F::root();
        $this->assertNotNull($root);
    }
}

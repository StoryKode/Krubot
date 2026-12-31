<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Core\Enums;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Testability\ToolBox\Cases\TestCase;

/**
 * Tests for FalliblePolicy enum.
 */
final class FalliblePolicyTest extends TestCase
{
    #[Test]
    public function FalliblePolicy_enum_exists(): void
    {
        $this->assertTrue(enum_exists(FalliblePolicy::class));
    }

    #[Test]
    public function has_cases(): void
    {
        $cases = FalliblePolicy::cases();
        $this->assertNotEmpty($cases);
    }

    #[Test]
    public function cases_are_unique(): void
    {
        $names = array_map(fn ($c) => $c->name, FalliblePolicy::cases());
        $this->assertSame(count($names), count(array_unique($names)));
    }

    #[Test]
    public function implements_or_is_backed(): void
    {
        $case = FalliblePolicy::cases()[0];
        $this->assertInstanceOf(FalliblePolicy::class, $case);
    }
}

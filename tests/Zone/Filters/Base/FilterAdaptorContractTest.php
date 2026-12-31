<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Base;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Base\Filter;
use KrubiK\Invocation\Result;
use ReflectionClass;
use ReflectionMethod;

/**
 * Contract tests for FilterAdaptor and the abstract Filter base.
 * Ensures the public surface and return-type contracts are stable.
 */
final class FilterAdaptorContractTest extends TestCase
{
    #[Test]
    public function filter_adaptor_exists_and_is_interface(): void
    {
        $ref = new ReflectionClass(FilterAdaptor::class);
        $this->assertTrue($ref->isInterface());
    }

    #[Test]
    public function invoke_signature(): void
    {
        $method = new ReflectionMethod(FilterAdaptor::class, '__invoke');
        $this->assertTrue($method->isPublic());
        $params = $method->getParameters();
        $this->assertCount(2, $params);
        $this->assertSame('update', $params[0]->getName());
        $this->assertTrue($params[0]->getType()?->allowsNull() || $params[0]->getType()?->getName() === 'mixed');
        $this->assertSame('context', $params[1]->getName());
        $this->assertTrue($params[1]->isDefaultValueAvailable());
    }

    #[Test]
    public function is_pure_and_important_methods_exist(): void
    {
        $this->assertTrue(method_exists(FilterAdaptor::class, 'isPure'));
        $this->assertTrue(method_exists(FilterAdaptor::class, 'important'));
    }

    #[Test]
    public function filter_abstract_class_implements_interface(): void
    {
        $ref = new ReflectionClass(Filter::class);
        $this->assertTrue($ref->isAbstract());
        $this->assertTrue($ref->implementsInterface(FilterAdaptor::class));
    }

    #[Test]
    public function default_is_pure_true(): void
    {
        $filter = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
        $this->assertTrue($filter->isPure());
    }

    #[Test]
    public function default_important_false(): void
    {
        $filter = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
        $this->assertFalse($filter->important());
    }

    #[Test]
    public function children_default_empty(): void
    {
        $filter = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
        $this->assertSame([], $filter->children());
    }

    #[Test]
    public function invoke_can_return_bool(): void
    {
        $filter = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
        $this->assertTrue($filter(null));
    }

    #[Test]
    public function invoke_can_return_array_injects(): void
    {
        $filter = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return ['user_id' => 42, 'role' => 'admin'];
            }
        };
        $result = $filter(null);
        $this->assertIsArray($result);
        $this->assertSame(42, $result['user_id']);
        $this->assertSame('admin', $result['role']);
    }

    #[Test]
    public function desc_without_args_returns_entity_description(): void
    {
        $filter = new class extends Filter {
            public function __invoke(mixed $update, array $context = []): bool|Result|array
            {
                return true;
            }
        };
        // desc() with 0 args should return EntityDescription (or compatible)
        $desc = $filter->desc();
        $this->assertNotNull($desc);
    }
}

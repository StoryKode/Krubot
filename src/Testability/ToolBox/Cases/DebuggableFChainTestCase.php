<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Cases;

use KrubiK\Testability\KIllusionist;
use KrubiK\Facades\CyberSense;
use Illuminate\Foundation\Application;

use Throwable;

use KrubiK\Filters\Core\{
    FBrain, MagicFilter
};

use Closure;
use ReflectionClass;
use ReflectionMethod;
use ReflectionFunction;
use ReflectionParameter;
use ReflectionObject;

/**
 * Class DebuggableFilterTestCase
 * 
 * @package KrubiK\Testability
*/
abstract class DebuggableFChainTestCase extends TestCase
{
    // If you are using CreatesApplication trait in Laravel 12+, register it here:
    // use CreatesApplication;
    
    private KIllusionist $bot;

    /**
     * Setup the test environment.
     * 
     * Boots the Laravel application framework via the parent Illuminate\Foundation\Testing\TestCase,
     * making the service container ($app, app(), config, etc.) fully available 
     * to all downstream tests.
     *
     * @return void
    */
    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = KIllusionist::makeVision(
            app: app(Application::class)
        );

        // Put any global test-case initialization logic here if needed
    }

    /**
     * Clean up the testing environment before the next test.
     *
     * @return void
    */
    protected function tearDown(): void
    {
        $iIllusionMaster = $iIllusionMaster->bot;

        if(method_exists($iIllusionMaster, 'tearDownTimeTraveler'))            
            $iIllusionMaster->tearDownTimeTraveler();      // → travelBack()
            
        if(method_exists($iIllusionMaster, 'withoutNetworkChaos'))
            $iIllusionMaster->withoutNetworkChaos();       // → reset chaos
            
        if(property_exists($iIllusionMaster, 'sessionScenarios'))
            $iIllusionMaster->sessionScenarios    = [];    // → clear sessions
            
        if(property_exists($iIllusionMaster, 'sessionResults'))
            $iIllusionMaster->sessionResults      = [];
            
        if(method_exists($iIllusionMaster, 'stopRecording'))
            $iIllusionMaster->stopRecording();             // → stop timeline

        // CyberSense آمار نهایی را ثبت کن، سپس reset کن
        if($cyberTrap = $iIllusionMaster->trap()) {
            $stats = CyberSense::stats();
            $cyberTrap->push('tearDown::cybersense_stats', $stats);
            $cyberTrap->suppressAndUnshunt(); // suppress + shunt(null) + flush
        }
        CyberSense::reset();                          // reset کامل برای تست بعدی

        parent::tearDown();
    }

    
    private function debugDump(string $label, mixed $value): void
    {
        $snapshot = $this->debugSnapshot($value);

        file_put_contents(
            'php://stderr',
            "\n"
            . str_repeat('=', 28)
            . " {$label} "
            . str_repeat('=', 28)
            . "\n"
            . var_export($snapshot, true)
            . "\n"
        );
    }

    private function debugSnapshot(
        mixed $value,
        int $depth = 0,
        array $seen = [],
    ): mixed {
        if ($depth > 5) {
            return '[MAX-DEPTH]';
        }

        if (is_array($value)) {
            $result = [];

            foreach ($value as $key => $item) {
                $result[$key] = $this->debugSnapshot(
                    $item,
                    $depth + 1,
                    $seen,
                );
            }

            return $result;
        }

        if ($value instanceof Closure) {
            $r = new ReflectionFunction($value);

            return [
                '@type' => 'Closure',
                'file' => $r->getFileName(),
                'lines' => [$r->getStartLine(), $r->getEndLine()],
                'parameters' => array_map(
                    static fn (ReflectionParameter $p): array => [
                        'name' => $p->getName(),
                        'type' => $p->hasType() ? (string) $p->getType() : null,
                        'optional' => $p->isOptional(),
                        'variadic' => $p->isVariadic(),
                    ],
                    $r->getParameters(),
                ),
            ];
        }

        if ($value instanceof \BackedEnum) {
            return [
                '@enum' => $value::class,
                'name' => $value->name,
                'value' => $value->value,
            ];
        }

        if ($value instanceof \UnitEnum) {
            return [
                '@enum' => $value::class,
                'name' => $value->name,
            ];
        }

        if (!is_object($value)) {
            return $value;
        }

        $id = spl_object_id($value);

        if (isset($seen[$id])) {
            return [
                '@recursive' => $value::class,
                'id' => $id,
            ];
        }

        $seen[$id] = true;

        $result = [
            '@class' => $value::class,
            '@id' => $id,
        ];

        if (method_exists($value, '__toString')) {
            try {
                $result['__toString'] = (string) $value;
            } catch (Throwable $e) {
                $result['__toString_error'] = $e->getMessage();
            }
        }

        $properties = [];

        foreach ((new ReflectionObject($value))->getProperties() as $property) {
            if ($property->isStatic() || !$property->isInitialized($value)) {
                continue;
            }

            try {
                $properties[$property->getName()] = $this->debugSnapshot(
                    $property->getValue($value),
                    $depth + 1,
                    $seen,
                );
            } catch (Throwable $e) {
                $properties[$property->getName()] = [
                    '@read_error' => $e->getMessage(),
                ];
            }
        }

        if ($properties !== []) {
            $result['properties'] = $properties;
        }

        return $result;
    }

    private function debugTry(callable $callback): array
    {
        try {
            return [
                'status' => 'OK',
                'result' => $callback(),
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'THROWN',
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
        }
    }

    private function debugFBrain(string $operator): array
    {
        $reflection = new ReflectionClass(FBrain::class);

        $methods = [];

        foreach (
            $reflection->getMethods(
                ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_STATIC
            ) as $method
        ) {
            $methods[] = [
                'name' => $method->getName(),
                'parameters' => array_map(
                    static fn (ReflectionParameter $p): string => $p->getName(),
                    $method->getParameters(),
                ),
            ];
        }

        return [
            'class' => FBrain::class,
            'public_static_methods' => $methods,
            'hasExaminer' => FBrain::hasExaminer($operator),
            'recallExaminer' => FBrain::recallExaminer($operator),
        ];
    }
}

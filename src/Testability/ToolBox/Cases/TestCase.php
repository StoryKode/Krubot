<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Cases;

// Illuminate\Foundation\Testing\TestCase
use Orchestra\Testbench\TestCase as BaseTestCase;
use KrubiK\Testability\ToolBox\Terminal;

/**
 * Class TestCase
 * 
 * The application's base test case class. All feature and unit tests 
 * should extend this class to ensure the Laravel application container 
 * is properly booted, providing access to configuration bindings, service 
 * container, and testing helpers.
 * 
 * @package KrubiK\Testability
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
abstract class TestCase extends BaseTestCase
{
    // If you are using CreatesApplication trait in Laravel 12+, register it here:
    // use CreatesApplication;

    /**
     * Setup the test environment.
     * 
     * Boots the Laravel application framework via the parent Orchestra\Testbench\TestCase,
     * making the service container ($app, app(), config, etc.) fully available 
     * to all downstream tests.
     *
     * @return void
    */
    protected function setUp(): void
    {
        parent::setUp();

        // Put any global test-case initialization logic here if needed
    }

    /**
     * Clean up the testing environment before the next test.
     *
     * @return void
    */
    protected function tearDown(): void
    {
        Terminal::flush();
        
        /// TitanFilter::flushLogicalExpressionCache();

        if(method_exists($this, 'resetTelemetry'))
            $this->resetTelemetry();

        // Put any global cleanup logic here if needed

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [
            \KrubiK\Providers\KrubotInstallerProvider::class,
            \KrubiK\Extensions\BlackWire::class,
            \KrubiK\Providers\KrubotRouteProvider::class,
            \KrubiK\Providers\KrubotServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'KruboT'  => \KrubiK\Facades\KruboT::class,
            'Opcache' => \KrubiK\Facades\Opcache::class,
            'Article' => \KrubiK\Facades\Article::class,
            'CyberSense' => \KrubiK\Facades\CyberSense::class,
        ];
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Cases;

use KrubiK\Testability\KIllusionist;
use Illuminate\Foundation\Application;
use KrubiK\Facades\CyberSense;

/**
 * Class TraceableTestCase
 * 
 * @package KrubiK\Testability
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
abstract class TraceableTestCase extends TestCase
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
        if($trap = $iIllusionMaster->trap()) {
            $stats = CyberSense::stats();
            $trap->push('tearDown::cybersense_stats', $stats);
            $trap->suppressAndUnshunt(); // suppress + shunt(null) + flush
        }
        CyberSense::reset();                          // reset کامل برای تست بعدی

        parent::tearDown();
    }
}

<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Attributes;

use KrubiK\Testability\KIllusionist;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use PHPUnit\Framework\Attributes\Group; // اضافه کردن اتریبیوت رسمی PHPUnit
use PHPUnit\Framework\Attributes\Test;

use KrubiK\Filters\Core\TitanFilter;
use KrubiK\Testability\ToolBox\Terminal;

/**
 * PHP 8.5-only bonus: closure as #[EmFilter] attribute argument
 *
 *   #[EmFilter(static fn(): \KrubiK\Filters\Base\FilterAdaptor => ...)]
 *
 * Library contract remains PHP 8.2+.
 * On 8.2–8.4 every test here is skipped — never fails the 8.2 gate.
 * CI: --group=php85 only on experimental PHP 8.5 job;
 *      --exclude-group=php85 on PHP 8.2/8.3/8.4 jobs.
 *
 * @group php85
 * @group KIllusionist
*/
#[Group('php85')]
#[Group('KIllusionist')]
final class EmFilterPhp85Test extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Provisioners\Definitors\CoreRouters::class);

        parent::setUp();

        if (PHP_VERSION_ID < 80500) {
            $this->markTestSkipped(
                'Closure-in-attribute for #[EmFilter] requires PHP 8.5+. '
                . 'Krubot contract is PHP 8.2+; this file is a FutureProof bonus only.'
            );
        }

        $this->bot = KIllusionist::makeVision(
            app: $this->app,
            platform: 'telegram',
            nexuses: [
                \Krubot\Tests\Materials\Nexus\BasicRoutesNexus::class,
                \Krubot\Tests\Materials\Nexus\EmFilterNexus::class,
                \Krubot\Tests\Materials\Nexus\EmClosureTestNexus::class,   // ← فقط اینجا
            ],
        );
        $this->bot->captureJackPoint();
    }

    #[Test]
    public function php85_available_for_closure_attributes(): void
    {
        $this->assertGreaterThanOrEqual(80500, PHP_VERSION_ID);
    }

    /**
     * Handler example (in your Nexus, PHP 8.5+ only):
     * #[EmFilter(static fn(): FilterAdaptor => F::command('em_closure')->and(...))]
     * public function emClosure(): mixed { ... }
     */
    #[Test]
    public function emfilter_closure_descriptor_passes_when_filter_matches(): void
    {
        $this->bot
            ->hearCommand('em_closure')
            ->assertTitanFilterCompiled(1)
            ->assertTitanFilterPassed('closure-ok');
    }

    #[Test]
    public function emfilter_closure_descriptor_rejects_when_filter_fails(): void
    {
        $this->bot
            ->actingAsGuest()
            ->hearCommand('run_emfail');
        $this->assertReplyDoesNotContain('closure-ok-f999');
    }

    protected function tearDown(): void
    {
        // یا override نکن
        // یا حتماً متدِ والد را صدا بزن تا لاراول بتواند پاکسازی‌های داخلی خودش (مثل پاک کردنِ وضعیتِ Fakeها، ریست کردنِ Mockها و غیره) را تکمیل کند
        parent::tearDown();
    }

}

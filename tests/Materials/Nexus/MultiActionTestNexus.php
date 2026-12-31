<?php
declare(strict_types=1);

namespace Krubot\Tests\Materials\Nexus;

use KrubiK\Krubot;
use KrubiK\Filters\F;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Routing\Route;

final class MultiActionTestNexus
{
    /**
     * Route-driving provisioners neuro-linkage;
     * Called by KIllusionist::makeVision() AFTER integrateNexus() {don't use `::setup()` in productions, instead use `::hooks()` method that always runned BEFORE integrateNexus()}
     *
     * Appends multiSecond & other handlers to the route already registered by multiFirst..
    */
    public static function setup(Krubot $bot): void
    {
        $bot->onCommand('multi', [self::class, 'multiFirst'])
            ->appendAction([self::class, 'multiSecond'])
            ->appendAction([self::class, 'multiThird'])
            ->appendAction([self::class, 'multiFour']);

        // User :=> "/multi"
        // Bot :=> "First";
        // then Bot :=> "Second";
        // then Bot :=> "Third";
        // then Bot :=> "FouR";
    }

    // #[OnCommand('multi')] // totally optional ;)
    public function multiFirst(Krubot $bot): bool
    {
        $bot->reply('First')->send();
        return true;
    }

    public function multiSecond(Krubot $bot): bool
    {
        $bot->reply('Second')->send();
        return true;
    }

    public function multiThird(Krubot $bot): bool
    {
        $bot->reply('Third')->send();
        return true;
    }

    public function multiFour(Krubot $bot): bool
    {
        $bot->reply('FouR')->send();
        return true;
    }
}

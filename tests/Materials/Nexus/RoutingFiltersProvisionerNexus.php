<?php

declare(strict_types=1);

namespace Krubot\Tests\Materials\Nexus;

use KrubiK\Krubot;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

/**
 * ═══════════════════════════════════════════════════════════════════
 *  RoutingFiltersProvisionerNexus
 *
 *  Exercises the *provisioner* forms registered by CoreRouters:
 *     F::OnCommand / F->OnCommand  (duality)
 *     F::OnText / F::OnRegEx
 *
 *  Two flavours of routing:
 *   1. setup()    → onMessage(F::OnCommand(...), $handler)  [provisioner as route driver]
 *   2. attributes → #[OnCommand] + #[EmFilter('.method')]   [provisioner as guard]
 *
 * ═══════════════════════════════════════════════════════════════════
*/
final class RoutingFiltersProvisionerNexus
{
    /**
     * Route-driving provisioners, wired via onMessage().
     * Called by KIllusionist::makeVision() AFTER integrateNexus().
    */
    public static function setup(Krubot $bot): void
    {
        // ── F::OnCommand — static provisioner form ───────────────
        $bot->onMessage(
            F::OnCommand('p_cmd'),
            static function (Krubot $bot): bool {
                $bot->reply('Provisioner cmd!')->send();
                return true;
            }
        );

        $bot->onMessage(
            F::cmd('p_inst'),
            static function (Krubot $bot): bool {
                $bot->reply('Instance provisioner!')->send();
                return true;
            }
        );

        // ── F->OnCommand with ignoreCase ─────────────────────────
        // using positional arguments (prefix as array, ignoreCase as bool).
        $bot->onMessage(
            F->OnCommand('p_case', ['/'], true),
            static function (Krubot $bot): bool {
                $bot->reply('Case-insensitive!')->send();
                return true;
            }
        );

        // ── F->OnText — instance provisioner form ─────────────
        // F is the const MagicFilter instance; ->OnText goes through __call
        $bot->onMessage(
            F->OnText('p_text'),
            static function (Krubot $bot): bool {
                $bot->reply('Provisioner text!')->send();
                return true;
            }
        );

        // ── F->OnRegEx ───────────────────────────────────────────
        $bot->onMessage(
            F->OnRegEx('/^p_year:\d{4}$/'),
            static function (Krubot $bot): bool {
                $bot->reply('Year provisioner!')->send();
                return true;
            }
        );
    }
}

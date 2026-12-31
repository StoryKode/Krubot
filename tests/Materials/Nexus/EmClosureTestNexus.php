<?php

declare(strict_types=1);

namespace Krubot\Tests\Materials\Nexus;

use KrubiK\Attributes\{
    OnCommand, EmFilter
};
use KrubiK\Krubot;
use KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\TitanFilter;

/**
 * PHP 8.5+ ONLY — closure in attribute expression.
 *
 * On PHP < 8.5 this file will NOT parse. Only include on 8.5+.
*/
final class EmClosureTestNexus
{
    public function hooks(): void
    {
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Provisioners\Definitors\CoreRouters::class);
    }

    #[OnCommand('em_closure')]
    #[EmFilter(static function(): FilterAdaptor {return

        F::or(
            Filter::defaultTrue(),

            F::and(
                F::OnCommand('em_closure'),
                F::not(F::IsPrivate())      // یا هر شرطی که برای guest رد شود
            )
        )

    ;})]
    public function emClosure(Krubot $bot): string
    {
        $bot->reply('closure-ok')->send();
        return 'closure-ok';
    }

    #[OnCommand('run_emfail')]
    #[EmFilter(static function(): FilterAdaptor {return

        Filter::alwaysFail()->or(
            F::gen(fn() => false)->or(
                F::gen(false)
            )
        )

    ;})]
    public function emFailure(Krubot $bot): string
    {
        $bot->reply('closure-ok-f999')->send();
        return 'closure-ok-f999';
    }
}

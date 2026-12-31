<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Attributes;

use KrubiK\Testability\KIllusionist;
use PHPUnit\Framework\Attributes\{
    Test, Group
};
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Filters\F;
use const KrubiK\Filters\F;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\{
    FBrain, MagicFilter
};
use KrubiK\Filters\Core\Routing\ResultsToRoute;
use KrubiK\Filters\Skills\Provisioners\Definitors\CoreRouters;
use KrubiK\Filters\Skills\Provisioners\RoutingFilters\{
    OnCommandFilter,
    OnCommandExFilter,
    OnTextFilter,
    OnRegExFilter,
    RestrictToFilter,
    SignalMatchFilter,
};
use KrubiK\Filters\Builtin\Logic\{
    AndFilter, OrFilter
};
use function KrubiK\Filters\{
    f_and, f_or
};

use KrubiK\Routing\RouteMeta;

use Krubot\Tests\Materials\Nexus\{
    BasicRoutesNexus,
    RoutingFiltersProvisionerNexus
};

/**
 * ═══════════════════════════════════════════════════════════════════
 *  RoutingFiltersProvisionerComposedTest
 *
 *  "Cheeky, grateful, skeptical, ruthlessly inquisitive."
 *
 *  Verifies that the CoreRouters provisioners (F::OnCommand, F->OnCommand,
 *  F::OnText, F::OnRegEx, F::RestrictTo, …) compose correctly through:
 *
 *    ① the F:: static facade (class-level provisioner lookup)
 *    ② the F-> instance facade (MagicFilter __call provisioner lookup)
 *    ③ onMessage() — provisioner as route driver
 *    ④ #[EmFilter('.method')] — provisioner as dot-method guard
 *    ⑤ nested F::and(...) — provisioner composition
 * ═══════════════════════════════════════════════════════════════════
*/
#[Group('krubot-smoke')]
#[Group('php82')]
#[Group('KIllusionist')]
#[Group('routing-filters')]
final class RoutingFiltersProvisionerComposedTest extends TestCase
{
    private KIllusionist $bot;

    protected function setUp(): void
    {
        parent::setUp();

        // Register CoreRouters provisioners BEFORE KIllusionist builds the nexus.
        CoreRouters::deploySkill();

        $this->bot = KIllusionist::makeVision(
            app: $this->app,
            platform: 'telegram',
            nexuses: [
                BasicRoutesNexus::class,
                RoutingFiltersProvisionerNexus::class
            ],
        );
        $this->bot->captureJackPoint();
    }

    // ═══════════════════════════════════════════════════════════════
    //  §A.  Provisioner Duality — F:: (static) vs F-> (instance)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function F_static_OnCommand_returns_command_filter(): void
    {
        self::assertInstanceOf(OnCommandFilter::class, F::OnCommand('start'));
    }

    #[Test]
    public function F_chain_OnCommand_via_magic_call_returns_command_filter(): void
    {
        // F is the const MagicFilter instance; ->OnCommand goes through __call
        self::assertInstanceOf(OnCommandFilter::class, F->OnCommand('start'));
    }

    #[Test]
    public function F_static_and_instance_OnCommand_produce_equivalent_routes(): void
    {
        $static  = F::OnCommand('start');
        $inst    = F->OnCommand('start');

        self::assertSame(OnCommandFilter::class, $static::class);
        self::assertSame(OnCommandFilter::class, $inst::class);

        self::assertNotSame(
            $static,
            $inst
        );

        self::assertSame(
            $static->extractRoutes()[0]->patterns,
            $inst->extractRoutes()[0]->patterns,
        );
    }

    #[Test]
    public function F_static_and_instance_OnCommand_distiguish_between_routes(): void
    {
        $static   = F::OnCommand('start');
        $inst2    = F->OnCommand('finish');

        self::assertSame(OnCommandFilter::class, $static::class);
        self::assertSame(OnCommandFilter::class, $inst2::class);

        self::assertInstanceOf(ResultsToRoute::class, $static);
        self::assertInstanceOf(ResultsToRoute::class, $inst2);

        self::assertNotSame(
            $static->extractRoutes()[0]->patterns,
            $inst2->extractRoutes()[0]->patterns,
        );
    }

    #[Test]
    public function F_static_OnText_returns_text_filter(): void
    {
        self::assertInstanceOf(OnTextFilter::class, F::OnText('hello'));
    }

    #[Test]
    public function F_chain_OnText_returns_text_filter(): void
    {
        self::assertInstanceOf(OnTextFilter::class, F->OnText('hello'));
    }

    #[Test]
    public function F_chain_OnRegEx_returns_regex_filter(): void
    {
        self::assertInstanceOf(OnRegExFilter::class, F->OnRegEx('/^\d+$/'));
    }

    #[Test]
    public function F_static_OnRegExp_returns_regex_filter(): void
    {
        self::assertInstanceOf(OnRegExFilter::class, F::OnRegExp('/^\d+$/'));
    }

    #[Test]
    public function F_static_RestrictTo_returns_restrict_filter(): void
    {
        self::assertInstanceOf(RestrictToFilter::class, F::RestrictTo('telegram'));
    }

    #[Test]
    public function F_chain_RestrictTo_returns_restrict_filter(): void
    {
        self::assertInstanceOf(RestrictToFilter::class, F->RestrictTo('telegram'));
    }

    #[Test]
    public function F_static_commandEx_returns_commandEx_filter(): void
    {
        self::assertInstanceOf(OnCommandExFilter::class, F::commandEx('start'));
    }

    #[Test]
    public function F_static_cmd_alias_returns_command_filter(): void
    {
        self::assertInstanceOf(OnCommandFilter::class, F::cmd('start'));
    }

    #[Test]
    public function F_static_cmdx_alias_returns_command_filter(): void
    {
        self::assertInstanceOf(OnCommandExFilter::class, F::cmdx('start'));
    }

    #[Test]
    public function F_static_regex_alias_returns_regex_filter(): void
    {
        self::assertInstanceOf(OnRegExFilter::class, F::onRegEx('/^\d+$/'));
    }

    #[Test]
    public function F_static_regexp_alias_returns_regex_filter(): void
    {
        self::assertInstanceOf(OnRegExFilter::class, F::onRegExp('/^\d+$/'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §B.  CoreRouters Skill Integrity
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function CoreRouters_registers_all_documented_provisioners(): void
    {
        $expected = [
            'oncommand', 'commandex', 'cmd', 'cmdx',
            'ontext',
            'onregex', 'onregexp',
            'restrictto',
            'onsignal',
        ];

        foreach ($expected as $name) {
            self::assertTrue(
                FBrain::hasProvisioner($name),
                "Provisioner [{$name}] must be registered by CoreRouters::deploySkill()."
            );
        }
    }

    #[Test]
    public function provisioner_lookup_is_case_insensitive_via_F_static(): void
    {
        self::assertInstanceOf(OnCommandFilter::class, F::OnCommand('start'));
        self::assertInstanceOf(OnCommandFilter::class, F::oncommand('start'));
        self::assertInstanceOf(OnCommandFilter::class, F::ONCOMMAND('start'));
        self::assertInstanceOf(OnCommandFilter::class, F::oNcOmMaNd('start'));
    }

    #[Test]
    public function provisioner_lookup_is_case_insensitive_via_F_chain(): void
    {
        self::assertInstanceOf(OnCommandFilter::class, F->oncommand('start'));
        self::assertInstanceOf(OnCommandFilter::class, F->ONCOMMAND('start'));
    }

    #[Test]
    public function signal_provisioner_is_registered_though_broken_on_invocation(): void
    {
        // 📌 SKEPTICAL: registered → true. Invocation → would throw
        //    "Class SignalMatchFilter not found" until CoreRouters imports it.
        //    We assert the registration only — never invoke.
        self::assertTrue(FBrain::hasProvisioner('onsignal'));
    }

    // ═══════════════════════════════════════════════════════════════
    //  §C.  ResultsToRoute contract — provisioner route extraction
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function provisioner_command_filter_extracts_command_route(): void
    {
        $filter = F::OnCommand('prov_start');
        self::assertInstanceOf(ResultsToRoute::class, $filter);

        $routes = $filter->extractRoutes();
        self::assertNotEmpty($routes);
        self::assertSame(RouteMeta::TYPE_COMMAND, $routes[0]->kind);
        self::assertContains('/prov_start', $routes[0]->patterns);
    }

    #[Test]
    public function provisioner_command_filter_multi_commands_extract_all_patterns(): void
    {
        $filter = F::OnCommand(['go', 'run', 'walk']);
        $routes = $filter->extractRoutes();

        self::assertSame(RouteMeta::TYPE_COMMAND, $routes[0]->kind);
        self::assertContains('/go', $routes[0]->patterns);
        self::assertContains('/run', $routes[0]->patterns);
        self::assertContains('/walk', $routes[0]->patterns);
    }

    #[Test]
    public function provisioner_text_filter_extracts_text_route(): void
    {
        $filter = F::OnText('magic');
        self::assertInstanceOf(ResultsToRoute::class, $filter);

        $routes = $filter->extractRoutes();
        self::assertSame(RouteMeta::TYPE_TEXT, $routes[0]->kind);
        self::assertContains('magic', $routes[0]->patterns);
    }

    #[Test]
    public function provisioner_regex_filter_extracts_regex_route(): void
    {
        $filter = F::OnRegEx('/^\d{4}$/');
        self::assertInstanceOf(ResultsToRoute::class, $filter);

        $routes = $filter->extractRoutes();
        self::assertSame(RouteMeta::TYPE_REGEX, $routes[0]->kind);
        self::assertSame(['/^\d{4}$/'], $routes[0]->patterns);
    }

    #[Test]
    public function restrict_to_provisioner_does_NOT_implement_ResultsToRoute(): void
    {
        // 📌 SKEPTICAL: RestrictTo is a GUARD, not a route driver.
        //    If it implemented ResultsToRoute, using it via onMessage would
        //    produce "any platform" routes colliding with other patterns.
        $filter = F::RestrictTo('telegram');
        self::assertNotInstanceOf(ResultsToRoute::class, $filter);
    }

    #[Test]
    public function signal_provisioner_does_NOT_implement_ResultsToRoute(): void
    {
        // Same reasoning — Signal is content-type guard, not route driver.
        $filter = F::OnSignal('photo');
        self::assertNotInstanceOf(ResultsToRoute::class, $filter);
    }

    // ═══════════════════════════════════════════════════════════════
    //  §D.  End-to-end — provisioner as route driver (onMessage)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function provisioner_command_routes_through_onMessage(): void
    {
        $this->bot->hearCommand('p_cmd');
        self::assertTrue(
            $this->checkReplyContains('Provisioner cmd!'),
            'F::OnCommand(p_cmd) can not reach p_cmd handler.'
        );
    }

    #[Test]
    public function wrong_command_does_not_hit_provisioner_route(): void
    {
        $this->bot->hearCommand('definitely_not_p_cmd');

        self::assertFalse(
            $this->checkReplyContains('Provisioner cmd!'),
            'Wrong command must not reach p_cmd handler.'
        );
    }

    #[Test]
    public function instance_provisioner_routes_through_onMessage(): void
    {
        $this->bot->hearCommand('p_inst')
            ->assertReplied('Instance provisioner!');
    }

    #[Test]
    public function provisioner_text_routes_exact_match(): void
    {
        $this->bot->hearText('p_text')
            ->assertReplied('Provisioner text!');
    }

    #[Test]
    public function provisioner_text_does_not_match_prefix(): void
    {
        $this->bot->hearText('p_text_extra');

        self::assertFalse(
            $this->checkReplyContains('Provisioner text!'),
            'Text provisioner must be exact match — prefix must not fire.'
        );
    }

    #[Test]
    public function provisioner_regex_command_routes_year(): void
    {
        $this->bot->hearText('p_year:1403')
            ->assertReplied('Year provisioner!');
    }

    #[Test]
    public function provisioner_regex_accepts_different_year(): void
    {
        $this->bot->hearText('p_year:2024')
            ->assertReplied('Year provisioner!');
    }

    #[Test]
    public function provisioner_regex_rejects_bad_format(): void
    {
        $this->bot->hearText('p_year:abc');

        self::assertFalse(
            $this->checkReplyContains('Year provisioner!'),
            'Non-4-digit year must not match the regex route.'
        );
    }

    #[Test]
    public function provisioner_command_lowercase_form(): void
    {
        $this->bot->hearCommand('p_case')->assertReplied('Case-insensitive!');
    }

    // ═══════════════════════════════════════════════════════════════
    //  §F.  Composition pure tests (no routing involved)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function F_and_combines_provisioners_into_filter_adaptor(): void
    {
        $combined = F::and(F->OnCommand('provx'), F->RestrictTo('telegram'));

        self::assertInstanceOf(AndFilter::class, $combined);
        self::assertNotInstanceOf(OnCommandFilter::class, $combined);
        self::assertNotInstanceOf(RestrictToFilter::class, $combined);

        $combined2 = f_and(F->OnCommand('provyx'), F::RestrictTo('telegram'));

        self::assertInstanceOf(AndFilter::class, $combined2);
        self::assertNotInstanceOf(OnCommandFilter::class, $combined2);
        self::assertNotInstanceOf(RestrictToFilter::class, $combined2);
        self::assertInstanceOf(OnCommandFilter::class,  $combined2->children()[0]);
        self::assertInstanceOf(RestrictToFilter::class, $combined2->children()[1]);

    }

    #[Test]
    public function F_or_combines_provisioners_into_filter_adaptor(): void
    {
        $combined = f_or(F->OnCommand('x'), F::OnText('x'));

        self::assertInstanceOf(OrFilter::class, $combined);
        self::assertNotInstanceOf(OnTextFilter::class, $combined);
        self::assertNotInstanceOf(OnCommandFilter::class, $combined);
    }

    #[Test]
    public function F_not_wraps_provisioner_into_invert_filter(): void
    {
        $negated = F::not(F->OnCommand('forbidden'));

        self::assertInstanceOf(FilterAdaptor::class, $negated);
        self::assertNotInstanceOf(OnCommandFilter::class, $negated);
    }

    #[Test]
    public function unknown_as_prop_not_throws(): void
    {
        $fPropSeekOp = F::NonExiste58743534ntProvisioner_XYZ();

        self::assertInstanceOf(FilterAdaptor::class, $fPropSeekOp);
        self::assertInstanceOf(Filter::class, $fPropSeekOp);
        self::assertInstanceOf(MagicFilter::class, $fPropSeekOp);
        self::assertFalse($fPropSeekOp->isRoot());
    }

    #[Test]
    public function unknown_provisioner_with_arguments_throws(): void
    {
        $this->expectException(\BadMethodCallException::class);
        F::NonExistentProvisioner_XYZ('arg');
    }

    #[Test]
    public function F_gen_polymorphic_accepts_provisioner(): void
    {
        $cmdFilter = F->OnCommand('gen_cmd');
        self::assertInstanceOf(FilterAdaptor::class, $cmdFilter);
        self::assertInstanceOf(OnCommandFilter::class, $cmdFilter);

        $filter = F::gen($cmdFilter);
        self::assertInstanceOf(FilterAdaptor::class, $filter);
        self::assertInstanceOf(OnCommandFilter::class, $filter);
        self::assertSame($filter, $cmdFilter);
    }

    // ═══════════════════════════════════════════════════════════════
    //  Helpers
    // ═══════════════════════════════════════════════════════════════

    private function checkReplyContains(string $needle): bool
    {
        foreach ($this->bot->driver()->callsOf('sendMessage') as $call) {
            $text = $call['params']['text'] ?? $call['params']['message'] ?? '';
            $this->assertIsString($text);
            if (is_string($text) && str_contains($text, $needle)) {
                return true;
            }
        }
        return false;
    }

    private function assertReplyDoesNotContain(string $needle): void
    {
        foreach ($this->bot->driver()->callsOf('sendMessage') as $call) {
            $text = $call['params']['text'] ?? $call['params']['message'] ?? '';
            $this->assertIsString($text);
            $this->assertStringNotContainsString($needle, $text);
        }
    }
}

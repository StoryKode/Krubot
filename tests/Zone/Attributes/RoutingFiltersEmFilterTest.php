<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Attributes;

use KrubiK\Testability\KIllusionist;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\Group;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Testability\IllusionMetallurgy\VirtualIdentity;

use KrubiK\Invocation\{
    InvocationContext, Result
};

use KrubiK\Routing\RouteMeta;
use KrubiK\Filters\Core\Routing\ResultsToRoute;

use Krubot\Tests\Materials\Nexus\RoutingFiltersEmFilterNexus;
use KrubiK\Filters\Skills\Provisioners\RoutingFilters\{
    OnTextFilter,
    OnRegExFilter,
    OnTextRegExFilter,
    OnCommandFilter,
    OnCommandExFilter,
    AccessFilter,
    RestrictToFilter,
    ButtonFilter,
    SignalMatchFilter,
};

use InvalidArgumentException;

/**
 * ═══════════════════════════════════════════════════════════════════
 *  RoutingFiltersEmFilterTest
 *
 *  Integration tests for Routing Skill filters wired via #[EmFilter].
 *
 *  ── Testing strategy ────────────────────────────────────────────
 *  • AccessFilter   → KIllusionist integration (actingAs + maskAs)
 *  • RestrictTo     → KIllusionist integration (asPlatform)
 *  • SignalMatch    → KIllusionist integration (hearPhoto/hearDoc)
 *  • ButtonFilter   → unit-style via InvocationContext::ignite
 *                     (aux_data is not populated by default callback
 *                      payloads — see note below)
 *
 *  ── Key discovery ───────────────────────────────────────────────
 *  VirtualIdentity does NOT define isQuantumArchitect(), so the
 *  super-admin branch in AccessFilter is skipped during tests.
 *  All grants go through role / userId checks — matching the
 *  intent of `maskAs()` and `actingAs()` helpers.
 *
 *  ── Rejection assertions ────────────────────────────────────────
 *  assertTitanFilterRejected('Marker') checks that no outbound
 *  message contains 'Marker'. This survives fallback firing
 *  (fallback replies 'Fallback' which doesn't contain 'Marker').
 * ═══════════════════════════════════════════════════════════════════
 */
#[Group('krubot-smoke')]
#[Group('php82')]
#[Group('KIllusionist')]
#[Group('routing-filters')]
final class RoutingFiltersEmFilterTest extends TestCase
{
    private KIllusionist $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = KIllusionist::makeVision(
            app: $this->app,
            platform: 'telegram',
            nexuses: RoutingFiltersEmFilterNexus::class,
        );
        $this->bot->captureJackPoint();
    }

    // ═══════════════════════════════════════════════════════════
    //  AccessFilter — role-based grants
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function admin_role_passes_admin_emfilter(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->hearCommand('admin_em')
            ->assertTitanFilterPassed('Admin!');
    }

    #[Test]
    public function guest_rejected_by_admin_role_emfilter(): void
    {
        $this->bot->actingAsGuest()
            ->hearCommand('admin_em');

        $this->bot->assertTitanFilterRejected('Admin!');
    }

    #[Test]
    public function editor_role_rejected_by_admin_role_emfilter(): void
    {
        $this->bot
            ->actingAs(2002)->maskAs('editor')
            ->hearCommand('admin_em');

        $this->bot->assertTitanFilterRejected('Admin!');
    }

    #[Test]
    public function owner_role_passes_owner_emfilter(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('owner')
            ->hearCommand('owner_em')
            ->assertTitanFilterPassed('Owner!');
    }

    #[Test]
    public function admin_role_does_not_pass_owner_emfilter(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->hearCommand('owner_em');

        $this->bot->assertTitanFilterRejected('Owner!');
    }

    #[Test]
    public function admin_or_owner_accepts_admin(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->hearCommand('admin_or_owner_em')
            ->assertTitanFilterPassed('Admin or Owner!');
    }

    #[Test]
    public function admin_or_owner_accepts_owner(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('owner')
            ->hearCommand('admin_or_owner_em')
            ->assertTitanFilterPassed('Admin or Owner!');
    }

    #[Test]
    public function admin_or_owner_rejects_editor(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('editor')
            ->hearCommand('admin_or_owner_em');

        $this->bot->assertTitanFilterRejected('Admin or Owner!');
    }

    #[Test]
    public function admin_or_owner_rejects_guest(): void
    {
        $this->bot->actingAsGuest()
            ->hearCommand('admin_or_owner_em');

        $this->bot->assertTitanFilterRejected('Admin or Owner!');
    }

    // ═══════════════════════════════════════════════════════════
    //  AccessFilter — userId-based grants
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function user_2002_passes_user2002_emfilter(): void
    {
        $this->bot
            ->actingAs(2002)
            ->hearCommand('user2002_em')
            ->assertTitanFilterPassed('User 2002!');
    }

    #[Test]
    public function user_9999_rejected_by_user2002_emfilter(): void
    {
        $this->bot
            ->actingAs(9999)
            ->hearCommand('user2002_em');

        $this->bot->assertTitanFilterRejected('User 2002!');
    }

    #[Test]
    public function user_1_passes_user1_or_2002_emfilter(): void
    {
        $this->bot
            ->actingAs(1)
            ->hearCommand('user1or2002_em')
            ->assertTitanFilterPassed('User 1 or 2002!');
    }

    #[Test]
    public function user_2002_passes_user1_or_2002_emfilter(): void
    {
        $this->bot
            ->actingAs(2002)
            ->hearCommand('user1or2002_em')
            ->assertTitanFilterPassed('User 1 or 2002!');
    }

    #[Test]
    public function user_9999_rejected_by_user1_or_2002_emfilter(): void
    {
        $this->bot
            ->actingAs(9999)
            ->hearCommand('user1or2002_em');

        $this->bot->assertTitanFilterRejected('User 1 or 2002!');
    }

    // ═══════════════════════════════════════════════════════════
    //  RestrictToFilter — platform allow-list
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function telegram_passes_telegram_only_emfilter(): void
    {
        $this->bot->asPlatform('telegram')
            ->hearCommand('tg_em')
            ->assertTitanFilterPassed('TG only!');
    }

    #[Test]
    public function bale_rejected_by_telegram_only_emfilter(): void
    {
        $this->bot->asPlatform('bale')
            ->hearCommand('tg_em');

        $this->bot->assertTitanFilterRejected('TG only!');
    }

    #[Test]
    public function rubika_rejected_by_telegram_only_emfilter(): void
    {
        $this->bot->asPlatform('rubika')
            ->hearCommand('tg_em');

        $this->bot->assertTitanFilterRejected('TG only!');
    }

    #[Test]
    public function telegram_passes_telegram_or_bale_emfilter(): void
    {
        $this->bot->asPlatform('telegram')
            ->hearCommand('tg_or_bale_em')
            ->assertTitanFilterPassed('TG or Bale!');
    }

    #[Test]
    public function bale_passes_telegram_or_bale_emfilter(): void
    {
        $this->bot->asPlatform('bale')
            ->hearCommand('tg_or_bale_em')
            ->assertTitanFilterPassed('TG or Bale!');
    }

    #[Test]
    public function rubika_rejected_by_telegram_or_bale_emfilter(): void
    {
        $this->bot->asPlatform('rubika')
            ->hearCommand('tg_or_bale_em');

        $this->bot->assertTitanFilterRejected('TG or Bale!');
    }

    #[Test]
    public function allow_all_passes_on_telegram(): void
    {
        $this->bot->asPlatform('telegram')
            ->hearCommand('allow_all_em')
            ->assertTitanFilterPassed('Any platform!');
    }

    #[Test]
    public function allow_all_passes_on_rubika(): void
    {
        $this->bot->asPlatform('rubika')
            ->hearCommand('allow_all_em')
            ->assertTitanFilterPassed('Any platform!');
    }

    #[Test]
    public function allow_all_passes_for_guest(): void
    {
        $this->bot->actingAsGuest()
            ->hearCommand('allow_all_em')
            ->assertTitanFilterPassed('Any platform!');
    }

    // ═══════════════════════════════════════════════════════════
    //  AND chains — multiple #[EmFilter] attributes
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function admin_on_telegram_passes_and_chain(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->asPlatform('telegram')
            ->hearCommand('admin_tg')
            ->assertTitanFilterPassed('Admin on TG!');
    }

    #[Test]
    public function admin_on_bale_rejected_by_and_chain(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->asPlatform('bale')
            ->hearCommand('admin_tg');

        $this->bot->assertTitanFilterRejected('Admin on TG!');
    }

    #[Test]
    public function guest_on_telegram_rejected_by_and_chain(): void
    {
        $this->bot
            ->actingAsGuest()
            ->asPlatform('telegram')
            ->hearCommand('admin_tg');

        $this->bot->assertTitanFilterRejected('Admin on TG!');
    }

    #[Test]
    public function triple_and_chain_passes_when_all_three_conditions_hold(): void
    {
        $this->bot
            ->actingAs(2002)->maskAs('admin')
            ->asPlatform('telegram')
            ->hearCommand('admin_user2002_tg')
            ->assertTitanFilterPassed('Triple gate!');
    }

    #[Test]
    public function triple_and_chain_rejects_wrong_user(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->asPlatform('telegram')
            ->hearCommand('admin_user2002_tg');

        $this->bot->assertTitanFilterRejected('Triple gate!');
    }

    #[Test]
    public function triple_and_chain_rejects_wrong_platform(): void
    {
        $this->bot
            ->actingAs(2002)->maskAs('admin')
            ->asPlatform('bale')
            ->hearCommand('admin_user2002_tg');

        $this->bot->assertTitanFilterRejected('Triple gate!');
    }

    #[Test]
    public function triple_and_chain_rejects_wrong_role(): void
    {
        $this->bot
            ->actingAs(2002)->maskAs('editor')
            ->asPlatform('telegram')
            ->hearCommand('admin_user2002_tg');

        $this->bot->assertTitanFilterRejected('Triple gate!');
    }

    // ═══════════════════════════════════════════════════════════
    //  Structural — verify matched route carries expected filters
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function admin_em_route_has_one_filter(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->hearCommand('admin_em')
            ->assertRouteFilterCount(1);
    }

    #[Test]
    public function admin_tg_route_has_two_filters(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->asPlatform('telegram')
            ->hearCommand('admin_tg')
            ->assertRouteFilterCount(2);
    }

    #[Test]
    public function triple_gate_route_has_three_filters(): void
    {
        $this->bot
            ->actingAs(2002)->maskAs('admin')
            ->asPlatform('telegram')
            ->hearCommand('admin_user2002_tg')
            ->assertRouteFilterCount(3);
    }

    #[Test]
    public function admin_em_route_has_deferred_router_wrapper(): void
    {
        // #[EmFilter('AdminRole')] compiles to LateProvisionerFilter
        // — the AccessFilter provisioner is resolved lazily at dispatch time.
        // Behavioral tests (admin_role_passes_admin_emfilter) prove it works.
        $this->bot->actingAs(1)->maskAs('admin')
            ->hearCommand('admin_em')
            ->assertRouteHasFilter(\KrubiK\Filters\Builtin\LateProvisionerFilter::class);
    }

    #[Test]
    public function tg_em_route_has_deferred_router_wrapper(): void
    {
        $this->bot->asPlatform('telegram')
            ->hearCommand('tg_em')
            ->assertRouteHasFilter(\KrubiK\Filters\Builtin\LateProvisionerFilter::class);
    }

    // ═══════════════════════════════════════════════════════════
    //  Mask with multiple roles
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function mask_with_multiple_roles_passes_admin_gate(): void
    {
        $this->bot
            ->actingAs(1)->maskAs(['admin', 'owner'])
            ->hearCommand('admin_em')
            ->assertTitanFilterPassed('Admin!');
    }

    #[Test]
    public function mask_with_multiple_roles_passes_owner_gate(): void
    {
        $this->bot
            ->actingAs(1)->maskAs(['admin', 'owner'])
            ->hearCommand('owner_em')
            ->assertTitanFilterPassed('Owner!');
    }

    #[Test]
    public function mask_with_multiple_roles_passes_admin_or_owner_gate(): void
    {
        $this->bot
            ->actingAs(1)->maskAs(['admin', 'owner'])
            ->hearCommand('admin_or_owner_em')
            ->assertTitanFilterPassed('Admin or Owner!');
    }

    // ═══════════════════════════════════════════════════════════
    //  Fallback sanity — rejections land on fallback
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function rejected_guest_falls_through_to_fallback(): void
    {
        $this->bot->actingAsGuest()
            ->hearCommand('admin_em')
            ->assertReplied('Fallback');
    }

    #[Test]
    public function rejected_platform_falls_through_to_fallback(): void
    {
        $this->bot->asPlatform('bale')
            ->hearCommand('tg_em')
            ->assertReplied('Fallback');
    }

    // ═══════════════════════════════════════════════════════════
    //  SignalMatchFilter — signal presence guard
    // ═══════════════════════════════════════════════════════════

    /**
     * Note: if `hearPhoto()` produces a message whose `photo` field
     * is resolvable via InvocationContext, SignalMatchFilter('photo')
     * will pass. This depends on the Message DTO exposing `photo`
     * via data_get — the same mechanism that makes `#[Receive(Signal::Photo)]`
     * work in BasicRoutesNexusTest.
     */
    #[Test]
    public function photo_signal_passes_photo_emfilter(): void
    {
        $this->bot->hearPhoto()
            ->assertTitanFilterPassed('Photo received!');
    }

    #[Test]
    public function document_signal_passes_doc_emfilter(): void
    {
        $this->bot->hearDocument('file.pdf')
            ->assertTitanFilterPassed('Doc received!');
    }

    // ═══════════════════════════════════════════════════════════
    //  ButtonFilter — unit-level tests
    //
    //  ButtonFilter inspects `aux_data.button_id` / `aux_data.callback_data`
    //  which is NOT populated by KIllusionist's default callback payload.
    //  We verify the filter's contract directly via InvocationContext::ignite.
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function button_filter_exact_match_on_aux_data(): void
    {
        $filter = ButtonFilter::make('buy');
        $ctx    = InvocationContext::ignite([
            'aux_data' => ['button_id' => 'buy'],
        ]);

        self::assertTrue($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function button_filter_rejects_wrong_button_id(): void
    {
        $filter = ButtonFilter::make('buy');
        $ctx    = InvocationContext::ignite([
            'aux_data' => ['button_id' => 'sell'],
        ]);

        self::assertFalse($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function button_filter_regex_match_returns_groups_array(): void
    {
        $filter = ButtonFilter::make('/^menu:(\d+)$/', regex: true);
        $ctx    = InvocationContext::ignite([
            'aux_data' => ['button_id' => 'menu:42'],
        ]);

        $result = $filter([], ['fc' => $ctx]);

        self::assertIsArray($result);
        self::assertArrayHasKey('button_match', $result);
        self::assertSame('42', $result['button_match'][1]);
    }

    #[Test]
    public function button_filter_rejects_when_aux_data_missing(): void
    {
        $filter = ButtonFilter::make('buy');
        $ctx    = InvocationContext::ignite(['message' => ['text' => 'hi']]);

        self::assertFalse($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function button_filter_callback_guard_rejects_when_no_aux_data(): void
    {
        // Integration: KIllusionist's hearCallback does not populate aux_data,
        // so the BuyButton guard will reject. The action falls through.
        $this->bot->hearCallback('buy_em');

        // BuyButton guard rejected → handler didn't answerCallbackQuery
        $calls = $this->bot->driver()->callsOf('answerCallbackQuery');
        self::assertSame(
            [],
            $calls,
            'ButtonFilter guard must reject callback without aux_data; handler should not have replied.'
        );
    }

    // ═══════════════════════════════════════════════════════════
    //  SignalMatchFilter — unit-level (independent of KIllusionist)
    // ═══════════════════════════════════════════════════════════

    #[Test]
    public function signal_match_filter_matches_photo_field(): void
    {
        $filter = SignalMatchFilter::make('photo');
        $ctx    = InvocationContext::ignite([
            'photo' => [['file_id' => 'abc']],
        ]);

        self::assertTrue($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function signal_match_filter_rejects_when_signal_absent(): void
    {
        $filter = SignalMatchFilter::make('photo');
        $ctx    = InvocationContext::ignite([
            'text' => 'hello',
        ]);

        self::assertFalse($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function signal_match_filter_visual_alias_matches_photo(): void
    {
        // ALIASES: visual → photo
        $filter = SignalMatchFilter::make('visual');
        $ctx    = InvocationContext::ignite([
            'photo' => [['file_id' => 'abc']],
        ]);

        self::assertTrue($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function signal_match_filter_multi_signals_any_match(): void
    {
        $filter = SignalMatchFilter::make(['photo', 'document']);
        $ctx    = InvocationContext::ignite([
            'document' => ['file_id' => 'xyz'],
        ]);

        self::assertTrue($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function on_command_filter_extracts_command_route(): void
    {
        $filter = OnCommandFilter::make('start');
        $routes = $filter->extractRoutes();

        self::assertCount(1, $routes);
        self::assertSame(RouteMeta::TYPE_COMMAND, $routes[0]->kind);
        self::assertSame(['/start'], $routes[0]->patterns);
    }

    #[Test]
    public function on_command_ex_filter_extracts_regex_when_allow_no_prefix(): void
    {
        $filter = OnCommandExFilter::make('help', ['/', '!'], allowNoPrefix: true);
        $routes = $filter->extractRoutes();

        self::assertCount(2, $routes);
        self::assertSame(RouteMeta::TYPE_COMMAND, $routes[0]->kind);
        self::assertSame(RouteMeta::TYPE_REGEX,   $routes[1]->kind);
    }

    #[Test]
    public function on_regex_filter_extracts_regex_route(): void
    {
        $filter = OnRegExFilter::make('/^\d+$/');
        $routes = $filter->extractRoutes();

        self::assertSame(RouteMeta::TYPE_REGEX, $routes[0]->kind);
        self::assertSame(['/^\d+$/'], $routes[0]->patterns);
    }

    #[Test]
    public function on_text_filter_extracts_text_route_with_ignore_case_option(): void
    {
        $filter = OnTextFilter::make('Hello', ignoreCase: true);
        $routes = $filter->extractRoutes();

        self::assertSame(RouteMeta::TYPE_TEXT, $routes[0]->kind);
        self::assertSame(['hello'], $routes[0]->patterns);
        self::assertTrue($routes[0]->options['ignore_case']);
    }

    #[Test]
    public function on_text_regex_filter_extracts_regex_route_with_text_only_option(): void
    {
        $filter = OnTextRegExFilter::make('/^\d+$/');
        $routes = $filter->extractRoutes();

        self::assertSame(RouteMeta::TYPE_REGEX, $routes[0]->kind);
        self::assertTrue($routes[0]->options['text_only']);
    }

    #[Test]
    public function on_command_filter_throws_on_empty_commands(): void
    {
        $this->expectException(InvalidArgumentException::class);
        OnCommandFilter::make([]);
    }

    #[Test]
    public function on_regex_filter_throws_on_invalid_regex(): void
    {
        $this->expectException(InvalidArgumentException::class);
        OnRegExFilter::make('[unclosed');
    }

    #[Test]
    public function on_text_regex_filter_throws_on_invalid_regex(): void
    {
        $this->expectException(InvalidArgumentException::class);
        OnTextRegExFilter::make('[unclosed');
    }

    #[Test]
    public function button_filter_throws_on_invalid_regex(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ButtonFilter::make('[unclosed', regex: true);
    }

    #[Test]
    public function signal_detect_and_presence_map_agree_for_every_signal(): void
    {
        $rc = new \ReflectionClassConstant(SignalMatchFilter::class, 'PRESENCE_MAP');
        $signalPresenceMap = $rc->getValue(); // ref. ignores that SignalMatchFilter::PRESENCE_MAP is actually private ;)
    
        foreach ($signalPresenceMap as $prop => $expected) {

            // برای هر PRESENCE_MAP، یک پیام مصنوعی با آن property بساز
            // و بررسی کن که هم Signal::detect و هم presence-map همان signalKey را می‌دهند
            $ctx = InvocationContext::ignite([$prop => 'x']);
            $filter = SignalMatchFilter::make($expected);
    
            self::assertTrue(
                $filter([], ['fc' => $ctx]),
                "Signal '{$expected}' (property '{$prop}') should match"
            );
        }
    }

    #[Test]
    public function access_filter_allows_when_role_matches(): void
    {
        // 🗡️ Special Knife:
        //   1. Real Krubot kernel (satisfies InvocationContext::make(bot:) type)
        //   2. VirtualIdentity::make(1, ['admin']) → hasAnyRole('admin') === true
        //   3. isQuantumArchitect() absent → branch 1 skipped
        //   4. quantumIdentityKey() === 1 → branch 2 not reached (role matches first)
        $kernel   = $this->bot->kernel();
        $identity = VirtualIdentity::make(1, ['admin']);
        $kernel->resolveUsersUsing(static fn () => $identity);

        $ctx    = InvocationContext::make(bot: $kernel);
        $filter = AccessFilter::make(['admin'], []);

        self::assertTrue($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function access_filter_denies_when_role_does_not_match(): void
    {
        $kernel   = $this->bot->kernel();
        $identity = VirtualIdentity::make(1, ['editor']);
        $kernel->resolveUsersUsing(static fn () => $identity);

        $ctx    = InvocationContext::make(bot: $kernel);
        $filter = AccessFilter::make(['admin'], []);

        self::assertFalse($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function access_filter_uses_quantum_identity_key_for_userid_match(): void
    {
        // 🗡️ The Knife in action:
        //   - sender_id = '9999' (mismatch with '2002')
        //   - quantumIdentityKey() === '2002' (match)
        //   → branch 2 MUST use quantumIdentityKey(), not raw sender_id
        $kernel   = $this->bot->kernel();
        $identity = VirtualIdentity::make(2002, []);
        $kernel->resolveUsersUsing(static fn () => $identity);

        $ctx    = InvocationContext::make(
            bot:      $kernel,
            injected: ['senderId' => '9999'],   // intentionally mismatched
        );
        $filter = AccessFilter::make([], ['2002']);

        self::assertTrue($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function access_filter_denies_when_quantum_identity_key_does_not_match(): void
    {
        $kernel   = $this->bot->kernel();
        $identity = VirtualIdentity::make(9999, []);
        $kernel->resolveUsersUsing(static fn () => $identity);

        $ctx    = InvocationContext::make(bot: $kernel);
        $filter = AccessFilter::make([], ['2002']);

        self::assertFalse($filter([], ['fc' => $ctx]));
    }

    #[Test]
    public function access_filter_with_empty_roles_and_user_ids_denies_non_superadmin(): void
    {
        $filter = AccessFilter::make([], []);
        $ctx = InvocationContext::ignite(['sender_id' => '1']);

        self::assertFalse($filter([], ['fc' => $ctx]));
    }
}

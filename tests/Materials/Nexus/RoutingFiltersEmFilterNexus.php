<?php

declare(strict_types=1);

namespace Krubot\Tests\Materials\Nexus;

use KrubiK\Krubot;
use KrubiK\Enums\Signal;
use KrubiK\Attributes\{
    OnCommand,
    Action,
    Receive,
    Fallback,
    EmFilter,
};
use KrubiK\Helpers\JackPoint;
use KrubiK\Filters\Skills\Provisioners\RoutingFilters\{
    AccessFilter,
    RestrictToFilter,
    ButtonFilter,
    SignalMatchFilter,
};

/**
 * ═══════════════════════════════════════════════════════════════════
 *  RoutingFiltersEmFilterNexus
 *
 *  Wires Routing Skill filters into #[EmFilter] named factories
 *  using PHP 8.2+ attribute syntax (no closures in attributes).
 *
 *  ── Factory registration ────────────────────────────────────────
 *  All named factories are registered in hooks() via:
 *      JackPoint::F()->def('<Name>', <FilterAdaptor instance>)
 *
 *  hooks() is called automatically during Kernel::integrateNexus().
 *
 *  ── Filters covered ─────────────────────────────────────────────
 *  AccessFilter       → role-based AND userId-based grants
 *  RestrictToFilter   → single, multi, wildcard platforms
 *  SignalMatchFilter  → photo / doc signal presence
 *  ButtonFilter       → callback aux_data guard (integration may
 *                       require special payload; unit-tested separately)
 * ═══════════════════════════════════════════════════════════════════
*/
final class RoutingFiltersEmFilterNexus
{
    /**
     * Register every routing filter as a named EmFilter factory.
     *
     * Called once by Krubot's nexus integration loop. Each def() call
     * replaces any previous binding under the same name (idempotent).
     */
    public function hooks(): void
    {
        // ── AccessFilter — role grants ────────────────────────────
        JackPoint::F()
            ->def('AdminRole',    static fn() => AccessFilter::make(['admin'], []))
            ->def('OwnerRole',    static fn() => AccessFilter::make(['owner'], []))
            ->def('AdminOrOwner', static fn() => AccessFilter::make(['admin', 'owner'], []));

        // ── AccessFilter — userId grants ──────────────────────────
        JackPoint::F()
            ->def('UserId2002',      static fn() => AccessFilter::make([], ['2002']))
            ->def('UserId1Or2002',   static fn() => AccessFilter::make([], ['1', '2002']));

        // ── RestrictToFilter — platform allow-list ────────────────
        JackPoint::F()
            ->def('TelegramOnly',      static fn() => RestrictToFilter::make('telegram'))
            ->def('BaleOnly',          static fn() => RestrictToFilter::make('bale'))
            ->def('TelegramOrBale',    static fn() => RestrictToFilter::make(['telegram', 'bale']))
            ->def('AllowAllPlatforms', static fn() => RestrictToFilter::make('*'));

        // ── SignalMatchFilter — signal presence ───────────────────
        JackPoint::F()
            ->def('PhotoSignal', static fn() => SignalMatchFilter::make('photo'))
            ->def('DocSignal',   static fn() => SignalMatchFilter::make('document'));

        // ── ButtonFilter — callback aux_data guard ────────────────
        JackPoint::F()
            ->def('BuyButton',    static fn() => ButtonFilter::make('buy'))
            ->def('MenuRegexBtn', static fn() => ButtonFilter::make('/^menu:\d+$/', regex: true));
    }

    // ═══════════════════════════════════════════════════════════
    //  AccessFilter (role-based) — via #[EmFilter]
    // ═══════════════════════════════════════════════════════════

    #[OnCommand('admin_em')]
    #[EmFilter('AdminRole')]
    public function adminGate(Krubot $bot): bool
    {
        $bot->reply('Admin!')->send();
        return true;
    }

    #[OnCommand('owner_em')]
    #[EmFilter('OwnerRole')]
    public function ownerGate(Krubot $bot): bool
    {
        $bot->reply('Owner!')->send();
        return true;
    }

    #[OnCommand('admin_or_owner_em')]
    #[EmFilter('AdminOrOwner')]
    public function adminOrOwnerGate(Krubot $bot): bool
    {
        $bot->reply('Admin or Owner!')->send();
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    //  AccessFilter (userId-based) — via #[EmFilter]
    // ═══════════════════════════════════════════════════════════

    #[OnCommand('user2002_em')]
    #[EmFilter('UserId2002')]
    public function user2002Gate(Krubot $bot): bool
    {
        $bot->reply('User 2002!')->send();
        return true;
    }

    #[OnCommand('user1or2002_em')]
    #[EmFilter('UserId1Or2002')]
    public function user1Or2002Gate(Krubot $bot): bool
    {
        $bot->reply('User 1 or 2002!')->send();
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    //  RestrictToFilter — via #[EmFilter]
    // ═══════════════════════════════════════════════════════════

    #[OnCommand('tg_em')]
    #[EmFilter('TelegramOnly')]
    public function telegramGate(Krubot $bot): bool
    {
        $bot->reply('TG only!')->send();
        return true;
    }

    #[OnCommand('tg_or_bale_em')]
    #[EmFilter('TelegramOrBale')]
    public function tgOrBaleGate(Krubot $bot): bool
    {
        $bot->reply('TG or Bale!')->send();
        return true;
    }

    #[OnCommand('allow_all_em')]
    #[EmFilter('AllowAllPlatforms')]
    public function allowAllPlatforms(Krubot $bot): bool
    {
        $bot->reply('Any platform!')->send();
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    //  AND chains — multiple #[EmFilter] attributes
    // ═══════════════════════════════════════════════════════════

    #[OnCommand('admin_tg')]
    #[EmFilter('AdminRole')]
    #[EmFilter('TelegramOnly')]
    public function adminTelegramOnly(Krubot $bot): bool
    {
        $bot->reply('Admin on TG!')->send();
        return true;
    }

    #[OnCommand('admin_user2002_tg')]
    #[EmFilter('AdminRole')]
    #[EmFilter('UserId2002')]
    #[EmFilter('TelegramOnly')]
    public function adminUser2002Telegram(Krubot $bot): bool
    {
        $bot->reply('Triple gate!')->send();
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    //  SignalMatchFilter — signal presence guard
    // ═══════════════════════════════════════════════════════════

    #[Receive(Signal::Photo)]
    #[EmFilter('PhotoSignal')]
    public function photoWithEmFilter(Krubot $bot): bool
    {
        $bot->reply('Photo received!')->send();
        return true;
    }

    #[Receive(Signal::Document)]
    #[EmFilter('DocSignal')]
    public function documentWithEmFilter(Krubot $bot): bool
    {
        $bot->reply('Doc received!')->send();
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    //  ButtonFilter — callback aux_data guard
    // ═══════════════════════════════════════════════════════════

    #[Action('buy_em')]
    #[EmFilter('BuyButton')]
    public function buyCallbackWithGuard(Krubot $bot): bool
    {
        $bot->answerCallbackQuery(['text' => 'Buy!']);
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    //  Fallback — catches everything that didn't match
    // ═══════════════════════════════════════════════════════════

    #[Fallback]
    public function fallback(Krubot $bot): bool
    {
        $bot->reply('Fallback')->send();
        return true;
    }
}

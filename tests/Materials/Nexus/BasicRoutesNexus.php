<?php
declare(strict_types=1);

namespace Krubot\Tests\Materials\Nexus;

use KrubiK\Krubot;
use KrubiK\Enums\Signal;
use KrubiK\Attributes\{
    OnCommand,
    OnText,
    OnRegEx,
    OnInlineQuery,
    Receive,
    Name,
    Action,
    Fallback,
    FallbackOn,
    Access,
    Block,
    AdminIds,
    RestrictTo,
    When,
    ForceJoin,
    Validate,
    RuleSet,
};
use KrubiK\Keyboard\{Keyboard, PowerButton};

use Krubot\Tests\Materials\Conversation\SurveyConversation;

/**
 * Minimal Nexus covering BasicRoutes + Guards.
 * Only PHP 8.2+ compatible. Closure-EmFilter lives in EmClosureTestNexus that works on PHP 8.5+.
 */
final class BasicRoutesNexus
{
    // ═══════════════ BASIC ROUTING ═══════════════

    #[OnCommand('start')]
    #[Block('banned')]   // used by test_Block (banned user)
    public function start(Krubot $bot): bool
    {
        $bot->reply('Welcome')->send();
        return true;
    }

    #[OnText('hello')]
    public function hello(Krubot $bot): bool
    {
        $bot->reply('Hello!')->send();
        return true;
    }

    #[OnText('سلام')]
    public function helloFa(Krubot $bot): bool
    {
        $bot->reply('Hi!')->send();
        return true;
    }

    #[OnRegEx('/^\d{4}$/')]
    #[Name('test-xop-name')]
    public function year(Krubot $bot): bool
    {
        $bot->reply('Year: ' . $bot->cleanText())->send();
        return true;
    }

    #[OnInlineQuery]
    public function inlineSearch(Krubot $bot): bool
    {
        // $bot->reply('InlineSearch:: OnInlineQuery')->send();
        return true;   // inline query has no sendMessage in fake
    }

    #[Receive(Signal::Photo)]
    public function receivePhoto(Krubot $bot): bool
    {
        return true;
    }

    #[Receive(Signal::Document)]
    public function receiveDocument(Krubot $bot): bool
    {
        return true;
    }

    #[Action('menu')]
    public function menuOne(Krubot $bot): bool
    {
        $bot->answerCallbackQuery(['text' => 'OK']);
        return true;
    }

    #[Receive(Signal::ChatJoinRequest)]
    public function joinRequest(Krubot $bot): bool
    {
        return true;
    }

    #[Receive(Signal::NewMembers)]
    public function newMembers(Krubot $bot): bool
    {
        return true;
    }

    #[Action('buy')]
    public function buy(Krubot $bot): bool
    {
        return true;
    }

    #[Action('menu_open')]
    public function menuOpen(Krubot $bot): bool
    {
        $bot->answerCallbackQuery();

        $menu = Keyboard::make()
            ->hybridRow(                                    // ردیف ۱ | line 1
                PowerButton::simple('buy',        '🛒 Buy')
            )->hybridRow(                                   // ردیف ۲ | line 2
                PowerButton::simple('menu_close', '✖ Close')
            );

        $bot->edit((int) $bot->findMessageId())
            ->message('Menu opened')
            ->keyboard($menu)
            ->send();

        return true;
    }

    #[OnCommand('survey')]
    public function survey(Krubot $bot): bool
    {
        $bot->startConversation(SurveyConversation::class);
        return true;
    }

    // ═══════════════ PLATFORM RESTRICTION ═══════════════

    #[OnCommand('tg_only')]
    #[RestrictTo('telegram')]
    public function telegramOnly(Krubot $bot): bool
    {
        $bot->reply('TG only')->send();
        return true;
    }

    // ═══════════════ SIMPLE FILTER-READY COMMANDS ═══════════════

    #[OnCommand('filtered')]
    public function filtered(Krubot $bot): bool
    {
        $bot->reply('Filtered ok')->send();
        return true;
    }

    // ═══════════════ ACCESS CONTROL ═══════════════

    #[OnCommand('admin_panel')]
    #[Access('admin')]
    public function adminPanel(Krubot $bot): bool
    {
        $bot->reply('Admin panel')->send();
        return true;
    }

    #[OnCommand('god_mode')]
    #[AdminIds(1, 42)]
    public function godMode(Krubot $bot): bool
    {
        $bot->reply('God mode')->send();
        return true;
    }

    // ═══════════════ WHEN GUARD (state) ═══════════════

    #[OnRegEx('/^(Ali|Bob)$/')]
    #[When('askName')]
    public function whenAskName(Krubot $bot): bool
    {
        $bot->reply('Nice to meet you ' . $bot->text())->send();
        return true;
    }

    // ═══════════════ FORCE JOIN ═══════════════

    #[OnCommand('forcejoin_test')]
    #[ForceJoin('','@krubot_test_channel')]
    public function forceJoinTest(Krubot $bot): bool
    {
        $bot->reply('Joined!')->send();
        return true;
    }

    // ═══════════════ VALIDATION ═══════════════

    /**
     * Uses a prefix to avoid greedy catch-all conflicts.
     * For assertValidationFailed / Passed, call:
     *   hearText('email:not-an-email')   → fails
     *   hearText('email:a@b.com')        → passes
    */
    #[OnRegEx('/^email:(?<email>.+)$/')]
    #[Validate('email', 'email')]
    public function validateEmail(Krubot $bot): bool
    {
        $bot->reply('Email ok')->send();
        return true;
    }

    // ═══════════════ RULESET ═══════════════

    #[RuleSet('ruled', rules: ['required', 'min:2'])]
    #[OnCommand('ruled')]
    public function ruledCommand(Krubot $bot): bool
    {
        $bot->reply('Ruled ok')->send();
        return true;
    }    

    #[Fallback]
    public function fallback(Krubot $bot): bool
    {
        $bot->reply('Unknown input')->send();
        return true;
    }

    #[FallbackOn('photo')]
    public function photoFallback(Krubot $bot): bool
    {
        return true;
    }

}

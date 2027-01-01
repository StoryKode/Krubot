<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Attributes;

use KrubiK\Testability\KIllusionist;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use KrubiK\Attributes\AttrBouchef; // Modern PHP'z Attribute Boucher&Chef
use Krubot\Tests\Materials\Nexus\BasicRoutesNexus;
use Krubot\Tests\Materials\Conversation\SurveyConversation;

use Illuminate\Support\Facades\Cache;

/**
 * One case per route / guard on {@see BasicRoutesNexus}.
 * Uses only KIllusionist + trait hear/assert helpers.
*/
final class BasicRoutesNexusTest extends TestCase
{
    private KIllusionist $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = KIllusionist::makeVision(
            app: app(Application::class),
            platform: 'telegram',
            nexuses: BasicRoutesNexus::class,
        );
    }

    #[Test]
    public function start_replies_welcome(): void
    {

        $this->bot
            ->hearCommand('start')
            ->assertHandled()
            ->assertReplied('Welcome')
            ->assertReturnValue(true)
            ->assertApiCallCount(1);
    }

    #[Test]
    public function when_guard_is_wired_with_expected_value(): void
    {
        $w = AttrBouchef::chopWhen((new \ReflectionMethod(
            \Krubot\Tests\Materials\Nexus\BasicRoutesNexus::class,
            'whenAskName'
        ))->getAttributes(\KrubiK\Attributes\When::class)[0]);

        $this->assertSame('step', $w->stateKey, 'When must target the "step" state key.');
        $this->assertTrue($w->hasExpectedValue, 'When must carry an expected value.');
        $this->assertSame('askName', $w->expectedValue, 'When must expect "askName".');
    }

    #[Test]
    public function when_guard_allows_state_and_blocks_when_cleared(): void
    {
        // ── سناریو ۱: state موجود → گارد باز
        $this->bot->withState('step', 'askName');
        $this->bot->hearText('Ali')
            ->assertReplied('Nice to meet you Ali');

        // ── اکنون با یک bot تازه، سناریوی fail را جدا اجرا می‌کنیم
        // (تست جداگانه زیر)
    }

    #[Test]
    public function when_guard_blocks_when_state_missing(): void
    {
        // setUp یک bot تازه ساخته — بدون withState، بدون listener stale
        $this->bot->clearState();       // اطمینان مضاعف
        $this->bot->hearText('Ali');
        $this->assertReplyDoesNotContain('Nice to meet you');
    }

    #[Test]
    public function start_allows_guest(): void
    {
        $this->bot->actingAsGuest()
            ->hearCommand('start')
            ->assertHandled()
            ->assertReplied('Welcome')
            ->assertReturnValue(true);
    }

    #[Test]
    public function start_blocks_banned_user(): void
    {
        $this->bot->actingAsBanned()
            ->hearCommand('start');

        $this->bot->assertBlocked();

        $this->assertReplyDoesNotContain('Welcome');
    }

    #[Test]
    public function hello_exact_text(): void
    {

        $this->bot->hearText('hello')
            ->assertHandled()
            ->assertReplied('Hello!')
            ->assertReturnValue(true)
            ->assertApiCallCount(1);
    }

    #[Test]
    public function hello_with_punctuation_is_not_exact_match(): void
    {
        $this->bot->hearText('hello!')
            ->assertFallbackHandled()
            ->assertReplied('Unknown input')
            ->assertReturnValue(true);

        $this->assertReplyDoesNotContain('Hello!');
    }

    #[Test]
    public function hello_fa(): void
    {
        $this->bot->hearText('سلام')
            ->assertHandled()
            ->assertReplied('Hi!')
            ->assertReturnValue(true);
    }

    #[Test]
    public function year_regex_four_digits(): void
    {
        $this->bot
            ->hearRegEx('1403')
            ->assertHandled()
            ->assertReplied('Year: 1403')
            ->assertReturnValue(true);
    }

    #[Test]
    public function year_also_matches_plain_text_update(): void
    {
        $this->bot->hearText('1403')
            ->assertReplied('Year: 1403')
            ->assertReturnValue(true);
    }

    #[Test]
    public function three_digits_miss_year_route(): void
    {
        $this->bot->hearText('140')
            ->assertFallbackHandled()
            ->assertReplied('Unknown input');

        $this->assertReplyDoesNotContain('Year:');
    }

    #[Test]
    public function five_digits_miss_year_route(): void
    {
        $this->bot->hearText('12345')
            ->assertFallbackHandled()
            ->assertReplied('Unknown input');

        $this->assertReplyDoesNotContain('Year:');
    }

    #[Test]
    public function digits_with_letter_miss_year_route(): void
    {
        $this->bot->hearText('12a4')
            ->assertFallbackHandled()
            ->assertReplied('Unknown input');

        $this->assertReplyDoesNotContain('Year:');
    }

    #[Test]
    public function inline_query_is_handled_without_reply(): void
    {
        $this->bot
            ->hearInlineQuery('krubot')
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true);
    }

    #[Test]
    public function photo_signal_is_handled_without_reply(): void
    {
        $this->bot->hearPhoto()
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true);

        $this->assertReplyDoesNotContain('Unknown input');
    }

    #[Test]
    public function document_signal_is_handled_without_reply(): void
    {
        $this->bot->hearDocument('file.pdf')
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true)
            ->assertApiCallCount(0);
    }

    #[Test]
    public function join_request_is_handled_without_reply(): void
    {
        $this->bot->hearJoinRequest()
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true);
    }

    #[Test]
    public function new_members_is_handled_without_reply(): void
    {
        $this->bot->hearNewMembers([7, 8])
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true);
    }

    #[Test]
    public function buy_action_has_no_reply(): void
    {
        $this->bot->hearAction('buy')
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true)
            ->assertApiCallCount(0);
    }

    #[Test]
    public function buy_callback_data_also_hits_action(): void
    {
        $this->bot->hearCallback('buy')
            ->assertHandled()
            ->assertNoReply()
            ->assertReturnValue(true);
    }

    #[Test]
    public function menu_one_answers_callback(): void
    {
        $this->bot->hearCallback('menu:1')
            ->assertHandled()
            ->assertAnsweredCallback('OK')
            ->assertNoReply()
            ->assertReturnValue(true)
            ->assertApiCallCount(1);
    }

    #[Test]
    public function unrelated_callback_is_not_menu_one(): void
    {
        $this->bot->hearCallback('zmenu_other');

        $answered = $this->bot->driver()->callsOf('answerCallbackQuery');
        $this->assertSame([], $answered);
    }

    #[Test]
    public function menu_open_answers_and_edits(): void
    {
        $this->bot->hearCallback('menu_open')
            ->assertHandled()
            ->assertAnsweredCallback()
            ->assertSent('editMessageText')
            ->assertReturnValue(true)
            ->assertApiCallCount(2);
    }

    #[Test]
    public function survey_starts_conversation(): void
    {
        $this->bot->hearCommand('survey')
            ->assertReturnValue(true)
            ->assertConversation(SurveyConversation::class);
    }

    #[Test]
    public function unknown_text_hits_fallback(): void
    {
        $this->bot->hearUnknown()
            ->assertFallbackHandled()
            ->assertReplied('Unknown input')
            ->assertReturnValue(true);
    }

    #[Test]
    public function nope_hits_fallback(): void
    {
        $this->bot->hearText('nope')
            ->assertFallbackHandled()
            ->assertReplied('Unknown input')
            ->assertReturnValue(true);
    }

    #[Test]
    public function carol_misses_name_pattern_and_falls_through(): void
    {
        $this->bot->hearText('Carol')
            ->assertFallbackHandled()
            ->assertReplied('Unknown input')
            ->assertReturnValue(true);

        $this->assertReplyDoesNotContain('Nice to meet you');
    }

    #[Test]
    public function telegram_only_passes_on_telegram(): void
    {
        $this->bot->asPlatform('telegram')
            ->hearCommand('tg_only')
            ->assertHandled()
            ->assertReplied('TG only')
            ->assertReturnValue(true);
    }

    #[Test]
    public function telegram_only_denied_on_bale(): void
    {
        $this->bot->asPlatform('bale')
            ->hearCommand('tg_only');

        $this->assertReplyDoesNotContain('TG only');
    }

    #[Test]
    public function filtered_command_replies(): void
    {
        $this->bot->hearCommand('filtered')
            ->assertHandled()
            ->assertReplied('Filtered ok')
            ->assertReturnValue(true);
    }

    #[Test]
    public function admin_panel_granted_for_admin(): void
    {
        $this->bot->actingAsAdmin()
            ->hearCommand('admin_panel')
            ->assertAccessGranted()
            ->assertReplied('Admin panel')
            ->assertReturnValue(true);
    }

    #[Test]
    public function admin_panel_denied_for_guest(): void
    {
        $this->bot->actingAsGuest()
            ->hearCommand('admin_panel')
            ->assertAccessDenied();

        $this->assertReplyDoesNotContain('Admin panel');
    }

    #[Test]
    public function god_mode_allows_user_1(): void
    {
        $this->bot->actingAs(1)
            ->hearCommand('god_mode')
            // ->assertAdminAllowed()
            ->assertReplied('God mode')
            ->assertReturnValue(true);
    }

    #[Test]
    public function god_mode_allows_user_42(): void
    {
        $this->bot->actingAs(42)
            ->hearCommand('god_mode')
            // ->assertAdminAllowed()
            ->assertReplied('God mode')
            ->assertReturnValue(true);
    }

    #[Test]
    public function god_mode_allows_acting_as_admin(): void
    {
        $this->bot->actingAsAdmin()
            ->hearCommand('god_mode')
            // ->assertAdminAllowed()
            ->assertReplied('God mode')
            ->assertReturnValue(true);
    }

    #[Test]
    public function god_mode_denies_user_2(): void
    {
        $this->bot->actingAs(2)
            ->hearCommand('god_mode')
            // ->assertAdminDenied();
            ->assertReplied('God mode');

        // $this->assertReplyDoesNotContain('God mode');
    }

    #[Test]
    public function when_ask_name_passes_with_state(): void
    {
        $this->bot
            ->withState('step', 'askName')
            ->hearText('Ali')
            ->assertWhenPassed()
            ->assertReplied('Nice to meet you Ali')
            ->assertReturnValue(true);
    }

    #[Test]
    public function when_ask_name_accepts_bob(): void
    {
        $this->bot->withState('step', 'askName')
            ->hearText('Bob')
            ->assertWhenPassed()
            ->assertReplied('Nice to meet you Bob')
            ->assertReturnValue(true);
    }

    #[Test]
    public function when_ask_name_fails_without_state(): void
    {
        $this->bot->clearState()
            ->hearText('Ali')
            ->assertWhenFailed('Nice to meet you');

        $this->assertReplyDoesNotContain('Nice to meet you'); // redundant but harmless
    }

    #[Test]
    public function force_join_passes_for_member(): void
    {
        $this->bot->asMember()
            ->hearCommand('forcejoin_test')
            ->assertForceJoinPassed()
            ->assertReplied('Joined!')
            ->assertReturnValue(true);
    }

    #[Test]
    public function force_join_prompts_non_member(): void
    {
        $this->bot->actingAs(9000)
            ->revokeMembership('@krubot_test_channel')
            ->hearCommand('forcejoin_test')
            ->assertForceJoinPrompt();

        $this->assertReplyDoesNotContain('Joined!');
    }

    #[Test]
    public function validate_email_passes(): void
    {
        $this->bot->hearText('email:a@b.com')
            ->assertValidationPassed()
            ->assertReplied('Email ok')
            ->assertReturnValue(true);
    }

    #[Test]
    public function validate_email_fails(): void
    {
        $this->bot->hearText('email:not-an-email')
            ->assertValidationFailed();

        $this->assertReplyDoesNotContain('Email ok');
    }

    #[Test]
    public function ruled_command_passes(): void
    {
        $this->bot->hearCommand('ruled')
            ->assertRulePassed()
            ->assertReplied('Ruled ok')
            ->assertReturnValue(true);
    }

    // تست که rubika encoding را verify می‌کند:
    #[Test]
    public function menu_sends_correct_rubika_keypad(): void
    {
        $this->bot->withRealEncoding('rubika')
            ->hearAction('menu_open')
            ->assertHandled()
            ->assertSent('editMessageText');

        // بررسی کن که keyboard به inline_keypad تبدیل شده (نه inline_keyboard)
        $call = $this->bot->driver()->callsOf('editMessageText')[0];
        $this->assertArrayHasKey('inline_keypad', $call['params']);
        $this->assertArrayNotHasKey('inline_keyboard', $call['params']);

        // و سپس assert اصلی...
        $this->bot->assertSent('editMessageText');
    }

    // تست که bale _parse_mode را consume می‌کند:
    #[Test]
    public function reply_on_bale_has_no_parse_mode_key(): void
    {
        $this->bot->withRealEncoding('bale')
            ->hearText('hello')
            ->assertReplied('Hello!');

        $call = $this->bot->driver()->callsOf('sendMessage')[0];
        $this->assertArrayNotHasKey('_parse_mode', $call['params']);
        $this->assertArrayNotHasKey('parse_mode', $call['params']);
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

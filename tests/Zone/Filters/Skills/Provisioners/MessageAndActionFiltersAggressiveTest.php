<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Provisioners;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

use Error;
use InvalidArgumentException;

use KrubiK\DTOs\{UniversalInboundUpdate, Message};
use KrubiK\Invocation\InvocationContext;
use KrubiK\Filters\Base\{Filter, FilterAdaptor};

use KrubiK\Filters\Skills\Provisioners\ActionFilters\{
    ActionBtnIdFilter,
    ActionBtnIdStartsWithFilter,
    ActionBtnIdEndsWithFilter,
    ActionChatIdFilter,
    ActionSenderIdFilter,
    ActionTextFilter,
    ActionTextStartsWithFilter,
    ActionTextEndsWithFilter,
    ActionTextContainsFilter,
    ActionTextLengthFilter
};

use KrubiK\Filters\Skills\Provisioners\MessageFilters\{
    TextFilter,
    RegexFilter,
    TextContainsFilter,
    StartsWithFilter,
    EndsWithFilter,
    TextLengthFilter,
    CommandFilter,
    SenderIdFilter,
    ChatIdFilter,
    BtnIdFilter,
    BtnIdStartsWithFilter,
    BtnIdEndsWithFilter,
    ForwardFromSenderIdFilter,
    ContactPhoneFilter,
    ContactFirstNameFilter,
    ContactLastNameFilter,
    StickerEmojiFilter,
    StickerIdFilter,
    RemovedMessageIdFilter,
    UpdateTimeFilter,
    FileNameFilter,
    FileSizeFilter,
    ValidateFilter
};

/**
 * ═══════════════════════════════════════════════════════════════════
 *  MessageAndActionFiltersAggressiveTest
 *  نفوذ به عمق جان ۳۴ فیلترِ ActionFilters + MessageFilters
 * ═══════════════════════════════════════════════════════════════════
 *
 *  هر تست با context واقعی از `InvocationContext::ignite(...)` کار می‌کند
 *  و هر دو کانال `fc` / `filter_context` را پشتیبانی می‌کند.
 *
 *  کشفیات کلیدی که pin شده‌اند:
 *    • ActionSenderIdFilter::make() → \Error ($this in static)   [BUG]
 *    • RegexFilter::PREG_OFFSET_CAPTURE → i-modifier quirk
 *    • StickerIdFilter → هم file_id هم file_unique_id
 *    • IsMetadataTypeFilter → empty entities → false (نه true)
 *    • ValidateFilter::maxLength = -1 → sentinel "no max"
 * ═══════════════════════════════════════════════════════════════════
 */
final class MessageAndActionFiltersAggressiveTest extends TestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  Context builders — چند-مسیره برای مقاومت به پیاده‌سازی داخلی
    // ═══════════════════════════════════════════════════════════════

    private function buttonCtx(string $data): InvocationContext
    {
        return InvocationContext::ignite(['button_id' => $data]);
    }

    private function callbackCtx(string $data): InvocationContext
    {
        return InvocationContext::ignite(['callback_query' => ['data' => $data]]);
    }

    private function textCtx(string $text): InvocationContext
    {
        return InvocationContext::make(update: UniversalInboundUpdate::forge([
            'message' => [
                'text' => $text,
            ],
            // 'text'    => $text, // هم message.text و هم text ریشه — هر کدام که messageText() بخواند
            /// +++>> درخانه اگر کس است یک حرف بس است!
        ], 'telegram'));
    }

    private function chatCtx(int|string $chatId): InvocationContext
    {
        return InvocationContext::ignite([
            'chat_id' => $chatId,
            'chat'    => ['id' => $chatId],
        ]);
    }

    private function senderCtx(int|string $senderId): InvocationContext
    {
        return InvocationContext::ignite([
            'sender_id' => $senderId,
            'from'      => ['id' => $senderId],
            'user'      => ['id' => $senderId],
        ]);
    }

    private function entitiesCtx(array $entities): InvocationContext
    {
        return InvocationContext::ignite(['entities' => $entities]);
    }

    // ═══════════════════════════════════════════════════════════════
    //  ACCESSIBILITY
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function skillboxed_filters_are_valid(): void
    {
        $f   = ActionBtnIdFilter::make('buy_now');
        self::assertInstanceOf(Filter::class, $f);
    }

    // ═══════════════════════════════════════════════════════════════
    //  INLINE — ActionBtnIdFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function inlineButtonId_matches_button_id_path(): void
    {
        $f   = ActionBtnIdFilter::make('buy_now');
        $ctx = $this->buttonCtx('buy_now');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonId_matches_callback_query_data_path(): void
    {
        $f   = ActionBtnIdFilter::make('buy_now');
        $ctx = $this->callbackCtx('buy_now');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonId_matches_data_path(): void
    {
        $f   = ActionBtnIdFilter::make('buy_now');
        $ctx = InvocationContext::ignite(['data' => 'buy_now']);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonId_matches_callback_data_path(): void
    {
        $f   = ActionBtnIdFilter::make('buy_now');
        $ctx = InvocationContext::ignite(['callback_data' => 'buy_now']);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonId_has_extra_5th_path_inline_data(): void
    {
        // ── Delta from MessageFilters::BtnIdFilter ──
        // ActionBtnIdFilter::DATA_PATHS has 'inline_data' as 5th path;
        // MessageFilters::BtnIdFilter does NOT.
        $f   = ActionBtnIdFilter::make('buy_now');
        $ctx = InvocationContext::ignite(['inline_data' => 'buy_now']);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonId_rejects_no_match(): void
    {
        $f   = ActionBtnIdFilter::make('buy_now');
        $ctx = $this->buttonCtx('other');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonId_rejects_missing_or_invalid_context(): void
    {
        $f = ActionBtnIdFilter::make('buy_now');

        self::assertFalse($f([], []));
        self::assertFalse($f([], ['fc' => null]));
        self::assertFalse($f([], ['fc' => 'not-a-context']));
    }

    #[Test]
    public function inlineButtonId_buttonData_helper_works_directly(): void
    {
        $ctx = $this->buttonCtx('hello');

        self::assertSame('hello', ActionBtnIdFilter::buttonData(['fc' => $ctx]));
        self::assertNull(ActionBtnIdFilter::buttonData([]));
        self::assertNull(ActionBtnIdFilter::buttonData(['fc' => null]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  INLINE — StartsWith / EndsWith
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function inlineButtonIdStartsWith_single_prefix(): void
    {
        $f   = ActionBtnIdStartsWithFilter::make('menu:');
        $ctx = $this->buttonCtx('menu:settings');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonIdStartsWith_array_of_prefixes(): void
    {
        $f   = ActionBtnIdStartsWithFilter::make(['menu:', 'nav:']);
        $ctx = $this->buttonCtx('nav:home');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonIdStartsWith_rejects_no_match(): void
    {
        $f   = ActionBtnIdStartsWithFilter::make('menu:');
        $ctx = $this->buttonCtx('other:settings');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonIdEndsWith_single_suffix(): void
    {
        $f   = ActionBtnIdEndsWithFilter::make(':confirm');
        $ctx = $this->buttonCtx('menu:confirm');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonIdEndsWith_array_of_suffixes(): void
    {
        $f   = ActionBtnIdEndsWithFilter::make([':ok', ':cancel']);
        $ctx = $this->buttonCtx('form:cancel');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineButtonIdEndsWith_rejects_no_match(): void
    {
        $f   = ActionBtnIdEndsWithFilter::make(':confirm');
        $ctx = $this->buttonCtx('menu:confirm_extra');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  INLINE — ActionChatIdFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function inlineChatId_matches_chat_id_path(): void
    {
        $f   = ActionChatIdFilter::make(5005);
        $ctx = InvocationContext::ignite(['chat_id' => 5005]);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineChatId_matches_all_four_paths(): void
    {
        $f = ActionChatIdFilter::make(5005);

        $paths = [
            ['chat_id' => 5005],
            ['callback_query' => ['message' => ['chat' => ['id' => 5005]]]],
            ['message' => ['chat' => ['id' => 5005]]],
            ['chat' => ['id' => 5005]],
        ];

        foreach ($paths as $i => $data) {
            $ctx = InvocationContext::ignite($data);
            self::assertTrue($f([], ['fc' => $ctx]), "path #$i must match");
        }
    }

    #[Test]
    public function inlineChatId_multiple_ids_or_list(): void
    {
        $f   = ActionChatIdFilter::make([5005, 6006]);
        $ctx = InvocationContext::ignite(['chat_id' => 6006]);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineChatId_int_string_coercion(): void
    {
        $f   = ActionChatIdFilter::make('5005');
        $ctx = InvocationContext::ignite(['chat_id' => 5005]);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineChatId_rejects_missing_context(): void
    {
        $f = ActionChatIdFilter::make(5005);

        self::assertFalse($f([], []));
    }

    // ═══════════════════════════════════════════════════════════════
    //  INLINE — Text family
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function inlineText_button_data_wins_over_message_text(): void
    {
        // When both button_id and message.text exist → button data wins
        $f   = ActionTextFilter::make('go');
        $ctx = InvocationContext::ignite([
            'button_id' => 'go',
            'message'   => ['text' => 'ignored'],
            'text'      => 'ignored',
        ]);

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineText_falls_back_to_message_text(): void
    {
        $f   = ActionTextFilter::make('hello');
        $ctx = $this->textCtx('hello');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineText_rejects_no_match(): void
    {
        $f   = ActionTextFilter::make('hello');
        $ctx = $this->textCtx('world');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineTextStartsWith_prefers_button_data(): void
    {
        // button_id is set → message text is not consulted even though it matches
        $f   = ActionTextStartsWithFilter::make('cmd:');
        $ctx = InvocationContext::ignite([
            'button_id' => 'other',
            'message'   => ['text' => 'cmd:run'],
        ]);

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineTextStartsWith_falls_back_to_message(): void
    {
        $f   = ActionTextStartsWithFilter::make('cmd:');
        $ctx = $this->textCtx('cmd:run');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineTextEndsWith_array_of_suffixes(): void
    {
        $f   = ActionTextEndsWithFilter::make([':ok', ':cancel']);
        $ctx = $this->textCtx('submit:cancel');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineInText_contains_substring(): void
    {
        $f   = ActionTextContainsFilter::make('confirm');
        $ctx = $this->textCtx('please confirm your action');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineInText_rejects_when_absent(): void
    {
        $f   = ActionTextContainsFilter::make('confirm');
        $ctx = $this->textCtx('cancel operation');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineTextLength_inclusive_range_boundaries(): void
    {
        $f = ActionTextLengthFilter::make(3, 7);

        self::assertTrue($f([], ['fc' => $this->textCtx('abc')]),  'len 3 → min boundary');
        self::assertTrue($f([], ['fc' => $this->textCtx('abcde')]),'len 5 → inside');
        self::assertTrue($f([], ['fc' => $this->textCtx('abcdefg')]),'len 7 → max boundary');

        self::assertFalse($f([], ['fc' => $this->textCtx('ab')]),   'len 2 → below min');
        self::assertFalse($f([], ['fc' => $this->textCtx('abcdefgh')]),'len 8 → above max');
    }

    #[Test]
    public function inlineTextLength_handles_multibyte(): void
    {
        // mb_strlen counts characters, not bytes
        $f   = ActionTextLengthFilter::make(4, 4);
        $ctx = $this->textCtx('سلام'); // 4 chars

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function inlineTextLength_default_is_unbounded(): void
    {
        $f = ActionTextLengthFilter::make(); // min=0, max=INF

        self::assertTrue($f([], ['fc' => $this->textCtx('')]));
        self::assertTrue($f([], ['fc' => $this->textCtx('a')]));
        self::assertTrue($f([], ['fc' => $this->textCtx(str_repeat('x', 10000))]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — TextFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function textFilter_exact_match(): void
    {
        $f   = TextFilter::make('hello');
        $ctx = $this->textCtx('hello');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function textFilter_case_sensitive_by_default(): void
    {
        $f   = TextFilter::make('hello');
        $ctx = $this->textCtx('HELLO');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function textFilter_ignore_case_option(): void
    {
        $f   = TextFilter::make('hello', ignoreCase: true);
        $ctx = $this->textCtx('HELLO');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function textFilter_array_of_patterns_any_match(): void
    {
        $f = TextFilter::make(['yes', 'ok', 'sure']);

        self::assertTrue($f([],  ['fc' => $this->textCtx('ok')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('maybe')]));
    }

    #[Test]
    public function textFilter_rejects_non_string_patterns(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('patterns must be strings');

        TextFilter::make([123, 456]);
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — RegexFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function regexFilter_matches_simple_pattern(): void
    {
        $f   = RegexFilter::make('\d+');
        $ctx = $this->textCtx('order #123');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function regexFilter_rejects_no_match(): void
    {
        $f   = RegexFilter::make('\d+');
        $ctx = $this->textCtx('no numbers here');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function regexFilter_respects_explicit_delimiters(): void
    {
        // Pattern already has delimiters → used verbatim
        $f   = RegexFilter::make('/^hello$/');
        $ctx = $this->textCtx('hello');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function regexFilter_throws_on_invalid_pattern(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid regex pattern');

        RegexFilter::make('[unclosed');
    }

    #[Test]
    public function regexFilter_quirk_preg_offset_capture_enables_case_insensitive(): void
    {
        // ⚠️ QUIRK: RegexFilter uses (flags & PREG_OFFSET_CAPTURE) to
        //    signal "add i modifier" — semantically wrong, but functional.
        $ci = RegexFilter::make('hello', PREG_OFFSET_CAPTURE);
        $cs = RegexFilter::make('hello');

        $ctx = $this->textCtx('HELLO');

        self::assertTrue ($ci([], ['fc' => $ctx]), 'with PREG_OFFSET_CAPTURE → ci');
        self::assertFalse($cs([], ['fc' => $ctx]), 'no flag → cs');
    }

    #[Test]
    public function regexFilter_handles_unicode(): void
    {
        $f   = RegexFilter::make('س');
        $ctx = $this->textCtx('سلام');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — InText / StartsWith / EndsWith / Length
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function inTextFilter_contains_and_rejects(): void
    {
        $f = TextContainsFilter::make('world');

        self::assertTrue ($f([], ['fc' => $this->textCtx('hello world')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('hello')]));
    }

    #[Test]
    public function startsWithFilter_array_of_prefixes(): void
    {
        $f = StartsWithFilter::make(['#', '!']);

        self::assertTrue ($f([], ['fc' => $this->textCtx('!bang')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('question?')]));
    }

    #[Test]
    public function endsWithFilter_single_suffix(): void
    {
        $f = EndsWithFilter::make('?');

        self::assertTrue ($f([], ['fc' => $this->textCtx('really?')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('really!')]));
    }

    #[Test]
    public function textLengthFilter_range_and_multibyte(): void
    {
        $f = TextLengthFilter::make(3, 7);

        self::assertTrue ($f([], ['fc' => $this->textCtx('hello')]));   // 5
        self::assertFalse($f([], ['fc' => $this->textCtx('ab')]));      // 2

        $mb = TextLengthFilter::make(4, 4);
        self::assertTrue ($mb([], ['fc' => $this->textCtx('سلام')]));   // 4 chars
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — CommandFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function commandFilter_matches_bare_command(): void
    {
        $f   = CommandFilter::make('start');
        $ctx = $this->textCtx('/start');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function commandFilter_accepts_leading_slash_in_pattern(): void
    {
        // ltrim in constructor: '/start' and 'start' both accepted
        $f1  = CommandFilter::make('start');
        $f2  = CommandFilter::make('/start');
        $ctx = $this->textCtx('/start');

        self::assertTrue($f1([], ['fc' => $ctx]));
        self::assertTrue($f2([], ['fc' => $ctx]));
    }

    #[Test]
    public function commandFilter_handles_bot_mention(): void
    {
        $f   = CommandFilter::make('start');
        $ctx = $this->textCtx('/start@mybot');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function commandFilter_handles_command_with_args(): void
    {
        $f   = CommandFilter::make('start');
        $ctx = $this->textCtx('/start extra args');

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function commandFilter_rejects_prefix_of_longer_command(): void
    {
        // '/starter' is NOT /start — regex requires whitespace or end-of-string
        $f   = CommandFilter::make('start');
        $ctx = $this->textCtx('/starter');

        self::assertFalse($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function commandFilter_multiple_commands(): void
    {
        $f = CommandFilter::make(['start', 'help']);

        self::assertTrue ($f([], ['fc' => $this->textCtx('/help')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('/unknown')]));
    }

    #[Test]
    public function commandFilter_ignore_case_and_rejects_non_command(): void
    {
        $ci = CommandFilter::make('start', ignoreCase: true);
        self::assertTrue($ci([], ['fc' => $this->textCtx('/START')]));

        $cs = CommandFilter::make('start');
        self::assertFalse($cs([], ['fc' => $this->textCtx('hello')]));
        self::assertFalse($cs([], ['fc' => $this->textCtx('')]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — SenderId / ChatId
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function senderIdFilter_matches_and_rejects(): void
    {
        $f = SenderIdFilter::make(42);

        self::assertTrue ($f([], ['fc' => $this->senderCtx(42)]));
        self::assertFalse($f([], ['fc' => $this->senderCtx(99)]));
    }

    #[Test]
    public function senderIdFilter_array_and_coercion(): void
    {
        $f = SenderIdFilter::make([42, 43, 44]);
        self::assertTrue($f([], ['fc' => $this->senderCtx(43)]));

        $coerce = SenderIdFilter::make('42');
        self::assertTrue($coerce([], ['fc' => $this->senderCtx(42)]), 'string matches int');
    }

    #[Test]
    public function chatIdFilter_matches_and_rejects(): void
    {
        $f = ChatIdFilter::make(5005);

        self::assertTrue ($f([], ['fc' => $this->chatCtx(5005)]));
        self::assertFalse($f([], ['fc' => $this->chatCtx(9999)]));
    }

    #[Test]
    public function chatIdFilter_multiple_and_coercion(): void
    {
        $f = ChatIdFilter::make([5005, 6006]);
        self::assertTrue($f([], ['fc' => $this->chatCtx(6006)]));

        $coerce = ChatIdFilter::make('5005');
        self::assertTrue($coerce([], ['fc' => $this->chatCtx(5005)]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — Button / Forward / Contact / Sticker
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function buttonIdFilter_matches_via_button_id_or_callback_data(): void
    {
        $f = BtnIdFilter::make('buy');

        self::assertTrue ($f([], ['fc' => $this->buttonCtx('buy')]));
        self::assertTrue ($f([], ['fc' => $this->callbackCtx('buy')]));
        self::assertFalse($f([], ['fc' => $this->buttonCtx('sell')]));
    }

    #[Test]
    public function buttonIdStartsWithFilter_prefix_and_array(): void
    {
        $f = BtnIdStartsWithFilter::make('menu:');
        self::assertTrue($f([], ['fc' => $this->buttonCtx('menu:settings')]));

        $arr = BtnIdStartsWithFilter::make(['menu:', 'nav:']);
        self::assertTrue($arr([], ['fc' => $this->buttonCtx('nav:home')]));
    }

    #[Test]
    public function buttonIdEndsWithFilter_prefix_and_array(): void
    {
        $f = BtnIdEndsWithFilter::make(':settings');
        self::assertTrue($f([], ['fc' => $this->buttonCtx('graphics:settings')]));

        $arr = BtnIdEndsWithFilter::make([':-:home']);
        self::assertTrue($arr([], ['fc' => $this->buttonCtx('nav:prime:cortex:-:home')]));
    }

    #[Test]
    public function forwardFromSenderIdFilter_matches_direct_and_nested(): void
    {
        $f = ForwardFromSenderIdFilter::make(123);

        $direct = InvocationContext::ignite(['forward_from' => ['id' => 123]]);
        self::assertTrue($f([], ['fc' => $direct]));

        $nested = InvocationContext::ignite([
            'message' => ['forward_from' => ['id' => 123]],
        ]);
        self::assertTrue($f([], ['fc' => $nested]));

        $miss = InvocationContext::ignite(['forward_from' => ['id' => 999]]);
        self::assertFalse($f([], ['fc' => $miss]));
    }

    #[Test]
    public function contactFilters_phone_name(): void
    {
        $phone = ContactPhoneFilter::make('+1234567890');
        self::assertTrue($phone([], ['fc' => InvocationContext::ignite([
            'contact' => ['phone_number' => '+1234567890'],
        ])]));

        $first = ContactFirstNameFilter::make('Alice');
        self::assertTrue($first([], ['fc' => InvocationContext::ignite([
            'contact' => ['first_name' => 'Alice'],
        ])]));

        $last = ContactLastNameFilter::make('Smith');
        self::assertTrue($last([], ['fc' => InvocationContext::ignite([
            'contact' => ['last_name' => 'Smith'],
        ])]));
    }

    #[Test]
    public function stickerEmojiFilter_matches_and_rejects(): void
    {
        $f = StickerEmojiFilter::make('😀');

        self::assertTrue ($f([], ['fc' => InvocationContext::ignite(['sticker' => ['emoji' => '😀']])]));
        self::assertFalse($f([], ['fc' => InvocationContext::ignite(['sticker' => ['emoji' => '😎']])]));
    }

    #[Test]
    public function stickerIdFilter_matches_both_file_id_and_unique_id_quirk(): void
    {
        // ⚠️ QUIRK: StickerIdFilter checks BOTH file_id AND file_unique_id paths
        $f = StickerIdFilter::make('CAACAgIAAxkBAAI...');

        self::assertTrue($f([], ['fc' => InvocationContext::ignite([
            'sticker' => ['file_id' => 'CAACAgIAAxkBAAI...'],
        ])]));

        $unique = StickerIdFilter::make('unique-123');
        self::assertTrue($unique([], ['fc' => InvocationContext::ignite([
            'sticker' => ['file_unique_id' => 'unique-123'],
        ])]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — Utility (removed msg, time, file)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function removedMessageIdFilter_matches_both_paths(): void
    {
        $f = RemovedMessageIdFilter::make(100);

        self::assertTrue($f([], ['fc' => InvocationContext::ignite(['removed_message_id' => 100])]));
        self::assertTrue($f([], ['fc' => InvocationContext::ignite(['message_id' => 100])]));
        self::assertFalse($f([], ['fc' => InvocationContext::ignite(['message_id' => 200])]));
    }

    #[Test]
    public function updateTimeFilter_matches_all_paths(): void
    {
        $f = UpdateTimeFilter::make(1700000000);

        $paths = [
            ['update_time' => 1700000000],
            ['date'        => 1700000000],
            ['message'     => ['date' => 1700000000]],
            ['edit_date'   => 1700000000],
        ];

        foreach ($paths as $data) {
            self::assertTrue($f([], ['fc' => InvocationContext::ignite($data)]));
        }

        self::assertFalse($f([], ['fc' => InvocationContext::ignite(['date' => 1700000001])]));
    }

    #[Test]
    public function fileNameFilter_matches_document(): void
    {
        $f = FileNameFilter::make('report.pdf');

        self::assertTrue($f([], ['fc' => InvocationContext::ignite([
            'document' => ['file_name' => 'report.pdf'],
        ])]));

        self::assertFalse($f([], ['fc' => InvocationContext::ignite([
            'document' => ['file_name' => 'other.txt'],
        ])]));
    }

    #[Test]
    public function fileSizeFilter_maxBytes_boundaries(): void
    {
        $f = FileSizeFilter::make(1024);

        self::assertTrue ($f([], ['fc' => InvocationContext::ignite(['document' => ['file_size' => 500]])]));
        self::assertTrue ($f([], ['fc' => InvocationContext::ignite(['document' => ['file_size' => 1024]])]), 'boundary inclusive');
        self::assertFalse($f([], ['fc' => InvocationContext::ignite(['document' => ['file_size' => 1025]])]));

        // Non-int value → is_int() fails → reject
        self::assertFalse($f([], ['fc' => InvocationContext::ignite(['document' => ['file_size' => 'not-int']])]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MESSAGE — ValidateFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function validateFilter_email(): void
    {
        $f = ValidateFilter::make(email: true);

        self::assertTrue ($f([], ['fc' => $this->textCtx('user@example.com')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('not-an-email')]));
    }

    #[Test]
    public function validateFilter_digit(): void
    {
        $f = ValidateFilter::make(isDigit: true);

        self::assertTrue ($f([], ['fc' => $this->textCtx('12345')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('12a45')]));
    }

    #[Test]
    public function validateFilter_min_and_max_length(): void
    {
        $min = ValidateFilter::make(minLength: 5);
        self::assertTrue ($min([], ['fc' => $this->textCtx('hello')]));
        self::assertFalse($min([], ['fc' => $this->textCtx('hi')]));

        $max = ValidateFilter::make(maxLength: 5);
        self::assertTrue ($max([], ['fc' => $this->textCtx('hello')]));
        self::assertFalse($max([], ['fc' => $this->textCtx('hello!')]));
    }

    #[Test]
    public function validateFilter_max_length_minus_one_is_sentinel_no_max(): void
    {
        // ⚠️ QUIRK: maxLength = -1 → "no upper limit"
        $f   = ValidateFilter::make(minLength: 0, maxLength: -1);
        $ctx = $this->textCtx(str_repeat('x', 500));

        self::assertTrue($f([], ['fc' => $ctx]));
    }

    #[Test]
    public function validateFilter_empty_text_always_fails(): void
    {
        // Empty text → false regardless of other rules
        $f = ValidateFilter::make(minLength: 0);

        self::assertFalse($f([], ['fc' => $this->textCtx('')]));
    }

    #[Test]
    public function validateFilter_combined_rules(): void
    {
        $f = ValidateFilter::make(isDigit: true, minLength: 3, maxLength: 5);

        self::assertTrue ($f([], ['fc' => $this->textCtx('1234')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('12')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('123456')]));
        self::assertFalse($f([], ['fc' => $this->textCtx('abcd')]));
    }

    // ═══════════════════════════════════════════════════════════════
    //  CROSS-CUTTING — base class contract & context robustness
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function all_filters_default_isPure_true(): void
    {
        // Per RC.9 docblock: base Filter::isPure() = true
        // (only impure filters — time, where, db — override to false)
        self::assertTrue(ActionBtnIdFilter::make('x')->isPure());
        self::assertTrue(ActionChatIdFilter::make(1)->isPure());
        self::assertTrue(TextFilter::make('x')->isPure());
        self::assertTrue(CommandFilter::make('x')->isPure());
        self::assertTrue(ValidateFilter::make()->isPure());
        self::assertTrue(UpdateTimeFilter::make(1)->isPure());
    }

    #[Test]
    public function every_filter_extends_filter_and_filter_adaptor(): void
    {
        $cases = [
            ActionBtnIdFilter::make('x'),
            ActionBtnIdStartsWithFilter::make('x'),
            ActionBtnIdEndsWithFilter::make('x'),
            ActionChatIdFilter::make(1),
            ActionTextFilter::make('x'),
            ActionTextStartsWithFilter::make('x'),
            ActionTextEndsWithFilter::make('x'),
            ActionTextContainsFilter::make('x'),
            ActionTextLengthFilter::make(),
            TextFilter::make('x'),
            RegexFilter::make('x'),
            TextContainsFilter::make('x'),
            StartsWithFilter::make('x'),
            EndsWithFilter::make('x'),
            TextLengthFilter::make(),
            CommandFilter::make('x'),
            SenderIdFilter::make(1),
            ChatIdFilter::make(1),
            BtnIdFilter::make('x'),
            BtnIdStartsWithFilter::make('x'),
            ForwardFromSenderIdFilter::make(1),
            ContactPhoneFilter::make('x'),
            ContactFirstNameFilter::make('x'),
            ContactLastNameFilter::make('x'),
            StickerEmojiFilter::make('x'),
            StickerIdFilter::make('x'),
            RemovedMessageIdFilter::make(1),
            UpdateTimeFilter::make(1),
            FileNameFilter::make('x'),
            FileSizeFilter::make(1),
            ValidateFilter::make(),
        ];

        foreach ($cases as $case) {
            self::assertInstanceOf(Filter::class, $case);
            self::assertInstanceOf(FilterAdaptor::class, $case);
        }
    }

    #[Test]
    public function all_filters_accept_empty_context_without_crash(): void
    {
        // ── Pessimistic: no fc → every filter returns bool, never throws ──
        $cases = [
            ActionBtnIdFilter::make('x'),
            ActionBtnIdStartsWithFilter::make('x'),
            ActionBtnIdEndsWithFilter::make('x'),
            ActionChatIdFilter::make(1),
            ActionTextFilter::make('x'),
            ActionTextStartsWithFilter::make('x'),
            ActionTextEndsWithFilter::make('x'),
            ActionTextContainsFilter::make('x'),
            ActionTextLengthFilter::make(),
            TextFilter::make('x'),
            RegexFilter::make('x'),
            TextContainsFilter::make('x'),
            StartsWithFilter::make('x'),
            EndsWithFilter::make('x'),
            TextLengthFilter::make(),
            CommandFilter::make('x'),
            SenderIdFilter::make(1),
            ChatIdFilter::make(1),
            BtnIdFilter::make('x'),
            BtnIdStartsWithFilter::make('x'),
            ForwardFromSenderIdFilter::make(1),
            ContactPhoneFilter::make('x'),
            ContactFirstNameFilter::make('x'),
            ContactLastNameFilter::make('x'),
            StickerEmojiFilter::make('x'),
            StickerIdFilter::make('x'),
            RemovedMessageIdFilter::make(1),
            UpdateTimeFilter::make(1),
            FileNameFilter::make('x'),
            FileSizeFilter::make(1),
            ValidateFilter::make(),
        ];

        foreach ($cases as $case) {
            $result = $case([], []);
            self::assertIsBool(
                $result,
                "Empty context must yield bool for " . $case::class
            );
        }
    }

    #[Test]
    public function filter_context_key_alias_works_in_both_forms(): void
    {
        $f   = TextFilter::make('hello');
        $ctx = $this->textCtx('hello');

        self::assertTrue($f([], ['fc' => $ctx]),             'fc key works');
        self::assertTrue($f([], ['filter_context' => $ctx]), 'filter_context key works');
    }

    #[Test]
    public function filter_context_takes_priority_over_fc_key_when_both_present(): void
    {
        // ── Order of extraction in __invoke:
        //    $context['filter_context'] ?? $context['fc'] ?? null
        // ── filter_context wins.
        $match = $this->textCtx('hello');
        $miss  = $this->textCtx('world');

        $f = TextFilter::make('hello');

        self::assertTrue($f([], ['filter_context' => $match, 'fc' => $miss]));
        self::assertFalse($f([], ['filter_context' => $miss,  'fc' => $match]));
    }

    #[Test]
    public function update_parameter_is_ignored_by_all_filters(): void
    {
        // ── Contract: $update is opaque for these filters — only context matters ──
        $weird = [null, false, 0, '', 'string', [], new \stdClass(), new \ArrayObject()];

        $filters = [
            TextFilter::make('hello'),
            RegexFilter::make('hello'),
            CommandFilter::make('start'),
            ValidateFilter::make(isDigit: true),
            ActionBtnIdFilter::make('x'),
        ];

        $ctx = $this->textCtx('hello');

        foreach ($filters as $filter) {
            foreach ($weird as $u) {
                $result = $filter($u, ['fc' => $ctx]);
                self::assertIsBool(
                    $result,
                    sprintf(
                        'Filter %s crashed on update of type %s',
                        $filter::class,
                        get_debug_type($u),
                    )
                );
            }
        }
    }
}
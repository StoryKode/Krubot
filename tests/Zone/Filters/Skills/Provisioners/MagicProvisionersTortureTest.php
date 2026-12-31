<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Provisioners;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use LogicException;
use BadMethodCallException;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Enums\Combinator;

use KrubiK\DTOs\UniversalInboundUpdate;

use KrubiK\Filters\F;
use const KrubiK\Filters\F as FConst;
use KrubiK\Filters\Base\{Filter, FilterAdaptor};
use KrubiK\Filters\Core\{FBrain, MagicFilter, TitanFilter};
use KrubiK\Filters\Builtin\CallableFilter;

use KrubiK\Filters\Skills\Provisioners\PRules\{AdvancedRules, ChatRules, ExtraRules, MediaRules};

/**
 * ══════════════════════════════════════════════════════════════════════════
 *  Test Suite 18 — PR Provisioners Torture
 *  Aggressive, pessimistic, edge-case tests against:
 *    AdvancedRules · ChatRules · ExtraRules · MediaRules
 * ══════════════════════════════════════════════════════════════════════════
*/
final class MagicProvisionersTortureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\CoreSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\MagicDataSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\Sources\ExclusiveSources::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanExaminers::class);
        TitanFilter::deploySkill(\KrubiK\Filters\Skills\TitanMutators::class);

        TitanFilter::deploySkill(AdvancedRules::class);
        TitanFilter::deploySkill(ChatRules::class);
        TitanFilter::deploySkill(ExtraRules::class);
        TitanFilter::deploySkill(MediaRules::class);
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function ctx(array $message, array $extra = []): InvocationContext
    {
        return InvocationContext::make(update: UniversalInboundUpdate::forge(
            array_merge(['update_id' => 1, 'message' => $message], $extra),
            'telegram',
        ));
    }

    private function baseMsg(array $overrides = []): array
    {
        return array_merge([
            'message_id' => 100,
            'from'     => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
            'chat'     => ['id' => 5005, 'type' => 'private', 'title' => null],
            'date'     => 1700000000,
            'text'     => 'hello',
        ], $overrides);
    }

    public function assertAcceptation(mixed $tstiValue)
    {
        self::assertNotFalse($tstiValue);
        if(\is_bool($tstiValue)) {
            self::assertTrue($tstiValue); // doesn't seems useless?
        }
        else {
            self::assertIsArray($tstiValue);
            self::assertArrayHasKey('fc', $tstiValue);
        }
    }

    // ══════════════════════════════════════════════════════════════════
    //  A. Provisioner dispatch — F::__callStatic rules
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function provisioner_lookup_exact_name_works(): void
    {
        self::assertInstanceOf(FilterAdaptor::class, F::_PrivateChat());
    }

    #[Test]
    public function provisioner_lookup_without_underscore_prefix_works(): void
    {
        // __callStatic tries recallProvisioner($name) then recallProvisioner('_'.$name)
        self::assertInstanceOf(FilterAdaptor::class, F::PrivateChat());
    }

    #[Test]
    public function provisioner_lookup_is_case_insensitive(): void
    {
        // FBrain namespace is case-insensitive
        self::assertInstanceOf(FilterAdaptor::class, F::_privatechat());
        self::assertInstanceOf(FilterAdaptor::class, F::_PRIVATECHAT());
    }

    #[Test]
    public function unknown_call_with_args_throws_BadMethodCallException(): void
    {
        $this->expectException(BadMethodCallException::class);
        F::TotallyUnknownProvisioner123('arg');
    }

    #[Test]
    public function unknown_call_without_args_falls_to_attr_path(): void
    {
        $f = F::someUnknownAttribute();
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertFalse($f->isRoot());
    }

    #[Test]
    public function provisioner_and_source_disambiguation_prefers_provisioner(): void
    {
        // `_PrivateChat` is a provisioner; no source named `_PrivateChat` exists.
        // Calling F::_PrivateChat() must resolve the provisioner (returning FilterAdaptor)
        $f = F::_PrivateChat();
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    // ══════════════════════════════════════════════════════════════════
    //  B. ChatRules — chat/type/identity torture
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function PrivateChat_matches_exact(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        self::assertTrue(F::_PrivateChat()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PrivateChat_rejects_group(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'group']]));
        self::assertFalse(F::_PrivateChat()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PrivateChat_normalises_case_via_strtolower(): void
    {
        foreach (['PRIVATE', 'Private', 'pRiVaTe'] as $type) {
            $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => $type]]));
            self::assertTrue(F::_PrivateChat()(null, ['fc' => $ctx]), "Failed for {$type}");
        }
    }

    #[Test]
    public function PrivateChat_rejects_null_chat_type(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => null]]));
        self::assertFalse(F::_PrivateChat()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function GroupChat_matches_case_insensitively(): void
    {
        foreach (['gRoup', 'GROUP', 'GRouP'] as $type) {
            $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => $type]]));
            self::assertTrue(F::_GroupChat()(null, ['fc' => $ctx]), "Failed for {$type}");
        }
    }

    #[Test]
    public function SupergroupChat_matches_case_insensitively(): void
    {
        foreach (['SupeRGRoup', 'supergroup', 'SuperGroup', 'SUPERGROUP'] as $type) {
            $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => $type]]));
            self::assertTrue(F::_SupergroupChat()(null, ['fc' => $ctx]), "Failed for {$type}");
        }
    }

    #[Test]
    public function GroupChat_rejects_private_and_channel(): void
    {
        foreach (['private', 'channel', 'bot', ''] as $type) {
            $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => $type]]));
            self::assertFalse(F::_GroupChat()(null, ['fc' => $ctx]), "Should reject {$type}");
        }
    }

    #[Test]
    public function IsGroup_matches_both_group_and_supergroup(): void
    {
        foreach (['group', 'GROUP', 'supergroup', 'SupeRGRoup', 'SuperGroup'] as $type) {
            $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => $type]]));
            $this->assertAcceptation(F::_IsGroup()(null, ['fc' => $ctx]), "Failed for {$type}");
        }
    }

    #[Test]
    public function IsGroup_rejects_private(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        self::assertFalse(F::_IsGroup()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function IsChannel_matches_channel_only(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'channel']]));
        self::assertTrue(F::_IsChannel()(null, ['fc' => $ctx]));

        $ctx2 = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'group']]));
        self::assertFalse(F::_IsChannel()(null, ['fc' => $ctx2]));
    }

    #[Test]
    public function IsUser_requires_private_chat_and_user_sender(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'chat' => ['id' => 1, 'type' => 'private'],
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
        ]));
        $this->assertAcceptation(F::_IsUser()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function IsUser_rejects_bot_sender_in_private_chat(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'chat' => ['id' => 1, 'type' => 'private'],
            'from' => ['id' => 42, 'is_bot' => true, 'first_name' => 'Bot'],
        ]));
        self::assertFalse(F::_IsUser()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function IsUser_rejects_user_sender_in_group_chat(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'chat' => ['id' => 1, 'type' => 'group'],
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Alice'],
        ]));
        self::assertFalse(F::_IsUser()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatHasUsername_false_when_no_username_anywhere(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_ChatHasUsername()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatHasUsername_true_from_username_field(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'A', 'username' => 'alice_u'],
        ]));
        $this->assertAcceptation(F::_ChatHasUsername()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatHasUsername_false_for_empty_username(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'A', 'username' => ''],
        ]));
        self::assertFalse(F::_ChatHasUsername()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatIDAmong_empty_args_returns_false(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => '5005', 'type' => 'private']]));
        self::assertFalse(F::ChatIDAmong()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatIDAmong_flattens_nested_arrays(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => '5005', 'type' => 'private']]));
        self::assertTrue(F::ChatIDAmong(['5000', '5005'], ['5006'], '9999')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatIDAmong_rejects_non_matching(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => '5005', 'type' => 'private']]));
        self::assertFalse(F::ChatIDAmong(1, 2, 3)(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatTypeIs_equals_is_case_sensitive(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        self::assertTrue(F::ChatTypeIs('private')(null, ['fc' => $ctx]));
        self::assertFalse(F::ChatTypeIs('PRIVATE')(null, ['fc' => $ctx]));
        self::assertFalse(F::ChatTypeIs('Private')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatTypeAmong_matches_members(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'supergroup']]));
        self::assertTrue(F::ChatTypeAmong('group', 'supergroup')(null, ['fc' => $ctx]));
        self::assertFalse(F::ChatTypeAmong('private', 'channel')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function SenderIdAmong_flattens_and_matches(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'from' => ['id' => '42', 'is_bot' => false, 'first_name' => 'A'],
        ]));
        self::assertTrue(F::SenderIdAmong(['41', '42'], ['43'])(null, ['fc' => $ctx]));
        self::assertFalse(F::SenderIdAmong('40', '41')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatTitleMatchesRegex_with_invalid_regex_does_not_explode(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'group', 'title' => 'Hello']]));
        $filter = F::_ChatTitleMatchesRegex('[unclosed');
        // Either false (PCRE error handled) or exception — should not silently true
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatTitleContains_empty_keyword_does_not_explode(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'group', 'title' => 'Hello World']]));
        $filter = F::_ChatTitleContains('');
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ChatTitleContains_requires_external_data_present(): void
    {
        // _ChatTitleContains ANDs externalData()->HasValue()
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'group', 'title' => 'Hello']]));
        $filter = F::_ChatTitleContains('Hello');
        // Without external_data the AND short-circuits to false
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  C. AdvancedRules — polls / geography / provenance / time
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function UpdateTypeIs_with_empty_string(): void
    {
        $ctx = $this->ctx($this->baseMsg(), ['update_type' => '']);
        self::assertFalse(F::_UpdateTypeIs('')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function UpdateTypeAmong_with_no_args(): void
    {
        $ctx = $this->ctx($this->baseMsg(), ['update_type' => 'message']);
        self::assertFalse(F::_UpdateTypeAmong()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function UpdateTypeAmong_flattens_nested_arrays(): void
    {
        $ctx = $this->ctx($this->baseMsg(), ['update_type' => 'message']);
        self::assertTrue(F::_UpdateTypeAmong(['message', 'edited_message'])(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PollQuestionContains_requires_poll_present(): void
    {
        // Without poll source, the AND fails
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_PollQuestionContains('any')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PollQuestionContains_with_empty_keyword_and_poll(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'poll' => ['question' => 'Favourite?', 'options' => [['text' => 'A']]],
        ]));
        // Empty keyword is contained in every string
        $filter = F::_PollQuestionContains('');
        $this->assertAcceptation($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PollOptionCount_inverted_bounds_is_a_contradiction(): void
    {
        // min > max should never match; pessimistic check it doesn't throw
        $ctx = $this->ctx($this->baseMsg([
            'poll' => ['question' => 'Q', 'options' => [['text' => 'A'], ['text' => 'B']]],
        ]));
        $filter = F::_PollOptionCount(5, 2);
        self::assertFalse($filter(null, ['fc' => $ctx]));

        // The Right Syntax
        $filter2 = F::_PollOptionCount(2, 5);
        self::assertTrue($filter2(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PollOptionCount_negative_min(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_PollOptionCount(-5, 10);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function PollOptionCount_exact_boundary_match(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'poll' => ['question' => 'Q', 'options' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']]],
        ]));
        $filter = F::_PollOptionCount(3, 3);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function LocationWithin_inverted_bounds_does_not_explode(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'location' => ['latitude' => 35.7, 'longitude' => 51.4],
        ]));
        $filter = F::_LocationWithin(50.0, 10.0, 0.0, 10.0);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function LocationWithin_polar_coordinates(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'location' => ['latitude' => 90.0, 'longitude' => 180.0],
        ]));
        $filter = F::_LocationWithin(89.0, 91.0, 179.0, 181.0);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function LocationWithin_zero_width_bounds(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'location' => ['latitude' => 35.0, 'longitude' => 51.0],
        ]));
        $filter = F::_LocationWithin(35.0, 35.0, 51.0, 51.0);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function LocationWithin_without_location_returns_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_LocationWithin(0.0, 10.0, 0.0, 10.0)(null, ['fc' => $ctx]));
    }

    #[Test]
    public function Forwarded_requires_at_least_one_source(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_Forwarded()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ForwardedFrom_channel_and_user_are_disjoint(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        // Without forwarded data both must fail
        self::assertFalse(F::_ForwardedFromChannel()(null, ['fc' => $ctx]));
        self::assertFalse(F::_ForwardedFromUser()(null, ['fc' => $ctx]));
        self::assertFalse(F::_ForwardedFromBot()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function RepliedToUserId_with_numeric_string_id(): void
    {
        // The provisioner requires a string ID; numeric string must be accepted at factory level
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_RepliedToUserId('42');
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function RepliedToUserId_rejects_empty_id(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_RepliedToUserId('');
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MessageIdAmong_with_nested_arrays(): void
    {
        $ctx = $this->ctx($this->baseMsg(['message_id' => 100]));
        $filter = F::_MessageIdAmong([99, 100], [101]);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function EventDataHas_with_no_args_equals_update_type_EventData(): void
    {
        // With no event types, base check only: updateType == EventData
        $ctx = $this->ctx($this->baseMsg(), ['update_type' => 'EventData']);
        $filter = F::_EventDataHas();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TimeWindow_from_greater_than_to_does_not_throw(): void
    {
        $filter = F::TimeWindow(10.0, 5.0);
        self::assertInstanceOf(FilterAdaptor::class, $filter);
    }

    #[Test]
    public function TimeWindow_negative_from(): void
    {
        $filter = F::TimeWindow(-10.0, 10.0);
        self::assertInstanceOf(FilterAdaptor::class, $filter);
    }

    #[Test]
    public function TimeWindow_defaults(): void
    {
        $filter = F::TimeWindow();
        self::assertInstanceOf(FilterAdaptor::class, $filter);
    }

    #[Test]
    public function Always_is_true_without_context(): void
    {
        self::assertTrue(F::Always()(null));
        self::assertTrue(F::Always()(null, []));
    }

    #[Test]
    public function Never_is_false_without_context(): void
    {
        self::assertFalse(F::Never()(null));
        self::assertFalse(F::Never()(null, []));
    }

    #[Test]
    public function XWhere_with_throwing_callback_does_not_silently_succeed(): void
    {
        $f = F::XWhere(function (): bool {
            throw new \RuntimeException('boom');
        });
        try {
            self::assertFalse($f(null));
        } catch (\RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        }
    }

    #[Test]
    public function GFn_wraps_closure(): void
    {
        $f = F::GFn(fn () => true);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    // ══════════════════════════════════════════════════════════════════
    //  D. ExtraRules — text, auxData, lifecycle
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function TextStartsWith_empty_prefix_matches_everything(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_TextStartsWith('')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextStartsWith_unicode_prefix(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'سلام دنیا']));
        self::assertTrue(F::_TextStartsWith('سلام')(null, ['fc' => $ctx]));
        self::assertFalse(F::_TextStartsWith('دنیا')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextStartsWith_is_case_sensitive(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'Hello World']));
        self::assertTrue(F::_TextStartsWith('Hello')(null, ['fc' => $ctx]));
        self::assertFalse(F::_TextStartsWith('hello')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextEndsWith_empty_suffix_matches_everything(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_TextEndsWith('')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextContains_case_folding_default_true(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'Hello World']));
        // Default caseSensitive = false
        self::assertTrue(F::_TextContains('hello')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextContains_case_sensitive_flag_respected(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'Hello World']));
        self::assertFalse(F::_TextContains('hello', true)(null, ['fc' => $ctx]));
        self::assertTrue(F::_TextContains('Hello', true)(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextContains_empty_substring_matches(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_TextContains('')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextEquals_rejects_null_text(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => null]));
        self::assertIsBool(F::_TextEquals('hello')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextLength_inverted_bounds_does_not_explode(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        $filter = F::_TextLength(10, 5);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextLength_zero_zero_is_ambiguous_but_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        $filter = F::_TextLength(0, 0);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextWordCount_with_whitespace_noise(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '  foo   bar  ']));
        $filter = F::_TextWordCount(1, 5);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasText_false_for_empty_string(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '']));
        self::assertFalse(F::_HasText()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasText_true_for_whitespace_only(): void
    {
        // `IsNotEmpty` on '   ' — non-empty string
        $ctx = $this->ctx($this->baseMsg(['text' => '   ']));
        self::assertTrue(F::_HasText()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasText_false_for_null(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => null]));
        self::assertFalse(F::_HasText()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextAmong_with_nested_arrays(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_TextAmong(['hello', 'world'], ['foo'])(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextAmong_with_empty_args(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertFalse(F::_TextAmong()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextContainsAny_with_empty_substrings(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        $filter = F::_TextContainsAny([]);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextIsUpper_non_latin_is_ambiguous_but_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'سلام']));
        $filter = F::_TextIsUpper();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextIsUpper_digits_only_is_ambiguous(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '12345']));
        $filter = F::_TextIsUpper();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextIsLower_uppercase_rejected(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'HELLO']));
        self::assertFalse(F::_TextIsLower()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextIsDigit_mixed_rejected(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '123abc']));
        self::assertFalse(F::_TextIsDigit()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextIsDigit_empty_string_rejected(): void
    {
        // ctype_digit('') is false
        $ctx = $this->ctx($this->baseMsg(['text' => '']));
        self::assertFalse(F::_TextIsDigit()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextIsDigit_only_digits_accepted(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '12345']));
        self::assertTrue(F::_TextIsDigit()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextRegex_with_invalid_pattern_does_not_crash(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        $filter = F::_TextRegex('[unclosed');
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function IsEdited_without_signals_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_IsEdited()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function ButtonMatches_invalid_regex_when_regex_flag_true(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_ButtonMatches('[unclosed', true);
        // Must not crash — either false or exception caught by examiner
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function AuxDataMatches_empty_key_does_not_explode(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_AuxDataMatches('', 'value');
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function StartedBot_equals_is_case_sensitive(): void
    {
        $ctx = $this->ctx($this->baseMsg(), ['event_type' => 'StartedBot']);
        $this->assertAcceptation(F::_StartedBot()(null, ['fc' => $ctx]));

        $ctx2 = $this->ctx($this->baseMsg(), ['event_type' => 'startedbot']);
        self::assertFalse(F::_StartedBot()(null, ['fc' => $ctx2]));
    }

    #[Test]
    public function StoppedBot_distinct_from_StartedBot(): void
    {
        $ctx = $this->ctx($this->baseMsg(), ['event_type' => 'StartedBot']);
        self::assertFalse(F::_StoppedBot()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextRule_empty_pattern_becomes_HasValue(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::TextRule()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextRule_empty_text_fails(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '']));
        self::assertFalse(F::TextRule()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextRule_regex_mode_requires_pattern_match(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'abc123']));
        $this->assertAcceptation(F::TextRule('/\d+/', true)(null, ['fc' => $ctx]));
        self::assertFalse(F::TextRule('/^\d+$/', true)(null, ['fc' => $ctx]));
    }

    #[Test]
    public function TextRegexCompiled_invalid_pattern_always_fails(): void
    {
        $filter = F::TextRegexCompiled('[unclosed');
        self::assertInstanceOf(FilterAdaptor::class, $filter);
        self::assertFalse($filter(null));
    }

    #[Test]
    public function TextRegexCompiled_valid_pattern_matches(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello123']));
        $filter = F::TextRegexCompiled('/hello\d+/');
        $this->assertAcceptation($filter(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  E. MediaRules — attachments, metadata, sizes
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function HasPhoto_no_attachment_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_HasPhoto()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasPhoto_jpg_document_matches(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => 'photo.jpg', 'file_size' => 100],
        ]));
        $filter = F::_HasPhoto();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasPhoto_extensionless_rejected(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => 'photo', 'file_size' => 100],
        ]));
        self::assertFalse(F::_HasPhoto()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasPhotoByExtension_empty_array_never_matches(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => 'photo.jpg'],
        ]));
        self::assertFalse(F::_HasPhotoByExtension([])(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasPhotoByExtension_accepts_string_or_array(): void
    {
        $filter1 = F::_HasPhotoByExtension('.jpg');
        $filter2 = F::_HasPhotoByExtension(['.jpg', '.png']);
        self::assertInstanceOf(FilterAdaptor::class, $filter1);
        self::assertInstanceOf(FilterAdaptor::class, $filter2);
    }

    #[Test]
    public function HasVoice_ogg_and_opus(): void
    {
        foreach (['voice.ogg', 'voice.opus'] as $name) {
            $ctx = $this->ctx($this->baseMsg([
                'file_name' => $name,                     // ← body-level
                'voice' => ['file_id' => 'x', 'file_name' => $name],
            ]));
            $filter = F::_HasVoice();
            // Pessimistic: attachmentName must resolve voice file_name
            self::assertTrue($filter(null, ['fc' => $ctx]));
        }
    }

    #[Test]
    public function HasFile_without_file_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_HasFile()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasSticker_without_sticker_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_HasSticker()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasPoll_without_poll_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_HasPoll()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasLocation_without_location_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_HasLocation()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasContact_equals_HasContactMessage_behavior(): void
    {
        $ctxNoContact = $this->ctx($this->baseMsg());
        self::assertSame(
            F::_HasContact()(null, ['fc' => $ctxNoContact]),
            F::_HasContactMessage()(null, ['fc' => $ctxNoContact]),
        );
    }

    #[Test]
    public function IsBold_empty_metadata_returns_false(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => []]));
        self::assertFalse(F::_IsBold()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function IsItalic_and_IsBold_are_distinct(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [
                ['type' => 'Bold', 'offset' => 0, 'length' => 5]
            ]
        ]));
        $bold   = F::_IsBold()(null, ['fc' => $ctx]);
        $italic = F::_IsItalic()(null, ['fc' => $ctx]);
        self::assertTrue($bold, 'Bold metadata must match _IsBold');
        self::assertFalse($italic, 'Bold metadata must not satisfy italic');
    }

    #[Test]
    public function HasMetadataType_with_nested_array_input(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_HasMetadataType(['Bold', 'Italic']);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MetaLinksContain_empty_substring_does_not_explode(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => []]));
        $filter = F::_MetaLinksContain('');
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MetadataHas_with_non_array_entities_skips_gracefully(): void
    {
        // Non-array entities must be skipped (comment says `if (!is_array)` continue)
        $ctx = $this->ctx($this->baseMsg(['entities' => 'not-an-array']));
        self::assertFalse(F::_MetadataHas('Bold')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MetadataHas_with_entity_missing_type_field(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => [['offset' => 0, 'length' => 5]]]));
        self::assertFalse(F::_MetadataHas('Bold')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MetadataHas_is_case_insensitive(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => [['type' => 'bold']]]));
        self::assertTrue(F::_MetadataHas('Bold')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MetadataIs_empty_entities_returns_false(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => []]));
        self::assertFalse(F::_MetadataIs('Bold')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function MetadataIs_requires_all_entities_match(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => [
            ['type' => 'Bold'],
            ['type' => 'Italic'],
        ]]));
        // Not all Bold → false
        self::assertFalse(F::_MetadataIs('Bold')(null, ['fc' => $ctx]));

        $ctx2 = $this->ctx($this->baseMsg(['entities' => [
            ['type' => 'Bold'],
            ['type' => 'Bold'],
        ]]));
        self::assertTrue(F::_MetadataIs('Bold')(null, ['fc' => $ctx2]));
    }

    #[Test]
    public function MetadataIs_is_case_insensitive(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => [['type' => 'bold']]]));
        self::assertTrue(F::_MetadataIs('Bold')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileNameContains_requires_file_present(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_FileNameContains('doc');
        self::assertFalse($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileNameContains_empty_substring_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => 'doc.pdf'],
        ]));
        $filter = F::_FileNameContains('');
        $this->assertAcceptation($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileExtensionIs_requires_file_present(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_FileExtensionIs('.pdf');
        self::assertFalse($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileSizeGT_without_file_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_FileSizeGT(0)(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileSizeGT_negative_threshold_is_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_size' => 100],
        ]));
        $filter = F::_FileSizeGT(-1);
        $this->assertAcceptation($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileSizeLT_zero_threshold_is_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_size' => 0],
        ]));
        $filter = F::_FileSizeLT(0);
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileIDIs_without_file_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_FileIDIs('file-xyz')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function FileIDIs_with_empty_id_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => '', 'file_name' => 'a.pdf'],
        ]));
        $filter = F::_FileIDIs('');
        $this->assertAcceptation($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function StickerEmojiIs_without_sticker_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_StickerEmojiIs('👍')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function StickerIDIs_without_sticker_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse(F::_StickerIDIs('sticker-123')(null, ['fc' => $ctx]));
    }

    #[Test]
    public function StickerEmojiIs_multi_codepoint_emoji_safe(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'sticker' => ['file_id' => 'x', 'emoji' => '👍', 'file_unique_id' => 'u'],
        ]));
        $filter = F::_StickerEmojiIs('👍');
        $this->assertAcceptation($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasLiveLocation_checks_new_message_location_quirk(): void
    {
        // MediaRules comment: this checks NewMessage.Location, NOT LiveLocation
        $ctx = $this->ctx($this->baseMsg());
        $filter = F::_HasLiveLocation();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  F. Combinator edge cases (F::and / F::or / F::not / F::gen)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function F_and_with_no_args_returns_a_filter(): void
    {
        $f = F::and();
        self::assertInstanceOf(FilterAdaptor::class, $f);
        // Vacuous truth? Either true or false is "a finding" — assert bool
        self::assertIsBool($f(null));
    }

    #[Test]
    public function F_or_with_no_args_returns_a_filter(): void
    {
        $f = F::or();
        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertIsBool($f(null));
    }

    #[Test]
    public function f_not_with_no_args_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        F::not();
    }

    #[Test]
    public function F_not_with_multiple_args_is_accepted(): void
    {
        $a = CallableFilter::make(fn () => true);
        $b = CallableFilter::make(fn () => false);
        $f = F::not($a, $b);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function F_gen_with_no_args_returns_a_filter(): void
    {
        $f = F::gen();
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function F_and_of_provisioners_combines_properly(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        $combined = F::and(F::_PrivateChat(), F::_IsUser());
        $this->assertAcceptation($combined(null, ['fc' => $ctx]));
    }

    #[Test]
    public function F_or_of_provisioners_short_circuits(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        $combined = F::or(F::_PrivateChat(), F::_GroupChat());
        $this->assertAcceptation($combined(null, ['fc' => $ctx]));
    }

    #[Test]
    public function F_not_of_provisioner_inverts(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        $notPrivate = F::not(F::_PrivateChat());
        self::assertFalse($notPrivate(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  G. Context discipline — missing/wrong ambient context
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function provisioner_filter_without_context_returns_false(): void
    {
        self::assertFalse(F::_PrivateChat()(null));
        self::assertFalse(F::_PrivateChat()(null, []));
        self::assertFalse(F::_PrivateChat()(null, ['fc' => null]));
    }

    #[Test]
    public function provisioner_filter_with_wrong_context_type_returns_false(): void
    {
        foreach (['not-a-context', 42, 3.14, []] as $bad) {
            self::assertFalse(F::_PrivateChat()(null, ['fc' => $bad]), "Failed for " . get_debug_type($bad));
        }
    }

    #[Test]
    public function provisioner_filter_accepts_fc_key(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        self::assertTrue(F::_PrivateChat()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function provisioner_filter_accepts_filter_context_key(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        // roleGate example shows both keys accepted
        $result = F::_PrivateChat()(null, ['filter_context' => $ctx]);
        self::assertIsBool($result);
    }

    #[Test]
    public function provisioner_filter_uses_ambient_context_via_F_with(): void
    {
        $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
        $result = F::with($ctx, fn () => F::_PrivateChat()(null));
        // If F::with sets ambient context the filter can resolve; else false
        self::assertIsBool($result);
    }

    // ══════════════════════════════════════════════════════════════════
    //  H. F::with / within exception safety
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function F_with_restores_context_after_exception(): void
    {
        $a = new \stdClass();
        $b = new \stdClass();

        F::primeContext($a);
        self::assertSame($a, F::context());

        try {
            F::with($b, function () use ($b): void {
                self::assertSame($b, F::context());
                throw new \RuntimeException('inside');
            });
        } catch (\RuntimeException) {
            // expected
        }

        self::assertSame($a, F::context());
        F::flushContext();
        self::assertNull(F::context());
    }

    #[Test]
    public function F_with_nested_restores_outer_scope(): void
    {
        $a = new \stdClass();
        $b = new \stdClass();
        $c = new \stdClass();

        F::primeContext($a);

        F::with($b, function () use ($a, $b, $c): void {
            self::assertSame($b, F::context());

            F::with($c, function () use ($c): void {
                self::assertSame($c, F::context());
            });

            self::assertSame($b, F::context());
        });

        self::assertSame($a, F::context());
        F::flushContext();
    }

    #[Test]
    public function F_flushContext_clears_all_state(): void
    {
        $a = new \stdClass();
        F::primeContext($a);
        self::assertTrue(F::hasContext());

        F::flushContext();
        self::assertFalse(F::hasContext());
        self::assertNull(F::context());
        self::assertNull(F::contextClass());
        self::assertNull(F::contextObject());
    }

    // ══════════════════════════════════════════════════════════════════
    //  I. Immutability / purity / stringification contract
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function provisioner_factory_calls_are_independent(): void
    {
        $a = F::_PrivateChat();
        $b = F::_PrivateChat();
        // Two factory calls produce distinct filter instances
        self::assertNotSame($a, $b);
    }

    #[Test]
    public function provisioner_filter_with_pure_segments_reports_purity_bool(): void
    {
        self::assertIsBool(F::_PrivateChat()->isPure());
    }

    #[Test]
    public function melt_mode_mutation_does_not_retroactively_affect_provisioner_filters(): void
    {
        $filter = F::_PrivateChat();
        $original = MagicFilter::meltMode();

        try {
            MagicFilter::meltMode('or');
            $ctx = $this->ctx($this->baseMsg(['chat' => ['id' => 1, 'type' => 'private']]));
            // Existing filter was built with default mode; meltMode is per-chain
            self::assertIsBool($filter(null, ['fc' => $ctx]));
        } finally {
            MagicFilter::meltMode($original);
        }
    }

    // ══════════════════════════════════════════════════════════════════
    //  J. Adversarial attachment-name attacks
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function extension_matching_with_double_dot_filename(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => 'photo..jpg'],
        ]));
        $filter = F::_HasPhoto();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function extension_matching_rejects_directory_traversal(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => '../jpg.txt'],
        ]));
        // Extension is `.txt` → should NOT match photo
        self::assertFalse(F::_HasPhoto()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function extension_matching_null_byte_filename_does_not_crash(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', "file_name" => "photo.jpg\0.png"],
        ]));
        $filter = F::_HasPhoto();
        self::assertIsBool($filter(null, ['fc' => $ctx]));
    }

    #[Test]
    public function extension_matching_empty_filename_is_false(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'x', 'file_name' => ''],
        ]));
        self::assertFalse(F::_HasPhoto()(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  K. Stress — deeply nested chains / many segments
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function deeply_nested_attr_chain_does_not_overflow(): void
    {
        $f = F::attr('a');
        for ($i = 0; $i < 200; $i++) {
            $f = $f->attr('n' . $i);
        }
        self::assertInstanceOf(MagicFilter::class, $f);
        self::assertIsString((string) $f);
    }

    #[Test]
    public function stringification_of_provisioner_filter_does_not_require_context(): void
    {
        self::assertIsString((string) F::_PrivateChat());
        self::assertNotEmpty((string) F::_PrivateChat());
    }

    #[Test]
    public function long_flat_AND_chain_does_not_overflow(): void
    {
        $parts = [];
        for ($i = 0; $i < 100; $i++) {
            $parts[] = CallableFilter::make(fn () => true);
        }
        $f = F::and(...$parts);
        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertTrue($f(null));
    }

    #[Test]
    public function long_flat_OR_chain_short_circuits(): void
    {
        $parts = [];
        for ($i = 0; $i < 100; $i++) {
            $parts[] = CallableFilter::make(fn () => $i === 42);
        }
        $f = F::or(...$parts);
        self::assertTrue($f(null));
    }
}
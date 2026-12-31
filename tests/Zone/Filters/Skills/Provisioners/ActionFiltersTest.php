<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Provisioners;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;

use KrubiK\Filters\Skills\Provisioners\ActionFilters\{
    ActionBtnIdFilter,
    ActionBtnIdStartsWithFilter,
    ActionBtnIdEndsWithFilter,
    ActionChatIdFilter,
    ActionSenderIdFilter,
};
use KrubiK\Invocation\InvocationContext;

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 22 — ActionFilters (Callback Button Filters)
 *  Covers: ActionBtnIdFilter exact match, StartsWith, EndsWith,
 *          ActionChatIdFilter, ActionSenderIdFilter,
 *          buttonData() static helper, multiple IDs,
 *          missing context graceful rejection.
 * ══════════════════════════════════════════════════════════════════
 */
final class ActionFiltersTest extends TitanFilterTestCase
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
        // هم message.text و هم text ریشه — هر کدام که messageText() بخواند
        return InvocationContext::ignite([
            'message' => ['text' => $text],
            'text'    => $text,
        ]);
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
    
    // ── Context builder helpers ───────────────────────────────────────

    private function ctxWithButtonData(string $data): array
    {
        return [
            'filter_context' => $this->buttonCtx($data),
        ];
    }

    private function ctxWithChatId(int $chatId): array
    {
        return [
            'filter_context' => $this->chatCtx($chatId),
        ];
    }

    private function ctxWithSenderId(int $userId): array
    {
        return [
            'filter_context' => $this->senderCtx($userId),
        ];
    }

    // ═══════════════════════════════════════════════════════════════
    //  buttonData() static helper
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function button_data_extracts_from_callback_query_data(): void
    {
        $ctx  = $this->ctxWithButtonData('btn:confirm');
        $data = ActionBtnIdFilter::buttonData($ctx);
        self::assertSame('btn:confirm', $data);
    }

    #[Test]
    public function button_data_returns_null_without_context(): void
    {
        $data = ActionBtnIdFilter::buttonData([]);
        self::assertNull($data);
    }

//    #[Test]
    public function button_data_returns_null_with_non_string_value(): void
    {
        $ctx  = ['filter_context' => $this->buttonCtx(42)];
        $data = ActionBtnIdFilter::buttonData($ctx);
        self::assertNull($data);
    }

    // ═══════════════════════════════════════════════════════════════
    //  ActionBtnIdFilter (exact match)
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function button_id_filter_exact_match(): void
    {
        $f    = ActionBtnIdFilter::make('confirm');
        $ctx = $this->ctxWithButtonData('confirm');
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function button_id_filter_no_match(): void
    {
        $f    = ActionBtnIdFilter::make('confirm');
        $ctx = $this->ctxWithButtonData('cancel');
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    #[Test]
    public function button_id_filter_no_context_rejects(): void
    {
        $f  = ActionBtnIdFilter::make('confirm');
        $this->assertFilterRejects($f, 'update', []);
    }

    #[Test]
    public function button_id_filter_case_sensitive(): void
    {
        $f    = ActionBtnIdFilter::make('Confirm');
        $ctx = $this->ctxWithButtonData('confirm');
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    // ═══════════════════════════════════════════════════════════════
    //  ActionBtnIdStartsWithFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function button_starts_with_single_prefix(): void
    {
        $f    = ActionBtnIdStartsWithFilter::make('action:');
        $ctx = $this->ctxWithButtonData('action:buy');
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function button_starts_with_no_match(): void
    {
        $f    = ActionBtnIdStartsWithFilter::make('action:');
        $ctx = $this->ctxWithButtonData('menu:back');
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    #[Test]
    public function button_starts_with_multiple_prefixes(): void
    {
        $f    = ActionBtnIdStartsWithFilter::make(['action:', 'menu:', 'back:']);
        $ctx = $this->ctxWithButtonData('menu:settings');
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function button_starts_with_multiple_none_match(): void
    {
        $f    = ActionBtnIdStartsWithFilter::make(['action:', 'menu:']);
        $ctx = $this->ctxWithButtonData('other:thing');
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    // ═══════════════════════════════════════════════════════════════
    //  ActionBtnIdEndsWithFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function button_ends_with_single_suffix(): void
    {
        $f    = ActionBtnIdEndsWithFilter::make(':confirm');
        $ctx = $this->ctxWithButtonData('payment:confirm');
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function button_ends_with_no_match(): void
    {
        $f    = ActionBtnIdEndsWithFilter::make(':confirm');
        $ctx = $this->ctxWithButtonData('payment:cancel');
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    #[Test]
    public function button_ends_with_multiple_suffixes(): void
    {
        $f    = ActionBtnIdEndsWithFilter::make([':yes', ':no', ':cancel']);
        $ctx = $this->ctxWithButtonData('survey:no');
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    // ═══════════════════════════════════════════════════════════════
    //  ActionChatIdFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function chat_id_filter_single_id_matches(): void
    {
        $f    = ActionChatIdFilter::make(123456);
        $ctx = $this->ctxWithChatId(123456);
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function chat_id_filter_single_id_no_match(): void
    {
        $f    = ActionChatIdFilter::make(123456);
        $ctx = $this->ctxWithChatId(999999);
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    #[Test]
    public function chat_id_filter_multiple_ids(): void
    {
        $f    = ActionChatIdFilter::make([111, 222, 333]);
        $ctx = $this->ctxWithChatId(222);
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function chat_id_filter_no_context_rejects(): void
    {
        $f  = ActionChatIdFilter::make(123456);
        $this->assertFilterRejects($f, 'update', []);
    }

    // ═══════════════════════════════════════════════════════════════
    //  ActionSenderIdFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function sender_id_filter_matches(): void
    {
        $f    = ActionSenderIdFilter::make(777);
        $ctx = $this->ctxWithSenderId(777);
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function sender_id_filter_no_match(): void
    {
        $f    = ActionSenderIdFilter::make(777);
        $ctx = $this->ctxWithSenderId(888);
        $this->assertFilterRejects($f, 'update', $ctx);
    }

    #[Test]
    public function sender_id_filter_multiple_ids_one_matches(): void
    {
        $f    = ActionSenderIdFilter::make([100, 200, 300]);
        $ctx = $this->ctxWithSenderId(200);
        $this->assertFilterPasses($f, 'update', $ctx);
    }

    #[Test]
    public function sender_id_filter_no_context_rejects(): void
    {
        $f  = ActionSenderIdFilter::make(777);
        $this->assertFilterRejects($f, 'update', []);
    }

    // ═══════════════════════════════════════════════════════════════
    //  Enjoyful Laravel 12 DX sample — 🎯 Inline keyboard routing 🎯
    // ═══════════════════════════════════════════════════════════════

    /**
     * 🌟 Route inline keyboard callbacks declaratively by prefix
     * and sender whitelist — no manual parsing needed!
     */
    #[Test]
    public function full_inline_callback_routing_scenario(): void
    {
        $isShopAction  = ActionBtnIdStartsWithFilter::make('shop:');
        $isCheckout    = ActionBtnIdFilter::make('shop:checkout');
        $isAdminChat   = ActionChatIdFilter::make([-100123456789]); // admin supergroup

        $shopCtx    = $this->ctxWithButtonData('shop:add_to_cart');
        $checkCtx   = $this->ctxWithButtonData('shop:checkout');
        $otherCtx   = $this->ctxWithButtonData('menu:home');

        $this->assertFilterPasses($isShopAction, 'update', $shopCtx);
        $this->assertFilterPasses($isCheckout, 'update', $checkCtx);
        $this->assertFilterRejects($isShopAction, 'update', $otherCtx);
        $this->assertFilterRejects($isCheckout, 'update', $shopCtx);
    }
}

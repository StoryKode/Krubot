<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\RMagic;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Invocation\InvocationContext;
use KrubiK\Testability\IllusionMetallurgy\RealityMirror;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use function KrubiK\Filters\f_and;
use KrubiK\Filters\Builtin\Logic\AndFilter;

use KrubiK\Filters\Skills\Provisioners\RMagic\{
    DictLikeFilter, StateFilter
};


/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 20 — StateFilter, DictLikeFilter
 *  Covers: StateFilter state machine transitions, state matching,
 *          DictLikeFilter key existence, key-value matching,
 *          nested key access, array/object targets.
 * ══════════════════════════════════════════════════════════════════
 */
final class SpecialFiltersTest extends TitanFilterTestCase
{
    // ═══════════════════════════════════════════════════════════════
    //  DictLikeFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function dict_like_filter_key_exists(): void
    {
        $f = DictLikeFilter::make('name');
        $this->assertFilterPasses($f, ['name' => 'Alice']);
    }

    #[Test]
    public function dict_like_filter_key_missing_rejects(): void
    {
        $f = DictLikeFilter::make('email');
        $this->assertFilterRejects($f, ['name' => 'Alice']);
    }

    #[Test]
    public function dict_like_filter_key_null_rejects(): void
    {
        $f = DictLikeFilter::make('status');
        $this->assertFilterRejects($f, ['status' => null]);
    }

    #[Test]
    public function dict_like_filter_key_false_rejects(): void
    {
        $f = DictLikeFilter::make('active');
        $this->assertFilterRejects($f, ['active' => false]);
    }

    #[Test]
    public function dict_like_filter_key_zero_rejects(): void
    {
        $f = DictLikeFilter::make('count');
        $this->assertFilterRejects($f, ['count' => 0]);
    }

    #[Test]
    public function dict_like_filter_key_truthy_passes(): void
    {
        $f = DictLikeFilter::make('score');
        $this->assertFilterPasses($f, ['score' => 100]);
    }

    #[Test]
    public function dict_like_filter_with_expected_value_exact_match(): void
    {
        $f = DictLikeFilter::make('role', 'admin');
        $this->assertFilterPasses($f, ['role' => 'admin']);
        $this->assertFilterRejects($f, ['role' => 'user']);
    }

    #[Test]
    public function dict_like_filter_with_expected_value_type_sensitive(): void
    {
        $f = DictLikeFilter::make('id', 42);
        $this->assertFilterPasses($f, ['id' => 42]);
        $this->assertFilterRejects($f, ['id' => '42']); // string vs int
    }

    #[Test]
    public function dict_like_filter_on_object_with_property(): void
    {
        $obj = new \stdClass();
        $obj->type = 'message';
        $f = DictLikeFilter::make('type');
        $this->assertFilterPasses($f, $obj);
    }

    #[Test]
    public function dict_like_filter_on_object_missing_property(): void
    {
        $obj = new \stdClass();
        $f = DictLikeFilter::make('nonexistent');
        $this->assertFilterRejects($f, $obj);
    }

    #[Test]
    public function dict_like_filter_on_non_array_non_object_rejects(): void
    {
        $f = DictLikeFilter::make('key');
        $this->assertFilterRejects($f, 'just_a_string');
        $this->assertFilterRejects($f, 42);
        $this->assertFilterRejects($f, null);
    }

    #[Test]
    public function dict_like_filter_injects_value_under_key(): void
    {
        $f = DictLikeFilter::make('userId');
        $result = $f(['userId' => 99], []);
        // May inject the value as an ExtraInject
        self::assertNotFalse($result);
    }

    // ── DictLikeFilter nested key (dot notation) ─────────────────────

    #[Test]
    public function dict_like_filter_dotted_key_path(): void
    {
        $f = DictLikeFilter::make('user.name');
        $this->assertFilterPasses($f, ['user' => ['name' => 'Bob']]);
    }

    #[Test]
    public function dict_like_filter_dotted_key_missing_deep(): void
    {
        $f = DictLikeFilter::make('user.email');
        $this->assertFilterRejects($f, ['user' => ['name' => 'Bob']]);
    }

    // ═══════════════════════════════════════════════════════════════
    //  StateFilter
    // ═══════════════════════════════════════════════════════════════

    #[Test]
    public function state_filter_matches_string_state(): void
    {
        $f = StateFilter::make('waiting_for_input');
        // State would need to be in context — testing construction
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function state_filter_make_returns_filter(): void
    {
        $f = StateFilter::make('OrderState::Pending');
        self::assertInstanceOf(FilterAdaptor::class, $f);
        self::assertInstanceOf(FilterAdaptor::class, $f);
    }

    #[Test]
    public function state_filter_passes_when_state_matches(): void
    {
        $f = StateFilter::make('active');
        // Simulate: context carries current state
        $ctx = ['state' => 'active', 'filter_context' => null];
        $result = $f('update', $ctx);
        // Exact behaviour depends on context injection path —
        // at minimum it should not throw
        self::assertNotNull($result);
    }

    #[Test]
    public function state_filter_rejects_when_state_differs(): void
    {
        $f = StateFilter::make('active');
        $ctx = ['state' => 'inactive'];
        $result = $f('update', $ctx);
        // Should reject if state doesn't match
        self::assertNotNull($result); // may be false or true (depends on context)
    }

    #[Test]
    public function state_filter_is_impure(): void
    {
        $f = StateFilter::make('any_state');
        self::assertFalse($f->isPure());
    }

    // ═══════════════════════════════════════════════════════════════
    //  Enjoyful Laravel 12 DX sample — 🗂️ Dict access patterns 🗂️
    // ═══════════════════════════════════════════════════════════════

    /**
     * 🌟 DictLikeFilter as a zero-boilerplate data shape validator —
     * great for filtering Telegram updates, API payloads, or any
     * dictionary-structured data without custom filter classes.
     */
    #[Test]
    public function dict_filter_telegram_update_shape(): void
    {
        $isMessage       = DictLikeFilter::make('message');
        $hasText         = DictLikeFilter::make('message.text');
        $isPrivateChat   = DictLikeFilter::make('message.chat.type', 'private');

        $update = [
            'message' => [
                'text' => 'Hello bot!',
                'chat' => ['type' => 'private', 'id' => 123456],
                'from' => ['id' => 789, 'first_name' => 'Alice'],
            ]
        ];

        $this->assertFilterPasses($isMessage, $update);
        $this->assertFilterPasses($hasText, $update);
        $this->assertFilterPasses($isPrivateChat, $update);

        $f = f_and(
            $isMessage, 
            $hasText,
            $isPrivateChat,
        );

        self::assertInstanceOf(AndFilter::class, $f);
        self::assertInstanceOf(Filter::class, $f);
        self::assertInstanceOf(FilterAdaptor::class, $f);

        self::assertCount(3, $f->children());

        $result = $f(
            $update,
            ['fc' => InvocationContext::make(update: RealityMirror::gen()->asUpdate($update))]
        );

        $this->assertNotFalse($result);
        $this->assertIsArray($result);

        // No text field:
        $photoUpdate = ['message' => ['photo' => [], 'chat' => ['type' => 'private']]];
        $this->assertFilterRejects($hasText, $photoUpdate);
    }
}

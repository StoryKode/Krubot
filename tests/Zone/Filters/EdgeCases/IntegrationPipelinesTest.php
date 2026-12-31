<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\EdgeCases;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TitanFilterTestCase;
use KrubiK\Filters\Core\{FBrain, FCortex, TitanFilter};
use KrubiK\Filters\Core\Enums\MagicDNA;
use KrubiK\Filters\Builtin\Logic\{AndFilter, OrFilter, InvertFilter, BranchFilter};
use KrubiK\Filters\Skills\DpTree\PowerKit\Map\{MapFilter, FilterMapFilter};
use KrubiK\Filters\Builtin\CallableFilter;
use KrubiK\Filters\Skills\DpTree\PowerKit\Fallible\TryFilter;
use KrubiK\Filters\Core\Enums\FalliblePolicy;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\Result;

use function KrubiK\Filters\{f_gen, f_and, f_or, f_not};

/**
 * ══════════════════════════════════════════════════════════════════
 *  Test Suite 24 — Integration Pipelines (Real-World Scenarios)
 *  Covers: multi-layer filter trees, inject propagation across
 *  combined filter types, bot message dispatch pipeline,
 *  user authentication + authorization chain,
 *  error recovery pipeline, FCortex boot + TitanFilter resolution,
 *  ExtraInjects accumulation, branch + map combo.
 * ══════════════════════════════════════════════════════════════════
 */
final class IntegrationPipelinesTest extends TitanFilterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Boot application-like registrations
        FCortex::materialize()
            ->source('User24', fn() => ['id' => 1, 'role' => 'admin', 'active' => true, 'name' => 'Alice'])
            ->source('Config24', fn() => ['max_message_len' => 500, 'allowed_chat' => -100123])
            ->examine('IsAdmin24', fn(array $user) => $user['role'] === 'admin', replace: false, pure: true)
            ->examine('IsActive24', fn(array $user) => $user['active'] === true, replace: false, pure: true)
            ->mutator('FormatName24', fn(array $user) => strtoupper($user['name'] ?? ''), replace: false, pure: true);
    }

    // ── 1. Multi-layer AND chain with inject accumulation ─────────────

    #[Test]
    public function and_chain_with_multiple_inject_sources(): void
    {
        $f = AndFilter::make(
            MapFilter::make(fn() => 'mp_val', 'step1'),
            MapFilter::make(fn() => 42, 'step2'),
            Filter::defaultTrue(),
        );
        $result = $f('update', []);
        self::assertIsArray($result);
        self::assertSame('mp_val', $result['step1']);
        self::assertSame(42, $result['step2']);
    }

    // ── 2. Branch + MapFilter combo ───────────────────────────────────

    #[Test]
    public function branch_with_filter_map_injection(): void
    {
        $isMessage = CallableFilter::make(fn($v) => isset($v['message']));
        $isPhoto   = CallableFilter::make(fn($v) => isset($v['photo']));
        $extractMsg = MapFilter::make(fn($v) => $v['message'] ?? null, 'message');
        $extractPhoto = MapFilter::make(fn($v) => $v['photo'] ?? null, 'photo');

        $router = BranchFilter::gates(
            [$isMessage, $extractMsg],
            [$isPhoto,   $extractPhoto],
        );

        $msgResult = $router(['message' => 'Hello!'], []);
        self::assertIsArray($msgResult);
        self::assertSame('Hello!', $msgResult['message']);

        $photoResult = $router(['photo' => 'base64...'], []);
        self::assertIsArray($photoResult);
        self::assertSame('base64...', $photoResult['photo']);
    }

    // ── 3. Auth pipeline: user load + role check ─────────────────────

    #[Test]
    public function authentication_authorization_pipeline(): void
    {
        // Load user from source, check is admin AND is active
        $userMapper = FilterMapFilter::make(fn() => ['id' => 1, 'role' => 'admin', 'active' => true], 'user');
        $isAdmin    = CallableFilter::make(fn($v, array $ctx) => ($ctx['user']['role'] ?? '') === 'admin');
        $isActive   = CallableFilter::make(fn($v, array $ctx) => ($ctx['user']['active'] ?? false) === true);

        $f = AndFilter::make($userMapper, $isAdmin, $isActive);

        $result = $f('request', []);
        self::assertNotFalse($result);
    }

    #[Test]
    public function authentication_authorization_fails_for_non_admin(): void
    {
        $userMapper = FilterMapFilter::make(fn() => ['id' => 2, 'role' => 'user', 'active' => true], 'user');
        $isAdmin    = CallableFilter::make(fn($v, array $ctx) => ($ctx['user']['role'] ?? '') === 'admin');

        $f = AndFilter::make($userMapper, $isAdmin);
        $this->assertFilterRejects($f, 'request');
    }

    // ── 4. Error recovery pipeline ────────────────────────────────────

    #[Test]
    public function fallible_pipeline_with_recovery(): void
    {
        $riskyFilter = TryFilter::make(
            fn($v) => throw new \RuntimeException('DB error'),
            FalliblePolicy::CaptureIntoContext,
            errorInjectKey: 'db_error',
        );

        // Even on failure, CaptureIntoContext passes the gate
        $result = $riskyFilter('request', []);
        self::assertNotFalse($result);
        self::assertIsArray($result);
        self::assertArrayHasKey('db_error', $result);
    }

    // ── 5. Chained named filters via TitanFilter::entangle ────────────

    #[Test]
    public function named_filter_chain_via_entangle(): void
    {
        FBrain::storeExaminer('IsText24', fn($v) => is_string($v) && strlen($v) > 0, replace: false, pure: true);
        FBrain::storeExaminer('IsShort24', fn($v) => is_string($v) && strlen($v) < 50, replace: false, pure: true);
        FBrain::storeExaminer('NoNumbers24', fn($v) => !preg_match('/\d/', (string)$v), replace: false, pure: true);

        $f = TitanFilter::entangle('IsText24 & IsShort24 & NoNumbers24');

        $this->assertFilterPasses($f, 'Hello World');
        $this->assertFilterRejects($f, '');
        $this->assertFilterRejects($f, str_repeat('a', 51));
        $this->assertFilterRejects($f, 'Has123Numbers');
    }

    // ── 6. OR-based fallback chain ────────────────────────────────────

    #[Test]
    public function or_fallback_chain(): void
    {
        // Try premium check first; if not premium, try basic check
        $isPremium = CallableFilter::make(fn($v) => ($v['tier'] ?? '') === 'premium');
        $isBasic   = CallableFilter::make(fn($v) => ($v['tier'] ?? '') === 'basic');
        $isGuest   = CallableFilter::make(fn($v) => !isset($v['tier']));

        $f = f_or($isPremium, $isBasic, $isGuest);

        $this->assertFilterPasses($f, ['tier' => 'premium']);
        $this->assertFilterPasses($f, ['tier' => 'basic']);
        $this->assertFilterPasses($f, []);
        $this->assertFilterRejects($f, ['tier' => 'banned']);
    }

    // ── 7. NOT-based exclusion filter ────────────────────────────────

    #[Test]
    public function not_based_exclusion(): void
    {
        $isBanned   = CallableFilter::make(fn($v) => ($v['status'] ?? '') === 'banned');
        $isSpammer  = CallableFilter::make(fn($v) => ($v['flags'] ?? []) !== [] && in_array('spam', $v['flags']));

        // Exclude banned AND spammers
        $isAllowed = f_not('and', $isBanned, $isSpammer);

        // User with no bad flags → passes (NOT[AND(false, false)] = NOT(false) = true)
        $this->assertFilterPasses($isAllowed, ['status' => 'active', 'flags' => []]);

        // Banned AND spammer → both pass AND → NOT rejects
        $this->assertFilterRejects($isAllowed, ['status' => 'banned', 'flags' => ['spam']]);
    }

    // ── 8. SpecialCombo authorization tree ───────────────────────────

    #[Test]
    public function special_combo_authorization_tree(): void
    {
        $isAdmin    = CallableFilter::make(fn($v) => ($v['role'] ?? '') === 'admin');
        $isMod      = CallableFilter::make(fn($v) => ($v['role'] ?? '') === 'moderator');
        $isVerified = CallableFilter::make(fn($v) => ($v['verified'] ?? false) === true);
        $isBanned   = CallableFilter::make(fn($v) => ($v['banned'] ?? false) === true);

        // (isAdmin OR isMod) AND isVerified AND NOT(isBanned)
        $f = f_gen('&&',
            ['|', $isAdmin, $isMod],
            $isVerified,
            ['~', $isBanned],
        );

        $this->assertFilterPasses($f, ['role' => 'admin', 'verified' => true, 'banned' => false]);
        $this->assertFilterPasses($f, ['role' => 'moderator', 'verified' => true, 'banned' => false]);
        $this->assertFilterRejects($f, ['role' => 'user', 'verified' => true, 'banned' => false]);
        $this->assertFilterRejects($f, ['role' => 'admin', 'verified' => false, 'banned' => false]);
        $this->assertFilterRejects($f, ['role' => 'admin', 'verified' => true, 'banned' => true]);
    }

    // ── 9. Result monad pipeline ─────────────────────────────────────

    #[Test]
    public function result_monad_pipeline(): void
    {
        $validate = CallableFilter::make(function($v) {
            if (!is_array($v) || empty($v['email'])) {
                return Result::err('missing_email');
            }
            return Result::ok(true, ['email' => $v['email']]);
        });

        $enrich = CallableFilter::make(function($v, array $ctx) {
            if (!isset($ctx['email'])) {
                return false;
            }
            return ['user_email' => strtolower($ctx['email'])];
        });

        $f = AndFilter::make($validate, $enrich);

        $goodResult = $f(['email' => 'Alice@Example.COM'], []);
        self::assertIsArray($goodResult);
        self::assertArrayHasKey('user_email', $goodResult);
        self::assertSame('alice@example.com', $goodResult['user_email']);

        $badResult = $f(['name' => 'No Email'], []);
        self::assertSame(false, $badResult);
    }

    // ── 10. Enjoyful full dispatch scenario — 🤖 Telegram Bot in 2026 ─

    /**
     * 🌟 Full-stack bot dispatch pipeline:
     * register → resolve → branch → inject → handle
     * This is what KrubiK TitanFilters is BUILT for!
     */
    #[Test]
    public function full_bot_dispatch_pipeline(): void
    {
        // "Boot" the application
        FBrain::storeExaminer('IsPrivate24', fn($v) => ($v['chat']['type'] ?? '') === 'private', replace: false, pure: true);
        FBrain::storeExaminer('IsGroup24', fn($v) => in_array($v['chat']['type'] ?? '', ['group', 'supergroup']), replace: false, pure: true);

        $isPrivate = TitanFilter::entangle('IsPrivate24');
        $isGroup   = TitanFilter::entangle('IsGroup24');

        $extractText = FilterMapFilter::make(fn($v) => $v['text'] ?? '', 'text');
        $extractChat = MapFilter::make(fn($v) => $v['chat'] ?? [], 'chat');

        $isCommand = CallableFilter::make(fn($v) => str_starts_with($v['text'] ?? '', '/'));
        $isTextMsg = CallableFilter::make(fn($v) => !empty($v['text']) && !str_starts_with($v['text'], '/'));

        $dispatchCommand = BranchFilter::gates(
            [AndFilter::make($isPrivate, $isCommand, $extractChat, $extractText)],
            [AndFilter::make($isGroup, $isCommand, $extractChat, $extractText)],
        );

        // Private chat command
        $privateCmd = [
            'text' => '/start Hello',
            'chat' => ['type' => 'private', 'id' => 123],
            'from' => ['id' => 456, 'name' => 'Alice'],
        ];

        $result = $dispatchCommand($privateCmd, []);
        self::assertNotFalse($result);

        // Group command
        $groupCmd = [
            'text' => '/help',
            'chat' => ['type' => 'supergroup', 'id' => -100123],
        ];

        $result = $dispatchCommand($groupCmd, []);
        self::assertNotFalse($result);

        // Text message (non-command) → rejected by dispatch
        $textMsg = [
            'text' => 'Hello everyone',
            'chat' => ['type' => 'private', 'id' => 123],
        ];

        $result = $dispatchCommand($textMsg, []);
        self::assertSame(false, $result);
    }
}

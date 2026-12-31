<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use KrubiK\Helpers\JackPoint;
use KrubiK\Routing\Route;
use KrubiK\Testability\IllusionMetallurgy\RealityMirror;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * FullAttributeSupport — پوشش تست برای تک‌تک Attributeهای Krubot
 *
 * از Attributes.zip (و سورس واقعی) استخراج شده:
 *
 *  ROUTING TRIGGERS (چه چیزی handler را fire می‌کند)
 *  ─────────────────────────────────────────────────
 *  #[OnCommand]      → hearCommand / hearText('/x')
 *  #[OnText]         → hearText
 *  #[OnRegEx]        → hearRegEx
 *  #[OnInlineQuery]  → hearInlineQuery
 *  #[Receive]        → hearSignal / hearPhoto / hearDocument / …
 *  #[Action]         → hearAction (callback data / named action)
 *  #[Fallback]       → hearUnknown → assertFallbackHandled
 *  #[FallbackOn]     → hearSignal(type) وقتی هیچ route دیگری match نشود
 *
 *  GUARDS (اجازه / رد)
 *  ─────────────────────────────────────────────────
 *  #[Access]         → actingAs(roles:, userId:) + assertHandled / assertNotHandled
 *  #[AdminIds]       → actingAs(userId:) در لیست ادمین
 *  #[Block]          → actingAs(roles:/userId:) که block شده
 *  #[RestrictTo]     → asPlatform('telegram'|'bale'|…)
 *  #[When]           → withState(key, value) قبل از hear
 *  #[ForceJoin]      → withMembership(joined: bool) / assertForceJoinPrompt
 *  #[Rule] / #[RuleSet] → از طریق نتیجه handler / assertNotHandled
 *  #[Validate]       → hear با payload نامعتبر → assertValidationFailed
 *
 *  META
 *  ─────────────────────────────────────────────────
 *  #[Name]           → ساختاری (نام route)
 *  #[Middleware]     → از طریق side-effect middleware یا skip
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait FullAttributeSupport
{
    abstract protected function factory(): RealityMirror;

    // ═══════════════════════════════════════════════════════════════
    //  HEAR helpers for every Attribute / Signal
    // ═══════════════════════════════════════════════════════════════

    public function hearPhoto(?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->photo($chatId, $userId, $extra));
    }

    public function hearDocument(string $fileName = 'file.pdf', ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->document($fileName, $chatId, $userId, $extra));
    }

    public function hearVideo(?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->video($chatId, $userId, $extra));
    }

    public function hearVoice(?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->voice($chatId, $userId, $extra));
    }

    public function hearAudio(?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->audio($chatId, $userId, $extra));
    }

    public function hearSticker(?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->sticker($chatId, $userId, $extra));
    }

    public function hearLocation(float $lat = 35.7, float $lng = 51.4, ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->location($lat, $lng, $chatId, $userId, $extra));
    }

    public function hearContact(string $phone = '+989120000000', string $firstName = 'Test', ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->contact($phone, $firstName, $chatId, $userId, $extra));
    }

    public function hearDice(string $emoji = '🎲', ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->dice($emoji, $chatId, $userId, $extra));
    }

    public function hearInlineQuery(string $query, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->inlineQuery($query, $userId, $extra));
    }

    public function hearJoinRequest(?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->joinRequest($chatId, $userId, $extra));
    }

    public function hearNewMembers(array $memberIds = [], ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->newMembers($memberIds, $chatId, $userId, $extra));
    }

    /**
     * Hear any Signal / Receive frequency.
     * Examples:
     *   hearSignal(Signal::Visual)
     *   hearSignal('photo')
     *   hearSignal(Signal::Callback, ['data' => 'x'])
    */
    public function hearSignal(string $signal, array $payload = [], ?int $chatId = null, ?int $userId = null): static
    {
        return $this->hear($this->factory()->signal($signal, $payload, $chatId, $userId));
    }

    /** Alias: text that should match #[OnRegEx('/…/')] */
    public function hearRegEx(string $matchingText, ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        return $this->hear($this->factory()->regex($matchingText, $chatId, $userId, $extra));
    }

    // ═══════════════════════════════════════════════════════════════
    //  MultiAction-per-route support
    // ═══════════════════════════════════════════════════════════════

    /**
     * After hear(), if the matched route had multiple actions,
     * their return values are stored in order in $lastActionResults.
     *
     * EpicEngine fan-out (from Route.php):
     *   foreach ($route->getActions() as $handler) { callAction(...) }
     *
     * Hook via JackPoint('handler.returned') or lastActionResult accumulation.
    */
    public function getActionResults(): array
    {
        return $this->lastActionResults;
    }

    /** @internal */
    public function setLastMatchedRoute(?Route $route): void
    {
        $this->lastMatchedRoute = $route;
    }

    /**
     * Record one action result (called from JackPoint listener or test harness).
     * @internal
    */
    public function recordActionResult(mixed $result): void
    {
        $this->lastActionResults[] = $result;
        // Keep single-value API in sync with the last (or only) result
        $this->lastReturnValue = $result;
    }

    /** @internal reset multi-action buffer before each hear() */
    protected function resetActionResults(): void
    {
        $this->lastActionResults = [];
        $this->lastMatchedRoute  = null;
    }



    /**
     * Simulate the incoming user (roles + id).
     * Used by #[Access], #[AdminIds], #[Block].
     *
     * @param list<string>|string $roles
    */
    public function actingAs(int|string|null $userId, int|string|null $chatId = null, ?bool $isGuest = null): static
    {
        $this->actingUserId = $userId;
        $this->actingChatId = $chatId;
        $this->gen->reFate($this->resolveCandidateChatId(), $this->resolveCandidateUserId());

        if($userId !== null)
                $this->commonUserContext['id'] = $userId;

        if ($chatId !== null)      // @TodoL fix place of this condition.
            $this->withChat($chatId);

        $this->isGuest = $isGuest;   // ← فعال کردن مسیر ?null?
        return $this;
    }

    public function maskAs(array|string $roles = []): static
    {
        $this->actingRoles  = is_array($roles) ? array_values($roles) : [$roles];
        $this->isGuest = false;   // ← فعال کردن مسیر null
        return $this;
    }

    public function spoofRole(array|string $roles = []): static
    {
        return $this->maskAs($roles);
    }

    public function withChat(int $chatId): static
    {
        // ── NEW: اگر chatId داده شده، آن را هم update کن ─────────────────
        $this->commonChatContext['id'] = $chatId;
        // Kernel را هم re-enforce کن
        $this->kernel?->enforceContext($chatId, $this->resolveCandidateUserId());
        // Kernel doesn't store roles, ordinary they are retrieved from Spatie/Premission Compatible DB
        return $this;
    }

    // @Todo: add chat type if there isn't already :D TNX God ; )

    public function actingAsAdmin(int $userId = 1): static
    {
        $this->actingAs($userId)->maskAs(['admin', 'is_admin']);
        $this->isGuest = false;   // ← فعال کردن مسیر null
        $this->withState('isAdmin', true);   // ← این خط باید از یکی از ۴ کانال cascade خوانده شود
        return $this;
    }

    public function actingAsGuest(int $userId = 2002): static
    {
        $this->actingAs($userId)->maskAs([]);
        $this->isGuest = true;   // ← فعال کردن مسیر null
        $this->withState('isAdmin', false);
        return $this;
    }

    public function actingAsBanned(int $userId = 4004): static
    {
        $this->actingAs($userId)->maskAs('banned');
        $this->isGuest = false;   // ← فعال کردن مسیر null
        $this->withState('isAdmin', false);
        return $this;
    }

    // ═══════════════════════════════════════════════════════════════
    //  STATE — #[When]
    // ═══════════════════════════════════════════════════════════════

    /**
     * Seed state that #[When('key', value)] / #[When('>balance', 10)] reads.
     * In real Krubot this often comes from storage / conversation context.
     * For tests we inject via JackPoint or a test double if available;
     * at minimum the values are stored here for assert helpers.
    */
    public function withState(string $key, mixed $value): static
    {
        $this->fakeState[$key] = $value;
        // ensure context matches what we'll hear later
        $this->kernel?->enforceContext(
            $this->resolveCandidateChatId(),
            $this->resolveCandidateUserId()
        );
        // یک sync برای همه
        $this->syncFakeStateToStorage();
        return $this;
    }

    public function withStates(array $pairs): static
    {
        foreach ($pairs as $k => $v) {
            $this->fakeState[$k] = $v;
        }
        // ensure context matches what we'll hear later
        $this->kernel?->enforceContext(
            $this->resolveCandidateChatId(),
            $this->resolveCandidateUserId()
        );
        // یک sync برای همه
        $this->syncFakeStateToStorage();
        return $this;
    }

    public function clearState(): static
    {
        $this->fakeState = [];
    
        $platform = $this->defaultPlatform ?? 'fake';
        $userId   = (string) $this->resolveCandidateUserId(); /// $this->actingUserId;
        $chatId   = (string) $this->resolveCandidateChatId(); /// ($this->commonChatContext['id'] ?? $this->defaultChatId);
    
        // Cache را هم پاک کن — مهم‌ترین خط
        Cache::forget("krubot:{$platform}:user:{$userId}");
        Cache::forget("krubot:{$platform}:ctx:{$chatId}_{$userId}");
    
        // InteractsWithContext reset
        $this->kernel?->resetContextData();
    
        return $this;
    }

    public function getFakeState(): array
    {
        return $this->fakeState;
    }

    // ═══════════════════════════════════════════════════════════════
    //  ACTION — #[Action('name')]
    // ═══════════════════════════════════════════════════════════════

    /**
     * #[Action('buy')] typically matches callback_data or a named action route.
     * Default: send as callback_query data = action name (or prefix).
    */
    public function hearAction(string $name, ?int $chatId = null, ?int $userId = null, array $extra = []): static
    {
        // $userId ??= $this->actingUserId;
        return $this->hearCallback($name, $chatId, $userId, $extra);
    }

    // ═══════════════════════════════════════════════════════════════
    //  FALLBACK — #[Fallback] / #[FallbackOn]
    // ═══════════════════════════════════════════════════════════════

    /**
     * Send a message that matches NO specific route → should hit #[Fallback].
    */
    public function hearUnknown(string $text = '__no_route_match_xyz__', ?int $chatId = null, ?int $userId = null): static
    {
        $userId ??= $this->actingUserId;
        return $this->hearText($text, $chatId, $userId);
    }

    /**
     * Type-specific fallback: e.g. #[FallbackOn('photo')] when no photo route matches.
     * Send that signal; if no dedicated handler exists, FallbackOn should run.
    */
    public function hearFallbackOn(string $signal, array $payload = [], ?int $chatId = null, ?int $userId = null): static
    {
        $userId ??= $this->actingUserId;
        return $this->hearSignal($signal, $payload, $chatId, $userId);
    }

    // ═══════════════════════════════════════════════════════════════
    //  MATRIX — documentation helper for tests
    // ═══════════════════════════════════════════════════════════════

    /**
     * Full matrix: Attribute → how to fire → how to assert.
     * Use in docs / IDE reference; not a runtime test.
     *
     * @return array<string, array{fire: string, pass: string, fail: string}>
    */
    public static function attributeTestMatrix(): array
    {
        return [
            'OnCommand'     => ['fire' => "hearCommand('start')",              'pass' => 'assertHandled / assertReplied', 'fail' => '—'],
            'OnText'        => ['fire' => "hearText('hello')",                 'pass' => 'assertHandled',                 'fail' => '—'],
            'OnRegEx'       => ['fire' => "hearRegEx('1403')",                 'pass' => 'assertHandled',                 'fail' => '—'],
            'OnInlineQuery' => ['fire' => "hearInlineQuery('q')",              'pass' => 'assertHandled',                 'fail' => '—'],
            'Receive'       => ['fire' => 'hearPhoto / hearSignal(Signal::*)', 'pass' => 'assertHandled',                 'fail' => '—'],
            'Action'        => ['fire' => "hearAction('buy')",                 'pass' => 'assertHandled',                 'fail' => '—'],
            'Fallback'      => ['fire' => 'hearUnknown()',                     'pass' => 'assertFallbackHandled',         'fail' => '—'],
            'FallbackOn'    => ['fire' => "hearFallbackOn('photo')",           'pass' => 'assertFallbackHandled',         'fail' => '—'],
            'Access'        => ['fire' => 'actingAs + hear*',                  'pass' => 'assertAccessGranted',           'fail' => 'assertAccessDenied'],
            'AdminIds'      => ['fire' => 'actingAs(userId) + hear*',          'pass' => 'assertAdminAllowed',            'fail' => 'assertAdminDenied'],
            'Block'         => ['fire' => 'actingAsBanned + hear*',            'pass' => '—',                             'fail' => 'assertBlocked'],
            'RestrictTo'    => ['fire' => 'asPlatform + hear*',                'pass' => 'assertHandled',                 'fail' => 'assertNotHandled'],
            'When'          => ['fire' => 'withState + hear*',                 'pass' => 'assertWhenPassed',              'fail' => 'assertWhenFailed'],
            'ForceJoin'     => ['fire' => 'asNonMember/asMember + hear*',      'pass' => 'assertForceJoinPassed',         'fail' => 'assertForceJoinPrompt'],
            'Validate'      => ['fire' => 'hear* with valid/invalid payload',  'pass' => 'assertValidationPassed',        'fail' => 'assertValidationFailed'],
            'Rule'          => ['fire' => 'hear*',                             'pass' => 'assertRulePassed',              'fail' => 'assertRuleFailed'],
            'RuleSet'       => ['fire' => 'hear*',                             'pass' => 'assertRulePassed',              'fail' => 'assertRuleFailed'],
            'Name'          => ['fire' => '— (meta)',                          'pass' => 'structural',                    'fail' => '—'],
            'Middleware'    => ['fire' => 'hear* (middleware runs in pipeline)','pass' => 'side-effect assert',            'fail' => '—'],
            'EmFilter'      => ['fire' => "hear* + #[EmFilter] forms (named/dot/closure)", 'pass' => 'assertTitanFilterPassed', 'fail' => 'assertTitanFilterRejected'],

        ];
    }
}

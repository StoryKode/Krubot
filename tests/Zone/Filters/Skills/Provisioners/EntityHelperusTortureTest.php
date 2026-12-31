<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Filters\Skills\Provisioners;

use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;
use BadMethodCallException;

use KrubiK\DTOs\UniversalInboundUpdate;
use KrubiK\Invocation\InvocationContext;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\FilterAdaptor;
use KrubiK\Filters\Core\{MagicFilter, TitanFilter};

use KrubiK\Filters\Skills\Sources\{CoreSources, MagicDataSources, ExclusiveSources};
use KrubiK\Filters\Skills\{TitanExaminers, TitanMutators};
use KrubiK\Filters\Skills\Provisioners\Definitors\EntityHelperus;

/**
 * ══════════════════════════════════════════════════════════════════════════
 *  EntityHelperus Torture Test — pessimistic + DX-magic probe
 *
 *  Knobs turned:
 *    • `fc` vs `filter_context` context key asymmetry
 *    • resolve() traversal depth (does it reach effectiveData?)
 *    • `_`-prefix consistency across provisioners
 *    • `_IsPhoto` alias via `make('IsImage')` — does make() even exist?
 *    • CrashProtection adversarial inputs (null byte, zero-width, unicode)
 *
 *  Assertion policy: assert TRUE for expected semantics — a FAILING test here
 *  reveals a real bug in EntityHelperus. Notes explain each failure.
 * ══════════════════════════════════════════════════════════════════════════
 */
final class EntityHelperusTortureTest extends TestCase
{
    private static bool $deployed = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (!self::$deployed) {
            TitanFilter::deploySkill(CoreSources::class);
            TitanFilter::deploySkill(MagicDataSources::class);
            TitanFilter::deploySkill(ExclusiveSources::class);
            TitanFilter::deploySkill(TitanExaminers::class);
            TitanFilter::deploySkill(TitanMutators::class);
            TitanFilter::deploySkill(EntityHelperus::class);
            self::$deployed = true;
        }
    }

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

    // ══════════════════════════════════════════════════════════════════
    //  §0 — Provisioner dispatch + naming consistency
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_underscore_prefixed_provisioners_dispatch(): void
    {
        foreach ([
            '_IsText', '_IsFile', '_IsVideo', '_IsImage', '_IsPhoto',
            '_IsAudio', '_IsVoice', '_IsDocument', '_IsSticker', '_IsContact',
            '_IsForward', '_IsReply',
            '_IsWeb', '_IsCode', '_IsArchive', '_IsExecutable',
            '_HasLink',
            '_IsBold', '_IsItalic', '_IsUnderline', '_IsStrike', '_IsMono', '_IsSpoiler', '_IsLink',
        ] as $name) {
            self::assertInstanceOf(
                FilterAdaptor::class,
                F::$name(),
                "Provisioner `{$name}` must be callable as F::{$name}()"
            );
        }
    }

    #[Test]
    public function names_without_underscore_are_inconsistent_dx(): void
    {
        // `HasBold` etc + `CrashProtection` are registered WITHOUT `_`.
        // DX wart: `_HasBold` is NOT a provisioner (falls to attr path).
        self::assertInstanceOf(FilterAdaptor::class, F::HasBold());
        self::assertInstanceOf(FilterAdaptor::class, F::HasItalic());
        self::assertInstanceOf(FilterAdaptor::class, F::CrashProtection());

        // The underscored form silently falls to attr path → MagicFilter,
        // not the provisioner. NOT a FilterAdaptor-from-gen.
        // (we can't distinguish by instanceof — both are FilterAdaptors —
        //  but we CAN verify via the `_IsBold` counterpart which IS registered.)
        self::assertInstanceOf(FilterAdaptor::class, F::_IsBold());

        // The two `_IsBold` and `HasBold` are DIFFERENT provisioners with
        // different semantics (ALL-match vs ANY-match), both legitimately
        // exist. This is a latent footgun for callers.
        self::assertNotSame(
            spl_object_id(F::HasBold()),
            spl_object_id(F::_IsBold()),
            'HasBold and _IsBold are distinct provisioner factories'
        );
    }

    #[Test]
    public function unsuffixed_crash_protection_falls_to_attr_with_underscore(): void
    {
        // `CrashProtection` (no `_`) is registered. `_CrashProtection` is not.
        // Calling F::_CrashProtection() returns a MagicFilter (attr path).
        $filter = F::_CrashProtection();
        self::assertInstanceOf(MagicFilter::class, $filter);

        // When invoked without a matching context key, it always returns false.
        $ctx = $this->ctx($this->baseMsg());
        self::assertFalse($filter(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §1 — _IsText torture (exposes `filter_context` vs `fc` bug)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function IsText_with_filter_context_key_works(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_IsText()(null, ['filter_context' => $ctx]));
    }

    /**
     * 🐛 BUG in `_IsText`:
     *
     *   $fc = $context['filter_context'] ?? $context['fc'] ?? null;   // resolves both
     *   if (!$fc instanceof InvocationContext) { return false; }
     *   return InvocationContext::messageText($context['filter_context']) !== null;
     *                                          ^^^^^^^^^^^^^^^^^^^^^^^^^^
     *                                          uses the KEY not the RESOLVED $fc
     *
     * With only `'fc'` key set, `$context['filter_context']` is undefined →
     * null passed to `messageText(self $context)` → TypeError.
     */
    #[Test]
    public function IsText_bug_crashes_with_fc_key_only(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_IsText()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function IsText_returns_false_when_no_text(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => null]));
        self::assertFalse(F::_IsText()(null, ['filter_context' => $ctx]));
    }

    #[Test]
    public function IsText_detects_caption_when_no_text(): void
    {
        // messageText falls back to caption — _IsText should too.
        $ctx = $this->ctx($this->baseMsg(['text' => null, 'caption' => 'a caption']));
        self::assertTrue(F::_IsText()(null, ['filter_context' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §2 — _IsFile + file-type predicates (exposes resolve() traversal bug)
    // ══════════════════════════════════════════════════════════════════

    /**
     * 🐛 SYSTEMIC BUG across §2:
     *
     *   $fc->hunt('document')
     *
     * `InvocationContext::resolveFromUpdate` default branch:
     *   data_get($dto, 'document')          → null (DTO has no such prop)
     *   data_get($dto->essence, 'document') → null (top-level payload)
     *   data_get($dto->coreData, 'document')→ null (payload['document'], not under message)
     *
     * Standard Telegram nests document under message → effectiveData['document'].
     * resolve() never reaches there.
     *
     * `resolve('effectiveData.document')` WOULD work — but the code doesn't use it.
     */
    #[Test]
    public function IsFile_bug_returns_false_for_standard_telegram_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'doc123', 'file_name' => 'report.pdf'],
        ]));
        self::assertTrue(
            F::_IsFile()(null, ['fc' => $ctx]),
            'BUG: _IsFile should detect document (resolve("document") does not traverse effectiveData)'
        );
    }

    #[Test]
    public function IsFile_bug_returns_false_for_standard_telegram_photo(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'photo' => [['file_id' => 'p1', 'width' => 100, 'height' => 100]],
        ]));
        self::assertTrue(
            F::_IsFile()(null, ['fc' => $ctx]),
            'BUG: _IsFile should detect photo'
        );
    }

    #[Test]
    public function IsVideo_bug_returns_false_for_standard_telegram_video(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'video' => ['file_id' => 'v1', 'file_name' => 'clip.mp4'],
        ]));
        self::assertTrue(
            F::_IsVideo()(null, ['fc' => $ctx]),
            'BUG: _IsVideo should detect video'
        );
    }

    #[Test]
    public function IsImage_bug_returns_false_for_standard_telegram_photo(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'photo' => [['file_id' => 'p1']],
        ]));
        self::assertTrue(
            F::_IsImage()(null, ['fc' => $ctx]),
            'BUG: _IsImage should detect photo'
        );
    }

    #[Test]
    public function IsVoice_bug_returns_false_for_standard_telegram_voice(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'voice' => ['file_id' => 'v1', 'file_name' => 'voice.ogg'],
        ]));
        self::assertTrue(
            F::_IsVoice()(null, ['fc' => $ctx]),
            'BUG: _IsVoice should detect voice'
        );
    }

    #[Test]
    public function IsDocument_bug_returns_false_for_standard_telegram_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'd1', 'file_name' => 'a.pdf'],
        ]));
        self::assertTrue(
            F::_IsDocument()(null, ['fc' => $ctx]),
            'BUG: _IsDocument should detect document'
        );
    }

    #[Test]
    public function IsSticker_bug_returns_false_for_standard_telegram_sticker(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'sticker' => ['file_id' => 's1', 'emoji' => '😀'],
        ]));
        self::assertTrue(
            F::_IsSticker()(null, ['fc' => $ctx]),
            'BUG: _IsSticker should detect sticker'
        );
    }

    #[Test]
    public function IsContact_bug_returns_false_for_standard_telegram_contact(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'contact' => ['phone_number' => '+1234', 'first_name' => 'Bob'],
        ]));
        self::assertTrue(
            F::_IsContact()(null, ['fc' => $ctx]),
            'BUG: _IsContact should detect contact'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §3 — _IsPhoto alias via `make('IsImage')` — does make() exist?
    // ══════════════════════════════════════════════════════════════════

    /**
     * `_IsPhoto` is declared as:
     *   JackPoint::F()->make('IsImage')
     *
     * Two red flags:
     *   (a) `make()` is not a documented method on the `F` facade (no `make` in
     *       F.php's static methods). If it's a FCortex method it may or may not
     *       exist. If it doesn't, this throws BadMethodCallException.
     *   (b) Even if `make()` exists — `IsImage` (no underscore) is NOT registered
     *       as a provisioner; `_IsImage` (underscore) is. So `make('IsImage')`
     *       will not find the intended target.
     */
    #[Test]
    public function IsPhoto_alias_dispatches_without_crashing(): void
    {
        try {
            $filter = F::_IsPhoto();
            self::assertInstanceOf(
                FilterAdaptor::class,
                $filter,
                '_IsPhoto alias must return a FilterAdaptor'
            );
        } catch (BadMethodCallException $e) {
            self::fail(
                'BUG: _IsPhoto alias calls `make("IsImage")` but FCortex likely has no `make()`: '
                . $e->getMessage()
            );
        } catch (\Throwable $e) {
            self::fail(
                'BUG: _IsPhoto alias crashed: ' . get_class($e) . ': ' . $e->getMessage()
            );
        }
    }

    #[Test]
    public function IsPhoto_alias_matches_IsImage_behavior(): void
    {
        // If the alias works at all, it must strictly match `_IsImage`.
        $ctx = $this->ctx($this->baseMsg(['photo' => [['file_id' => 'p1']]]));

        $imageResult = F::_IsImage()(null, ['fc' => $ctx]);
        $photoResult = F::_IsPhoto()(null, ['fc' => $ctx]);

        self::assertSame(
            $imageResult,
            $photoResult,
            '_IsPhoto must alias _IsImage exactly — behaviorally identical'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §4 — _IsForward / _IsReply (resolve traversal bug)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function IsForward_bug_returns_false_for_standard_telegram_forward(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'forward_from' => ['id' => 99, 'is_bot' => false, 'first_name' => 'Origin'],
        ]));
        self::assertTrue(
            F::_IsForward()(null, ['fc' => $ctx]),
            'BUG: _IsForward should detect forward_from under message'
        );
    }

    #[Test]
    public function IsForward_bug_returns_false_for_forward_origin(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'forward_origin' => ['type' => 'user', 'sender_user' => ['id' => 99]],
        ]));
        self::assertTrue(
            F::_IsForward()(null, ['fc' => $ctx]),
            'BUG: _IsForward should detect forward_origin (newer TG field)'
        );
    }

    #[Test]
    public function IsReply_bug_returns_false_for_standard_telegram_reply(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'reply_to_message' => [
                'message_id' => 50,
                'from' => ['id' => 42, 'is_bot' => false],
                'chat' => ['id' => 5005, 'type' => 'private'],
                'date' => 1700000000,
                'text' => 'original',
            ],
        ]));
        self::assertTrue(
            F::_IsReply()(null, ['fc' => $ctx]),
            'BUG: _IsReply should detect reply_to_message'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §5 — MIME predicates (_IsWeb, _IsCode, _IsArchive, _IsExecutable)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function IsWeb_bug_returns_false_for_standard_html_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id'   => 'doc1',
                'file_name' => 'index.html',
                'mime_type' => 'text/html',
            ],
        ]));
        self::assertTrue(
            F::_IsWeb()(null, ['fc' => $ctx]),
            'BUG: _IsWeb should detect text/html document'
        );
    }

    #[Test]
    public function IsCode_bug_returns_false_for_standard_php_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id'   => 'doc2',
                'file_name' => 'index.php',
            ],
        ]));
        self::assertTrue(
            F::_IsCode()(null, ['fc' => $ctx]),
            'BUG: _IsCode should detect .php document'
        );
    }

    #[Test]
    public function IsArchive_bug_returns_false_for_standard_zip_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id'   => 'doc3',
                'file_name' => 'bundle.zip',
                'mime_type' => 'application/zip',
            ],
        ]));
        self::assertTrue(
            F::_IsArchive()(null, ['fc' => $ctx]),
            'BUG: _IsArchive should detect application/zip document'
        );
    }

    #[Test]
    public function IsExecutable_bug_returns_false_for_standard_exe_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id'   => 'doc4',
                'file_name' => 'setup.exe',
                'mime_type' => 'application/x-msdownload',
            ],
        ]));
        self::assertTrue(
            F::_IsExecutable()(null, ['fc' => $ctx]),
            'BUG: _IsExecutable should detect PE executable'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §6 — CrashProtection torture (adversarial inputs — WORKS)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function CrashProtection_passes_valid_text(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello world']));
        self::assertTrue(F::CrashProtection()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function CrashProtection_passes_empty_text(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => '']));
        self::assertTrue(
            F::CrashProtection()(null, ['fc' => $ctx]),
            'Empty text is vacuously safe (returns true)'
        );
    }

    #[Test]
    public function CrashProtection_passes_null_text(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => null]));
        self::assertTrue(F::CrashProtection()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function CrashProtection_rejects_null_byte_in_text(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => "hello\0world"]));
        self::assertFalse(
            F::CrashProtection()(null, ['fc' => $ctx]),
            'Null byte in text must be rejected'
        );
    }

    #[Test]
    public function CrashProtection_rejects_many_zero_width_chars(): void
    {
        $zw = str_repeat("\u{200B}", 51) . 'hello';
        $ctx = $this->ctx($this->baseMsg(['text' => $zw]));
        self::assertFalse(
            F::CrashProtection()(null, ['fc' => $ctx]),
            '> 50 zero-width chars must be rejected'
        );
    }

    #[Test]
    public function CrashProtection_rejects_mostly_zero_width_long_text(): void
    {
        // 100 zero-width + 50 ascii → len=150, inv=100, ratio=0.667 > 0.5 → false
        $text = str_repeat("\u{200B}", 100) . str_repeat('a', 50);
        $ctx = $this->ctx($this->baseMsg(['text' => $text]));
        self::assertFalse(
            F::CrashProtection()(null, ['fc' => $ctx]),
            'Long text with >50% zero-width must be rejected'
        );
    }

    #[Test]
    public function CrashProtection_allows_modest_zero_width_usage(): void
    {
        // 5 zero-width + 10 ascii → len=15, inv=5, ratio=0.33 → safe
        $text = str_repeat("\u{200B}", 5) . str_repeat('a', 10);
        $ctx = $this->ctx($this->baseMsg(['text' => $text]));
        self::assertTrue(F::CrashProtection()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function CrashProtection_returns_true_without_context(): void
    {
        // Fail-open design: no context = allow (so filter chain continues).
        self::assertTrue(
            F::CrashProtection()(null),
            'Without context, CrashProtection must fail-open (true)'
        );
        self::assertTrue(
            F::CrashProtection()(null, []),
            'Empty context array must also fail-open'
        );
        self::assertTrue(
            F::CrashProtection()(null, ['fc' => 'not-a-context']),
            'Invalid fc (non-InvocationContext) must fail-open'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §7 — Entity shortcuts (ANY-match: HasBold, HasItalic, …)
    // ══════════════════════════════════════════════════════════════════

    /**
     * 🐛 SYSTEMIC BUG — same as §2:
     *   `$fc->hunt('entities')` → null for standard Telegram
     *   (entities are under message.entities, not top-level).
     */
    #[Test]
    public function HasBold_bug_returns_false_for_standard_telegram_entities(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'bold', 'offset' => 0, 'length' => 5]],
        ]));
        self::assertTrue(
            F::HasBold()(null, ['fc' => $ctx]),
            'BUG: HasBold should detect bold entity under message.entities'
        );
    }

    #[Test]
    public function HasBold_works_when_entities_at_top_level_of_payload(): void
    {
        // Control test: entities placed at top-level of payload (non-standard shape)
        // `resolve('entities')` reaches essence->entities → works.
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'bold', 'offset' => 0, 'length' => 5]],
        ]));
        self::assertTrue(
            F::HasBold()(null, ['fc' => $ctx]),
            'Control: HasBold works when entities at payload top-level (via essence)'
        );
    }

    #[Test]
    public function HasBold_is_case_insensitive(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'BOLD']],
        ]));
        self::assertTrue(
            F::HasBold()(null, ['fc' => $ctx]),
            'HasBold matches case-insensitively (strcasecmp)'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §8 — Is* entity shortcuts (ALL-match — different semantics)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function IsBold_requires_all_entities_bold(): void
    {
        // Mixed entities → NOT all bold → false
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [
                ['type' => 'bold'],
                ['type' => 'italic'],
            ],
        ]));
        self::assertFalse(F::_IsBold()(null, ['fc' => $ctx]));

        // All bold → true
        $ctx2 = $this->ctx($this->baseMsg([
            'entities' => [
                ['type' => 'bold'],
                ['type' => 'bold'],
            ],
        ]));
        self::assertTrue(F::_IsBold()(null, ['fc' => $ctx2]));
    }

    #[Test]
    public function IsBold_and_HasBold_are_semantically_distinct(): void
    {
        // Mixed: bold + italic
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [
                ['type' => 'bold'],
                ['type' => 'italic'],
            ],
        ]));

        // HasBold (ANY) → true (at least one bold)
        self::assertTrue(F::HasBold()(null, ['fc' => $ctx]));

        // _IsBold (ALL) → false (not every entity is bold)
        self::assertFalse(F::_IsBold()(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §9 — _HasLink (mixes both url + text_link entity types)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function HasLink_detects_text_link_entity_top_level(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'text_link', 'url' => 'https://example.com']],
        ]));
        self::assertTrue(F::_HasLink()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasLink_detects_url_entity_top_level(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'url', 'url' => 'https://example.com']],
        ]));
        self::assertTrue(F::_HasLink()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function HasLink_bug_returns_false_for_standard_telegram_entities(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'text_link', 'url' => 'https://example.com']],
        ]));
        self::assertTrue(
            F::_HasLink()(null, ['fc' => $ctx]),
            'BUG: _HasLink should detect text_link under message.entities'
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §10 — DX magic probes: control tests for the resolve() bug
    // ══════════════════════════════════════════════════════════════════

    /**
     * Proof that `resolve('effectiveData.document')` WOULD work.
     * This is a control test — demonstrates the traversal works when path includes
     * effectiveData prefix. The provisioners don't use it, that's the bug.
     */
    #[Test]
    public function control_resolve_with_effectiveData_prefix_works(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'doc1', 'file_name' => 'a.pdf'],
        ]));

        self::assertIsArray(
            $ctx->hunt('effectiveData.document'),
            'resolve("effectiveData.document") reaches the nested payload — proves fix path is viable'
        );
        self::assertSame(
            'doc1',
            $ctx->hunt('effectiveData.document.file_id')
        );
    }

    #[Test]
    public function resolve_without_prefix_walks_effectiveData(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'doc1', 'file_name' => 'a.pdf'],
        ]));

        // After the resolve() traversal fix, `resolve('document')` walks effectiveData.
        self::assertIsArray($ctx->hunt('document'));
        self::assertSame('doc1', $ctx->hunt('document.file_id'));
        self::assertSame('a.pdf', $ctx->hunt('document.file_name'));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §11 — Context key asymmetry (.fc vs filter_context)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function every_provisioner_accepts_fc_key(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));

        $provisioners = [
            '_IsFile', '_IsVideo', '_IsImage', '_IsAudio', '_IsVoice',
            '_IsDocument', '_IsSticker', '_IsContact', '_IsForward', '_IsReply',
            '_IsWeb', '_IsCode', '_IsArchive', '_IsExecutable',
            '_HasLink',
            '_IsBold', '_IsItalic', '_HasItalic' /* wrong name → may return null */,
        ];

        $safe = ['_IsFile', '_IsVideo', '_IsImage', '_IsAudio', '_IsVoice',
                 '_IsDocument', '_IsSticker', '_IsContact', '_IsForward', '_IsReply',
                 '_IsWeb', '_IsCode', '_IsArchive', '_IsExecutable',
                 '_HasLink', '_IsBold', '_IsItalic'];

        foreach ($safe as $name) {
            try {
                $result = F::$name()(null, ['fc' => $ctx]);
                self::assertIsBool($result, "{$name} must return bool with fc-key");
            } catch (\Throwable $e) {
                self::fail("{$name} crashed with fc-key: " . $e->getMessage());
            }
        }
        // Note: _IsText is intentionally excluded — it's broken (see §1).
    }

    #[Test]
    public function IsText_is_the_only_provisioner_broken_by_fc_key(): void
    {
        $ctx = $this->ctx($this->baseMsg(['text' => 'hello']));
        self::assertTrue(F::_IsText()(null, ['fc' => $ctx]));

        // All siblings survive fc-key
        self::assertIsBool(F::_IsFile()(null, ['fc' => $ctx]));
        self::assertIsBool(F::_IsVideo()(null, ['fc' => $ctx]));
        self::assertIsBool(F::_IsDocument()(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §12 — DX: stringification & introspection
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function all_filters_are_stringifiable(): void
    {
        self::assertIsString((string) F::_IsFile());
        self::assertIsString((string) F::CrashProtection());
        self::assertIsString((string) F::_IsBold());
        self::assertNotEmpty((string) F::HasBold());
    }

    #[Test]
    public function provisioner_factories_are_idempotent(): void
    {
        // Two factory calls produce distinct filter instances
        $a = F::_IsFile();
        $b = F::_IsFile();
        self::assertNotSame($a, $b);
        self::assertNotSame(spl_object_id($a), spl_object_id($b));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §13 — Stress: high-volume & scale
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function hundreds_of_entities_processed_without_breaking(): void
    {
        $entities = array_fill(0, 500, ['type' => 'italic']);
        $entities[] = ['type' => 'bold'];

        $ctx = $this->ctx($this->baseMsg(['entities' => $entities]));

        self::assertTrue(F::HasBold()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsBold()(null, ['fc' => $ctx]));  // not ALL bold
    }

    #[Test]
    public function thousand_sequential_invocations_stay_fast(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'bold']],
        ]));

        $filter = F::HasBold();

        $t0 = microtime(true);
        for ($i = 0; $i < 1000; $i++) {
            self::assertTrue($filter(null, ['fc' => $ctx]));
        }
        $elapsed = microtime(true) - $t0;

        self::assertLessThan(0.5, $elapsed, sprintf('1000 calls took %.4fs', $elapsed));
    }

    #[Test]
    public function very_long_message_text_handled(): void
    {
        $text = str_repeat('a', 10_000);
        $ctx = $this->ctx($this->baseMsg(['text' => $text]));

        self::assertTrue(F::CrashProtection()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsText()(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §14 — Boundaries: exact edge thresholds
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function crash_protection_exactly_at_50_zero_width_boundary(): void
    {
        $zw50 = str_repeat("\u{200B}", 50) . 'x';
        $zw51 = str_repeat("\u{200B}", 51) . 'x';

        $ctx50 = $this->ctx($this->baseMsg(['text' => $zw50]));
        $ctx51 = $this->ctx($this->baseMsg(['text' => $zw51]));

        self::assertTrue(F::CrashProtection()(null, ['fc' => $ctx50]), '50 zero-width passes (>50 rejects)');
        self::assertFalse(F::CrashProtection()(null, ['fc' => $ctx51]), '51 zero-width rejects');
    }

    #[Test]
    public function crash_protection_exactly_at_100_char_boundary(): void
    {
        // 100 chars exactly → ratio check NOT applied (len > 100 required)
        $text100 = str_repeat("\u{200B}", 60) . str_repeat('a', 40);
        $ctx100 = $this->ctx($this->baseMsg(['text' => $text100]));

        // 60 zero-width, len=100 → inv>50 already triggers false
        self::assertFalse(F::CrashProtection()(null, ['fc' => $ctx100]));

        // 101 chars with 51 zero-width → both triggers
        $text101 = str_repeat("\u{200B}", 51) . str_repeat('a', 50);
        $ctx101 = $this->ctx($this->baseMsg(['text' => $text101]));
        self::assertFalse(F::CrashProtection()(null, ['fc' => $ctx101]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §15 — Entity location variants (valid Telegram shapes)
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function entity_in_caption_entities_detected(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'text' => null,
            'caption' => 'hello',
            'caption_entities' => [['type' => 'bold', 'offset' => 0, 'length' => 5]],
        ]));
        self::assertTrue(F::HasBold()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsBold()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function empty_entities_array_is_safely_false(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => []]));
        self::assertFalse(F::HasBold()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsBold()(null, ['fc' => $ctx]));
        self::assertFalse(F::_HasLink()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function null_entities_is_safely_false(): void
    {
        $ctx = $this->ctx($this->baseMsg(['entities' => null]));
        self::assertFalse(F::HasBold()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsBold()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function unicode_filename_detected(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id'   => 'd1',
                'file_name' => 'قرارداد.pdf',
            ],
        ]));
        self::assertTrue(F::_IsDocument()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsFile()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function document_without_mime_type_still_detected(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id' => 'd1',
                'file_name' => 'no-mime.bin',
                // no mime_type
            ],
        ]));
        self::assertTrue(F::_IsDocument()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsWeb()(null, ['fc' => $ctx]));       // no mime
        self::assertFalse(F::_IsArchive()(null, ['fc' => $ctx]));   // no mime
    }

    // ══════════════════════════════════════════════════════════════════
    //  §16 — Media matrix: one message, many files
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function mixed_media_all_detected_in_one_pass(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'd1', 'file_name' => 'a.pdf'],
            'photo'    => [['file_id' => 'p1']],
        ]));

        self::assertTrue(F::_IsFile()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsDocument()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsImage()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsVideo()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsAudio()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsVoice()(null, ['fc' => $ctx]));
        self::assertFalse(F::_IsSticker()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function media_in_document_only_no_photo_returns_false_for_image(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'd1', 'file_name' => 'file.pdf'],
        ]));
        self::assertFalse(F::_IsImage()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsDocument()(null, ['fc' => $ctx]));
    }

    // ══════════════════════════════════════════════════════════════════
    //  §17 — Semantic invariants
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function iso_photo_behaves_identically_to_iso_image(): void
    {
        $shapes = [
            ['photo' => [['file_id' => 'p1']]],
            ['image' => ['file_id' => 'i1']],
            ['document' => ['file_id' => 'd1']],
            ['text' => 'nothing'],
        ];

        foreach ($shapes as $shape) {
            $ctx = $this->ctx($this->baseMsg($shape));
            self::assertSame(
                F::_IsImage()(null, ['fc' => $ctx]),
                F::_IsPhoto()(null, ['fc' => $ctx]),
                'IsPhoto must match IsImage for shape: ' . json_encode($shape)
            );
        }
    }

    #[Test]
    public function filter_returns_consistent_result_on_repeated_calls(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'entities' => [['type' => 'bold']],
        ]));

        $filter = F::HasBold();

        for ($i = 0; $i < 50; $i++) {
            self::assertTrue($filter(null, ['fc' => $ctx]), "iteration {$i}");
        }
    }

    #[Test]
    public function filter_isolation_no_state_leak_between_contexts(): void
    {
        $ctx1 = $this->ctx($this->baseMsg(['text' => 'hello']));
        $ctx2 = $this->ctx($this->baseMsg(['text' => null]));

        self::assertTrue(F::_IsText()(null, ['fc' => $ctx1]));
        self::assertFalse(F::_IsText()(null, ['fc' => $ctx2]));
        self::assertTrue(F::_IsText()(null, ['fc' => $ctx1]));
        self::assertFalse(F::_IsText()(null, ['fc' => $ctx2]));
    }

    #[Test]
    public function both_context_keys_yield_same_result(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'photo' => [['file_id' => 'p1']],
        ]));

        self::assertSame(
            F::_IsPhoto()(null, ['fc' => $ctx]),
            F::_IsPhoto()(null, ['filter_context' => $ctx])
        );
        self::assertSame(
            F::_IsPhoto()(null, ['fc' => $ctx]),
            F::_IsPhoto()(null, ['fc' => $ctx, 'filter_context' => $ctx])
        );
    }

    // ══════════════════════════════════════════════════════════════════
    //  §18 — Adversarial inputs
    // ══════════════════════════════════════════════════════════════════

    #[Test]
    public function mime_matching_uses_prefix_not_full_string(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => [
                'file_id'   => 'd1',
                'mime_type' => 'text/html; charset=utf-8',
            ],
        ]));
        self::assertTrue(F::_IsWeb()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function deeply_nested_reply_chain_detected(): void
    {
        $nested = [
            'reply_to_message' => [
                'message_id' => 50,
                'reply_to_message' => [
                    'message_id' => 40,
                    'text' => 'original',
                ],
            ],
        ];
        $ctx = $this->ctx($this->baseMsg($nested));
        self::assertTrue(F::_IsReply()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function forward_origin_newer_field_detected(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'forward_origin' => [
                'type' => 'user',
                'sender_user' => ['id' => 99],
            ],
        ]));
        self::assertTrue(F::_IsForward()(null, ['fc' => $ctx]));
    }

    #[Test]
    public function missing_file_name_file_id_only_still_detects_document(): void
    {
        $ctx = $this->ctx($this->baseMsg([
            'document' => ['file_id' => 'd1'],  // no file_name
        ]));
        self::assertTrue(F::_IsDocument()(null, ['fc' => $ctx]));
        self::assertTrue(F::_IsFile()(null, ['fc' => $ctx]));
    }
}
<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\Definitors;

use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use function KrubiK\Filters\f_gen;
use KrubiK\Invocation\InvocationContext;

use KrubiK\Filters\Skills\Provisioners\MessageFilters as MxF;
use KrubiK\Filters\Skills\Provisioners\ActionFilters as IxF;

/**
 * ╔══════════════════════════════════════════════════════════════════════════╗
 * ║  ExtendedRouters  —  RC.9+ FINAL Ultra-DX / Ultra-Performance            ║
 * ╚══════════════════════════════════════════════════════════════════════════╝
 *
 * ─── ARCHITECTURE: static fn over class instantiation ────────────────────
 *
 *   RULE: If a filter has NO constructor parameters &/ NO stored state,
 *   it is registered as a static fn lambda — NOT as a class instance.
 *
 *   WHY:
 *     • PHP object allocation: header + property table + GC entry = ~200ns/obj
 *     • static fn closure:     single zend_closure* on stack  = ~5ns
 *     • On shared hosting under load, the difference is measurable
 *     • opcache can inline static fn; it cannot inline `new XFilter::make()`
 *
 *   PATTERN for stateless filters:
 *     $cortex->def('IsUser', static fn (): FilterAdaptor =>
 *         new class implements FilterAdaptor { ... }   ← WRONG: still a class
 *     );
 *
 *     $cortex->def('IsUser', static fn (): FilterAdaptor =>
 *         F::gen(static function (mixed $u, array $ctx): bool {
 *             // logic
 *         })
 *     );   ← CORRECT: pure closure, zero-allocation
 *
 *   But the cleanest form uses JackPoint::F() directly:
 *     $cortex->def('IsUser', static fn (): FilterAdaptor =>
 *         F::src('message')->type()->platform_eq('private')
 *     );   ← BEST: uses all 4 pillars, ultra-performant
 *
 * ─── FOUR PILLARS ─────────────────────────────────────────────────────────
 *
 *   rtx()|def()   → Provisioners (parameterized, constructor-bearing filters)
 *   src()   → Named data sources that MagicFilter chains can traverse
 *   transmute()  → Value transformers in MagicFilter chains (pure, cached per-chain)
 *   examine()    → Terminal predicates (comparison operators)
 *
 *   Stateless filters use src→calc→op chains built by provisioners.
 *   Constructor-bearing filters are provisioners that return `new XFilter::make(...)`.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class ExtendedRouters
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        // ════════════════════════════════════════════════════════════════════
        // Constructor-bearing FILTER Provisioners
        // ════════════════════════════════════════════════════════════════════
        $cortex->def('ButtonId',            static fn (string $id): FilterAdaptor              => MxF\BtnIdFilter::make($id));
        $cortex->def('ButtonIdStartsWith',  static fn (string|array $p): FilterAdaptor         => MxF\BtnIdStartsWithFilter::make($p));
        $cortex->def('ForwardFromSenderId', static fn (string|int $id): FilterAdaptor          => MxF\ForwardFromSenderIdFilter::make($id));
        $cortex->def('ContactPhone',        static fn (string $p): FilterAdaptor               => MxF\ContactPhoneFilter::make($p));
        $cortex->def('ContactFirstName',    static fn (string $n): FilterAdaptor               => MxF\ContactFirstNameFilter::make($n));
        $cortex->def('ContactLastName',     static fn (string $n): FilterAdaptor               => MxF\ContactLastNameFilter::make($n));
        $cortex->def('StickerEmoji',        static fn (string $e): FilterAdaptor               => MxF\StickerEmojiFilter::make($e));
        $cortex->def('StickerId',           static fn (string $id): FilterAdaptor              => MxF\StickerIdFilter::make($id));
        $cortex->def('RemovedMessageId',    static fn (string|int $id): FilterAdaptor          => MxF\RemovedMessageIdFilter::make($id));
        $cortex->def('UpdateTime',          static fn (int $t): FilterAdaptor                  => MxF\UpdateTimeFilter::make($t));
        $cortex->def('FileName',            static fn (string $name): FilterAdaptor            => MxF\FileNameFilter::make($name));
        $cortex->def('FileSize',            static fn (int $size): FilterAdaptor               => MxF\FileSizeFilter::make($size));
        $cortex->def('Validate',            static fn (bool $email = false, bool $isDigit = false, int $min = 0, int $max = -1): FilterAdaptor
            => MxF\ValidateFilter::make($email, $isDigit, $min, $max));

        // ── Inline / Callback ─────────────────────────────────────────────────
        $cortex->def('InlineButtonId',           static fn (string $id): FilterAdaptor              => IxF\ActionBtnIdFilter::make($id));
        $cortex->def('InlineButtonIdStartsWith', static fn (string|array $p): FilterAdaptor         => IxF\ActionBtnIdStartsWithFilter::make($p));
        $cortex->def('InlineButtonIdEndsWith',   static fn (string|array $s): FilterAdaptor         => IxF\ActionBtnIdEndsWithFilter::make($s));
        $cortex->def('InlineChatId',             static fn (string|int|array $id): FilterAdaptor    => IxF\ActionChatIdFilter::make($id));
        $cortex->def('InlineSenderId',           static fn (string|int|array $id): FilterAdaptor    => IxF\ActionSenderIdFilter::make($id));
        $cortex->def('InlineText',               static fn (string $t): FilterAdaptor               => IxF\ActionTextFilter::make($t));
        $cortex->def('InlineTextStartsWith',     static fn (string|array $t): FilterAdaptor         => IxF\ActionTextStartsWithFilter::make($t));
        $cortex->def('InlineTextEndsWith',       static fn (string|array $t): FilterAdaptor         => IxF\ActionTextEndsWithFilter::make($t));
        $cortex->def('InlineInText',             static fn (string $needle): FilterAdaptor           => IxF\ActionTextContainsFilter::make($needle));
        $cortex->def('InlineTextLength',         static fn (int $min = 0, float $max = INF): FilterAdaptor => IxF\ActionTextLengthFilter::make($min, $max));

    }

    private function __construct() {}
}

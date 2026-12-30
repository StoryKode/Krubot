<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\Definitors;

use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Skills\Provisioners\RoutingFilters\{
    OnCommandFilter, OnCommandExFilter,
    OnRegExFilter,
    OnTextFilter,
    RestrictToFilter,
    SignalMatchFilter
};

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  CoreRouters  —  RC.9+ Upgrade                                    ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * RC.9 change: OnText / OnCommand / OnRegEx are no longer registered as
 * standalone "Builtin" attributes that bypass JackPoint::F(). They are now
 * registered HERE as named provisioners — just like every extended router.
 * 
 * +++ text.go — exact-text, regex and command routing.
 *
 * Why this matters (request #3 / #9):
 *   • F::OnCommand('start')  ←→  F->oncommand('start')  — both case-insensitive
 *   • All routing goes through FBrain — one path, one cache
 *   • TitanTurbine::adaptOnCommand() etc. already call F::OnCommand()
 *     so they automatically benefit from this
 *   • Zero change to caller code; the DX improvement is internal
 *
 * Case-insensitivity (request #9): FBrain::uplinkProvisioner()
 * already lowercases the key with strtolower(), so F::OnCommand and F->oncommand
 * and F::oNcOmMaND all resolve to the same factory. No extra work needed here.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class CoreRouters
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        // ── Command filter (Builtin class, routed through JackPoint) ────────
        // F::OnCommand('start')  OR  F->OnCommand('start')
        // Aliases: command / cmd (case-insensitive thanks to registry lowercasing)
        $cortex->def('OnCommand', static fn (
            string|array $cmd,
            string|array $prefix = ['/'],
            bool $ignoreCase = false,
        ): FilterAdaptor => OnCommandFilter::make($cmd, $prefix, $ignoreCase));

        $cortex->def('cmd', static fn (
            string|array $cmd,
            string|array $prefix = ['/'],
            bool $ignoreCase = false,
        ): FilterAdaptor => OnCommandFilter::make($cmd, $prefix, $ignoreCase));

        $cortex->def('CommandEx', static fn (
            string|array $cmd,
            string|array $prefix = ['/'],
            bool $caseSensitive = false,
            bool $allowNoPrefix = false,
        ): FilterAdaptor => OnCommandExFilter::make($cmd, $prefix, $caseSensitive, $allowNoPrefix));

        $cortex->def('cmdx', static fn (
            string|array $cmd,
            string|array $prefix = ['/'],
            bool $caseSensitive = false,
            bool $allowNoPrefix = false,
        ): FilterAdaptor => OnCommandExFilter::make($cmd, $prefix, $caseSensitive, $allowNoPrefix));

        $cortex->def('_CommandMatches', static function (
            array|string $cmd,
            array $prefixes = ['/'],
            bool $caseInsensitive = false,
            bool $allowNoPrefix = false,
        ): FilterAdaptor {
            return F::text()->CommandMatches(
                (array) $cmd,
                $prefixes,
                $caseInsensitive,
                $allowNoPrefix,
            );
        });

        // ── Text filter ───────────────────────────────────────────────────
        // F::OnText('hello')  OR  F->OnText('hello')
        $cortex->def('OnText', static fn (
            string|array $text,
            bool $ignoreCase = false,
        ): FilterAdaptor => OnTextFilter::make($text, $ignoreCase));

        // ── Regex filter ──────────────────────────────────────────────────
        // F::OnRegEx('/^start$/i')  OR  F->OnRegEx(...)
        $cortex->def('OnRegEx', static fn (string|array $pattern): FilterAdaptor => OnRegExFilter::make($pattern));

        $cortex->def('OnRegExp', static fn (string|array $pattern): FilterAdaptor => OnRegExFilter::make($pattern));

        // ── Platform restrict ─────────────────────────────────────────────
        $cortex->def('RestrictTo', static fn (mixed $platforms): FilterAdaptor => RestrictToFilter::make($platforms));
        
        // ── Signal ───────────────────────────────────────────────────────────
        $cortex->def('OnSignal', static fn (string|array $signals): FilterAdaptor => SignalMatchFilter::make($signals));

        return;

        // ══════════════════════════════════════════════════════════════
        // ROUTES — named Filter provisioners
        // *   OnTextRegex($pattern)
        // *   OnCommandEx($commands, $prefixes, $caseSensitive, $allowNoPrefix)
        // *   OnButton($buttonId, $regex)
        // ══════════════════════════════════════════════════════════════

        /**
         * OnTextRegex($pattern)
         *
         * Matches when message text matches $pattern.
         * On match: injects ['match' => $matchGroups] into handler params.
         *
         *   F::OnTextRegex('/^\/start (.+)/')
         *   // handler receives $match = ['', 'argument']
         *
         * Extends the existing OnRegEx route with named group injection.
         * Port of: text(regex=True) filter (rb_filters)
       */
        $cortex->def('OnTextRegex', static function (string $pattern): FilterAdaptor {
            return new OnTextRegExFilter($pattern);
        });

        /**
         * OnCommandEx($commands, $prefixes, $caseSensitive, $allowNoPrefix)
         *
         * Extended command filter: multi-command, multi-prefix, args injection.
         *
         *   F::OnCommandEx(['start', 'begin'])
         *   F::OnCommandEx('help', ['/', '!', '.'])
         *   F::OnCommandEx('test', allowNoPrefix: true)
         *   // handler receives $command_args = 'the rest after command'
         *
         * Port of: commands filter (rb_filters)
        */
        $cortex->def('OnCommandEx', static function (
            string|array $commands,
            array $prefixes = ['/'],
            bool $caseSensitive = false,
            bool $allowNoPrefix = false,
        ): FilterAdaptor {
            return new OnCommandExFilter($commands, $prefixes, $caseSensitive, $allowNoPrefix);
        });

        /**
         * OnButton($buttonId, $regex = false)
         *
         * Matches when an inline button with the given button_id is pressed.
         * On match: injects ['button_match' => $matches] for regex mode.
         *
         *   F::OnButton('action_delete')
         *   F::OnButton('/^page_\d+$/', regex: true)
         *
         * Port of: button filter (rb_filters)
        */
        $cortex->def('OnButton', static function (
            string $buttonId,
            bool $regex = false,
        ): FilterAdaptor {
            return new ButtonFilter($buttonId, $regex);
        });

        return;
            
        // ── Text & pattern ──────────────────────────────────────────────────
        $cortex->def('Text',        static fn (string|array $p, bool $ic = false): FilterAdaptor => MxF\TextFilter::make($p, $ic));
        $cortex->def('Regex',       static fn (string $p, int $flags = 0): FilterAdaptor => MxF\RegexFilter::make($p, $flags));

        // ── Command ─────────────────────────────────────────────────────────
        $cortex->def('Command',     static fn (string|array $cmd, bool $ic = false): FilterAdaptor => MxF\CommandFilter::make($cmd, $ic));
        $cortex->def('Commands',    static fn (string|array $cmd, bool $ic = false): FilterAdaptor => MxF\CommandFilter::make($cmd, $ic));


    }

    private function __construct() {}
}

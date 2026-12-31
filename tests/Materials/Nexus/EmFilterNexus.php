<?php
declare(strict_types=1);

namespace Krubot\Tests\Materials\Nexus;

use KrubiK\Attributes\{
    OnCommand, EmFilter
};
use KrubiK\Krubot;
use KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};

use KrubiK\Helpers\JackPoint; // Import "JackPoint" - The Tactical EventHook System

/**
 * All PHP 8.2-compatible #[EmFilter] forms.
 */
final class EmFilterNexus
{
    public function hooks(): void
    {

        $resolver = \KrubiK\Invocation\ActionArmory::makeDotResolver($this);
        // makeDotResolver یک Closure برمی‌گرداند که (string): FilterAdaptor است
        JackPoint::F()->def('IsAdmin', $resolver('.isAdmin'));
        JackPoint::F()->def('IsOwner', $resolver('.isOwner'));

    }

    /** #[EmFilter('IsAdmin')] — named factory */
    #[OnCommand('em_gate')]
    #[EmFilter('IsAdmin')]
    public function emGate(Krubot $bot): bool
    {
        $bot->reply('em_gate ok')->send();
        return true;
    }

    /** #[EmFilter('.isAdmin')] — dot method */
    #[OnCommand('em_dot')]
    #[EmFilter('.isAdmin')]
    public function emDot(Krubot $bot): bool
    {
        $bot->reply('em_dot ok')->send();
        return true;
    }

    /** #[EmFilter('.isOwner', 'IsAdmin')] — mixed AND */
    #[OnCommand('em_mixed')]
    #[EmFilter('.isOwner', 'IsAdmin')]
    public function emMixed(Krubot $bot): bool
    {
        $bot->reply('em_mixed ok')->send();
        return true;
    }

    /** Two #[EmFilter] attributes → AND */
    #[OnCommand('em_repeat')]
    #[EmFilter('IsAdmin')]
    #[EmFilter('.isOwner')]
    public function emRepeat(Krubot $bot): bool
    {
        $bot->reply('em_repeat ok')->send();
        return true;
    }

    /** AND-in-attribute (explicit & policy) — for reject-partial test */
    #[OnCommand('em_mixed_and')]
    #[EmFilter('&', '.isOwner', 'IsAdmin')]
    public function emMixedAnd(Krubot $bot): bool
    {
        $bot->reply('em_mixed_and ok')->send();
        return true;
    }

    /** AND-between via two named factories (both router-path) */
    #[OnCommand('em_repeat_and')]
    #[EmFilter('IsAdmin')]
    #[EmFilter('IsOwner')]
    public function emRepeatAnd(Krubot $bot): bool
    {
        $bot->reply('em_repeat_and ok')->send();
        return true;
    }

    // ─── Dot-prefix targets ──────────────────────────────────────

    private function isAdmin(): FilterAdaptor
    {
        return F::roleGate('admin|is_admin');
    }

    private function isOwner(): FilterAdaptor
    {
        return F::roleGate('owner')->or(Filter::alwaysFail());
    }
}

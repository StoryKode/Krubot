<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\PRules;

use KrubiK\Filters\Base\{Filter, FilterAdaptor};
use KrubiK\Filters\F;
use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\Skills\SkillTools;
use KrubiK\Invocation\InvocationContext;

use function KrubiK\Filters\{
    f_gen, f_and, f_or, f_not, normalize_filter, normalize_filter_inputs
};

/** chat.go — chat identity, update type, callback and message-shape rules.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class ChatRules
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        // These were IsUserFilter, IsGroupFilter, … in RC.9.
        // Now they are pure static fn closures registered on the registry.
        // The closure IS the filter — invoked directly by MagicFilter resolve().
        // One closure object per boot-time (shared across all call-sites).
        
        $cortex->examine('IsPrivateChat', static fn (string $chat_type): bool => \strtolower($chat_type) === 'private');
        $cortex->examine('IsGroupChat', static fn (string $chat_type): bool => \strtolower($chat_type) === 'group');
        $cortex->examine('IsSupergroupChat', static fn (string $chat_type): bool => \strtolower($chat_type) === 'supergroup');
        $cortex->examine('IsChannelChat', static fn (string $chat_type): bool => \strtolower($chat_type) === 'channel');

        $cortex->def('_PrivateChat', static fn (): FilterAdaptor => F::chatType()->IsPrivateChat());
        $cortex->def('_GroupChat', static fn (): FilterAdaptor => F::chatType()->IsGroupChat());
        $cortex->def('_SupergroupChat', static fn (): FilterAdaptor => F::chatType()->IsSupergroupChat());
        $cortex->def('_ChannelChat', static fn (): FilterAdaptor => F::chatType()->IsChannelChat());

        // $cortex->def('_UserSender', static fn (): FilterAdaptor => F::messageSenderType()->Equals('User'));
        $cortex->def('_UserSender', static fn (): FilterAdaptor =>
            F::gen(static function (mixed $update, array $context): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                $sender = F::sender()->resolve($fc);
                if (is_array($sender) && array_key_exists('is_bot', $sender)) {
                    return $sender['is_bot'] === false;
                }
                $st = F::messageSenderType()->resolve($fc);
                return is_string($st) && strcasecmp($st, 'User') === 0;
            })
        );
        $cortex->def('_BotSender', static fn (): FilterAdaptor => F::messageSenderType()->Equals('Bot'));

        $cortex->def('_IsUser', static fn (): FilterAdaptor =>
            f_gen(
                '&',
                '_PrivateChat',
                '_UserSender'
            )
        );

        // UserSender / _PrivateChat + user chat
        $cortex->def('_IsUserEx',    static fn (): FilterAdaptor =>
            f_gen('&',
                '_PrivateChat',
                static function (mixed $update, array $context): bool {
                    $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                    if (!$fc instanceof InvocationContext) { return false; }
                    foreach (['sender_type', 'chat.type', 'message.chat.type'] as $p) {
                        try {
                            $v = $fc->hunt($p);
                            if (is_string($v) && (strcasecmp($v, 'private') === 0 || strcasecmp($v, 'User') === 0)) { return true; }
                        } catch (\Throwable) {}
                    }
                    return false;
                }
            )
        );
        // $cortex->def('_IsPrivate', static fn (): FilterAdaptor => JackPoint::F()->make('_IsUser')); // alias
        
        // ChatID is a core source (chatId); the PascalCase factory is therefore
        // exposed as ChatIDIn to respect FBrain's case-insensitive namespace.
        $cortex->def('ChatIDAmong', static fn (mixed ...$ids): FilterAdaptor =>
            F::chatId()->InSet(SkillTools::flatten($ids))
        );
        $cortex->def('ChatTypeAmong', static fn (mixed ...$types): FilterAdaptor =>
            F::chatType()->InSet(SkillTools::flatten($types))
        );
        $cortex->def('ChatTypeIs', static fn (string $chatType): FilterAdaptor =>
            F::chatType()->Equals($chatType)
        );

        $cortex->def('SenderIdAmong', static fn (mixed ...$ids): FilterAdaptor =>
            F::senderId()->InSet(SkillTools::flatten($ids))
        );

        /*$cortex->def('SenderTypeAmong', static fn (mixed ...$types): FilterAdaptor =>
            F::messageSenderType()->InSet(SkillTools::flatten($types))
        );*/

        // _HasUsername
        $cortex->def('_ChatHasUsername', static fn (): FilterAdaptor => F::or(
            F::userName()->IsNotEmpty(),       // from.username
            F::chatUsername()->IsNotEmpty(),   // external_data.chat_username
            F::gen(
                static function (mixed $update, array $context): bool {
                    $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                    if (!$fc instanceof InvocationContext) { return false; }
                    foreach (['username', 'from.username', 'message.from.username'] as $p) {
                        try { $v = $fc->hunt($p); if (is_string($v) && $v !== '') { return true; } } catch (\Throwable) {}
                    }
                    return false;
                }
            )
        ));

        $cortex->def('_ChatTitleMatchesRegex', static fn (string $pattern): FilterAdaptor => f_and(
            F::externalData()->HasValue(),
            F::chatTitle()->IsString(),
            F::chatTitle()->MatchesRegex($pattern),
        ));      
        $cortex->def('_ChatTitleContains', static fn (string $keyword): FilterAdaptor => f_and(
            F::externalData()->HasValue(),
            F::chatTitle()->Contains($keyword, false),
        ));

        // ════════════════════════════════════════════════════════════════════
        // ── Type predicates FILTER PROVISIONERS — STATIC FN (zero class allocation) ──
        // ════════════════════════════════════════════════════════════════════

        // IsGroup — group or supergroup
        $cortex->def('_IsGroup', static fn (): FilterAdaptor => F::or(
            F::_GroupChat(),
            F::_SupergroupChat(),
        ));
        
        // IsChannel
        $cortex->def('_IsChannel', static fn (): FilterAdaptor =>
            F::_ChannelChat()
        );
        
    }

    private function __construct() {}
}

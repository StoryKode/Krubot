<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\PRules;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\{Filter, FilterAdaptor};
use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\Skills\SkillTools;
use KrubiK\Invocation\InvocationContext;

use KrubiK\Filters\Skills\Provisioners\RMagic as RMagicRules;

/** advanced.go — polls, geography, metadata, reply/forward provenance and edits.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class AdvancedRules
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        $cortex->def('_UpdateTypeIs', static fn (string $type): FilterAdaptor =>
            F::updateType()->Equals($type)
        );
        $cortex->def('_UpdateTypeAmong', static fn (mixed ...$types): FilterAdaptor =>
            F::updateType()->InSet(SkillTools::flatten($types))
        );

        $cortex->def('_EventDataHas', static function (array|string $eventTypes = []): FilterAdaptor {
            $base = F::updateType()->Equals('EventData');
            $types = (array) $eventTypes;
            return $types === [] ? $base : F::and(
                $base,
                F::externalData()->HasValue(),
                F::eventType()->InSet($types),
            );
        });

        $cortex->def('_RepliedTo', static fn (string $toMessageID): FilterAdaptor =>
            F::replyToMessageId()->Equals($toMessageID)
        );
        $cortex->def('_RepliedToUserId', static fn (string $userID): FilterAdaptor => F::and(
            F::newMessage()->replyToMessageId->IsNotEmpty(),
            F::externalData()->HasValue(),
            F::replySenderId()->IsString(),
            F::replySenderId()->Equals($userID),
        ));
        $cortex->def('_MessageId', static fn (string $messageID): FilterAdaptor =>
            F::currentMessageId()->Equals($messageID)
        );
        $cortex->def('_MessageIdAmong', static fn (mixed ...$ids): FilterAdaptor =>
            F::currentMessageId()->InSet(SkillTools::flatten($ids))
        );
        $cortex->def('_Forwarded', static fn (): FilterAdaptor => F::or(
            F::forwardedFrom()->HasValue(),
            F::selectedForwardedNoLink()->IsNotEmpty(),
        ));
        $cortex->def('_ForwardedFrom', static fn (string $fromID): FilterAdaptor =>
            F::or(
                F::newMessageForwardedFrom()->PropertyEquals('fromChatId', $fromID),
                F::newMessageForwardedFrom()->PropertyEquals('fromSenderId', $fromID),
            )
        );
        $cortex->def('_ForwardedFromChannel', static fn (): FilterAdaptor =>
            // F::newMessageForwardedFrom()->PropertyEquals('typeFrom', 'Channel')
            F::newMessageForwardedFrom()->typeFrom->Equals('Channel')
        );
        $cortex->def('_ForwardedFromUser', static fn (): FilterAdaptor =>
            F::newMessageForwardedFrom()->typeFrom->Equals('User')
        );
        $cortex->def('_ForwardedFromBot', static fn (): FilterAdaptor =>
            F::newMessageForwardedFrom()->typeFrom->Equals('Bot')
        );
        $cortex->def('_ForwardedNoLink', static fn (): FilterAdaptor => F::newMessageForwardedNoLink()->IsNotEmpty());

        $cortex->def('_PollQuestionContains', static fn (string $keyword): FilterAdaptor => F::and(
            F::messagePoll()->HasValue(),
            F::pollQuestion()->Contains($keyword, false),
        ));
        $cortex->def('_PollOptionCount', static fn (int $min = 0, int $max = 0): FilterAdaptor =>
            F::pollOptions()->CountBetween($min, $max)
        );
        $cortex->def('_LocationWithin', static fn (
            float $latMin,
            float $latMax,
            float $longMin,
            float $longMax,
        ): FilterAdaptor => F::locationCoords()->WithinBounds($latMin, $latMax, $longMin, $longMax));

        // ── Time / custom ──────────────────────────────────────────────────────────
        $cortex->def('GFn', static fn (callable $callback): FilterAdaptor => F::gen($callback));
        
        $cortex->def('XWhere',     static fn (callable $fn): FilterAdaptor => RMagicRules\XWhereFilter::make($fn));
        $cortex->def('TimeWindow', static fn (float $from = 0.0, float $to = INF): FilterAdaptor => RMagicRules\TimeWindowFilter::make($from, $to));

        $cortex->def('Always', static fn (): FilterAdaptor =>
            Filter::defaultTrue()
        );
        $cortex->def('Never', static fn (): FilterAdaptor =>
            Filter::alwaysFail()
        );

    }

    private function __construct() {}
}

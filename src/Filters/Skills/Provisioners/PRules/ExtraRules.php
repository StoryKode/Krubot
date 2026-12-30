<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\PRules;

use KrubiK\Filters\F;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\Skills\SkillTools;
use KrubiK\Invocation\InvocationContext;

/*
 * - extra.go — text, file, sticker, chat, forward, event and metadata helpers.
 * - more.go — generic predicates and text / identity set rules.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/

final class ExtraRules
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        $cortex->def('_TextStartsWith', static fn (string $prefix): FilterAdaptor => F::text()->StartsWith($prefix));
        $cortex->def('_TextEndsWith', static fn (string $suffix): FilterAdaptor => F::text()->EndsWith($suffix));
        $cortex->def('_TextContains', static fn (string $substring, bool $caseSensitive = false): FilterAdaptor =>
            F::text()->Contains($substring, $caseSensitive)
        );
        $cortex->def('_TextEquals', static fn (string $expected): FilterAdaptor => F::text()->Equals($expected));
        $cortex->def('_TextNotEquals', static fn (string $expected): FilterAdaptor => F::text()->NotEquals($expected));
        $cortex->def('_TextLength', static fn (int $min = 0, int $max = 0): FilterAdaptor =>
            F::text()->TextLengthBetween($min, $max)
        );
        $cortex->def('_TextWordCount', static fn (int $min = 0, int $max = 0): FilterAdaptor =>
            F::text()->WordCountBetween($min, $max)
        );

        $cortex->def('_HasText', static fn (): FilterAdaptor => F::text()->IsNotEmpty());

        // TextAmong is the Go convenience constructor; it returns the same rule.
        $cortex->def('_TextAmong', static fn (mixed ...$values): FilterAdaptor =>
            F::text()->InSet(SkillTools::flatten($values))
        );
        $cortex->def('_TextContainsAny', static fn (array $substrings, bool $foldCase = false): FilterAdaptor =>
            F::text()->ContainsAny($substrings, $foldCase)
        );

        $cortex->def('_TextIsUpper', static fn (): FilterAdaptor => F::text()->IsUpperText());
        $cortex->def('_TextIsLower', static fn (): FilterAdaptor => F::text()->IsLowerText());
        $cortex->def('_TextIsDigit', static fn (): FilterAdaptor => F::text()->IsDigits());
        $cortex->def('_TextRegex', static fn (string $pattern): FilterAdaptor => F::text()->MatchesRegex($pattern));

        /***$cortex->def('_Edited', static fn (): FilterAdaptor => F::or(
            F::updateType()->InSet(['UpdatedMessage', 'updated_message', 'UpdateTypeUpdatedMessage']),
            F::newMessage()->isEdited->IsTruthy(),
        ));***/        
        $cortex->def('_IsEdited', static fn (): FilterAdaptor => F::or(
            F::updateType()->InSet(['UpdatedMessage', 'updated_message', 'UpdateTypeUpdatedMessage']),
            F::newMessage()->isEdited->IsTruthy(),
            F::auxData()->isEdited->IsTruthy(),
        ));
        $cortex->def('_EditedTextContains', static fn (string $keyword): FilterAdaptor => F::and(
            F::updatedMessage()->HasValue(),
            F::updatedMessage()->text->Contains($keyword, false),
        ));

        $cortex->def('_ButtonMatches', static fn (string $buttonID, bool $regex = false): FilterAdaptor =>
            F::selectedAuxData()->ButtonIDMatches($buttonID, $regex)
        );
        $cortex->def('_HasAuxData', static fn (): FilterAdaptor => F::or(
            F::newMessageAuxData()->HasValue(),
            F::updatedMessageAuxData()->HasValue(),
        ));
        $cortex->def('_AuxDataMatches', static fn (string $key, string $value): FilterAdaptor =>
            F::selectedAuxData()->MatchesAuxDataValue($key, $value)
        );

        foreach ([
            '_StartedBot'     => 'StartedBot',
            '_StoppedBot'     => 'StoppedBot',
            '_UpdatedPayment' => 'UpdatedPayment',
            '_RemovedMessage' => 'RemovedMessage',
            '_BotJoined'      => 'BotJoined',
            '_BotRemoved'     => 'BotRemoved',
            '_BotPermissionsChanged'  => 'BotPermissionsChanged',
        ] as $filterName => $eventType) {
            $expected = $eventType;
            $cortex->def($filterName,
                static fn (): FilterAdaptor => F::or(
                    F::eventType()->Equals($expected),
                    F::updateType()->Equals($expected)
                )
                /***
                F::and(
                    F::updateType()->Equals('EventData')->or(F::eventType()->Equals('EventData')),
                    F::externalData()->HasValue(),
                    F::or(F::eventType()->Equals($expected), F::updateType()->Equals($expected)),
                )
                ***/
            );
        }

        // CoreSources owns `text`; `TextRule` avoids the case-insensitive
        // source/provisioner collision while preserving the Go Text rule contract.
        $cortex->def('TextRule', static function (string $pattern = '', bool $regex = false): FilterAdaptor {
            $text = F::text();
            if ($pattern === '') {
                return $text->HasValue();
            }
            return $regex
                ? F::and($text->HasValue(), $text->MatchesRegex($pattern))
                : $text->Equals($pattern);
        });

        // PHP exposes no userland compiled-PCRE object. PCRE caches compiled
        // patterns internally; validation happens once at factory construction.
        $cortex->def('TextRegexCompiled', static function (string $pattern): FilterAdaptor {
            if (@preg_match(SkillTools::regexPattern($pattern), '') === false) {
                return Filter::alwaysFail();
            }
            return F::and(F::text()->HasValue(), F::text()->MatchesRegex($pattern));
        });
    }

    private function __construct() {}
}

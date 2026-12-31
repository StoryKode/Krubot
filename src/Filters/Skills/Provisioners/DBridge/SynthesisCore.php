<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\DBridge;

use KrubiK\Helpers\JackPoint;

use KrubiK\Filters\Base\FilterAdaptor;

/**
 * ── Db*** filters — InvocationContext::value($context) pattern ────────────
 *
 * RECOMMENDED pattern for values of callable param $whereBuilder is:
    static function (mixed $update, array $context): array {
        return [
            'user_id' => InvocationContext::senderId($context),
            'chat_id' => InvocationContext::chatId($context),
            'state'   => InvocationContext::value($context, 'userStorage.state'),
        ];
    /// => 'SELECT ... WHERE `user_id` = ? AND `chat_id` = ? AND `state` = ?',
                            [     $senderId,         $chatId,         $stateValue      ]
    }
  *
  *
  * @author DoKtor K.
  * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
  * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
  * @version 0.9.3-RC.9
  * @license MIT
*/
class SynthesisCore
{
    public static function deploySkill(): bool
    {
        $cortex = JackPoint::F();

        $cortex
        // ── Constructor-bearing filters ──────────────────────────────────────
            ->rtx('DbExists',               DbExistsFilter::make(...))
            ->rtx('DbNotExists',            DbNotExistsFilter::make(...))
            ->rtx('DbCount',                DbCountFilter::make(...))
            ->rtx('DbValueEquals',          DbValueEqualsFilter::make(...))
        ;/*
        // ── Inline / Callback ─────────────────────────────────────────────────
            ->rtx('InlineDbExists',         DbExistsFilter::make(...))
            ->rtx('InlineDbNotExists',      DbNotExistsFilter::make(...))
            ->rtx('InlineDbCount',          DbCountFilter::make(...))
            ->rtx('InlineDbValueEquals',    DbValueEqualsFilter::make(...))
        ;*/

        return true;
    }

    private function __construct() {}
}

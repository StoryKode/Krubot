<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Sources;

use KrubiK\Helpers\JackPoint;
use KrubiK\Invocation\InvocationContext as IC;
use KrubiK\Filters\Skills\SkillTools as STK;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  ExclusiveSources — RC.9+                                        ║
 * ║  RuleSources-exclusive sources (NOT in CoreSources/CoreMagicDS)  ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Deployment order (once, at boot):
 *
 *   TitanFilter::deploySkill(MagicDataSources::class);   // event / state / config / bag
 *   TitanFilter::deploySkill(CoreSources::class);            // text / message / value / data / user / …
 *   TitanFilter::deploySkill(ExclusiveSources::class);   // ← این فایل
 *
 * Sources owned by the other two files (NOT moved here):
 *   CoreSources          → text, message, value, data, user, senderId, chatId,
 *                          platform, updateType, auxData, heart
 *   MagicDataSources → event, state, config, bag
 *
 * All other sources from RuleSources are moved here. Every source follows
 * the CoreSources/MagicDataSources style: closure signature
 * `(mixed $update, array $context): mixed`, docblocks with DX examples,
 * and `persist: false` for non-memoized extraction.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class ExclusiveSources
{

    private function __construct() {}

    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();
        $needsPersist = false; // acutally it's vice-versa btw....

        // ═══════════════════════════════════════════════════════════════
        // §1 — ENVELOPE (update wrappers + canonical DTOs)
        // ═══════════════════════════════════════════════════════════════

        /**
         * update  →  mixed (root update resolved from context/canonical)
         *
         *   F::update()->senderId->equals('42')
         */
        $cortex->source('update', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update ?? $icx->rawUpdate ?? STK::rootUpdate($update, $context)
        ), persist: $needsPersist);

        $cortex->source('inboundUpdate', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update ?? $icx->rawUpdate ?? STK::rootUpdate($update, $context)
        ), persist: $needsPersist);

        /**
         * essence  →  stdClass|array|null   (Telegram/Bale rich essence)
         */
        $cortex->source('essence', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update?->essence ??
            IC::get(
                STK::sourceValue('heart', $update, $context),
                'essence'
            ) ??
            IC::firstAcross(
                STK::roots($update, $context),
                'essence'
            )
        ), persist: $needsPersist);

        $cortex->source('platformName', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::platform($icx) ??
            IC::str(
                IC::firstAcross(
                    STK::roots($update, $context),
                    'platform', 'platformName', 'platform_name'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('sourceName', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->source ??
            IC::str(
                IC::firstAcross(
                    STK::roots($update, $context),
                    'source', 'sourceName', 'source_name'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('eventType', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->type ??
            IC::str(
                IC::firstAcross(
                    STK::roots($update, $context),
                    'eventType', 'event_type'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('timestamp', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update?->timestamp ??
            IC::get(STK::canonicalUpdate($update, $context), 'timestamp') ??
            IC::firstAcross(
                STK::roots($update, $context),
                'timestamp', 'date', 'time', 'createdAt', 'created_at'
            )
        ), persist: $needsPersist);

        $cortex->source('messageSource', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->source ??
            IC::str(
                IC::get(
                    STK::canonicalUpdate($update, $context),
                    'source'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('messageType', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->type ??
            IC::str(
                IC::firstAcross(
                    STK::roots($update, $context),
                    'type', 'updateType', 'update_type'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('webAppData', static fn (mixed $update, array $context, IC $icx): ?array => (
            $icx->update?->webAppData ??
            IC::arrayValue(
                IC::firstAcross(
                    STK::roots($update, $context),
                    'webAppData', 'web_app_data'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('effectiveData', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update?->effectiveData ??
            IC::get(
                STK::canonicalUpdate($update, $context),
                'effectiveData'
            )
        ), persist: $needsPersist);

        $cortex->source('coreData', static fn (mixed $update, array $context, IC $icx): ?array => (
            $icx->update?->coreData ??
            IC::arrayValue(
                IC::get(
                    STK::canonicalUpdate($update, $context), 'coreData'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('webRequest', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->message?->web_request ??
            IC::firstAcross(
                STK::roots($update, $context),
                'webRequest', 'web_request'
            )
        ), persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §2 — MESSAGE BODY & IDENTITY
        // ═══════════════════════════════════════════════════════════════

        $cortex->source('newMessage', static fn (mixed $update, array $context, IC $icx): mixed => (
            self::body($icx, 'new') ??
            STK::messagePart($update, $context, false)
        ), persist: $needsPersist);

        $cortex->source('updatedMessage', static fn (mixed $update, array $context, IC $icx): mixed => (
            self::body($icx, 'updated') ??
            STK::messagePart($update, $context, true)
        ), persist: $needsPersist);

        $cortex->source('selectedMessage', static fn (mixed $update, array $context, IC $icx): mixed => (
            self::body($icx, 'selected') ??
            STK::messagePart($update, $context)
        ), persist: $needsPersist);

        $cortex->source('caption', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'caption' /// , 'text'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::messagePart($update, $context),
                    'caption' /// , 'text'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('messageId', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->messageId ??
            STK::messageId($update, $context)
        ), persist: $needsPersist);

        $cortex->source('currentMessageId', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->messageId ??
            STK::messageId($update, $context)
        ), persist: $needsPersist);

        $cortex->source('replyToMessageId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'replyToMessageId', 'reply_to_message_id', 'replyToMessage.messageId', 'reply_to_message.message_id'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::messagePart($update, $context),
                    'replyToMessageId', 'reply_to_message_id', 'replyToMessage.messageId', 'reply_to_message.message_id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('messageSenderType', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'sender_type', 'senderType'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::messagePart($update, $context),
                    'sender_type', 'senderType'
                )
            )
        ), persist: $needsPersist);

        /**
         * sender  →  user entity (Telegram: essence.from; Rubika: message.from)
         *
         * For callback_query the actor is callback_query.from, not message.from.
         */
        $cortex->source('sender', static function (mixed $update, array $context, IC $icx): mixed {
            $uxpd = $icx->update;
            if ($uxpd === null) return null;
            $res = $uxpd->essence?->callback_query?->from
                ?? $uxpd->essence?->message?->from
                ?? ($uxpd->senderId !== null ? ['id' => $uxpd->senderId] : null);
            if ($res !== null)
                return $res;

            $essence = IC::get(
                STK::canonicalUpdate($update, $context),
                'essence'
            );
            $callbackSender = IC::get(
                $essence,
                'callback_query.from'
            );
            if ($callbackSender !== null) { return $callbackSender; }

            return
            IC::seekFor(
                STK::messagePart($update, $context),
                'from', 'fromUser', 'from_user', 'sender'
            ) ??
            IC::firstAcross(
                STK::roots($update, $context),
                'sender', 'fromUser', 'from_user'
            );
        }, persist: $needsPersist);

        $cortex->source('chat', static function (mixed $update, array $context, IC $icx): mixed {

            $message = $icx->update?->essence?->message ?? $icx->update?->essence?->callback_query?->message ?? null;

            if($message !== null && $message !== []) {
                $triedResolved = (\is_array($message) && isset($message['chat'])) ? $message['chat'] : $message?->chat ?? null;
                if ($triedResolved !== null)
                    return $triedResolved;
            }

            $injected = STK::contextValue($context, 'chat');
            if ($injected !== null) { return $injected; }

            return
            IC::seekFor(
                STK::messagePart($update, $context),
                'chat'
            ) ??
            IC::firstAcross(
                STK::roots($update, $context),
                'chat'
            );
        }, persist: $needsPersist);

        $cortex->source('chatType', static fn (mixed $update, array $context, IC $icx): string => (
            IC::str($icx->update?->chatType) ??
            IC::str(
                \is_array($icx->update?->essence?->message?->chat ?? null)
                ?
                    $icx->update->essence->message->chat['type']
                :
                    $icx->update?->essence?->message?->chat?->type
            ) ??
            IC::str(
                IC::firstAcross(
                    STK::roots($update, $context),
                    'chatType', 'chat_type'
                )
            ) ??
            'Unknown-BUGGY'
        ), persist: $needsPersist);

        $cortex->source('firstName', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                data_get(
                    $icx->update?->essence?->message,
                    'from.first_name',
                null) ??
                data_get(
                    $icx->update?->essence?->message,
                    'from.firstName',
                null)
            ) ??
            IC::str(
                IC::firstAcross(
                    STK::messageRoots($update, $context),
                    'firstName', 'first_name',
                    'from.firstName', 'from.first_name'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('userName', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                data_get(
                    $icx->update?->essence?->message,
                    'from.username',
                null) ??
                data_get(
                    $icx->update?->essence?->message,
                    'from.user_name',
                null)
            ) ??
            IC::str(
                IC::firstAcross(
                    STK::messageRoots($update, $context),
                    'userName', 'username', 'user_name', 'from.username'
                )
            )
        ), persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §3 — AUX / METADATA / FORWARDING
        // ═══════════════════════════════════════════════════════════════

        $cortex->source('newMessageAuxData', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update?->auxData ??
            IC::seekFor(
                STK::messagePart($update, $context, false),
                'auxData', 'aux_data'
            )
        ), persist: $needsPersist);

        $cortex->source('updatedMessageAuxData', static fn (mixed $update, array $context, IC $icx): mixed => (
            (
                self::isEdited($icx)
                ?
                    $icx->update?->auxData
                :
                    null
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, true),
                'auxData', 'aux_data'
            )
        ), persist: $needsPersist);

        $cortex->source('selectedAuxData', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update?->auxData ??
            STK::sourceValue('auxData', $update, $context)
        ), persist: $needsPersist);

        $cortex->source('buttonId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                $icx->update?->auxData['button_id'] ?? null
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('auxData', $update, $context),
                    'buttonId', 'button_id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('metadataBlock', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'metadata'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, false),
                'metadata'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, true),
                'metadata'
            )
        ), persist: $needsPersist);

        $cortex->source('metadataParts', static fn (mixed $update, array $context, IC $icx): ?array => (
            IC::arrayValue(
                IC::seekFor(
                    self::body($icx),
                    'metadata.meta_data_parts'
                )
            ) ??
            IC::arrayValue(
                IC::seekFor(
                    self::body($icx),
                    'entities'
                )
            ) ??
            IC::arrayValue(
                IC::seekFor(
                    self::body($icx),
                    'caption_entities'
                )
            ) ??
            IC::arrayValue(
                IC::seekFor(
                    STK::sourceValue('metadataBlock', $update, $context),
                    'metaDataParts', 'meta_data_parts'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('forwardedFrom', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'forwarded_from', 'forwardedFrom'
            ) ??
            IC::seekFor(
                self::body($icx),
                'forwardedFrom', 'forwarded_from'
            )
        ), persist: $needsPersist);

        $cortex->source('newMessageForwardedFrom', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx, 'new'),
                'forwarded_from', 'forwardedFrom'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, false),
                'forwardedFrom', 'forwarded_from'
            )
        ), persist: $needsPersist);

        $cortex->source('selectedForwardedNoLink', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'forwarded_no_link', 'forwardedNoLink'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'forwardedNoLink', 'forwarded_no_link'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('newMessageForwardedNoLink', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx, 'new'),
                    'forwarded_no_link', 'forwardedNoLink'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::messagePart($update, $context, false),
                    'forwarded_no_link', 'forwardedNoLink'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('replySenderId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->coreData['external_data'] ?? [],
                    'reply_sender_id', 'replySenderId'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::externalData($update, $context),
                    'reply_sender_id', 'replySenderId',
                )
            )
        ), persist: $needsPersist);

        $cortex->source('externalData', static fn (mixed $update, array $context, IC $icx): ?array => (
            self::externalData($icx) ??
            STK::externalData($update, $context)
        ), persist: $needsPersist);

        $cortex->source('chatTitle', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->coreData['external_data'] ?? [],
                    'chat_title', 'chatTitle'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::externalData($update, $context),
                    'chatTitle', 'chat_title'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('chatUsername', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->coreData['external_data'] ?? [],
                    'chat_username', 'chatUsername'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::externalData($update, $context),
                    'chatUsername', 'chat_username'
                )
            )
        ), persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §4 — ATTACHMENTS / MEDIA
        // ═══════════════════════════════════════════════════════════════

        $cortex->source('messageFile', static function (mixed $update, array $context, IC $icx): mixed {
            $firsTTry = self::fileOf(self::body($icx, 'selected'));
            if($firsTTry !== null)
                return $firsTTry;

            $message = STK::messagePart($update, $context);
            $file = IC::seekFor(
                $message,
                'file', 'document'
            );

            return $file ?? (
                (IC::seekFor(
                    $message,
                    'fileName', 'file_name', 'fileId', 'file_id'
                ) !== null) ?

                    $message
                :
                    null

            );
        }, persist: $needsPersist);

        $cortex->source('newMessageFile', static function (mixed $update, array $context, IC $icx): mixed {
            $firsTTry = self::fileOf(self::body($icx, 'new'));
            if($firsTTry !== null)
                return $firsTTry;

            $message = STK::messagePart($update, $context, false);
            $file = IC::seekFor(
                $message,
                'file', 'document'
            );

            return $file ?? (
                (IC::seekFor(
                    $message,
                    'fileName', 'file_name', 'fileId', 'file_id'
                ) !== null) ?

                    $message
                :
                    null

            );
        }, persist: $needsPersist);

        $cortex->source('attachmentName', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'file_name', 'fileName', 'name',
                    'document.file_name', 'file.file_name',
                    'voice.file_name', 'video.file_name', 'audio.file_name', 'photo.file_name'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messageFile', $update, $context),
                    'fileName', 'file_name', 'name'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('fileName', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'file_name', 'fileName', 'name', 'document.file_name', 'file.file_name'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messageFile', $update, $context),
                    'fileName', 'file_name', 'name'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('attachmentIdentifier', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'file_id', 'fileId', 'id', 'document.file_id', 'file.file_id'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messageFile', $update, $context),
                    'fileId', 'file_id', 'id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('attachmentSize', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'size', 'file_size', 'fileSize', 'document.file_size', 'file.size'
            ) ??
            IC::seekFor(
                STK::sourceValue('messageFile', $update, $context),
                'size', 'fileSize', 'file_size'
            )
        ), persist: $needsPersist);

        $cortex->source('fileSize', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'size', 'file_size', 'fileSize', 'document.file_size', 'file.size', 'message.file.size'
            ) ??
            IC::seekFor(
                STK::sourceValue('messageFile', $update, $context),
                'size', 'fileSize', 'file_size'
            )
        ), persist: $needsPersist);

        $cortex->source('fileId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'file_id', 'fileId', 'id', 'document.file_id', 'file.file_id'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messageFile', $update, $context),
                    'fileId', 'file_id', 'id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('messageSticker', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'sticker'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context),
                'sticker'
            )
        ), persist: $needsPersist);

        $cortex->source('stickerIdentifier', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'sticker.sticker_id', 'sticker.stickerId',
                    'sticker.file_id',    'sticker.fileId',
                    'sticker.id',         'sticker_id', 'file_id'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messageSticker', $update, $context),
                    'stickerId', 'sticker_id', 'fileId', 'file_id', 'id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('stickerEmoticon', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'sticker.emoji', 'sticker.emojiCharacter', 'sticker.emoticon', 'emoji'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messageSticker', $update, $context),
                    'emojiCharacter', 'emoji', 'emoticon'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('messageLocation', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'location'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context),
                'location'
            )
        ), persist: $needsPersist);

        $cortex->source('liveLocationData', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx, 'new'),
                'live_location', 'liveLocation'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, false),
                'liveLocation', 'live_location'
            )
        ), persist: $needsPersist);

        $cortex->source('locationCoords', static function (mixed $update, array $context, IC $icx): ?array {
            $loc = IC::seekFor(
                self::body($icx),
                'location', 'live_location.current_location'
            );
            $loc ??= IC::seekFor(
                STK::messagePart($update, $context),
                'location', 'live_location.current_location'
            );

            if ($loc === null) {
                return STK::locationCoordinates($update, $context);
            }

            $lat = IC::seekFor($loc,
                'latitude', 'lat'
            );
            $lon = IC::seekFor($loc,
                'longitude', 'long', 'lng', 'lon'
            );

            if ($lat !== null && $lon !== null)
                return ['lat' => $lat, 'lng' => $lon];

            return null;
        }, persist: $needsPersist);

        $cortex->source('messagePoll', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'poll'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context),
                'poll'
            )
        ), persist: $needsPersist);

        $cortex->source('pollQuestion', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'poll.question', 'poll.text'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::sourceValue('messagePoll', $update, $context),
                    'question', 'text'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('pollOptions', static function (mixed $u, array $context, IC $icx): ?array {
            // Try all body variants for the canonical `poll.options` path.
            $bodies = [
                self::body($icx),
                self::body($icx, 'new'),
                self::body($icx, 'updated'),
                STK::messagePart($u, $context, false),
                STK::messagePart($u, $context, true),
            ];
        
            foreach ($bodies as $body) {
                if ($body === null || $body === []) continue;
                $arr = IC::arrayValue(data_get($body, 'poll.options', null));
                if ($arr === null || $arr === []) {
                    $arr = IC::arrayValue(
                        IC::seekFor(
                            $body, 
                            'poll.options'
                        )
                    );
                }
                if ($arr !== null && $arr !== []) return $arr;
            }
        
            // Try the messagePoll source as a bridge.
            $poll = STK::sourceValue('messagePoll', $u, $context);
            if ($poll !== null) {
                $arr = IC::arrayValue(IC::seekFor($poll, 'options'));
                if ($arr !== null && $arr !== []) return $arr;
            }
        
            // Deep-find fallback — handles any nesting shape forge may produce.
            foreach ([
                $icx->update?->effectiveData,
                $icx->update?->coreData,
                $icx->update,
            ] as $root) {

                if ($root === null)
                    continue;

                $deep = STK::deepFind($root, 'options');

                if ($deep !== STK::NOT_FOUND) {
                    $arr = IC::arrayValue($deep);

                    if ($arr !== null && $arr !== [])
                        return $arr;
                }
            }
        
            return null;
        }, persist: $needsPersist);

        $cortex->source('contactData', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'contact_message', 'contactMessage', 'contact'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context),
                'contactMessage', 'contact_message', 'contact'
            )
        ), persist: $needsPersist);

        $cortex->source('media', static function (mixed $update, array $context, IC $icx): array {
            // 'selected' always returns effectiveData regardless of edit state.
            // $m tries both new + updated variants so media is visible either way.
            $body = self::body($icx);
            $m =
                STK::messagePart($update, $context, false)
            ??
                STK::messagePart($update, $context, true);

            return [
                'photo'      => IC::seekFor($body, 'photo') ?? IC::seekFor($m, 'photo'),
                'video'      => IC::seekFor($body, 'video') ?? IC::seekFor($m, 'video'),
                'audio'      => IC::seekFor($body, 'audio') ?? IC::seekFor($m, 'audio'),
                'voice'      => IC::seekFor($body, 'voice') ?? IC::seekFor($m, 'voice'),
                'document'   => IC::seekFor($body, 'document') ?? IC::seekFor($m, 'document'),
                'animation'  => IC::seekFor($body, 'animation', 'gif') ?? IC::seekFor($m, 'animation', 'gif'),
                'sticker'    => IC::seekFor($body, 'sticker') ?? IC::seekFor($m, 'sticker'),
                'contact'    => IC::seekFor($body, 'contactMessage', 'contact') ?? IC::seekFor($m, 'contactMessage', 'contact'),
                'location'   => IC::seekFor($body, 'location') ?? IC::seekFor($m, 'location'),
                'poll'       => IC::seekFor($body, 'poll') ?? IC::seekFor($m, 'poll'),
            ];
        }, persist: $needsPersist);

        $cortex->source('mediaType', static function (mixed $update, array $context, IC $icx): ?string {
            $testingSections = [
                'photo', 'video', 'audio', 'voice', 'document', 'file',
                'animation', 'gif', 'sticker', 'contact_message', 'contactMessage',
                'location', 'poll',
            ];

            $body = self::body($icx);
            foreach ($testingSections as $type) {
                if (IC::seekFor($body, $type) !== null) {
                    return match ($type) {
                        'gif' => 'animation',
                        'file' => 'document',
                        'contact_message', 'contactMessage' => 'contact',
                        default => $type,
                    };
                }
            }

            $m = STK::messagePart($update, $context);
            foreach ($testingSections as $type) {
                if (IC::get($m, $type) !== null) {
                    return match ($type) {
                        'gif' => 'animation',
                        'file' => 'document',
                        'contact_message', 'contactMessage' => 'contact',
                        default => $type,
                    };
                }
            }
            return null;
        }, persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §5 — CONTEXT / DISPATCHER BAGS
        // ═══════════════════════════════════════════════════════════════

        $cortex->source('context', static fn (mixed $update, array $context, IC $icx): array => (
            $icx->parameterBag() ?? $context
        ), pure: false, persist: $needsPersist);

        $cortex->source('extraInjects', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->injected ?? $context['extra_injects'] ?? null
        ), pure: false, persist: $needsPersist);

        $cortex->source('filterContext', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->filterContext ?? $context['filter_context'] ?? $context['fc'] ?? $icx
        ), pure: false, persist: $needsPersist);

        $cortex->source('bot', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->bot ??
            $context['bot'] ??
            IC::get(
                (
                    $context['filter_context'] ?? $context['fc'] ?? null
                ), 'bot'
            )
        ), pure: false, persist: $needsPersist);

        $cortex->source('route', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->hunt('route') ??
            $context['route'] ??
            IC::get(
                (
                    $context['filter_context'] ?? $context['fc'] ?? null
                ), 'route'
            )
        ), pure: false, persist: $needsPersist);

        $cortex->source('stateValue', static function (mixed $update, array $context, IC $icx): mixed {

            $firsTTry = $icx->hunt('state');
            if($firsTTry !== null && $firsTTry !== [])
                return $firsTTry;

            $bot = $context['bot'] ?? IC::get($context['filter_context'] ?? $context['fc'] ?? null, 'bot');
            if (is_object($bot) && method_exists($bot, 'userStorage')) {
                try {
                    $storage = $bot->userStorage();
                    if (is_object($storage) && method_exists($storage, 'get')) {
                        return $storage->get('state');
                    }
                } catch (\Throwable) {}
            }
            return STK::contextValue($context, 'state');
        }, pure: false, persist: $needsPersist);

        $cortex->source('configValue', static function (mixed $update, array $context, IC $icx): mixed {
            if (function_exists('config')) {
                return config() ?? [];
            }
            return STK::contextValue($context, 'config') ?? [];
        }, pure: false, persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §6 — GENERIC UPDATE FIELDS
        // ═══════════════════════════════════════════════════════════════

        // findKey has a different signature (3rd param is `$key`, not IC) —
        // cannot prepend Updated's `$icx->hunt($key)`; stays untouched.
        $cortex->source('findKey', static fn (mixed $update, array $context, string $key = '', IC $icx): mixed => (
            $key === '' ?null:(
                $icx->hunt($key) ??
                STK::findKeyValue($update, $context, $key)
            )
        ), pure: true, persist: false);

        $cortex->source('type', static fn (mixed $update, array $context, IC $icx): ?string => (
            $icx->update?->type ??
            IC::str(
                STK::updateValue( $update, $context,
                    'type', 'updateType', 'update_type'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('removedMessageId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->coreData ?? [],
                    'removed_message_id', 'removedMessageId'
                )
            ) ??
            IC::str(
                STK::updateValue( $update, $context,
                    'removedMessageId', 'removed_message_id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('updatedPayment', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                $icx->update?->coreData ?? [],
                'updated_payment', 'updatedPayment'
            ) ??
            STK::updateValue( $update, $context,
                'updatedPayment', 'updated_payment'
            )
        ), persist: $needsPersist);

        $cortex->source('updateTime', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->coreData ?? [],
                    'update_time', 'updateTime'
                )
            ) ??
            IC::str(
                STK::updateValue( $update, $context,
                    'updateTime', 'update_time'
                )
            )
        ), persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §7 — INLINE MESSAGE (Rubika-style)
        // ═══════════════════════════════════════════════════════════════

        $cortex->source('inlineMessage', static fn (mixed $update, array $context, IC $icx): mixed => (
            $icx->update?->effectiveData ?: STK::inlineMessagePart($update, $context)
        ), persist: $needsPersist);

        $cortex->source('inlineSenderId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->effectiveData ?? [],
                    'sender_id', 'senderId'
                )
            ) ??
            IC::str(
                STK::inlineValue($update, $context,
                    'senderId', 'sender_id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('inlineText', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->effectiveData ?? [],
                    'inline_text', 'inlineText'
                )
            ) ??
            IC::str(
                STK::inlineValue($update, $context,
                    'text', 'inlineText', 'inline_text'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('inlineFile', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                $icx->update?->effectiveData ?? [],
                'file'
            ) ??
            STK::inlineValue($update, $context,
                'file'
            )
        ), persist: $needsPersist);

        $cortex->source('inlineLocation', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                $icx->update?->effectiveData ?? [],
                'location'
            ) ??
            STK::inlineValue($update, $context,
                'location'
            )
        ), persist: $needsPersist);

        $cortex->source('inlineAuxData', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                $icx->update?->effectiveData ?? [],
                'aux_data', 'auxData'
            ) ??
            STK::inlineValue($update, $context,
                'auxData', 'aux_data'
            )
        ), persist: $needsPersist);

        $cortex->source('inlineMessageId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->effectiveData ?? [],
                    'inline_message_id', 'inlineMessageId'
                )
            ) ??
            IC::str(
                STK::inlineValue($update, $context,
                    'messageId', 'message_id', 'inlineMessageId', 'inline_message_id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('inlineChatId', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    $icx->update?->effectiveData ?? [],
                    'chat_id', 'chatId'
                )
            ) ??
            IC::str(
                STK::inlineValue($update, $context,
                    'chatId', 'chat_id'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('inlineExternalData', static function (mixed $update, array $context, IC $icx): ?array {
            $value = IC::arrayValue(
                IC::seekFor(
                    $icx->update?->effectiveData ?? [],
                    'external_data', 'externalData'
                )
            );

            $value ??= STK::inlineValue($update, $context,
                'externalData', 'external_data'
            );

            $value ??=
                STK::contextValue($context, 'inlineExternalData') ??
                STK::contextValue($context, 'inline_external_data');

            return IC::arrayValue($value);
        }, persist: $needsPersist);

        // ═══════════════════════════════════════════════════════════════
        // §8 — FLAT ALIASES (unified top-level shortcuts)
        // ═══════════════════════════════════════════════════════════════

        $cortex->source('senderType', static fn (mixed $update, array $context, IC $icx): string => (
            IC::str($icx->update?->chatType) ??
            IC::str(
                IC::seekFor(
                    self::body($icx),
                    'sender_type', 'senderType'
                ) ??
                IC::seekFor(
                    $icx->update?->auxData ?? [],
                    'sender_type', 'senderType'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    (
                        STK::messagePart($update, $context, false) ??
                        STK::messagePart($update, $context, true)
                    ),
                    'senderType', 'sender_type'
                ) ??
                IC::seekFor(
                    STK::sourceValue('auxData', $update, $context),
                    'senderType', 'sender_type'
                )
            ) ??
            'UNKW_SENDER'
        ), persist: $needsPersist);

        $cortex->source('forwardedNoLink', static fn (mixed $update, array $context, IC $icx): ?string => (
            IC::str(
                IC::seekFor(
                    self::body($icx, 'new'),
                    'forwarded_no_link', 'forwardedNoLink'
                )
            ) ??
            IC::str(
                IC::seekFor(
                    STK::messagePart($update, $context, false),
                    'forwardedNoLink', 'forwarded_no_link'
                )
            )
        ), persist: $needsPersist);

        $cortex->source('file', static function (mixed $update, array $context, IC $icx): mixed {
            $firsTTry = self::fileOf(
                self::body($icx, 'selected')
            ) ??
            IC::seekFor(
                $icx->update?->effectiveData ?? [],
                'file'
            );
            if($firsTTry !== null)
                return $firsTTry;

            $message = STK::messagePart($update, $context, false) ?? STK::messagePart($update, $context, true);
            $file = IC::seekFor(
                $message,
                'file', 'document'
            );
            if ($file !== null) { return $file; }
            if (IC::seekFor($message, 'fileName', 'file_name', 'fileId', 'file_id') !== null) {
                return $message;
            }
            return STK::inlineValue($update, $context, 'file');
        }, persist: $needsPersist);

        $cortex->source('sticker', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx, 'new'),
                'sticker'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, false),
                'sticker'
            )
        ), persist: $needsPersist);

        $cortex->source('location', static fn (mixed $update, array $context, IC $icx): mixed => (
            IC::seekFor(
                self::body($icx),
                'location'
            ) ??
            IC::seekFor(
                $icx->update?->effectiveData ?? [],
                'location'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, false),
                'location'
            ) ??
            IC::seekFor(
                STK::messagePart($update, $context, true),
                'location'
            ) ??
            STK::inlineValue($update, $context,
                'location'
            )
        ), persist: $needsPersist);
    }

    // ═══════════════════════════════════════════════════════════════════
    // Helpers — لازم برای self::body() / isEdited() / externalData()
    // (در NitroVer اصلی ارجاع داده می‌شدند ولی تعریف نشده بودند)
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Body filtered by the new/edited discriminant (auxData['is_edited']).
     *
     *   'new'      → only when message is NOT edited
     *   'updated'  → only when message IS edited
     *   'selected' → always the current effective body
     */
    private static function body(IC $icx, string $variant = 'selected'): ?array
    {
        $update = $icx->update;
        if ($update === null || !is_array($update->effectiveData) || $update->effectiveData === []) return null;

        $edited = (bool) ($update->auxData['is_edited'] ?? false);
        return match ($variant) {
            'new' => $edited ? null : $update->effectiveData,
            'updated' => $edited ? $update->effectiveData : null,
            default => $update->effectiveData,
        };
    }

    private static function isEdited(IC $icx): bool
    {
        return (bool) ($icx->update?->auxData['is_edited'] ?? false);
    }

    /** File-like object from message body (Rubika: flat, Telegram: nested). */
    private static function fileOf(?array $body): mixed
    {
        if ($body === null) return null;
        $file = IC::seekFor($body, 'file', 'document');
        if ($file !== null) return $file;
        return IC::seekFor($body, 'file_name', 'file_id') !== null ? $body : null;
    }

    private static function externalData(IC $icx): ?array
    {
        $ext = $icx->update?->coreData['external_data'] ?? null;
        return is_array($ext) ? $ext : null;
    }
}

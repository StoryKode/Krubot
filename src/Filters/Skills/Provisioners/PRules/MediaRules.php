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

/** media.go — attachment heuristics, media flags and lifecycle update rules.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class MediaRules
{
    public static function deploySkill(): void
    {
        $cortex = JackPoint::F();

        $cortex->def('_HasPhoto', static fn (): FilterAdaptor =>
            F::attachmentName()->HasExtension(['.jpg', '.jpeg', '.png', '.webp', '.gif'])
        );
        $cortex->def('_HasPhotoByExtension', static fn (array|string $extensions): FilterAdaptor =>
            F::attachmentName()->HasExtension((array) $extensions)
        );
        $cortex->def('_HasVoice', static fn (): FilterAdaptor =>
            F::attachmentName()->HasExtension(['.ogg', '.opus'])
        );
        $cortex->def('_HasVideo', static fn (): FilterAdaptor =>
            F::attachmentName()->HasExtension(['.mp4', '.mkv', '.webm', '.mov', '.avi'])
        );
        $cortex->def('_HasAudio', static fn (): FilterAdaptor =>
            F::attachmentName()->HasExtension(['.mp3', '.m4a', '.aac', '.flac', '.wav', '.ogg'])
        );
        $cortex->def('_HasGif', static fn (): FilterAdaptor =>
            F::attachmentName()->HasExtension(['.gif'])
        );
        $cortex->def('_HasFile', static fn (): FilterAdaptor => F::messageFile()->HasValue());
        $cortex->def('_HasSticker', static fn (): FilterAdaptor => F::messageSticker()->HasValue());
        $cortex->def('_HasLocation', static fn (): FilterAdaptor => F::messageLocation()->HasValue());
        $cortex->def('_HasPoll', static fn (): FilterAdaptor => F::messagePoll()->HasValue());
        $cortex->def('_HasContact', static fn (): FilterAdaptor => F::contactData()->HasValue());

        $cortex->def('_IsBold', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Bold']));
        $cortex->def('_IsItalic', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Italic']));
        $cortex->def('_IsStrike', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Strike']));
        $cortex->def('_IsUnderline', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Underline']));
        $cortex->def('_IsQuote', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Quote']));
        $cortex->def('_IsSpoiler', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Spoiler']));
        $cortex->def('_IsPre', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Pre']));
        $cortex->def('_IsMono', static fn (): FilterAdaptor => F::metadataParts()->HasMetadataType(['Mono']));

        $cortex->def('_HasContactMessage', static fn (): FilterAdaptor => F::contactData()->HasValue());

        // This intentionally mirrors media.go's current Check implementation:
        // it tests NewMessage.Location (not LiveLocation.CurrentLocation).
        $cortex->def('_HasLiveLocation', static fn (): FilterAdaptor => F::newMessage()->location->HasValue());

        // ── Metadata entities ──────────────────────────────────────────────────────
        $cortex->def('_HasMetadata', static fn (): FilterAdaptor => F::or(
            F::newMessage()->has_metadata->IsTruthy(),
            F::updatedMessage()->has_metadata->IsTruthy(),
            F::metadataBlock()->HasValue(),
        ));
        $cortex->def('_HasMetadataType', static fn (array|string $types): FilterAdaptor =>
            F::metadataParts()->HasMetadataType((array) $types)
        );
        $cortex->def('_MetaLinksContain', static fn (string $substring): FilterAdaptor =>
            F::metadataParts()->ContainsMetadataLink($substring)
        );
        $cortex->def('_MetaTypesInclude', static fn (array $types): FilterAdaptor =>
            F::metadataParts()->HasMetadataType($types)
        );

        // ── Metadata shortcuts ────────────────────────────────────────
        $cortex->def('_MetadataHas', static fn (string $type): FilterAdaptor =>
            F::gen(static function (mixed $update, array $context) use ($type): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                $body = $fc->update?->effectiveData;
                if (!is_array($body)) { return false; }
                foreach (['entities', 'caption_entities'] as $key) {
                    $entities = $body[$key] ?? null;
                    if (!is_array($entities)) { continue; }
                    foreach ($entities as $e) {
                        $t = InvocationContext::get($e, 'type');
                        if (is_string($t) && strcasecmp($t, $type) === 0) { return true; }
                    }
                }
                return false;
            })
        );

        $cortex->def('_MetadataIs', static fn (string $type): FilterAdaptor =>
            F::gen(static function (mixed $update, array $context) use ($type): bool {
                $fc = $context['filter_context'] ?? $context['fc'] ?? null;
                if (!$fc instanceof InvocationContext) { return false; }
                $body = $fc->update?->effectiveData;
                if (!is_array($body)) { return false; }
                foreach (['entities', 'caption_entities'] as $key) {
                    $entities = $body[$key] ?? null;
                    if (!is_array($entities) || $entities === []) { continue; }
                    $all = true;
                    foreach ($entities as $e) {
                        $t = InvocationContext::get($e, 'type');
                        if (!is_string($t) || strcasecmp($t, $type) !== 0) { $all = false; break; }
                    }
                    if ($all) { return true; }
                }
                return false;
            })
        );

        $cortex->def('_FileNameContains', static fn (string $substring): FilterAdaptor => F::and(
            F::newMessageFile()->HasValue(),
            F::attachmentName()->Contains($substring, false),
        ));
        $cortex->def('_FileExtensionIs', static fn (string $extension): FilterAdaptor => F::and(
            F::newMessageFile()->HasValue(),
            F::attachmentName()->EndsWith($extension, false),
        ));
        $cortex->def('_FileSizeGT', static fn (int $size): FilterAdaptor => F::and(
            F::newMessageFile()->HasValue(),
            F::attachmentSize()->fileSizeBytes()->GreaterThan($size),
        ));
        $cortex->def('_FileSizeLT', static fn (int $size): FilterAdaptor => F::and(
            F::newMessageFile()->HasValue(),
            F::attachmentSize()->fileSizeBytes()->LessThan($size),
        ));
        $cortex->def('_FileIDIs', static fn (string $id): FilterAdaptor => F::and(
            F::newMessageFile()->HasValue(),
            F::attachmentIdentifier()->Equals($id),
        ));

        $cortex->def('_StickerEmojiIs', static fn (string $emoji): FilterAdaptor => F::and(
            F::messageSticker()->HasValue(), F::stickerEmoticon()->Equals($emoji),
        ));
        $cortex->def('_StickerIDIs', static fn (string $id): FilterAdaptor => F::and(
            F::messageSticker()->HasValue(), F::stickerIdentifier()->Equals($id),
        ));
    }

    private function __construct() {}
}

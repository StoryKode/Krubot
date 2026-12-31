<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Resources;

use SplFileInfo;

/**
 * Immutable representation of an outbound file/stream resource sent via PhantomFighter.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final readonly class OutgoingResource
{
    public function __construct(
        private string $name,
        private string $type = 'application/octet-stream',
        private int $size = 0,
        private int $error = UPLOAD_ERR_OK,
        private mixed $tmpResource = null,
        private ?string $contents = null,
    ) {}

    /**
     * Normalize a PHP stream, SplFileInfo, file path, or array payload into an OutgoingResource.
    */
    public static function fromMixed(mixed $value, string $fallbackName = 'blob.bin'): self
    {
        if ($value instanceof self) {
            return $value;
        }

        if (is_resource($value)) {
            $meta = stream_get_meta_data($value);
            $uri = (string) ($meta['uri'] ?? $fallbackName);
            $pos = ftell($value);
            rewind($value);
            $raw = (string) stream_get_contents($value);
            if ($pos !== false) {
                fseek($value, $pos);
            }

            return new self(
                name: basename($uri),
                type: self::detectMimeFromBuffer($raw),
                size: strlen($raw),
                error: UPLOAD_ERR_OK,
                tmpResource: $value,
                contents: $raw,
            );
        }

        if ($value instanceof SplFileInfo && $value->isFile()) {
            $raw = (string) file_get_contents($value->getPathname());
            return new self(
                name: $value->getFilename(),
                type: mime_content_type($value->getPathname()) ?: 'application/octet-stream',
                size: (int) $value->getSize(),
                error: UPLOAD_ERR_OK,
                contents: $raw,
            );
        }

        if (is_string($value) && strlen($value) < 512 && is_file($value)) {
            $raw = (string) file_get_contents($value);
            return new self(
                name: basename($value),
                type: mime_content_type($value) ?: 'application/octet-stream',
                size: strlen($raw),
                error: UPLOAD_ERR_OK,
                contents: $raw,
            );
        }

        if (is_array($value)) {
            $raw = (string) ($value['contents'] ?? $value['content'] ?? '');
            return new self(
                name: (string) ($value['filename'] ?? $value['name'] ?? $fallbackName),
                type: (string) ($value['mime'] ?? $value['type'] ?? self::detectMimeFromBuffer($raw)),
                size: (int) ($value['size'] ?? strlen($raw)),
                error: (int) ($value['error'] ?? UPLOAD_ERR_OK),
                tmpResource: $value['resource'] ?? null,
                contents: $raw !== '' ? $raw : null,
            );
        }

        $raw = is_scalar($value) ? (string) $value : '';
        return new self(
            name: $fallbackName,
            type: self::detectMimeFromBuffer($raw),
            size: strlen($raw),
            contents: $raw,
        );
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getError(): int
    {
        return $this->error;
    }

    public function getTmpResource(): mixed
    {
        return $this->tmpResource;
    }

    public function getContents(): ?string
    {
        return $this->contents;
    }

    public function sha256(): ?string
    {
        return $this->contents !== null ? hash('sha256', $this->contents) : null;
    }

    private static function detectMimeFromBuffer(string $buffer): string
    {
        if ($buffer === '' || !function_exists('finfo_open')) {
            return 'application/octet-stream';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return 'application/octet-stream';
        }

        $mime = finfo_buffer($finfo, $buffer);
        finfo_close($finfo);

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }
}

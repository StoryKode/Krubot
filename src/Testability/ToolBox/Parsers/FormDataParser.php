<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Parsers;

use SplFileInfo;
use KrubiK\Testability\ToolBox\Resources\OutgoingResource;

/**
 * High-speed RFC 7578 multipart/form-data and structured payload parser for outbound call inspection.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class FormDataParser
{
    /**
     * Parse raw multipart/form-data body or normalize structured driver parameters into fields + OutgoingResource.
     *
     * @param string|array<string, mixed> $payload
     * @return array<string, mixed>
    */
    public static function parse(string|array $payload, ?string $contentTypeHeader = null): array
    {
        if (is_array($payload)) {
            $normalized = [];
            foreach ($payload as $key => $value) {
                $normalized[$key] = self::isBinaryLike($value)
                    ? OutgoingResource::fromMixed($value, (string) $key)
                    : $value;
            }
            return $normalized;
        }

        $boundary = self::extractBoundary($contentTypeHeader, $payload);
        if ($boundary === null) {
            $decoded = json_decode($payload, true);
            return is_array($decoded) ? $decoded : [];
        }

        $parts = explode("--{$boundary}", $payload);
        $parsed = [];

        foreach ($parts as $part) {
            $part = ltrim($part, "\r\n");
            if ($part === '' || str_starts_with($part, '--')) {
                continue;
            }

            $headerEnd = strpos($part, "\r\n\r\n");
            if ($headerEnd === false) {
                continue;
            }

            $rawHeaders = substr($part, 0, $headerEnd);
            $body = substr($part, $headerEnd + 4);
            $body = preg_replace('/\r\n$/', '', $body) ?? $body;

            if (!preg_match('/name="([^"]+)"/i', $rawHeaders, $nameMatch)) {
                continue;
            }

            $fieldName = $nameMatch[1];

            if (preg_match('/filename="([^"]*)"/i', $rawHeaders, $fileMatch)) {
                $mime = 'application/octet-stream';
                if (preg_match('/Content-Type:\s*([^\r\n]+)/i', $rawHeaders, $mimeMatch)) {
                    $mime = trim($mimeMatch[1]);
                }

                $parsed[$fieldName] = new OutgoingResource(
                    name: $fileMatch[1],
                    type: $mime,
                    size: strlen($body),
                    error: UPLOAD_ERR_OK,
                    contents: $body,
                );
            } else {
                $decodedJson = json_decode($body, true);
                $parsed[$fieldName] = is_array($decodedJson) ? $decodedJson : $body;
            }
        }

        return $parsed;
    }

    private static function extractBoundary(?string $contentType, string $body): ?string
    {
        if ($contentType !== null && preg_match('/boundary=(?:"([^"]+)"|([^\s;]+))/i', $contentType, $m)) {
            return $m[1] !== '' ? $m[1] : $m[2];
        }

        if (preg_match('/^--([^\r\n]+)\r\n/', $body, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private static function isBinaryLike(mixed $value): bool
    {
        if ($value instanceof OutgoingResource || is_resource($value) || $value instanceof SplFileInfo) {
            return true;
        }

        if (is_array($value) && (isset($value['filename']) || isset($value['resource']) || isset($value['contents']))) {
            return true;
        }

        return is_string($value) && strlen($value) < 512 && is_file($value);
    }
}

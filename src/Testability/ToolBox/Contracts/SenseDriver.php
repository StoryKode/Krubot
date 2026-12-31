<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Contracts;

/**
 * Enterprise contract for pluggable breakpoint drivers.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
interface SenseDriver
{
    /**
     * Handle the structured diagnostic snapshot.
     *
     * @param array{
     *     message: string,
     *     file: string,
     *     line: int,
     *     function: string,
     *     timestamp: int,
     *     memory_mb: float,
     *     context: array<string, mixed>,
     *     bot_data: ?array<string, mixed>
     * } $payload
    */
    public function handle(array $payload): void;
}

<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Self-handling Laravel 12+ Exception for C++26 std::breakpoint() Interception.
 * Zero try-catch mandated; Laravel automatically triggers report() and render().
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class StdBreakpointException extends RuntimeException
{
    private readonly string $customMessage;

    /**
     * @var array<string, mixed>
    */
    private readonly array $snapshot;

    /**
     * Polymorphic constructor accepting either a unified telemetry payload array
     * or an explicit message string paired with a snapshot array.
     *
     * @param string|array<string, mixed> $messageOrPayload
     * @param array<string, mixed> $snapshot
     * @param int $code
     * @param Throwable|null $previous
    */
    public function __construct(
        string|array $messageOrPayload = 'Breakpoint Triggered',
        array $snapshot = [],
        int $code = 0,
        ?Throwable $previous = null
    ) {
        if (is_array($messageOrPayload)) {
            $this->customMessage = (string) ($messageOrPayload['message'] ?? 'Breakpoint Triggered');
            $this->snapshot = $messageOrPayload;
        } else {
            $this->customMessage = $messageOrPayload;
            $this->snapshot = $snapshot;
        }

        $json = json_encode(
            $this->snapshot,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        $banner = str_repeat('=', 64);
        $output = PHP_EOL .
            $banner . PHP_EOL .
            " [C++26 P2546R5 BREAKPOINT INTERCEPTED IN PHP/LARAVEL CONTEXT] " . PHP_EOL .
            " {$this->customMessage}" . PHP_EOL .
            $banner . PHP_EOL .
            ($json ?: '{}') . PHP_EOL .
            $banner . PHP_EOL;

        parent::__construct($output, $code, $previous);
    }

    /**
     * Retrieve the raw diagnostic telemetry snapshot.
     *
     * @return array<string, mixed>
    */
    public function getSnapshot(): array
    {
        return $this->snapshot;
    }

    /**
     * Retrieve the human-readable diagnostic headline.
    */
    public function getCustomMessage(): string
    {
        return $this->customMessage;
    }

    /**
     * Automatic Laravel exception reporter hook.
    */
    public function report(): void
    {
        Log::channel((string) Config::get('krubot.testability.telemetry.log_channel', 'daily'))
            ->error($this->customMessage, $this->snapshot);
    }

    /**
     * Automatic Laravel HTTP/JSON self-rendering diagnostic view, based on Laravel contract.
    */
    public function render(Request $request): JsonResponse|Response
    {
        $payload = [
            'status'     => 'breakpoint_halted',
            'standard'   => 'ISO/IEC C++26 P2546R5',
            'message'    => $this->customMessage,
            'diagnostic' => $this->snapshot,
        ];

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json($payload, 500, [
                'X-Breakpoint-Intercepted' => 'true',
                'X-Debugger-Standard'      => 'P2546R5',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return response(
            "<pre style='background:#0d1117;color:#58a6ff;padding:24px;border-radius:8px;font-family:monospace;font-size:14px;line-height:1.5;overflow-x:auto;border:1px solid #30363d;'>" .
            htmlspecialchars($this->getMessage(), ENT_QUOTES, 'UTF-8') .
            "</pre>",
            500,
            ['X-Breakpoint-Intercepted' => 'true']
        );
    }
}

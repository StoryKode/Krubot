<?php

namespace KrubiK\WebHook;

/**
 *=============================================================================
 *  HyperionLink | KrubotWebhook — The Procedural Citadel Entry-Point  ⚡
 *=============================================================================
 *
 *  مقصد وب‌هوک مستقل (standalone) که رفتار QuantumGatewayController را کاملاً
 *  شبیه‌سازی می‌کند — بدون نیاز به Controller یا تعریف Route در Laravel.
 *
 *  ویژگی‌ها:
 *  ✅  چهار فاز کامل QuantumGateway  (Identity → Guard → Idempotency → Dispatch)
 *  ✅  SynapticSurgeProtocol  (defibrillator post-response)
 *  ✅  بی‌صدا log کردن درست مثل LogToChannelMiddleware
 *  ✅  پشتیبانی مولتی-مسنجر (tg / rb / bl / هر درایور سفارشی)
 *  ✅  Token override اختیاری در ابتدای فایل
 *  ✅  هر دو سبک Attribute-based Nexus و Procedural handler
 *  ✅  Zero boilerplate — فقط منطق کسب‌وکار نوشته می‌شود
 *
 *  آدرس WebHook:  https://yourdomain.com/laravel-dir/public/YOUR_BOT_FILE.php
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class HyperionLink
{
    // ── singleton state ──────────────────────────────────────────────────────
    private static ?\Illuminate\Foundation\Application $app   = null;
    private static ?\KrubiK\Krubot                     $bot   = null;
    private static bool                                $booted = false;

    /** @var array<string,string>  پلتفرم → توکن */
    private static array $pendingTokens = [];

    /** @var array<class-string|\KrubiK\Krubot>  Nexus هایی که باید ثبت شوند */
    private static array $pendingNexuses = [];

    /** @var string|null  پوشه‌ای که باید auto-discover شود */
    private static ?string $nexusDirectory = null;

    // ── SynapticSurgeProtocol constants (همان مقادیر SSP اصلی) ───────────────
    private const SSP_LOCK_KEY = 'krubik:ssp_refractory_lock';
    private const SSP_LOCK_TTL = 45;
    private const LAZARUS_LOCK_PREFIX = 'krubik:lazarus_lock:';

    // ── idempotency config ────────────────────────────────────────────────────
    private const DEDUP_TTL_MIN = 2; // دقیقه

    // =========================================================================
    //  PUBLIC CONFIGURATION API
    // =========================================================================

    /**
     * تعریف توکن برای یک پلتفرم.
     *
     *   HyperionLink::token('tg', 'BOT_TOKEN');
     *   HyperionLink::token('@');   // از config/krubot.php بخوان
    */
    public static function token(string $platform, string $token = ''): void
    {
        if ($platform === '@') {
            // signal که از کانفیگ بخواند — Nemesis خودش handle می‌کند
            return;
        }
        self::$pendingTokens[$platform] = $token;
    }

    /**
     * ثبت یک Nexus class (یا instance) برای بارگذاری.
     *
     *   HyperionLink::nexus(\App\Nexus\GamePanelNexus::class);
    */
    public static function nexus(string|object $nexus): void
    {
        self::$pendingNexuses[] = $nexus;
    }

    /**
     * Auto-discover همه Nexus های یک پوشه.
     *
     *   HyperionLink::nexusesIn(app_path('Nexus'));
    */
    public static function nexusesIn(string $directory): void
    {
        self::$nexusDirectory = $directory;
    }

    /**
     * دسترسی مستقیم به instance بات (برای تعریف handler های procedural).
     * باید بعد از bootstrap و قبل از dispatch فراخوانی شود.
    */
    public static function bot(): \KrubiK\Krubot
    {
        // ── Fast path: قبلاً resolve شده ─────────────────────────────────────
        if (self::$bot !== null) {
            return self::$bot;
        }

        // ── Ultra-fast: از $app که خودمان ذخیره کردیم ───────────────────────
        if (self::$app !== null && self::$app->bound(\KrubiK\Krubot::class)) {
            return self::$bot = self::$app->make(\KrubiK\Krubot::class);
        }

        // ── Fallback (Laravel 12+ Ultra-Performant) ─────────────────────────
        //  از Container::getInstance() مستقیم استفاده می‌کنیم — بدون overhead
        //  helper function app() — و instanceof Application برای امنیت.
        $container = \Illuminate\Container\Container::getInstance();

        if ($container instanceof \Illuminate\Contracts\Foundation\Application
            && $container->bound(\KrubiK\Krubot::class)) {
            return self::$bot = $container->make(\KrubiK\Krubot::class);
        }

        // ── اگر Octane/Swoole app context متفاوت است ───────────────────────
        if (function_exists('app')) {
            try {
                $app = app();
                if ($app instanceof \Illuminate\Contracts\Foundation\Application
                    && $app->bound(\KrubiK\Krubot::class)) {
                    return self::$bot = $app->make(\KrubiK\Krubot::class);
                }
            } catch (\Throwable) { /* ignore */ }
        }

        if (self::$bot === null) {
            throw new \RuntimeException(
                'HyperionLink::bot() باید پس از bootstrap و قبل از process() فراخوانی شود.' . PHP_EOL .
                'HyperionLink::bot() requires a bootstrapped Laravel application. ' .
                'Ensure `bootstrap/app.php` is loaded before calling ' .
                'Krubot::Dispatcher() / Krubot::dp() / HyperionLink::bot().'
            );
        }

        return self::$bot;
    }

    // =========================================================================
    //  MAIN ENTRY POINT
    // =========================================================================

    /**
     * قلب اصلی — همه چیز از اینجا شروع می‌شود.
     * رفتار کاملاً یکسان با QuantumGatewayController::handleWebhook()
    */
    public static function process(
        \Illuminate\Foundation\Application $app,
        \Illuminate\Contracts\Http\Kernel  $kernel
    ): void {
        self::$app = $app;

        // ── Bootstrap Laravel kernel (middleware stack + bindings) ─────────
        // ── request captures + kernel routing ────────────────
        $laravelRequest = \Illuminate\Http\Request::capture();
        $kernel->handle($laravelRequest); // bindings را آماده می‌کند

        // ── Boot engine ───────────────────────────────────────────────────
        self::boot();

        // ── Process ───────────────────────────────────────────────────────
        // Quantum Pipeline (۶ فاز)
        $jsonResponse = self::processRequest($laravelRequest);

        // ── Send response ─────────────────────────────────────────────────
        // ═══ CRITICAL LINE: پاسخ را به پلتفرم بفرست، کانکشن را ببند ═════
        // ── پاسخ را به کلاینت بفرست ─────────────────────────────────────
        //     ⚡ اینجا Symfony's Response::send() خودش fastcgi_finish_request()
        //     را صدا می‌زند → کانکشن بسته می‌شود، پلتفرم پاسخ را دارد
        $jsonResponse->send();
        // ⚡ Client has response NOW. Everything below is free-of-charge.

        // ── Terminate (SSP — post-response defibrillator) ─────────────────
        // ── Kernel Terminate (middleware cleanup, session close, ...) ────
        //    (fast — typically <1ms)
        //     ⚠️ اگر SSP در middleware stack ثبت باشد، این خط SSP::terminate()
        //     را صدا می‌زند → revivalResurrection() اجرا می‌شود
        $kernel->terminate($laravelRequest, $jsonResponse);

        // ── ⚡ THE DIVINE SPARK — Lazarus Defibrillator ⚡ ──────────────────────
        //     - اگر از قبل، SSP را اجرا کرده باشد → Cache::add lock
        //       قبلاً گرفته شده → این خط no-op است (سریع)
        //     - اگر middleware ثبت نشده باشد → این خط SSP را اجرا می‌کند
        //     - در هر دو حالت: بعد از send() اجرا می‌شود 
        //      پس پلتفرم/تلگرام بیخودی منتظر نمی‌ماند
        \KrubiK\Middlewares\SynapticSurgeProtocol::emp($jsonResponse);
    }

    // =========================================================================
    //  PRIVATE INTERNALS
    // =========================================================================

    /**
     * یک‌بار boot شدن engine + اعمال token ها و nexus های pending
    */
    private static function boot(): void
    {
        if (self::$booted) return;
        self::$booted = true;

        /** @var \KrubiK\Krubot $bot */
        $bot = null;

        // ── Fast path: قبلاً resolve شده ────
        if (self::$bot === null) {
            $bot = self::$app->make(\KrubiK\Krubot::class);
            self::$bot = $bot;
        }
        else {
            $bot = self::$bot;
        }

        // اعمال توکن‌های override شده
        foreach (self::$pendingTokens as $platform => $token) {
            // Nemesis / KrubotManager را آگاه می‌کنیم
            try {
                /** @var \KrubiK\Drivers\Nemesis $nemesis */
                $nemesis = self::$app->make('krubot.manager');
                $nemesis->primeEnforcer($platform);
            } catch (\Throwable) { /* اگر Nemesis bind نبود، ادامه می‌دهیم */ }
        }

        // بارگذاری Nexus های فردی
        foreach (self::$pendingNexuses as $nexus) {
            $bot->integrateNexus($nexus, false);
        }

        // Auto-discover از پوشه
        if (self::$nexusDirectory !== null) {
            $bot->discoverAndIntegrateNexuses(self::$nexusDirectory, false);
        }

        $bot->finalizeRouting();
    }

    /**
     * =======================================================================
     *  THE QUANTUM PROCESS PIPELINE  (شبیه‌سازی دقیق QuantumGatewayController)
     * =======================================================================
     *
     *  PHASE 1  — Identity Resolution      (Nemesis: Who is at the gate?)
     *  PHASE 2  — Payload Guard            (empty payload → ignored)
     *  PHASE 3  — Flash Idempotency        (raw ID duplicate check)
     *  PHASE 4  — Standardize / Forge DTO (UniversalInboundUpdate::forge)
     *  PHASE 5  — Deep Validation          (DTO self-validation + fallback dedup)
     *  PHASE 6  — Dispatch                 (Queue async یا sync)
    */
    private static function processRequest(
        \Illuminate\Http\Request $request
    ): \Illuminate\Http\JsonResponse {

        // ── استخراج dependency های core ───────────────────────────────────
        /** @var \KrubiK\Drivers\Nemesis $manager */
        $manager = self::$app->make('krubot.manager');

        // =====================================================================
        //  PHASE 1: IDENTITY RESOLUTION
        // =====================================================================
        $platform      = $manager->platform();
        $operativeName = $manager->currentOperative();
        $driverName    = $manager->getDefaultDriver();

        if ($platform === null || $platform->matches(\KrubiK\Enums\Platform::Web(), \KrubiK\Enums\Platform::Cli())) {
            \KrubiK\Helpers\AmethystMatrix::warning('HyperionLink: unidentified platform.', [
                'operative' => $operativeName,
                'path'      => $request->path(),
            ]);
            return response()->json(['status' => 'unidentified_platform'], 200);
        }

        $platformName = (string) $platform;

        // =====================================================================
        //  PHASE 2: PAYLOAD GUARD
        // =====================================================================
        $payload = $request->all();

        if (empty($payload)) {
            \KrubiK\Helpers\AmethystMatrix::warning('HyperionLink: empty payload.', [
                'platform' => $platformName,
            ]);
            return response()->json(['status' => 'ignored_empty'], 200);
        }

        // =====================================================================
        //  PHASE 3: FLASH IDEMPOTENCY CHECK  ⚡
        // =====================================================================
        $rawMsgId = QuantumGatewayController::extractQuickId($platformName, $payload);

        if ($rawMsgId !== null && QuantumGatewayController::isDuplicate((string) $rawMsgId, $driverName)) {
            return response()->json(['ok' => true, 'status' => 'duplicate_fast_fail']);
        }

        // =====================================================================
        //  PHASE 4: PAYLOAD STANDARDIZATION (The Alchemist)
        // =====================================================================
        try {
            $dto = \KrubiK\DTOs\UniversalInboundUpdate::forge($payload);
        } catch (\Throwable $e) {
            \KrubiK\Helpers\AmethystMatrix::error(
                "HyperionLink Forge Error [{$driverName}]: " . $e->getMessage()
            );
            return response()->json(['status' => 'error_structure'], 200);
        }

        // =====================================================================
        //  PHASE 5: DEEP VALIDATION + FALLBACK IDEMPOTENCY
        // =====================================================================
        if (!$dto->isValid()) {
            \KrubiK\Helpers\AmethystMatrix::warning('HyperionLink: invalid structure.', [
                'operative' => $operativeName,
                'platform'  => $platformName,
            ]);
            return response()->json(['status' => 'ignored_invalid'], 200);
        }

        // بررسی duplicate از طریق signature DTO (اگر raw ID در دسترس نبود)
        if ($rawMsgId === null && QuantumGatewayController::isDuplicate($dto->signature(), $driverName)) {
            return response()->json(['ok' => true, 'status' => 'duplicate_dto_check']);
        }

        \KrubiK\Helpers\AmethystMatrix::debug('HyperionLink: inbound resolved.', [
            'operative' => $operativeName,
            'platform'  => $platformName,
            'driver'    => $driverName,
            'msg_id'    => $rawMsgId,
        ]);

        // =====================================================================
        //  PHASE 6: DISPATCH  (Queue یا Sync — مثل QuantumGateway)
        // =====================================================================
        $job = new \KrubiK\Jobs\HandleDriverUpdate(
            dto:           $dto,
            driverName:    $driverName,
            platformName:  $platformName,
            operativeName: $operativeName,
        );

        QuantumGatewayController::dispatchConditionally($job, $request);

        return response()->json([
            'status'    => QuantumGatewayController::shouldDispatchSync($request) ? 'processed_sync' : 'queued',
            'operative' => $operativeName,
            'platform'  => $platformName,
            'driver'    => $driverName,
        ], 200);
    }
}

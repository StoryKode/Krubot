<?php

// Upload This into :: public_html/laravel-dir/public/bot-point.php [or your custom name or make different files for different bots!]
// Then Set Webhook Points to `bot-point.php` [or your custom script name]

/**
 * public/bot-point.php — Procedural Script EntryPoint نمونه
 *
 * - bootstrap لاراول اینجا انجام می‌شود (نه در کلاس)
 * - کلاس HyperionLink از vendor autoload می‌شود
 * - توکن‌ها از config/krubot.php خوانده می‌شوند
*/

// .<<<|[ #MandatorySection :: BEGIN
// ─────────────────────────────────────────────────────────────────────────────
//  BOOTSTRAP LARAVEL
//     (اگر این فایل داخل public/ لاراول است به جای __DIR__ مسیر صحیح را بده)
// ─────────────────────────────────────────────────────────────────────────────
define('KRUBOT_WEBHOOK_START', microtime(true));

require __DIR__ . '/../vendor/autoload.php';
$app    = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

// ═══ importها ═════════════════════════════════════════════════════════
use KrubiK\Krubot;
use KrubiK\WebHook\HyperionLink;
// :: #MandatorySection ]|>>>. END

// Import what you really need
use KrubiK\Filters\F;
use const KrubiK\Filters\F;

use KrubiK\Enums\Signal;
use KrubiK\Attributes\WarLord;
use KrubiK\Helpers\AmethystMatrix;
use KrubiK\Facades\Article;
use KrubiK\Keyboard\PowerButton;


// ═══ ثبت handlerها روی singleton ═══════════════════════════════════════
//  Krubot::Dispatcher() || dp() → HyperionLink::bot() → Container::getInstance()
//  → همان singleton که process() بعداً استفاده می‌کند اما قابل Mutate&|Trace توسط HyperionLink
$bot = Krubot::dp('telegram_support', 'botToken:123456787978977897464'); // #MandatorySection


// <<<!- HERE IS THE START OF YOUR CUSTOM BOT HANDLERS

$bot->onCommand('start', static function (#[WarLord] Krubot $bot): void {
    $user = $bot->user();
    $article = Article::headline("👋 خوش اومدی {$user['first_name']}!")
        ->line("این بات روی چند پلتفرم همزمان کار می‌کنه.")
        ->separator()
        ->takeOver(bold("پلتفرم فعلی: ")->takeOver(italic($bot->resolveCurrentPlatform())));

    $bot->reply($article)
        ->attachKeyboard(fn ($kb) => $kb
            ->row(fn ($row) => $row
                ->add(PowerButton::make('📋 منو اصلی')->col(6)->action('menu'))
            )
        )
        ->send();
});

$bot->onAction('menu', static function (#[WarLord] Krubot $bot): void {
    $bot->reply('منو اصلی 📋')->send();
});

$route = $bot->onCommand('register', fn()=>null);
// OR
$route = $bot->onCommand('register');
// ;)
$route->appendAction(static function (#[WarLord] Krubot $bot): void {
    $bot->reply('📝 نام کامل خود را وارد کنید:')->send();
    $bot->now('collecting_name');
});

$bot->onType(Signal::Text)
    ->whenGuard('collecting_name')
    ->action(static function (#[WarLord] Krubot $bot): void {
        $name = $bot->cleanText();
        $bot->userStorage()->set('reg_name', $name);
        $bot->reply("👍 ممنون {$name}!\nحالا شماره موبایل:")->send();
        $bot->now('collecting_phone');
    });

$bot->onType(Signal::Text)
    ->whenGuard('collecting_phone')
    ->action(static function (#[WarLord] Krubot $bot): void {
        $phone = $bot->cleanText();
        $name  = $bot->userStorage()->get('reg_name');

        \App\Models\User::updateOrCreate(
            ['bot_id' => $bot->senderId()],
            ['name' => $name, 'phone' => $phone]
        );

        AmethystMatrix::whisper('New registration', compact('name', 'phone'));

        $bot->now('collecting_phone', null);
        $bot->reply("✅ ثبت‌نام کامل شد!")->send();
    });


// onMessage() + Multi-Action Routing
    // Pure Narrative Chaining + Cross-Context NeuroVault (hyd)

// Note! operation/source names may be updated in newer Versions, this code just trying to show you how to use `onMessage()`
$route =
$bot->onMessage(
        F::chat()->type->eq('supergroup')->and(

            // Condition #1
            F::from()->is_bot->isFalse(),

            // Condition #2
            F::text()->trim()->lower()->startsWithAny(['/promote', '!promote'])
                ->or(
                    F->replyToMessage()->exists(),
                    F->text->trim()->equals('ارتقا')
                ),

            /** // Condition #3 =>
             * Based-on ::
             *         Cross-context dynamic resolution against runtime ContextBag/Tenant!
             * 
             * @see \KrubiK\Filters\Core\MagicFilter::hyd()
            */
            F::from()->id->Among(
                F->tenant->botInfo->superAdminIds->hyd()
            )
        )
);

// Multi-Action Binding, to any callable/invokable ;)
$route->action(PromoteUserHandlerB::class);
$route->action(PromoteUserHandlerA::class);
$route->action([PromoteHandler::class, 'userPromote']); // Main Action [LIFO] , then PromoteUserHandlerA::__invoke(), then PromoteUserHandlerB::__invoke()

// Note! `action()` method also switches Primary-Handler, if you just want to push at end of handlers-list use `appendAction` method

$bot->fallback(static function (#[WarLord] Krubot $bot): void {
    $bot->reply("❓ دستور نامشخص. /start را بزنید.")->send();
});

// END OF YOUR BOT HANDLERS !->>>

// #MandatorySection ::
// ═══ اجرای پردازش ═════════════════════════════════════════════════════
HyperionLink::process($app, $kernel);

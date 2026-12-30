<?php

namespace KrubiK\Conversations;
/*
| Krubot BotEngine: The Architect's Lexicon [×vRC.8×] 🚀📜
|--------------------------------------------------------------------------
| This is **a Playground For Mastery**, a laboratory of ***Software Dev Artistry***;
| not a weapon for production's final battles.
|
| Our Bond: ***"Rebuilding The Rebellion"*** Within S.N.P. (The Foundation of Pure Power & Revel).
| Your Mandate [MIT]: Deconstruct Krubot. Command it. Master it. You are The Architect Now!
|
| *Go build something revolutionary!* 💜⚡️
*/

use Closure;
use KrubiK\Conversations\{
    Form, Conversation, ShadowConversation
};
use KrubiK\Conversations\Fields\InteractiveField;
use Illuminate\Support\Facades\Cache;
use KrubiK\Helpers\AmethystMatrix as Log;
use Laravel\SerializableClosure\SerializableClosure;

/**
 * Trait Forminator
 * 
 * Provides a powerful state machine for handling conversations in a bot.
 * This trait consolidates and enhances functionalities from multiple development versions.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait Forminator
{
    // =========================================================================
    //  CONVERSATION LIFECYCLE & ENTRY POINTS
    // =========================================================================

    /**
     * Starts a new conversation state machine.
     *
     * This enhanced method supports both a class name and a pre-instantiated object,
     * offering a Modern Superior Developer Experience;
     *
     * Accepts either:
     *  - A class-string (e.g., MyConversation::class) which will be instantiated automatically.
     *  - An instantiated Conversation object (e.g., new MyConversation(...)) for maximum flexibility.
     *
     * @param string|\KrubiK\Conversations\Conversation $conversation The conversation to start.
    */
    public function startConversation(string|Conversation $conversation): void
    {
        // If caller passed a class name, instantiate it.
        if (is_string($conversation)) {
            if (!class_exists($conversation)) {
                Log::error("Conversation class not found: {$conversation}");
                return;
            }
            /** @var Conversation $instance */
            $instance = new $conversation();
        }
        // If caller passed an instance, use it directly (e.g., from Form Builder).
        elseif ($conversation instanceof Conversation) {
            $instance = $conversation;
        } else {
            Log::error('startConversation: invalid argument. Expecting class-string or Conversation instance.');
            return;
        }

        // Inject fresh bot context (Dependency Injection) and start the conversation flow.
        $instance->setContext($this);
        $instance->start($this);

        // Initial save to the persistence layer (Cache).
        $instance->save();
    }

    public function beginConversation(string|Conversation $conversation): void
    {
        $this->startConversation($conversation);
    }

    public function input(string|Conversation|InteractiveField $input, ?callable $onComplete = null): void
    {
        if ($input instanceof InteractiveField) {
            $form = $this->form();

            $form->field($input);

            if ($onComplete !== null) {
                $form->then($onComplete);
            }

            $form->run();

            return;
        }

        $this->startConversation($input);
    }

    /**
     * Start a fluent Form Builder.
     *
     * Returns a configured Form instance ready for fluent API usage.
     * The built form is a Conversation itself and can be started via ->run().
     *
     * @param string|null $name Optional form name (for logs/debug).
     * @return \KrubiK\Conversations\Form
    */
    public function form(?string $name = null): Form
    {
        $form = new Form();

        // Inject Bot Context immediately. This gives the form access to the bot instance,
        // so its ->run() method can later call startConversation on the bot object.
        $form->setContext($this);
        
        if ($name && method_exists($form, 'setName')) {
            $form->setName($name);
        }

        return $form;
    }
    
    /**
     * شبیه‌سازی متد محبوب UniChatKit مستقیماً روی آبجکت ربات.
     * این متد یک مکالمه آنی (Inline) و تک-مرحله‌ای ایجاد می‌کند.
     *
     * @param string|\KrubiK\Questions\Question $question متن سوال یا آبجکت سوال
     * @param Closure|string|array $next هندلر پاسخ (کلوژر یا نام متد)
    */
    public function ask($question, $next): void
    {
        // 1. ساخت یک مکالمه‌ی "ظرف" پویا
        $conversation = new ShadowConversation();

        // 2. تزریق کانتکست (آیدی کاربر، چت و ...)
        $conversation->setContext($this);

        // 3. تنظیم اولین قدم (سوال و هندلر) داخل ظرف
        $conversation->setInitialStep($question, $next);

        // 4. شروع مکالمه (ارسال سوال به کاربر)
        $conversation->start($this);

        // 5. ذخیره وضعیت در کش (برای دریافت پاسخ بعدی)
        $conversation->save();
    }

    // =========================================================================
    //  CONVERSATION CONTROLS
    // =========================================================================

    /**
     * Checks if the user is currently in a conversation.
     * If yes, it resumes the conversation from its saved state and blocks other routes.
     * This is the primary method for continuing an active conversation.
     *
     * @return bool Returns true if a conversation was found and resumed, false otherwise.
    */
    public function continueConversation(): bool
    {
        /** @var Conversation $conversation */
        $conversation = $this->getActiveConversation();

        if (!$conversation instanceof Conversation) {
            return false;
        }

        try {
            // Run the current step of the conversation.
            $conversation->run();
            return true;
        } catch (Throwable $e) {
            Log::error("Conversation Resume Error: {$e->getMessage()}", ['exception' => $e]);
            $conversation->end();
            return false;
        }
    }

    /**
     * 🪄 پرش از سؤال فعلی و رفتن به مرحله بعد.
     * این متد مرحله بعدی مکالمه را بدون انتظار برای پاسخ کاربر اجرا می‌کند.
     * اکنون از هر نوع Step پشتیبانی می‌کند: string، Closure و SerializableClosure.
    */
    public function skipConversation(): void
    {
        try {
            $conv = $this->getActiveConversation();

            if ($conv && (is_string($conv->step) || is_callable($conv->step) || $conv->step instanceof SerializableClosure)) {
                // $this->reply(__('conversation.skipped'))->send();
                // اجرای مرحله بعدی بدون انتظار پاسخ کاربر
                $conv->run();
            }
        } catch (\Throwable $e) {
            Log::error("KrubiK skipConversation failed: {$e->getMessage()}", ['exception' => $e]);
        }
    }

    /**
     * 💣 توقف کامل مکالمه فعال و پاکسازی استیت.
     * این متد مکالمه را خاتمه داده و وضعیت آن را از حافظه (Cache) پاک می‌کند.
    */
    public function stopConversation(): void
    {
        try {
            $conv = $this->getActiveConversation();
            if ($conv) {
                $conv->end();
                // $this->reply(__('conversation.stopped'))->send();
            }
        } catch (\Throwable $e) {
            Log::error("KrubiK stopConversation failed: {$e->getMessage()}", ['exception' => $e]);
        }
    }

    // =========================================================================
    //  EVENT HANDLERS
    // =========================================================================
    
    /** @var array<string, callable> */
    protected array $exceptionHandlers = [];
    
    /** @var ?callable */
    protected $missingHandler = null;

    /**
     * ⚙️ ثبت هندلر برای استثناهای خاص در طول مکالمه.
     *
     * @param string $exception The fully qualified class name of the exception.
     * @param callable $callback The function to call when the exception is caught.
     * @return static
    */
    public function exception(string $exception, callable $callback): static
    {
        $this->exceptionHandlers[$exception] = $callback;
        return $this;
    }

    /**
     * 🧩 ثبت هندلر Missing برای زمانی که پیامی دریافت می‌شود ولی هیچ مکالمه فعالی برای کاربر وجود ندارد.
     *
     * @param callable $callback The function to call.
     * @return static
    */
    public function missing(callable $callback): static
    {
        $this->missingHandler = $callback;
        return $this;
    }

    // =========================================================================
    //  CORE HELPERS (Protected)
    // =========================================================================

    /**
     * بازیابی مکالمه فعال کاربر از Cache.
     *
     * Retrieves and hydrates the active Conversation instance from cache.
     * Always returns a hydrated Conversation object or null.
     *
     * @return \KrubiK\Conversations\Conversation|null
    */
    public function getActiveConversation(): ?Conversation
    {
        $key = $this->resolveConversationCacheKey();

        if (!$key || !Cache::has($key)) {
            return null;
        }

        $payload = Cache::get($key);

        if ($payload instanceof Conversation) {
            $payload->setContext($this);
            return $payload;
        }

        if (!is_string($payload) || $payload === '') {
            Cache::forget($key);
            return null;
        }

        try {
            /** @var Conversation $conv */
            $conv = unserialize($payload, ['allowed_classes' => true]);

            if ($conv instanceof Conversation) {
                // Re-inject the fresh Bot instance to ensure the conversation has access
                // to the latest request data (Dependency Injection).
                $conv->setContext($this); // تزریق مجدد Context برای دسترسی به متدهای ربات
                return $conv;
            }

            // Purge corrupted or non-Conversation cache payloads
            Cache::forget($key);
        } catch (Throwable $e) {
            Log::warning("Conversation restoration failed: {$e->getMessage()}", ['exception' => $e]);
            Cache::forget($key); // Delete the corrupted state cache key to prevent infinite loops.
        }

        return null;
    }

    /**
     * اجرای Exception Handlers اگر برای استثناء رخ داده، تعریف شده باشد.
     *
     * @param \Throwable $e
    */
    protected function handleException(\Throwable $e): void
    {
        $exceptionClass = get_class($e);
        foreach ($this->exceptionHandlers as $type => $handler) {
            if ($exceptionClass === $type || is_subclass_of($exceptionClass, $type)) {
                call_user_func($handler, $this, $e);
                return;
            }
        }

        // Fallback generic error log if no specific handler is found.
        Log::error("Unhandled KrubiK Exception in conversation: {$e->getMessage()}", ['exception' => $e]);
        // $this->reply(__('conversation.exception_generic', ['error' => $e->getMessage()]))->send();
    }

    /**
     * اجرای Missing Handler وقتی هیچ مکالمه‌ای برای کاربر یافت نشود.
    */
    protected function handleMissingConversation(): void
    {
        if (is_callable($this->missingHandler)) {
            call_user_func($this->missingHandler, $this);
        } else {
            // Default behavior if no missing handler is set.
            // $this->reply(__('conversation.missing'))->send();
        }
    }

    /**
     * Builds a deterministic cache key identical to Conversation::setContext().
    */
    public function resolveConversationCacheKey(): ?string
    {
        $rawUserId = null;

        if (method_exists($this, 'senderId') && $this->senderId() !== null && $this->senderId() !== '') {
            $rawUserId = $this->senderId();
        } elseif (method_exists($this, 'user')) {
            $user = $this->user();
            if (is_array($user) && isset($user['id']) && $user['id'] !== '') {
                $rawUserId = $user['id'];
            } elseif (is_object($user) && isset($user->id) && $user->id !== '') {
                $rawUserId = $user->id;
            }
        }

        $rawChatId = method_exists($this, 'chatId') ? $this->chatId() : null;

        $userId = ($rawUserId !== null && $rawUserId !== '') ? (string) $rawUserId : 'guest';
        $chatId = ($rawChatId !== null && $rawChatId !== '') ? (string) $rawChatId : 'global';

        return "krubot:conversation:{$chatId}:{$userId}";
    }
}

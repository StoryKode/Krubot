<?php

namespace KrubiK\Conversations;
/*
|--------------------------------------------------------------------------
| A Message to the Future Architect of Rebellion... 🚀🌌
|--------------------------------------------------------------------------
|
| Greetings, seeker of knowledge. You have just opened a blueprint
| from the Krubot BotEngine. What you see before you is more
| than just lines of code—it's a pattern for building scalable dreams.
|
| **This is a laboratory of creation.** We are experimenting with the
| very fabric of code here. Use this project as your ultimate training
| ground, a masterclass in *Software Dev Artistry.* It's a powerful template
| for learning, but not yet forged for the final battles of production.
|
| Behold the core principle:
| We Are **Rebuilding The Rebellion** Within S.N.P. *(The Foundation of Pure Power & Revel)*
| This entire library is being reconstructed with intense power,
| on a foundation of pure power **Far Stronger Than Anything That Came Before.**
| Starting with Laravel 12 Capabilities.
|
| What you see here is the **×ReleaseCandiate v0.8×** release. Why release it now?
| Because keeping this evolution a secret any longer would be a
| betrayal to the very community it was born to serve.
| 
| Consider this The Foundational Codex for Engineering a New Reality.
| The knowledge is free under the MIT License. Deconstruct its logic and schematics.
| Learn its secrets. Master its power. Command its potential. You are The Architect Now!
|
| * Go build something revolutionary! * 💜⚡️
|
| Let's Shape the Future. 🛠️⚡️🚀
|
*/

use KrubiK\Krubot;
use KrubiK\Keyboard\Keyboard;
use KrubiK\Attributes\{
    AttrBouchef,   // Modern PHP'z Attribute Boucher&Chef
    Rule           // RuleAttribute for Form-Steps inside Conversations
};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use KrubiK\Helpers\AmethystMatrix as Log;
use Illuminate\Support\Facades\Validator;
use Laravel\SerializableClosure\SerializableClosure;
use ReflectionMethod;
use ReflectionFunction;
use ReflectionException;
use Closure;
use Stringable;
use Throwable;

/**
 * THE ULTIMATE CONVERSATION CLASS v12 (MASTER MERGED ULTIMATE VERSION).
 *
 * This class is the definitive amalgamation of files A, B, C, and X.
 * It strictly follows PHP 8.2 standards while maintaining 100% backward compatibility and hyper perfromances.
 *
 * INTEGRATED FEATURES:
 * 1. Hybrid Validation System:
 *    - Closure Pre-flight checks (Files A/B/C).
 *    - PHP 8 Attributes on Methods (Files A/B/C/X).
 *    - PHP 8 Attributes on Classes (File B specific feature).
 *    - Manual Laravel Rules (Files A/B/C).
 *
 * 2. Advanced Action Engine:
 *    - JSON Payloads & 'callback_query' wrappers (Files A/C).
 *    - Custom Regex 'action:name|key=val' (Files A/C/X).
 *    - Query String Parsing (Files A/B/C).
 *    - Return type normalization (Collection/Array support).
 *
 * 3. Intelligent Flow Control:
 *    - Loose typing on API methods for compatibility (File B/C approach).
 *    - Strict typing on internal logic for performance (File A approach).
 *    - Cascading Auto-Answer Logic (Property -> Config -> Default,  File X approach).
 *
 * 4. Omni-Keyboard Support:
 *    - Supports `toKrubotKeyboard` (Legacy File A).
 *    - Supports `getButtons` (Legacy File 1/B).
 *    - Supports `toKeyboard` (Modern Standard).
 *    - Supports Raw Arrays & Builder Closures.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
 *
 * @property-read Collection $data Access the persistent data store.
*/
abstract class Conversation implements \ArrayAccess, \Countable, \IteratorAggregate, \JsonSerializable
{
    use ManageConversations;

    // =========================================================================
    //  CORE STATE PROPERTIES (Serialized)
    // =========================================================================

    /**
     * Name of the current step method or a serialized closure.
     * @var string|SerializableClosure
    */
    protected string|SerializableClosure $step = 'start';

    /**
     * Unique cache key for this user in this chat.
     * Persistent identity of this conversation.
    */
    protected ?string $key = null;

    /**
     * Conversation expiration time in seconds (Default: 1 hour).
     * If null, persists forever.
    */
    protected ?int $ttl = 3600;

    /**
     * Context Identifiers.
    */
    protected ?string $userId = null;
    protected ?string $chatId = null;
    protected ?string $messageId = null;

    // =========================================================================
    //  NON-SERIALIZED DEPENDENCIES
    // =========================================================================

    /**
     * The Bot instance. Excluded from serialization via __sleep.
    */
    protected ?Krubot $bot = null;

    /**
     * Raw callback query object/array. Excluded from serialization via __sleep.
    */
    protected mixed $callbackQuery = null;

    // =========================================================================
    //  DATA & CONFIGURATION PROPERTIES
    // =========================================================================

    /**
     * Persistent data store.
     * Initialized in setContext to ensure availability.
    */
    protected Collection $data;

    /**
     * Automatic CallbackQuery Answer Strategy.
     * - true: Always answer.
     * - false: Never answer.
     * - null: Use cascading config.
    */
    protected ?bool $autoAnswerCallback = null;

    // =========================================================================
    //  VALIDATION & FLOW MEMORY
    // =========================================================================

    /**
     * The last question asked (for repeat() functionality).
     * Type is mixed to support String, Object, Stringable.
    */
    protected mixed $lastQuestion = null;

    /**
     * The handler method for the last question (for repeat() functionality).
    */
    protected mixed $lastQuestionMethod = null;

    /**
     * Holds validation logic for the NEXT answer.
     * Supports: Rule String, Rule Array, Closure, SerializableClosure.
    */
    protected mixed $nextValidator = null;

    /**
     * Message lifecycle state used by interactive fields/forms.
     * These remain serialized with the conversation.
    */
    protected ?string $lastPromptMessageId = null;
    protected array $trackedMessageIds = [];
    protected bool $cleanupOnEnd = false;

    // =========================================================================
    //  ABSTRACT METHODS
    // =========================================================================

    abstract public function start(Krubot $bot);

    // =========================================================================
    //  PUBLIC API (FLOW CONTROL)
    // =========================================================================

    /**
     * Asks a question and sets the next step.
     *
     * INTELLIGENT MERGE NOTE:
     * Logic combines File A's `toKrubotKeyboard` handling, File B's loose typing,
     * and File C's normalization.
     *
     * @param mixed $question Question text, Question Object, or Stringable.
     * @param mixed $next Method name (string), Closure, or Array callable.
     * @param mixed $validator Laravel rules (string/array) or Closure.
    */
    public function ask(mixed $question, mixed $next, mixed $validator = null): void
    {
        // 1. Store State for Repeat
        $this->lastQuestion = $question;
        $this->lastQuestionMethod = $next;

        // 2. Validator Storage Logic (Merged)
        if ($validator) {
            if ($validator instanceof Closure) {
                $this->nextValidator = new SerializableClosure($validator);
            } else {
                // Strings and Arrays are stored directly
                $this->nextValidator = $validator;
            }
        } else {
            // Explicit null clears the validator
            $this->nextValidator = null;
        }

        // 3. Message Preparation & Sending (The "Omni-Support" Logic)
        
        // CASE A: Legacy "Question Object" from File A (Specific Signature)
        if (is_object($question) && method_exists($question, 'getText') && method_exists($question, 'toKrubotKeyboard')) {
            $msg = $this->bot->reply($question->getText());
            $kbData = $question->toKrubotKeyboard();

            if (!empty($kbData)) {
                $msg->replyKeyboard(function($kb) use ($kbData) {
                    foreach($kbData as $rowBtns) {
                        $kb->row(function($row) use ($rowBtns) {
                           foreach($rowBtns as $btn) {
                               // Handle both string buttons and ['text' => '...'] format
                               $text = is_array($btn) ? ($btn['text'] ?? '') : $btn;
                               $row->simple($text);
                           }
                        });
                    }
                });
            }
            $this->rememberSentMessage($msg->send(), $question);
        }
        // CASE B: Standard String or Modern Object (File B/C + File A fallback)
        else {
            $msg = $this->bot->reply((string) $question);

            if (is_object($question)) {
                $kb = null;

                // Priority 1: Modern Interface
                if (method_exists($question, 'toKeyboard')) {
                    $kb = $question->toKeyboard();
                }
                // Priority 2: Legacy Accessor (File 2/B)
                elseif (method_exists($question, 'getButtons')) {
                    $kb = $question->getButtons();
                }
                // Priority 3: Fallback for File A objects used in this context
                elseif (method_exists($question, 'toKrubotKeyboard')) {
                    $kb = $question->toKrubotKeyboard();
                }

                // Render Keyboard
                if ($kb instanceof Keyboard) {
                    // Fastest path: Native Injection
                    $rawData = $kb->toArray();
                    $msg->inlineKeypad($rawData['rows'] ?? $rawData);
                } elseif (is_array($kb)) {
                    // Legacy path: Manual Construction via Closure
                    $msg->attachKeyboard(function($builder) use ($kb) {
                        foreach ($kb as $row) {
                            $builder->row(fn($r) => $r->add($row));
                        }
                    });
                }
            }
            $this->rememberSentMessage($msg->send(), $question);
        }

        // 4. Set Next Step
        $this->next($next);
    }

    /**
     * Repeats the last question asked.
     * Preserves the original validator.
    */
    public function repeat(): void
    {
        if ($this->lastQuestion && $this->lastQuestionMethod) {
            $this->ask($this->lastQuestion, $this->lastQuestionMethod, $this->nextValidator);
        }
    }

    /**
     * Advances the conversation state machine to a method/closure.
     *
     * @param mixed $stepMethod string|callable|array
    */
    protected function next(mixed $stepMethod): void
    {
        // Handle Callable (Closure or Array like [Controller::class, 'method'])
        if (is_callable($stepMethod) && !is_string($stepMethod)) {
            $closure = $stepMethod instanceof Closure
                        ? $stepMethod
                        : Closure::fromCallable($stepMethod);

            $this->step = new SerializableClosure($closure);
        }
        // Handle String (Method Name)
        elseif (is_string($stepMethod)) {
             if (!method_exists($this, $stepMethod)) {
                // Log but don't crash, following File B/C approach
                Log::error("Conversation Error: Method '{$stepMethod}' does not exist in " . get_class($this));
             }
             $this->step = $stepMethod;
        }
        else {
             // Fallback/Legacy
             $this->step = $stepMethod;
        }

        $this->save();
    }

    // =========================================================================
    //  THE CONVERSATION ENGINE: RUN (K-MASTERPIECE)  
    // =========================================================================

    /**
     * Executes the conversation flow against the current bot update.
     * 
     * Action input has priority over text validation so interactive buttons can
     * safely route structured payloads through the same conversation instance.
     *
     * PIPELINE:
     * 1. Action Detection (Priority 1) -> Bypass Validation -> Auto Answer -> Execute.
     * 2. Text Input Processing -> Create Answer Object.
     * 3. Hybrid Validation:
     *    a. Pre-flight Closure.
     *    b. Attribute Rules (Method + Class).
     *    c. Manual Rules.
     *    d. Laravel Validator.
     * 4. Step Handler Execution (Reflection).
    */
    public function run(): void
    {
        if (!$this->bot) return;

        // Keep the inbound message as part of the optional form/field cleanup set.
        $this->trackMessageId($this->messageId);

        $inputText = $this->bot->text();

        // -------------------------------------------------------------
        // PHASE 1: ACTION / CALLBACK ENGINE (Files 4, 6, 7 Logic)
        // -------------------------------------------------------------
        $detectedAction = $this->detectActionFromInput($inputText);

        if ($detectedAction !== null) {
            // Normalize action payload (Handles Collection return from File 7 logic if overridden)
            $actionPayload = ($detectedAction instanceof Collection)
                ? $detectedAction->toArray()
                : (array) $detectedAction;

            $actionName = $actionPayload['action'] ?? null;
            $payloadData = $actionPayload['data'] ?? [];

            // Context Hydration
            $this->callbackQuery = $actionPayload['raw'] ?? $this->bot->callbackQuery();
            $this->data = $this->data->merge($payloadData);

            if ($actionName && method_exists($this, $actionName)) {
                // Auto-Answer Logic (Merged from A & C)
                $this->attemptAutoAnswer();

                // Execution (Bypassing Text Validation)
                $answerObj = new Answer($inputText, $payloadData);
                $this->invokeCallableWithReflection([$this, $actionName], $answerObj);
                return; // STOP EXECUTION HERE
            }
        }

        // -------------------------------------------------------------
        // PHASE 2: HYBRID VALIDATION (Files 1, 2, 3 Logic)
        // -------------------------------------------------------------
        $answer = new Answer($inputText);
        $inputValue = $answer->getValue();

        // A. Closure Pre-flight Check (Files A/B/C)
        if ($this->nextValidator instanceof SerializableClosure || $this->nextValidator instanceof Closure) {
            $closure = ($this->nextValidator instanceof SerializableClosure)
                        ? $this->nextValidator->getClosure()
                        : $this->nextValidator;

            $result = call_user_func($closure, $answer);

            if ($result !== true) {
                $errorMsg = is_string($result) ? $result : '❌ پاسخ نامعتبر است.';
                $this->bot->reply($errorMsg)->send();
                $this->repeat();
                return; // HALT
            }
        }

        // B. Attribute Rules (File B Powerful Logic: Method + Class)
        $attributeRules = $this->resolveAttributeRules();

        // C. Manual Rules (Passed to ask)
        $manualRules = [];
        if (is_string($this->nextValidator) || is_array($this->nextValidator)) {
            $manualRules = $this->nextValidator;
        }

        // D. Merge Rules (File B/X logic)
        $mergedRules = $this->mergeRules($manualRules, $attributeRules);

        // E. Laravel Validator Execution
        if (!empty($mergedRules)) {

            // 🔓 گارد بازگشایی: تبدیل SerializableClosure به Closure خالص برای لاراول
            $executableRules = array_map(function ($rule) {
                return ($rule instanceof SerializableClosure) ? $rule->getClosure() : $rule;
            }, $mergedRules);

            $validator = Validator::make(
                ['answer' => $inputValue],
                ['answer' => $executableRules], // $mergedRules
                [], // Messages could be customized here
                ['answer' => 'پاسخ'] // Attribute name
            );

            if ($validator->fails()) {
                $this->bot->reply($validator->errors()->first())->send();
                $this->repeat();
                return; // HALT
            }
        }

        // ✅ Validation Passed
        $this->nextValidator = null; // Clear one-time validator
        $this->save();

        // -------------------------------------------------------------
        // PHASE 3: STEP HANDLER EXECUTION
        // -------------------------------------------------------------
        $this->executeStepHandler($answer);
    }

    // =========================================================================
    //  INTERNAL MECHANICS & HELPERS
    // =========================================================================

    /**
     * Executes the handler for the current step.
    */
    protected function executeStepHandler(Answer $answer): void
    {
        $handler = null;

        if (is_string($this->step) && method_exists($this, $this->step)) {
            $handler = [$this, $this->step];
        } elseif ($this->step instanceof SerializableClosure) {
            $handler = $this->step->getClosure();
        }

        if ($handler) {
            $this->invokeCallableWithReflection($handler, $answer);
        } else {
            Log::error("Conversation Step Error: Could not resolve step handler in " . get_class($this));
        }
    }

    /**
     * Resolves Validation Rules from PHP 8 Attributes.
     * MERGED LOGIC (File B): Checks both Method and Class attributes.
    */
    protected function resolveAttributeRules(): array
    {
        $rules = [];
        // Only applicable if step is a string method name
        if (!is_string($this->step) || !method_exists($this, $this->step)) {
            return $rules;
        }

        try {
            $refMethod = new ReflectionMethod($this, $this->step);

            // 1. Method Attributes — direct chopRule dispatch
            $methodAttributes = $refMethod->getAttributes(Rule::class);
            foreach ($methodAttributes as $attr) {
                $inst = AttrBouchef::chopRule($attr);
                // Support both 'rules' property (File C) and toArray (File A/B)
                $extracted = isset($inst->rules) ? $this->normalizeRules($inst->rules) : ($inst->toArray() ?? []);
                $rules = array_merge($rules, $extracted);
            }

            // 2. Class Attributes - direct chopRule & Powerful inheritance
            $refClass = $refMethod->getDeclaringClass();
            $classAttributes = $refClass->getAttributes(Rule::class);
            foreach ($classAttributes as $attr) {
                $inst = AttrBouchef::chopRule($attr);
                $extracted = isset($inst->rules) ? $this->normalizeRules($inst->rules) : ($inst->toArray() ?? []);
                $rules = array_merge($rules, $extracted);
            }

        } catch (ReflectionException $e) {
            // Silent fail is intended
            // Attribute validation is intentionally non-fatal.
        }

        return $rules;
    }

    /**
     * Merges Manual and Attribute rules into one executable list flat array.
    */
    protected function mergeRules(mixed $manual, array $attributeRules): array
    {
        $out = [];
        $manual = $this->normalizeRules($manual);
        
        // Merge Manual
        foreach ($manual as $m) $out[] = $m;

        // Merge Attributes
        foreach ($attributeRules as $rule) {
            if (is_array($rule)) {
                foreach ($rule as $nested) {
                    $out[] = $nested;
                }
            } else {
                $out[] = $rule;
            }
        }
        
        return array_values(
            array_filter($out, static fn($value) => $value !== null && $value !== '')
        );
    }

    /**
     * Normalizes Laravel-style string rule definitions (pipe-separated) to array.
    */
    protected function normalizeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            return explode('|', $rules);
        }

        if (is_array($rules)) {
            return $rules;
        }

        if ($rules === null) {
            return [];
        }

        return [$rules];
    }

    /**
     * Advanced Action Detection.
     * Combines logic from Files A, C (JSON/Regex) and X (Restructure).
     * 
     * Parses structured actions emitted by PowerButton or external integrations.
     * @Todo: Merge with Krubot's;
     *
     * @return array|null Returns ['action' => string, 'data' => array, 'raw' => mixed] or null.
    */
    protected function detectActionFromInput(mixed $input): ?array
    {
        if (!is_string($input) || empty($input) || $input === '') {
            return null;
        }

        $trim = trim($input);

        // 1. JSON Strategy (Files A/C)
        $decoded = json_decode($trim, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            if (isset($decoded['action'])) {
                return [
                    'action' => (string) $decoded['action'],
                    'data' => $decoded['data'] ?? [],
                    'raw' => $decoded
                ];
            }
            // 'callback_query' wrapper support
            if (isset($decoded['callback_query'])) {
                $cq = $decoded['callback_query'];
                return [
                    'action' => $cq['data'] ?? $cq['action'] ?? null,
                    'data' => $cq,
                    'raw' => $decoded
                ];
            }
        }

        // 2. Custom Regex Format "action:name|key=val|other=value" (Files A/C)
        if (preg_match('/^action:([^|]+)(|.*)$/', $trim, $matches)) {

            $result = [
                'action' => $matches[1],
                'data' => [],
                'raw' => $trim,
            ];

            if (!empty($matches[2])) {
                parse_str(
                    str_replace('|', '&', ltrim($matches[2], '|')),
                    $params
                );
                $result['data'] = $params;
            }

            return $result;
        }

        // 3. Query String Strategy "action=foo&bar=baz" (Files A/B/C)
        // Must contain '=' and ('&' or 'action=')
        if (str_contains($trim, '=') && (str_contains($trim, '&') || str_contains($trim, 'action='))) {
            parse_str($trim, $qs);
            if (isset($qs['action'])) {
                return [
                    'action' => (string) $qs['action'],
                    'data' => $qs,
                    'raw' => $qs
                ];
            }
        }

        return null;
    }

    /**
     * Smart Dependency Injection via Reflection, for conversation handlers.
     *
     * Supported typed arguments include:
     * - Answer
     * - Krubot
     * - current Conversation subclass
     * - compatible Conversation subclasses (eg: Form, Chain, InlineMenu, ...)
     *
     * Plus+ Untyped handlers preserve the historical [$answer, $bot] fallback.
     * 
     * @Todo: Merge with Krubot's;
    */
    protected function invokeCallableWithReflection(callable $handler, Answer $answer): void
    {
        try {
            if (is_array($handler)) {
                $reflector = new ReflectionMethod($handler[0], $handler[1]);
            } elseif ($handler instanceof Closure || (is_string($handler) && function_exists($handler))) {
                $reflector = new ReflectionFunction($handler);
            } elseif (is_object($handler) && method_exists($handler, '__invoke')) {
                $reflector = new ReflectionMethod($handler, '__invoke');
            } else {
                // Last resort fallback
                call_user_func($handler, $answer, $this->bot);
                return;
            }
        } catch (ReflectionException $e) {
            Log::error("Reflection failed in Conversation: " . $e->getMessage());
            call_user_func($handler, $answer, $this->bot);
            return;
        }

        $parameters = $reflector->getParameters();
        $args = [];

        if (empty($parameters)) {
            // Historical/Legacy behavior: zero-parameter handlers receive the bot.
            $args = [$this->bot];
        } else {
            foreach($parameters as $param) {
                $type = $param->getType();
                if ($type && !$type->isBuiltin()) {
                    $typeName = $type->getName();
                    if ($typeName === Answer::class || is_subclass_of($typeName, Answer::class)) {
                        $args[] = $answer;
                    } elseif ($typeName === Krubot::class || is_subclass_of($typeName, Krubot::class)) {
                         $args[] = $this->bot;
                    } elseif ($typeName === static::class || is_subclass_of($typeName, static::class) || $typeName === self::class){
                        $args[] = $this;
                    }
                }
            }
            // Fallback if no specific types matched the signature
            if (empty($args)){
                 $args = [$answer, $this->bot];
            }
        }

        call_user_func_array($handler, $args);
    }

    /**
     * Attempts to Auto-Answer the callback query and hide loading circle on button.
     * Combines Config Logic (File A) + Robust ID Extraction (File C).
    */
    protected function attemptAutoAnswer(): void
    {
        // 1. Resolve Config (File A Logic)
        $shouldAnswer = $this->autoAnswerCallback;
        if ($shouldAnswer === null) {
            $shouldAnswer = config('krubik.conversations.auto_answer_default', false);
        }

        if (!$shouldAnswer || !$this->bot)
            return;

        // 2. Perform Answer (File C Logic - Best Effort)
        try {
            if (method_exists($this->bot, 'answerCallbackQuery')) {
                // Try to find the ID if needed by the bot method
                $id = null;
                if ($this->callbackQuery) {
                     if (is_object($this->callbackQuery)) {
                         $id = method_exists($this->callbackQuery, 'id')
                             ? $this->callbackQuery->id()
                             : ($this->callbackQuery->id ?? null);
                     } elseif (is_array($this->callbackQuery)) {
                         $id = $this->callbackQuery['id'] ?? null;
                     }
                }
                
                // Invoke method. Some bot libs don't need ID passed if state is loaded, some do.
                // We pass ID if we found one.
                if ($id) {
                    $this->bot->answerCallbackQuery($id, null, false);
                } else {
                    $this->bot->answerCallbackQuery();
                }
            } elseif (method_exists($this->bot, 'callApi') && $this->callbackQuery) {
                // Manual Fallback via API
                $id = is_array($this->callbackQuery) ? ($this->callbackQuery['id'] ?? null) : ($this->callbackQuery->id ?? null);
                if ($id) {
                    $this->bot->callApi('answerCallbackQuery', [
                        'callback_query_id' => $id,
                        'text' => null,
                        'show_alert' => false
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning("Conversation AutoAnswer failed: " . $e->getMessage());
        }
    }

    /**
     * Public wrapper for manual callback answering (File A/B API).
    */
    public function answerCallbackQuery(?string $text = null, bool $showAlert = false): static
    {
        try {
            if (method_exists($this->bot, 'answerCallbackQuery')) {
                $this->bot->answerCallbackQuery($text, $showAlert);
            }
        } catch (Throwable $ignoring) {
            // Best-effort API helper.
        }
        return $this;
    }

    // =========================================================================
    //  PERSISTENCE & MAGIC
    // =========================================================================

    /**
     * Binds a live Krubot context to the persistent conversation and hydrates the object.
    */
    public function setContext(Krubot $bot): void
    {
        $this->bot = $bot;

        $rawUserId = null;
        if (method_exists($bot, 'senderId') && $bot->senderId() !== null && $bot->senderId() !== '') {
            $rawUserId = $bot->senderId();
        } elseif (method_exists($bot, 'user')) {
            $user = $bot->user();
            if (is_array($user) && isset($user['id']) && $user['id'] !== '') {
                $rawUserId = $user['id'];
            } elseif (is_object($user) && isset($user->id) && $user->id !== '') {
                $rawUserId = $user->id;
            }
        }

        $rawChatId = method_exists($bot, 'chatId') ? $bot->chatId() : null;

        $this->userId = ($rawUserId !== null && $rawUserId !== '') ? (string) $rawUserId : 'guest';
        $this->chatId = ($rawChatId !== null && $rawChatId !== '') ? (string) $rawChatId : 'global';
        $this->key = method_exists($bot, 'resolveConversationCacheKey')
            ? ($bot->resolveConversationCacheKey() ?? "krubot:conversation:{$this->chatId}:{$this->userId}")
            : "krubot:conversation:{$this->chatId}:{$this->userId}";

        $this->messageId =
            ($bot->findMessageId() !== null) ?
                (string) $bot->findMessageId()
            :
                null;

        // Hydrate callback query context if available on bot
        if (method_exists($bot, 'callbackQuery')) {
            try {
                $this->callbackQuery = $bot->callbackQuery();
            } catch (Throwable) {
                // Not every platform exposes callback-query context
            }
        }

        // Ensure data collection is initialized
        if (!isset($this->data) || !$this->data instanceof Collection) {
            $this->data = new Collection();
        }
    }

    /**
     * Persists current conversation state to cache.
     * Guaranteed persistence of the current conversation state to cache.
     * Rebuilds missing cache keys, wraps raw closures, writes atomically, and verifies storage.
    */
    public function save(): void
    {
        // 1. Ensure cache key is always resolved before persisting
        if (!$this->key) {
            if ($this->bot instanceof Krubot) {
                $this->setContext($this->bot);
            } else {
                $chatId = ($this->chatId !== null && $this->chatId !== '') ? $this->chatId : 'global';
                $userId = ($this->userId !== null && $this->userId !== '') ? $this->userId : 'guest';
                $this->key = "krubot:conversation:{$chatId}:{$userId}";
            }
        }

        // 2. Ensure data store is initialized and wrap any raw closures inside it
        if (!isset($this->data) || !$this->data instanceof Collection) {
            $this->data = collect();
        }

        $this->data = $this->data->map(
            static fn(mixed $item): mixed => $item instanceof Closure ? new SerializableClosure($item) : $item
        );

        // 3. Serialize safely with fallback recovery if any transient closure/object exists
        try {
            $dataToCache = serialize($this);
        } catch (Throwable $e) {
            Log::warning("Primary conversation serialization failed, sanitizing payload: {$e->getMessage()}");
            $this->data = $this->data->filter(
                static fn(mixed $item): bool => !($item instanceof Closure) && !is_resource($item)
            );
            $dataToCache = serialize($this);
        }

        // 4. Persist to cache and verify write completion
        if ($this->ttl === null) {
            $written = Cache::forever($this->key, $dataToCache);
        } else {
            $written = Cache::put($this->key, $dataToCache, max(1, $this->ttl));
        }

        if (!$written || !Cache::has($this->key)) {
            Log::error("Conversation persistence verification failed for key [{$this->key}]. Retrying write.");

            if ($this->ttl === null) {
                Cache::forever($this->key, $dataToCache);
            } else {
                Cache::put($this->key, $dataToCache, max(1, $this->ttl));
            }
        }
    }

    /**
     * Terminates the conversation and optionally cleanup all tracked UI messages.
    */
    public function end(): void
    {

        if ($this->cleanupOnEnd) {
            $this->deleteTrackedMessages();
        }

        if ($this->key) {
            Cache::forget($this->key);
        }
    }

    /**
     * Persist forever (disable TTL expiration).
    */
    public function persistForever(): void
    {
        $this->ttl = null;
        $this->save();
    }

    /**
     * Set the inactivity lifetime in seconds; null means forever.
    */
    public function expiresIn(?int $seconds): static
    {
        $this->ttl = $seconds === null ? null : max(1, $seconds);
        return $this;
    }

    /**
     * Read the currently configured conversation lifetime.
    */
    public function getTtl(): ?int
    {
        return $this->ttl;
    }

    /**
     * Enable/disable cleanup of tracked messages when end() is called.
    */
    public function cleanupMessages(bool $enabled = true): static
    {
        $this->cleanupOnEnd = $enabled;
        return $this;
    }

    /**
     * Register a message ID for optional lifecycle cleanup.
    */
    public function trackMessageId(string|int|null $messageId): static
    {
        if ($messageId === null || $messageId === '') {
            return $this;
        }

        $id = (string) $messageId;
        $this->trackedMessageIds[$id] = $id;

        return $this;
    }

    /**
     * Return all currently tracked message IDs.
    */
    public function trackedMessageIds(): array
    {
        return array_values($this->trackedMessageIds);
    }

    /**
     * Return the most recently detected outgoing prompt message ID.
    */
    public function lastPromptMessageId(): ?string
    {
        return $this->lastPromptMessageId;
    }

    /**
     * Record a send() result and, when supported, inform the question/field object.
    */
    protected function rememberSentMessage(mixed $response, mixed $question = null): void
    {
        $id = $this->extractMessageId($response);

        if ($id === null) {
            return;
        }

        $this->lastPromptMessageId = $id;
        $this->trackMessageId($id);

        if (is_object($question) && method_exists($question, 'setPromptMessageId')) {
            try {
                $question->setPromptMessageId($id);
            } catch (Throwable) {
                // Optional capability; never break a conversation because of it.
            }
        }
    }

    /**
     * Extract a message ID from common Krubot/API response shapes.
    */
    protected function extractMessageId(mixed $response): ?string
    {
        if (is_object($response) && method_exists($response, 'toArray')) {
            try {
                $response = $response->toArray();
            } catch (Throwable) {
                return null;
            }
        }

        if (!is_array($response)) {
            return null;
        }

        foreach ([
            'data.message_update.message_id',
            'data.message.message_id',
            'message_id',
            'data.message_id',
            'result.message_id',
            'id',
        ] as $path) {
            $id = data_get($response, $path);

            if ($id !== null && $id !== '') {
                return (string) $id;
            }
        }

        return null;
    }

    /**
     * Best-effort deletion of all tracked messages from the active chat.
     * Uses the same message-builder deletion path exposed by Krubot's current API.
    */
    protected function deleteTrackedMessages(): void
    {
        if (!$this->bot || !$this->chatId || $this->trackedMessageIds === []) {
            return;
        }

        foreach ($this->trackedMessageIds as $messageId) {
            try {
                $this->bot
                    ->chat($this->chatId)
                    ->messageId($messageId)
                    ->delete();
            } catch (Throwable) {
                // Cleanup is deliberately best-effort.
            }
        }

        $this->trackedMessageIds = [];
        $this->lastPromptMessageId = null;
    }

    /**
     * Magic method to exclude heavy/runtime objects from serialization.
     * 8.5 Future-Proof Version, Cause __sleep() & __wakeup() will be Soft Deprecated
    */
    public function __sleep(): array
    {
        return $this->__serialize();
    }
    public function __wakeup(): void
    {
        // نکته: __wakeup آرگومان ورودی نمی‌گیرد.
        // نیازی به فراخوانی دستی __unserialize نیست، چون منطق بازیابی قبلاً در آنجا انجام شده است.
        
        if (!isset($this->data) || !($this->data instanceof Collection)) {
            $this->data = collect();
        }
    }

    /**
     * PHP 8.2+ compliant serialization hook returning property => value pairs.
     * Excludes runtime-bound dependencies ($bot, $callbackQuery).
    */
    public function __serialize(): array
    {
        $state = \get_object_vars($this);
        unset($state['bot'], $state['callbackQuery']);

        if (isset($state['data']) && $state['data'] instanceof Collection) {
            $state['data'] = $state['data']->map(
                static fn(mixed $item): mixed => $item instanceof Closure ? new SerializableClosure($item) : $item
            )->all();
        }

        return $state;
    }
    /**
     * PHP 8.2+ compliant unserialization hook restoring all persisted properties safely.
    */
    public function __unserialize(array $data): void
    {
        // بازگرداندن داده‌های ذخیره شده به ویژگی‌های کلاس
        foreach ($data as $property => $value) {
            if ($property === 'bot' || $property === 'callbackQuery') {
                continue;
            }

            if ($property === 'data') {
                $items = $value instanceof Collection ? $value->all() : (is_array($value) ? $value : []);
                $this->data = new Collection(array_map(
                    static fn(mixed $item): mixed => $item instanceof SerializableClosure ? $item->getClosure() : $item,
                    $items
                ));
                continue;
            }

            if (\property_exists($this, (string) $property)) {
                $this->{$property} = $value;
            }
        }

        $this->bot = null;
        $this->callbackQuery = null;

        // اطمینان از اینکه 'data' همیشه یک Collection است (حتی اگر بعد از بازیابی تهی باشد)
        if (!isset($this->data) || !$this->data instanceof Collection) {
            $this->data = collect();
        }
    }

    // --- PHP Magic API (Fluent Data Access API) ---

    /**
     * Persistent data access through the conversation object itself.
    */
    public function __get(string $key)
    {
        return $this->data->get($key);
    }

    public function __set(string $key, mixed $value): void
    {
        $this->data->put($key, $value);
    }

    public function __isset(string $key): bool
    {
        return $this->data->has($key);
    }

    public function __unset(string $key): void
    {
        $this->data->forget($key);
    }

    // ───────────── ArrayAccess: $conv['key'] ─────────────

    // Probe: does this key exist in the conversation's data bag?
    // Delegates to Collection::has() — dot-notation aware ('user.name') and zero-copy.
    // Mirrors __isset() 1:1 so isset($conv['k']) and isset($conv->k) are indistinguishable.
    public function offsetExists(mixed $offset): bool
    {
        return $this->data->has($offset);
    }

    // Fetch: read any stored key with full dot-notation support (e.g. $conv['user.name']).
    // Delegates to Collection::get() — returns null for missing keys, no exceptions thrown.
    // Mirrors __get() 1:1 so $conv['k'] === $conv->k holds universally.
    public function offsetGet(mixed $offset): mixed
    {
        return $this->data->get($offset);
    }

    // Write: $conv['k'] = $v stores under key; $conv[] = $v appends (null-offset push).
    // Spec-compliant ArrayAccess: null offset signals "next numeric index" per PHP semantics.
    // Delegates to Collection::put()/push() — both dot-notation aware on the key path.
    public function offsetSet(mixed $offset, mixed $value): void
    {
        // Null offset → append semantics, matching native PHP array behavior exactly.
        if ($offset === null) {
            $this->data->push($value);
            return;
        }

        $this->data->put($offset, $value);
    }

    // Erase: unset($conv['k']) — forgets the key from the backing Collection.
    // Delegates to Collection::forget() — dot-notation aware, no residue left behind.
    // Mirrors __unset() 1:1 so unset($conv['k']) and unset($conv->k) are identical.
    public function offsetUnset(mixed $offset): void
    {
        $this->data->forget($offset);
    }

    // ───────────── IteratorAggregate: foreach ($conv as $k => $v) ─────────────

    // Iterate: hand back the Collection's native iterator for full foreach support.
    // Zero allocation overhead — returns the underlying ArrayIterator directly.
    // Enables: foreach ($conv as $key => $value) { ... } with full key/value fidelity.
    public function getIterator(): \Traversable
    {
        return $this->data->getIterator();
    }

    // ───────────── Countable: count($conv) ─────────────

    // Count: O(1) element tally straight off the Collection's internal array.
    // Feeds count($conv), sizeof($conv), and empty($conv) via Countable contract.
    // No iteration, no allocation — pure array_count under the hood.
    public function count(): int
    {
        return $this->data->count();
    }

    // ───────────── JsonSerializable: json_encode($conv) ─────────────

    // Serialize: expose the raw payload as a plain array for JSON encoding.
    // Delegates to Collection::all() — flattens dot-keys into nested structure cleanly.
    // Enables: json_encode($conv) → compact, spec-clean JSON with zero wrapper noise.
    public function jsonSerialize(): array
    {
        return $this->data->all();
    }
}

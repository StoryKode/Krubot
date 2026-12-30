<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\RoutingFilters {

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\{
    InvocationContext, Result
};

use KrubiK\Routing\RouteMeta;
use KrubiK\Filters\Core\Routing\ResultsToRoute;

use InvalidArgumentException;

/**
* @author DoKtor K.
* @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
* @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
* @version 0.9.3-RC.9
* @license MIT
*/

    /**
     * Filter-interface twin of the #[Access] attribute.
     *
     * Same mechanism as EpicEngine::authorizeAccessRequest() — three-stage grant:
     *   1. Super-admin (Quantum Architect) override
     *   2. User-ID grant       ($route->accessUserIds equivalent)
     *   3. Role/Permission grant ($route->accessRoles equivalent)
     *
     * Roles/userIds are pre-bifurcated by TokenClassifierTurbine upstream,
     * identical to how #[Access] attribute populates Route::$accessRoles / $accessUserIds.
     *
     * @see \KrubiK\Attributes\Access
     * @see \KrubiK\Routing\Arcane\TokenClassifierTurbine
     * @see \KrubiK\Traits\EpicEngine::authorizeAccessRequest()
    */
    class AccessFilter extends Filter
    {
        /** @param list<string> $roles @param list<string> $userIds */
        private function __construct(private array $roles, private array $userIds) {}

        public static function make(array $roles, array $userIds): static {
            return new static($roles, $userIds);
        }

        public function __invoke(mixed $update, array $context = []): bool
        {
            $ctx = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$ctx instanceof InvocationContext) {
                return false;
            }

            // Canonical resolution — same as authorizeAccessRequest()
            $user = $ctx->bot?->resolvedUser();

            // 1. Super-admin override — same as authorizeAccessRequest()
            if ($user !== null
                && method_exists($user, 'isQuantumArchitect')
                && $user->isQuantumArchitect()) {
                return true;
            }

            // 2. ID grant — same as authorizeAccessRequest()
            if ($this->userIds !== []) {
                $rawSenderId = (string) ($ctx->getSenderId() ?? '');
                $userKey = ($user !== null && method_exists($user, 'quantumIdentityKey'))
                    ? (string) $user->quantumIdentityKey()
                    : $rawSenderId;

                if (($userKey !== '' && in_array($userKey, $this->userIds, true))
                    || ($rawSenderId !== '' && in_array($rawSenderId, $this->userIds, true))) {
                    return true;
                }
            }

            // 3. Role/Permission grant — same as authorizeAccessRequest()
            if ($this->roles !== [] && $user !== null && method_exists($user, 'hasAnyRole')) {
                return $user->hasAnyRole($this->roles)
                    || (method_exists($user, 'hasAnyPermission')
                        && $user->hasAnyPermission($this->roles));
            }

            // No user, no id-match, no role-match → deny (same as authorizeAccessRequest's final path)
            return false;
        }

        public function isPure(): bool
        {
            // Reads user from canonical resolver; no mutation of $update/$context.
            // Same purity semantics as the #[Access] attribute pipeline.
            return true;
        }
    }

    /**
     * ButtonFilter — inline button callback matching.
     *
     * Exact match or regex match on button_id / callback_data.
     * On regex match: injects ['button_match' => $groups] into handler.
     *
     * Port of: button filter (rb_filters)
    */
    final class ButtonFilter extends Filter
    {
        private readonly ?string $compiled;

        private function __construct(
            private readonly string $buttonId,
            private readonly bool $regex = false,
        ) {
            if ($regex) {
                $compiled = str_starts_with($buttonId, '/')
                    ? $buttonId
                    : '/' . str_replace('/', '\\/', $buttonId) . '/u';
        
                if (@preg_match($compiled, '') === false) {
                    throw new InvalidArgumentException("Invalid regex pattern for ButtonFilter: {$buttonId}");
                }

                $this->compiled = $compiled;

            } else {

                $this->compiled = null;
            }
        }

        public static function make(string $buttonId, bool $regex = false): self
        {
            return new self($buttonId, $regex);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $auxData = $this->extractAuxData($update, $context);
            if ($auxData === null) { return false; }

            $buttonId = $auxData['button_id'] ?? $auxData['callback_data'] ?? null;
            if ($buttonId === null) {
                foreach ($auxData as $v) {
                    if (is_array($v)) {
                        $buttonId = $v['button_id'] ?? $v['callback_data'] ?? null;
                        if ($buttonId !== null) { break; }
                    }
                }
            }
            if ($buttonId === null) { return false; }

            if ($this->regex) {
                if (!@preg_match($this->compiled, (string) $buttonId, $m)) { return false; }
                return ['button_match' => $m];
            }
            return $buttonId === $this->buttonId;
        }

        private function extractAuxData(mixed $update, array $context): ?array
        {
            $ctx = $context['filter_context'] ?? $context['fc'] ?? null;
            $raw = $ctx?->hunt('message.aux_data') ?? $ctx?->hunt('aux_data') ?? null;
            if ($raw === null && is_object($update)) {
                $msg = $update->new_message ?? $update->updated_message ?? null;
                $raw = $msg?->aux_data ?? null;
                if ($raw === null && isset($update->aux_data)) { $raw = $update->aux_data; }
            }
            if (is_object($raw)) { $raw = (array) $raw; }
            return is_array($raw) ? $raw : null;
        }
    }

    final class OnCommandFilter extends Filter implements ResultsToRoute
    {
        /** @var list<string> */
        private array $commands;
        /** @var list<string> */
        private array $prefixes;

        /**
         * @param string|list<string> $commands
         * @param string|list<string> $prefix
        */
        private function __construct(
            string|array $commands,
            string|array $prefix = ['/'],
            private readonly bool $ignoreCase = false,
        ) {
            $rawCommands = is_string($commands) ? [$commands] : $commands;
            if ($rawCommands === []) {
                throw new InvalidArgumentException('OnCommandFilter requires at least one command.');
            }

            $rawPrefixes = is_string($prefix)
                ? (preg_split('//u', $prefix, -1, PREG_SPLIT_NO_EMPTY) ?: ['/'])
                : $prefix;

            if ($rawPrefixes === []) {
                throw new InvalidArgumentException('OnCommandFilter requires at least one prefix.');
            }

            $this->prefixes = array_values($rawPrefixes);

            $normalized = [];
            foreach ($rawCommands as $cmd) {
                if (!is_string($cmd) || trim($cmd) === '') {
                    throw new InvalidArgumentException('Each command must be a non-empty string.');
                }
                // Strip leading prefix if developer passed "/start" instead of "start"
                $clean = ltrim(trim($cmd), implode('', $this->prefixes));
                if ($clean === '') {
                    $clean = trim($cmd);
                }
                $normalized[] = $this->ignoreCase ? mb_strtolower($clean) : $clean;
            }

            $this->commands = array_values(array_unique($normalized));
        }

        /**
         * @param string|list<string> $commands
         * @param string|list<string> $prefix
        */
        public static function make(
            string|array $commands,
            string|array $prefix = ['/'],
            bool $ignoreCase = false,
        ): self {
            return new self($commands, $prefix, $ignoreCase);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            /** @var InvocationContext|null $ctx */
            $ctx  = $context['filter_context'] ?? $context['fc'] ?? null;
            $text = $ctx?->hunt('message.text')
                ?? $ctx?->hunt('text')
                ?? $ctx?->hunt('caption')
                ?? null;

            if (!is_string($text) || $text === '') {
                return false;
            }

            $matchedPrefix = null;
            foreach ($this->prefixes as $p) {
                if (str_starts_with($text, $p)) {
                    $matchedPrefix = $p;
                    break;
                }
            }

            if ($matchedPrefix === null) {
                return false;
            }

            $withoutPrefix = substr($text, strlen($matchedPrefix));
            if ($withoutPrefix === '') {
                return false;
            }

            $parts       = preg_split('/\s+/u', $withoutPrefix, 2);
            $commandPart = $parts[0] ?? '';
            $argsRaw     = $parts[1] ?? '';

            // Handle "/start@BotUsername" syntax
            $atPos       = strpos($commandPart, '@');
            $bareCommand = $atPos !== false ? substr($commandPart, 0, $atPos) : $commandPart;
            $compareCmd  = $this->ignoreCase ? mb_strtolower($bareCommand) : $bareCommand;

            if (!in_array($compareCmd, $this->commands, true)) {
                return false;
            }

            $args = $argsRaw === '' ? [] : (preg_split('/\s+/u', trim($argsRaw)) ?: []);

            return [
                'command'      => $bareCommand,
                'command_args' => $args,
                'command_raw'  => $argsRaw,
                'prefix'       => $matchedPrefix,
            ];
        }

        public function extractRoutes(): array
        {
            $patterns = [];
            foreach ($this->commands as $cmd) {
                foreach ($this->prefixes as $prefix) {
                    // Format with leading prefix (e.g., "/start") as expected by EpicEngine::onCommand()
                    $patterns[] = $prefix . ltrim($cmd, $prefix);
                }
            }

            return [
                RouteMeta::gen(
                    kind: RouteMeta::TYPE_COMMAND,
                    patterns: array_values(array_unique($patterns)),
                    options: [
                        'prefixes'    => $this->prefixes,
                        'ignore_case' => $this->ignoreCase,
                    ],
                ),
            ];
        }
    }

    final class OnCommandExFilter extends Filter implements ResultsToRoute
    {
        /** @var list<string> */
        private array $commands;

        /**
         * @param string|list<string> $commands
         * @param list<string>        $prefixes
        */
        private function __construct(
            string|array $commands,
            private readonly array $prefixes = ['/'],
            private readonly bool $caseSensitive = false,
            private readonly bool $allowNoPrefix = false,
        ) {
            $cmds = is_string($commands) ? [$commands] : $commands;
            $cmds = array_map(static fn(string $c): string => ltrim(trim($c), '/!#.'), $cmds);
            $this->commands = $this->caseSensitive
                ? array_values($cmds)
                : array_values(array_map('mb_strtolower', $cmds));
        }

        /**
         * @param string|list<string> $commands
         * @param list<string>        $prefixes
        */
        public static function make(
            string|array $commands,
            array $prefixes = ['/'],
            bool $caseSensitive = false,
            bool $allowNoPrefix = false,
        ): self {
            return new self($commands, $prefixes, $caseSensitive, $allowNoPrefix);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            /** @var InvocationContext|null $ctx */
            $ctx  = $context['filter_context'] ?? $context['fc'] ?? null;
            $text = $ctx?->hunt('message.text') ?? $ctx?->hunt('text') ?? null;

            if (!is_string($text) || $text === '') {
                return false;
            }

            $working = $text;
            $usedPrefix = '';

            foreach ($this->prefixes as $prefix) {
                if ($prefix !== '' && str_starts_with($working, $prefix)) {
                    $usedPrefix = $prefix;
                    $working    = substr($working, strlen($prefix));
                    break;
                }
            }

            if ($usedPrefix === '' && !$this->allowNoPrefix) {
                return false;
            }

            $parts   = preg_split('/\s+/u', $working, 2);
            $cmdHead = $parts[0] ?? '';
            $argsRaw = $parts[1] ?? '';

            $atPos   = strpos($cmdHead, '@');
            $bareCmd = $atPos !== false ? substr($cmdHead, 0, $atPos) : $cmdHead;
            $check   = $this->caseSensitive ? $bareCmd : mb_strtolower($bareCmd);

            if (!in_array($check, $this->commands, true)) {
                return false;
            }

            return [
                'command'      => $bareCmd,
                'command_args' => $argsRaw === '' ? [] : (preg_split('/\s+/u', trim($argsRaw)) ?: []),
                'command_raw'  => $argsRaw,
                'prefix'       => $usedPrefix,
            ];
        }

        public function extractRoutes(): array
        {
            $descriptors = [];
            $prefixes    = $this->prefixes === [] ? ['/'] : $this->prefixes;

            $cmdPatterns = [];
            foreach ($this->commands as $cmd) {
                foreach ($prefixes as $prefix) {
                    $cmdPatterns[] = $prefix . ltrim($cmd, $prefix);
                }
            }

            $descriptors[] = RouteMeta::gen(
                kind: RouteMeta::TYPE_COMMAND,
                patterns: array_values(array_unique($cmdPatterns)),
                options: ['case_sensitive' => $this->caseSensitive],
            );

            // If allowNoPrefix is enabled, also register a regex/text route so bare commands reach the handler
            if ($this->allowNoPrefix) {
                $escaped = array_map(static fn(string $c): string => preg_quote($c, '/'), $this->commands);
                $flags   = $this->caseSensitive ? 'u' : 'iu';
                $regex   = '/^(?:' . implode('|', $escaped) . ')(?:@\w+)?(?:\s+.*)?$/' . $flags;

                $descriptors[] = RouteMeta::gen(
                    kind: RouteMeta::TYPE_REGEX,
                    patterns: [$regex],
                );
            }

            return $descriptors;
        }
    }

    final class OnRegExFilter extends Filter implements ResultsToRoute
    {
        /** @var list<string> */
        private array $patterns;

        /**
         * @param string|list<string> $pattern
        */
        private function __construct(string|array $pattern)
        {
            $items = is_string($pattern) ? [$pattern] : $pattern;
            if ($items === []) {
                throw new InvalidArgumentException('OnRegExFilter requires at least one regex pattern.');
            }

            $compiled = [];
            foreach ($items as $item) {
                if (!is_string($item) || trim($item) === '') {
                    throw new InvalidArgumentException('Regex pattern must be a non-empty string.');
                }

                $normalized = str_starts_with($item, '/')
                    ? $item
                    : '/' . str_replace('/', '\\/', $item) . '/u';

                // ✅ fail-fast در bootstrap، نه silent-fail در runtime
                if (@preg_match($normalized, '') === false) {
                    throw new InvalidArgumentException("Invalid regex pattern: {$item}");
                }

                $compiled[] = $normalized;
            }

            $this->patterns = array_values(array_unique($compiled));
        }

        /**
         * @param string|list<string> $pattern
        */
        public static function make(string|array $pattern): self
        {
            return new self($pattern);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            /** @var InvocationContext|null $ctx */
            $ctx  = $context['filter_context'] ?? $context['fc'] ?? null;
            $text = $ctx?->hunt('message.text')
                ?? $ctx?->hunt('text')
                ?? $ctx?->hunt('caption')
                ?? $ctx?->hunt('callback_query.data')
                ?? null;

            if (!is_string($text) || $text === '') {
                return false;
            }

            foreach ($this->patterns as $regex) {
                if (@preg_match($regex, $text, $matches)) {
                    return ['matches' => $matches, 'match' => $matches];
                }
            }

            return false;
        }

        public function extractRoutes(): array
        {
            return [
                RouteMeta::gen(
                    kind: RouteMeta::TYPE_REGEX,
                    patterns: $this->patterns,
                ),
            ];
        }
    }

    final class OnTextFilter extends Filter implements ResultsToRoute
    {
        /** @var list<string> */
        private array $texts;

        /**
         * @param string|list<string> $text
        */
        private function __construct(
            string|array $text,
            private readonly bool $ignoreCase = false,
        ) {
            $items = is_string($text) ? [$text] : $text;
            if ($items === []) {
                throw new InvalidArgumentException('OnTextFilter requires at least one text pattern.');
            }

            $normalized = [];
            foreach ($items as $item) {
                if (!is_string($item) || $item === '') {
                    throw new InvalidArgumentException('OnTextFilter patterns must be non-empty strings.');
                }
                $normalized[] = $this->ignoreCase ? mb_strtolower($item) : $item;
            }

            $this->texts = array_values(array_unique($normalized));
        }

        /**
         * @param string|list<string> $text
        */
        public static function make(string|array $text, bool $ignoreCase = false): self
        {
            return new self($text, $ignoreCase);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            /** @var InvocationContext|null $ctx */
            $ctx  = $context['filter_context'] ?? $context['fc'] ?? null;
            $text = $ctx?->hunt('message.text') ?? $ctx?->hunt('text') ?? null;

            if (!is_string($text) || $text === '') {
                return false;
            }

            $candidate = $this->ignoreCase ? mb_strtolower($text) : $text;

            return in_array($candidate, $this->texts, true);
        }

        public function extractRoutes(): array
        {
            return [
                RouteMeta::gen(
                    kind: RouteMeta::TYPE_TEXT,
                    patterns: $this->texts,
                    options: [
                        'ignore_case' => $this->ignoreCase
                    ]
                )
            ];
        }
    }

    final class OnTextRegExFilter extends Filter implements ResultsToRoute
    {
        private string $compiled;

        private function __construct(private readonly string $pattern)
        {
            $normalized = str_starts_with($pattern, '/')
                ? $pattern
                : '/' . str_replace('/', '\\/', $pattern) . '/u';

            // fail-fast در زمان ساخت — نه silent-fail در runtime
            if (@preg_match($normalized, '') === false) {
                throw new InvalidArgumentException("Invalid regex pattern: {$pattern}");
            }

            $this->compiled = $normalized;
        }

        public static function make(string $pattern): self
        {
            return new self($pattern);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $ctx  = $context['filter_context'] ?? $context['fc'] ?? null;
            $text = $ctx?->hunt('message.text') ?? $ctx?->hunt('text') ?? null;
            if (!is_string($text) || $text === '') { return false; }
            if (!@preg_match($this->compiled, $text, $m)) { return false; }
            return ['match' => $m];
        }

        public function extractRoutes(): array
        {
            return [
                RouteMeta::gen(
                    kind: RouteMeta::TYPE_REGEX,
                    patterns: [$this->compiled],
                    options: [
                        // تفکیک از OnRegExFilter که callback_query.data را هم می‌بیند
                        'fields'    => ['message.text', 'text', 'caption'],
                        'text_only' => true,
                    ],
                ),
            ];
        }
    }

    /** Platform allow-list; enum inputs are normalized once in the constructor. */
    final class RestrictToFilter extends Filter
    {
        /** @var list<string> */
        private array $platforms = [];
        private bool $allowAll = false;

        private function __construct(mixed $platforms)
        {
            $flat = [];
            self::flatten($platforms, $flat);
            if ($flat === []) {
                // Match TitanTurbine's established contract: an empty
                // RestrictTo input means no restriction, not deny-all.
                $this->allowAll = true;
                return;
            }
            foreach ($flat as $platform) {
                $normalized = InvocationContext::enumString($platform);
                if ($normalized === null) {
                    continue;
                }
                $normalized = trim($normalized);
                if ($normalized === '*' || strcasecmp($normalized, 'all') === 0) {
                    $this->allowAll = true;
                    $this->platforms = [];
                    return;
                }
                if ($normalized !== '') {
                    $this->platforms[] = $normalized;
                }
            }
            $this->platforms = array_values(array_unique($this->platforms));
        }

        public static function make(mixed $platforms): self
        {
            return new self($platforms);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            if ($this->allowAll) {
                return true;
            }
            if ($this->platforms === []) {
                return false;
            }

            $current = null;

            // ── Path 1: InvocationContext (canonical, after Patch 1)
            $filterContext = $context['filter_context'] ?? $context['fc'] ?? null;
            if ($filterContext instanceof InvocationContext) {
                $current = InvocationContext::enumString(InvocationContext::platform($filterContext));
            }

            // ── Path 2: Direct message.heart.platform (fastest, most reliable)
            if ($current === null) {
                $msg = $context['message'] ?? ($update instanceof \KrubiK\DTOs\Message ? $update : null);
                if ($msg instanceof \KrubiK\DTOs\Message) {
                    $heartPlatform = $msg->heart?->platform ?? null;
                    if (is_string($heartPlatform) && $heartPlatform !== '') {
                        $current = $heartPlatform;
                    }
                }
            }

            // ── Path 3: Krubot kernel fallback (last resort)
            // Fallback: extract from $context['bot'] when dispatch gives us bare context
            if ($current === null) {
                $bot = $context['bot'] ?? null;
                if ($bot instanceof \KrubiK\Krubot) {
                    try {
                        $current = InvocationContext::enumString($bot->resolveCurrentPlatform());
                    } catch (\Throwable) {
                        $current = null;
                    }
                }
            }

            if ($current === null || $current === '') {
                return false;
            }

            /// return in_array($current, $this->platforms, true);
            // ✅ مقایسه case-insensitive به‌جای in_array سختگیرانه:
            $currentLower = strtolower($current);
            foreach ($this->platforms as $p) {
                if (strtolower($p) === $currentLower) {

                    return true;
                }
            }

            return false;
        }

        /** @param list<mixed> $result */
        private static function flatten(mixed $input, array &$result): void
        {
            if (is_array($input)) {
                foreach ($input as $value) {
                    self::flatten($value, $result);
                }
                return;
            }
            $result[] = $input;
        }
    }

    /**
     * ╔══════════════════════════════════════════════════════════════════╗
     * ║  SignalMatchFilter  —  RC.9 Upgrade                            ║
     * ╚══════════════════════════════════════════════════════════════════╝
     *
     * RC.9 change: extends Filter instead of directly implementing FilterAdaptor.
     * All logic unchanged — pure signal detection.
     *
     * PHP 8.2+ / Laravel 12+ / Krubot RC.9
     */
    final class SignalMatchFilter extends Filter
    {
        /** @var list<string> Normalized lowercase signal keys */
        private array $signals = [];

        /** @var list<string> expanded signals (خود + aliases) — یکبار در constructor */
        private array $expandedSignals;

        private const PRESENCE_MAP = [
            'text'                 => 'message',
            'caption'              => 'message',
            'photo'                => 'photo',
            'visual'               => 'photo',
            'video'                => 'video',
            'movie'                => 'video',
            'document'             => 'document',
            'file'                 => 'document',
            'audio'                => 'audio',
            'sonar'                => 'audio',
            'voice'                => 'voicenote',
            'voicenote'            => 'voicenote',
            'speech'               => 'voicenote',
            'animation'            => 'animation',
            'motion'               => 'animation',
            'sticker'              => 'sticker',
            'video_note'           => 'video_note',
            'round'                => 'video_note',
            'location'             => 'location',
            'geo'                  => 'location',
            'venue'                => 'venue',
            'place'                => 'venue',
            'contact'              => 'contact',
            'identity'             => 'contact',
            'poll'                 => 'poll',
            'dice'                 => 'dice',
            'chance'               => 'dice',
            'game'                 => 'game',
            'challenge'            => 'game',
            'callback_query'       => 'callback_query',
            'callback'             => 'callback_query',
            'inline_query'         => 'inline_query',
            'query'                => 'inline_query',
            'chosen_inline_result' => 'chosen_inline_result',
            'selection'            => 'chosen_inline_result',
            'message_reaction'     => 'message_reaction',
            'reaction'             => 'message_reaction',
            'chat_join_request'    => 'chat_join_request',
            'request'              => 'chat_join_request',
            'my_chat_member'       => 'my_chat_member',
            'status'               => 'my_chat_member',
            'chat_member'          => 'chat_member',
            'access'               => 'chat_member',
            'new_chat_members'     => 'new_chat_members',
            'arrival'              => 'new_chat_members',
            'left_chat_member'     => 'left_chat_member',
            'departure'            => 'left_chat_member',
            'pinned_message'       => 'pinned_message',
            'beacon'               => 'pinned_message',
            'story'                => 'story',
            'moment'               => 'story',
        ];

        private const ALIASES = [
            'visual'    => ['photo'],
            'photo'     => ['visual'],
            'movie'     => ['video'],
            'video'     => ['movie'],
            'file'      => ['document'],
            'document'  => ['file'],
            'sonar'     => ['audio'],
            'audio'     => ['sonar'],
            'speech'    => ['voicenote', 'voice'],
            'voicenote' => ['speech', 'voice'],
            'motion'    => ['animation'],
            'animation' => ['motion'],
            'round'     => ['video_note'],
            'geo'       => ['location'],
            'place'     => ['venue'],
            'identity'  => ['contact'],
            'chance'    => ['dice'],
            'challenge' => ['game'],
            'callback'  => ['callback_query'],
            'query'     => ['inline_query'],
            'selection' => ['chosen_inline_result'],
            'reaction'  => ['message_reaction'],
            'request'   => ['chat_join_request'],
            'status'    => ['my_chat_member'],
            'access'    => ['chat_member'],
            'arrival'   => ['new_chat_members'],
            'departure' => ['left_chat_member'],
            'beacon'    => ['pinned_message'],
            'moment'    => ['story'],
        ];

        private function __construct(string|array $signals)
        {
            $raw = is_array($signals) ? $signals : [$signals];
            $normalized = [];
            for ($i = 0, $n = count($raw); $i < $n; $i++) {
                $item = $raw[$i];
                if ($item instanceof \BackedEnum) {
                    $item = $item->value;
                } elseif (is_object($item) && property_exists($item, 'value')) {
                    $item = $item->value;
                }
                if (!is_string($item) || $item === '') {
                    throw new InvalidArgumentException('SignalMatchFilter accepts only non-empty strings or Signal constants.');
                }
                $normalized[] = strtolower(trim($item));
            }
            if ($normalized === []) {
                throw new InvalidArgumentException('At least one signal is required.');
            }

            $expanded = [];
            foreach ($normalized as $sig) {
                $expanded[] = $sig;
                foreach (self::ALIASES[$sig] ?? [] as $alias) {
                    $expanded[] = $alias;
                }
            }
            $this->expandedSignals = array_values(array_unique($expanded));
        }

        public static function make(string|array $signals): self
        {
            return new self($signals);
        }

        public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
        {
            $fc = $context['filter_context'] ?? $context['fc'] ?? null;
            if (!$fc instanceof InvocationContext) {
                return false;
            }

            $detected = $this->detectSignalKeys($fc, $update);
            if ($detected === []) {
                return false;
            }

            // O(m×n) به‌جای O(m×n×a)
            foreach ($this->expandedSignals as $wanted) {
                if (in_array($wanted, $detected, true)) {
                    return true;
                }
            }
            return false;

            $aliases = self::ALIASES;
            for ($i = 0, $wn = count($this->signals); $i < $wn; $i++) {
                $wanted = $this->signals[$i];
                for ($j = 0, $dn = count($detected); $j < $dn; $j++) {
                    $actual = $detected[$j];
                    if ($actual === $wanted) {
                        return true;
                    }
                    if (isset($aliases[$wanted]) && in_array($actual, $aliases[$wanted], true)) {
                        return true;
                    }
                }
            }
            return false;
        }

        /** @return list<string> */
        private function detectSignalKeys_000000000(InvocationContext $fc, mixed $update): array
        {
            $keys = [];

            foreach (['type', 'update_type', 'content_type', 'signal'] as $field) {
                try {
                    $v = $fc->hunt($field);
                    if (is_string($v) && $v !== '') {
                        $keys[] = strtolower($v);
                    }
                } catch (\Throwable) {}
            }

            $message = InvocationContext::get($fc, 'message')
                ?? InvocationContext::get($update, 'message')
                ?? $update;

            foreach (self::PRESENCE_MAP as $prop => $signalKey) {
                try {
                    $val = (is_object($message) || is_array($message))
                        ? InvocationContext::get($message, $prop)
                        : null;
                    if ($val !== null) {
                        $keys[] = $signalKey;
                    }
                } catch (\Throwable) {}

                try {
                    $val = $fc->hunt($prop);
                    if ($val !== null) {
                        $keys[] = $signalKey;
                    }
                } catch (\Throwable) {}
            }

            return array_values(array_unique($keys));
        }

        private function detectSignalKeys_X3(InvocationContext $fc, mixed $update): array
        {
            $keys = [];

            foreach (['type', 'update_type', 'content_type', 'signal'] as $field) {
                try {
                    $v = $fc->hunt($field);
                    if (is_string($v) && $v !== '') {
                        $keys[] = strtolower($v);
                    }
                } catch (\Throwable) {}
            }

            // ★ مسیر canonical — همان که Krubot برای #[Receive(Signal::*)] استفاده می‌کند
            $message = InvocationContext::get($fc, 'message')
                ?? InvocationContext::get($update, 'message')
                ?? $update;

            if (class_exists(\KrubiK\Enums\Signal::class)) {
                foreach ([false, true] as $envelope) {
                    try {
                        $detected = \KrubiK\Enums\Signal::detect($message, $envelope);
                        if (is_string($detected) && $detected !== '' && $detected !== 'unknown') {
                            $keys[] = strtolower($detected);
                        }
                    } catch (\Throwable) {}
                }
            }

            foreach (self::PRESENCE_MAP as $prop => $signalKey) {
                try {
                    $val = (is_object($message) || is_array($message))
                        ? InvocationContext::get($message, $prop)
                        : null;
                    if ($val !== null) {
                        $keys[] = $signalKey;
                    }
                } catch (\Throwable) {}

                try {
                    $val = $fc->hunt($prop);
                    if ($val !== null) {
                        $keys[] = $signalKey;
                    }
                } catch (\Throwable) {}
            }

            return array_values(array_unique($keys));
        }

        private function detectSignalKeys(InvocationContext $fc, mixed $update): array
        {
            $keys = [];

            // ★ مسیر canonical — همان که Krubot برای #[Receive(Signal::*)] استفاده می‌کند
            $message = InvocationContext::get($fc, 'message')
                ?? InvocationContext::get($update, 'message')
                ?? $update;
    
            // ── Fast path: Signal::detect (canonical) ──
            if (class_exists(\KrubiK\Enums\Signal::class)) {
    
                foreach ([false, true] as $envelope) {
                    try {
                        $detected = \KrubiK\Enums\Signal::detect($message, $envelope);
                        if (is_string($detected) && $detected !== '' && $detected !== 'unknown') {
                            $keys[] = strtolower($detected);
                        }
                    } catch (\Throwable) {}
                }
    
                // ── Short-circuit: اگر Signal::detect جواب داد، presence-map لازم نیست ──
                if ($keys !== []) {
                    return array_values(array_unique($keys));
                }
            }

            foreach (['type', 'update_type', 'content_type', 'signal'] as $field) {
                try {
                    $v = $fc->hunt($field);
                    if (is_string($v) && $v !== '') {
                        $keys[] = strtolower($v);
                    }
                } catch (\Throwable) {}
            }

            foreach (self::PRESENCE_MAP as $prop => $signalKey) {
                try {
                    $val = (is_object($message) || is_array($message))
                        ? InvocationContext::get($message, $prop)
                        : null;
                    if ($val !== null) {
                        $keys[] = $signalKey;
                    }
                } catch (\Throwable) {}

                try {
                    $val = $fc->hunt($prop);
                    if ($val !== null) {
                        $keys[] = $signalKey;
                    }
                } catch (\Throwable) {}
            }

            return array_values(array_unique($keys));
        }
    }

};

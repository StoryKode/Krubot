<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Storage;

use KrubiK\Helpers\JackPoint;
use Illuminate\Support\Facades\Cache;
use Throwable;

trait Link
{
    /**
     * fakeState را به هر storage driver که engine استفاده می‌کند flush می‌کند.
     * سه مسیر پشتیبانی می‌شود:
     *   A) FakeUserStorage (اگر engine آن را expose کند)
     *   B) JackPoint::transform('storage.user.get', ...) intercept
     *   C) مستقیم روی bot property (اگر public باشد)
    */
    protected function syncFakeStateToStorage(): void
    {
        if ($this->fakeState === []) {
            return;
        }

        // ⚡ DEFENSIVE PATH — also write to the "expected" cache keys.
        // Keeps direct-Cache assertions working, and provides fallback when
        // the kernel's driver hasn't been initialized yet.
        $userId   = (string) $this->resolveCandidateUserId();
        $chatId   = (string) $this->resolveCandidateChatId();
        $platform = $this->defaultPlatform ?? 'fake';

        // ⚡ ① CANONICAL PATH — write via userStorage with EXPLICIT userId
        // so evaluateRouteGuards (which reads via userStorage) sees the SAME data.
        // مسیر A: اگر engine یک FakeUserStorage داشت
        // (avoids "no default context" crash before hear())
        if ($this->kernel !== null && method_exists($this->kernel, 'userStorage')) {
            try {
                $this->kernel
                    ->userStorage(null, $userId)   // ⚡ explicit userId
                    ->save($this->fakeState);
            } catch (\Throwable) {
                // driver not ready yet — defensive path below covers it
            }
        }

        // ⚡ ② Defensive — direct cache writes (same format userStorage uses)
        // ── مسیر B: BotStorage (userStorage) ───────────────────────────
        // key format دقیقاً مثل BotStorage::getCacheKey => "krubot:{platform}:user:{userId}"
        $userKey = "krubot:{$platform}:user:{$userId}";  // krubot:fake:user:1
        $existing = Cache::get($userKey, []);
        Cache::put($userKey, array_merge($existing, $this->fakeState), now()->addHour());

        // ── مسیر C: contextStorage key (user+chat composite) ────────────
        $ctxKey = "krubot:{$platform}:ctx:{$chatId}_{$userId}";
        $ctxExisting = Cache::get($ctxKey, []);
        Cache::put($ctxKey, array_merge($ctxExisting, $this->fakeState), now()->addHour());

        // ⚡ ③ In-memory context (used by some guard paths)
        // ── مسیر D: InteractsWithContext (request-level getData) ─────────
        // اگر kernel دارای setData/mergeData باشد:
        if ($this->kernel !== null && method_exists($this->kernel, 'mergeData')) {
            $this->kernel->mergeData($this->fakeState);
        }

        // ⚡ ④ JackPoint overrides (kept)
        // مسیر E: JackPoint intercept (zero-patch روی engine) برای هر مسیر ناشناخته
        // هر بار engine storage.get یا storage.has می‌زند، ما پاسخ می‌دهیم.
        $state = $this->fakeState;
        JackPoint::on('state.get', static fn (string $key) =>
            array_key_exists($key, $state) ? $state[$key] : null,
        );
        JackPoint::on('state.has', static fn (string $key) =>
            array_key_exists($key, $state),
        );
    }
};

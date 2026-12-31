<?php

declare(strict_types=1);

namespace KrubiK\Testability\ToolBox\Storage;

use Illuminate\Support\Facades\Cache;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RedisStore;
use ReflectionClass;
use Throwable;

/**
 * 🗂 StorageInspector — Beautiful text visualization of all Krubot cache entries.
 *
 * Zero-config: works with Cache::fake() (ArrayStore), Redis, and Database stores.
 * Color-coded ANSI output for CLI; safe to render inside PHPUnit/Pest.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class Inspector
{
    private string $rootNamespace = 'krubot';
    private bool $includeEmpty = false;
    private ?string $filterPlatform = null;
    private ?string $filterScope = null;
    private ?string $filterOperative = null;
    private ?string $filterId = null;

    public static function make(): self { return new self(); }

    public function platform(string $p): self { $this->filterPlatform = $p; return $this; }
    public function scope(string $s): self { $this->filterScope = $s; return $this; }
    public function operative(string $o): self { $this->filterOperative = $o; return $this; }
    public function id(string $id): self { $this->filterId = $id; return $this; }
    public function includeEmpty(bool $v = true): self { $this->includeEmpty = $v; return $this; }

    // ─────────────────────────────────────────────────────────────
    // Collection
    // ─────────────────────────────────────────────────────────────

    /** @return array<string, mixed> raw cache-key → value */
    public function raw(): array
    {
        $store = Cache::getStore();

        if ($store instanceof ArrayStore) {
            return $this->fromArrayStore($store);
        }
        if ($store instanceof RedisStore) {
            return $this->fromRedis($store);
        }

        // Fallback: try getAllKeys() (custom store) or skip
        if (method_exists($store, 'getAllKeys')) {
            try {
                $out = [];
                foreach ((array) $store->getAllKeys() as $k) {
                    if (str_starts_with((string) $k, $this->rootNamespace . ':')) {
                        $out[$k] = Cache::get($k);
                    }
                }
                return $out;
            } catch (Throwable) {}
        }

        return [];
    }

    private function fromArrayStore(ArrayStore $store): array
    {
        try {
            $ref = new ReflectionClass($store);
            $prop = $ref->getProperty('storage');
            $prop->setAccessible(true);
            $storage = (array) $prop->getValue($store);
        } catch (Throwable) {
            return [];
        }

        $prefix = $this->rootNamespace . ':';
        $out = [];
        foreach ($storage as $key => $entry) {
            if (!is_string($key) || !str_starts_with($key, $prefix)) continue;
            $value = is_array($entry) && array_key_exists('value', $entry)
                ? $entry['value']
                : $entry;
            $out[$key] = $value;
        }
        return $out;
    }

    private function fromRedis(RedisStore $store): array
    {
        try {
            $conn = $store->connection();
            $prefix = method_exists($store, 'getPrefix') ? $store->getPrefix() : '';
            $keys = $conn->keys($prefix . $this->rootNamespace . ':*');
            $out = [];
            foreach ($keys as $k) {
                $stripped = $prefix !== '' && str_starts_with($k, $prefix)
                    ? substr($k, strlen($prefix))
                    : $k;
                $out[$stripped] = Cache::get($stripped);
            }
            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    // ─────────────────────────────────────────────────────────────
    // Parsing
    // ─────────────────────────────────────────────────────────────

    /**
     * @return array{0:?string,1:string,2:string,3:string}|null
     *         [operative, platform, scope, id]
    */
    public function parseKey(string $key): ?array
    {
        if (!str_starts_with($key, $this->rootNamespace . ':')) return null;
        $rest = substr($key, strlen($this->rootNamespace) + 1);
        $parts = explode(':', $rest);
        if (count($parts) < 3) return null;

        // 3 → legacy: platform:scope:id
        if (count($parts) === 3) {
            return [null, $parts[0], $parts[1], $parts[2]];
        }
        // 4 → multi-bot: operative:platform:scope:id
        if (count($parts) === 4) {
            return [$parts[0], $parts[1], $parts[2], $parts[3]];
        }
        // more → join trailing id
        return [
            $parts[0],
            $parts[1],
            $parts[2],
            implode(':', array_slice($parts, 3)),
        ];
    }

    /** @return array<string, array<string, array<string, array<string, mixed>>>> */
    public function tree(): array
    {
        $tree = [];
        foreach ($this->raw() as $key => $value) {
            $parsed = $this->parseKey($key);
            if ($parsed === null) continue;
            [$operative, $platform, $scope, $id] = $parsed;

            if ($this->filterPlatform  !== null && $platform  !== $this->filterPlatform)  continue;
            if ($this->filterScope     !== null && $scope     !== $this->filterScope)     continue;
            if ($this->filterOperative !== null && ($operative ?? '_legacy') !== $this->filterOperative) continue;
            if ($this->filterId        !== null && $id        !== $this->filterId)        continue;
            if (!$this->includeEmpty && empty($value)) continue;

            $tree[$operative ?? '_legacy'][$platform][$scope][$id] = $value;
        }

        ksort($tree);
        foreach ($tree as &$platforms) {
            ksort($platforms);
            foreach ($platforms as &$scopes) { ksort($scopes); }
        }
        return $tree;
    }

    // ─────────────────────────────────────────────────────────────
    // Renderers
    // ─────────────────────────────────────────────────────────────

    public function dump(?callable $writer = null): self
    {
        $out = $this->renderTree($this->tree());
        $writer ? $writer($out) : fwrite(STDOUT, $out);
        return $this;
    }

    public function dumpMatrix(?string $scope = null, ?callable $writer = null): self
    {
        $out = $this->renderMatrix($scope);
        $writer ? $writer($out) : fwrite(STDOUT, $out);
        return $this;
    }

    public function dumpAll(?callable $writer = null): self
    {
        $out = $this->renderTree($this->tree()) . $this->renderMatrix(null);
        $writer ? $writer($out) : fwrite(STDOUT, $out);
        return $this;
    }

    public function toArray(): array { return $this->tree(); }

    // ── tree renderer ────────────────────────────────────────────

    private function renderTree(array $tree): string
    {
        $o = "\n";
        $o .= "\033[1;36m╔══════════════════════════════════════════════════════════════════╗\033[0m\n";
        $o .= "\033[1;36m║  🗂  KRUBOT STORAGE SNAPSHOT                                    ║\033[0m\n";
        $o .= "\033[1;36m╚══════════════════════════════════════════════════════════════════╝\033[0m\n\n";

        if ($tree === []) {
            return $o . "  \033[33m(empty — no krubot:* keys found)\033[0m\n\n";
        }

        $totalEntries = 0; $totalBytes = 0;

        foreach ($tree as $op => $platforms) {
            $opLabel = $op === '_legacy' ? 'legacy (single-bot)' : $op;
            $o .= "  \033[1;35m▶ operative: {$opLabel}\033[0m\n";

            foreach ($platforms as $platform => $scopes) {
                $o .= "    \033[1;33m┌─ platform:\033[0m \033[1;37m{$platform}\033[0m\n";

                foreach ($scopes as $scope => $entries) {
                    $icon = match($scope) {
                        'user' => '👤', 'chat' => '💬', 'ctx' => '🎯',
                        'driver' => '⚙️ ', 'global' => '🌐',
                        default => '📦',
                    };
                    $o .= "    \033[1;33m│\033[0m  {$icon} \033[1;37m{$scope}\033[0m "
                        . "\033[0;90m(" . count($entries) . ")\033[0m\n";

                    foreach ($entries as $id => $value) {
                        $totalEntries++;
                        $size = strlen(serialize($value));
                        $totalBytes += $size;
                        $type = $this->typeLabel($value);

                        $o .= "    \033[1;33m│\033[0m    \033[0;90m├─\033[0m "
                            . "\033[1;36m{$id}\033[0m  "
                            . "\033[0;90m[{$type}, {$size}b]\033[0m\n";

                        $indent = "    \033[1;33m│\033[0m    \033[0;90m│  \033[0m ";
                        $o .= $this->renderPayload($value, $indent);
                    }
                }
                $o .= "    \033[1;33m└\033[0m\n";
            }
        }

        $o .= "\n  \033[1;32m✓ Summary:\033[0m {$totalEntries} entries · "
            . $this->humanSize($totalBytes) . "\n\n";
        return $o;
    }

    private function renderPayload(mixed $value, string $indent): string
    {
        if (!is_array($value)) {
            return $indent . $this->fmtScalar($value) . "\n";
        }
        if ($value === []) {
            return $indent . "\033[0;90m(array{})\033[0m\n";
        }

        $o = '';
        foreach ($value as $k => $v) {
            $formatted = is_array($v)
                ? $this->fmtCompactArray($v)
                : $this->fmtScalar($v);
            $o .= $indent . "\033[1;34m{$k}\033[0m \033[0;90m=>\033[0m {$formatted}\n";
        }
        return $o;
    }

    // ── matrix renderer (the killer view) ────────────────────────

    private function renderMatrix(?string $scopeFilter): string
    {
        // Collect: [scope][id][platform] => value
        $byScope = [];
        $platforms = [];
        $operatives = [];

        foreach ($this->raw() as $key => $value) {
            $parsed = $this->parseKey($key);
            if ($parsed === null) continue;
            [$op, $platform, $scope, $id] = $parsed;

            if ($scopeFilter !== null && $scope !== $scopeFilter) continue;

            $opLabel = $op ?? '_legacy';
            $platforms[$opLabel][$platform] = true;
            $byScope[$scope][$id][$opLabel][$platform] = $value;
            $operatives[$opLabel] = true;
        }

        $o = "\n";
        $o .= "\033[1;35m╔══════════════════════════════════════════════════════════════════════════╗\033[0m\n";
        $o .= "\033[1;35m║  🧭 PLATFORM MATRIX  (write ↔ read consistency across platforms)        ║\033[0m\n";
        $o .= "\033[1;35m╚══════════════════════════════════════════════════════════════════════════╝\033[0m\n";

        if ($byScope === []) {
            return $o . "\n  \033[33m(no entries to compare)\033[0m\n\n";
        }

        ksort($byScope);

        foreach ($byScope as $scope => $ids) {
            $o .= "\n  \033[1;37mscope:\033[0m \033[1;33m{$scope}\033[0m\n";

            foreach ($ids as $id => $perOperative) {
                foreach ($perOperative as $opLabel => $perPlatform) {
                    ksort($perPlatform);
                    $cols = array_keys($perPlatform);

                    $o .= "    \033[1;34m{$opLabel} / id=\033[0m\033[1;36m{$id}\033[0m\n";
                    $o .= "    " . str_repeat('─', 60) . "\n";

                    // collect all keys across platforms in this bucket
                    $allKeys = [];
                    foreach ($perPlatform as $payload) {
                        if (is_array($payload)) {
                            foreach (array_keys($payload) as $k) $allKeys[$k] = true;
                        }
                    }
                    ksort($allKeys);

                    if ($allKeys === []) {
                        $o .= "      \033[0;90m(empty payload)\033[0m\n";
                        continue;
                    }

                    $colWidths = [];
                    foreach ($cols as $c) $colWidths[$c] = max(10, strlen($c) + 2);

                    // header
                    $o .= "      \033[0;90m" . str_pad('key', 18) . "\033[0m";
                    foreach ($cols as $c) {
                        $o .= " \033[1;33m" . str_pad($c, $colWidths[$c]) . "\033[0m";
                    }
                    $o .= "\n";

                    foreach (array_keys($allKeys) as $k) {
                        $o .= "      \033[1;34m" . str_pad((string) $k, 18) . "\033[0m";
                        foreach ($cols as $c) {
                            $cell = $this->matrixCell($perPlatform[$c] ?? null, $k);
                            $o .= " " . str_pad($cell['rendered'], $colWidths[$c] + strlen($cell['rendered']) - mb_strwidth(strip_tags($cell['rendered'])));
                        }
                        $o .= "\n";
                    }
                }
            }
        }

        $o .= "\n";
        return $o;
    }

    /** @return array{rendered:string, present:bool} */
    private function matrixCell(mixed $payload, string $key): array
    {
        if (!is_array($payload)) {
            return ['rendered' => "\033[1;31m✘ miss\033[0m", 'present' => false];
        }
        if (!array_key_exists($key, $payload)) {
            return ['rendered' => "\033[1;31m✘ miss\033[0m", 'present' => false];
        }
        $v = $payload[$key];
        $rendered = match (true) {
            $v === true  => "\033[1;32m✔ true\033[0m",
            $v === false => "\033[1;33m✔ false\033[0m",
            $v === null  => "\033[0;90m✔ null\033[0m",
            is_scalar($v) => "\033[1;32m✔ " . substr((string) $v, 0, 12) . "\033[0m",
            default      => "\033[1;32m✔ " . get_debug_type($v) . "\033[0m",
        };
        return ['rendered' => $rendered, 'present' => true];
    }

    // ── scalar/array helpers ─────────────────────────────────────

    private function fmtScalar(mixed $v): string
    {
        return match (true) {
            $v === null   => "\033[0;90mnull\033[0m",
            $v === true   => "\033[1;32mtrue\033[0m",
            $v === false  => "\033[1;31mfalse\033[0m",
            is_string($v) => "\033[0;33m'" . addcslashes($v, "'\n") . "'\033[0m",
            is_int($v), is_float($v) => "\033[0;36m{$v}\033[0m",
            is_object($v) => "\033[0;90m<" . $v::class . ">\033[0m",
            default       => "\033[0;90m<" . get_debug_type($v) . ">\033[0m",
        };
    }

    private function fmtCompactArray(array $v): string
    {
        if ($v === []) return "\033[0;90m[]\033[0m";
        $json = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false && strlen($json) > 60) $json = substr($json, 0, 57) . '...';
        return "\033[0;90m" . ($json ?: 'array') . "\033[0m";
    }

    private function typeLabel(mixed $v): string
    {
        if (is_array($v)) return 'array[' . count($v) . ']';
        if (is_object($v)) return $v::class;
        return get_debug_type($v);
    }

    private function humanSize(int $bytes): string
    {
        if ($bytes < 1024) return "{$bytes} B";
        if ($bytes < 1048576) return round($bytes / 1024, 1) . " KB";
        return round($bytes / 1048576, 2) . " MB";
    }
}

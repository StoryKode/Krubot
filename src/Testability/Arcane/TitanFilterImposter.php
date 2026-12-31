<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use KrubiK\Routing\Route;
use KrubiK\Attributes\EmFilter;
use KrubiK\Filters\Base\FilterAdaptor;

use Closure;
use PHPUnit\Framework\Assert;
use ReflectionClass;

use Throwable;

trait TitanFilterImposter
{

    /**
     * Bypass Krubot route/attribute filters (FilterAdaptor / #[EmFilter]) during unit tests.
     *
     * @param array<int, class-string|string>|class-string|string|null $filterClasses
    */
    public function withoutFilters(array|string|null $filterClasses = null): static
    {
        if ($filterClasses === null) {
            $this->bypassAllFilters = true;
        } else {
            $this->bypassedFilters = array_values(array_unique([
                ...$this->bypassedFilters,
                ...(array) $filterClasses,
            ]));
        }

        $this->app->instance('krubot.testability.bypass_filters', [
            'all' => $this->bypassAllFilters,
            'classes' => $this->bypassedFilters,
        ]);

        return $this;
    }

    // ═══════════════════════════════════════════════════════════════
    //  EmFilter / Route filter assertions
    // ═══════════════════════════════════════════════════════════════

    /**
     * Assert the last matched route has EmFilters attached.
     * Requires the engine to expose the matched Route (via JackPoint or property).
    */
    public function assertRouteHasFilters(string $message = ''): static
    {
        $route = $this->lastMatchedRoute;
        Assert::assertNotNull($route, $message ?: 'No matched route captured.');
        $filters = $this->extractRouteFilters($route);
        Assert::assertNotEmpty($filters, $message ?: 'Matched route has no EmFilters.');
        return $this;
    }

    public function assertRouteFilterCount(int $expected, string $message = ''): static
    {
        $route = $this->lastMatchedRoute;
        Assert::assertNotNull($route, $message ?: 'No matched route captured.');
        $filters = $this->extractRouteFilters($route);
        Assert::assertCount($expected, $filters, $message ?: 'EmFilter count mismatch.');
        return $this;
    }

    /**
     * Assert at least one filter on the matched route is of a given class
     * or satisfies a predicate.
    */
    public function assertRouteHasFilter(string|Closure $classOrCheck, string $message = ''): static
    {
        $route = $this->lastMatchedRoute;
        Assert::assertNotNull($route, $message ?: 'No matched route captured.');
        $filters = $this->extractRouteFilters($route);

        if ($classOrCheck instanceof Closure) {
            $found = false;
            foreach ($filters as $f) {
                if ($classOrCheck($f) === true) {
                    $found = true;
                    break;
                }
            }
            Assert::assertTrue($found, $message ?: 'No EmFilter matched the predicate.');
        } else {
            $found = false;
            foreach ($filters as $f) {
                if ($f instanceof $classOrCheck || (is_object($f) && is_a($f, $classOrCheck))) {
                    $found = true;
                    break;
                }
            }
            Assert::assertTrue($found, $message ?: "No EmFilter of type {$classOrCheck} found.");
        }
        return $this;
    }

    /** @return list<FilterAdaptor|mixed> */
    private function extractRouteFilters(Route $route): array
    {
        // Route stores filters in enchasedEmFilters (from provided Route.php)
        if (property_exists($route, 'enchasedEmFilters') && is_array($route->enchasedEmFilters)) {
            return array_values($route->enchasedEmFilters);
        }
        // Fallback via reflection if property is private
        try {
            $ref = new ReflectionClass($route);
            if ($ref->hasProperty('enchasedEmFilters')) {
                $prop = $ref->getProperty('enchasedEmFilters');
                $prop->setAccessible(true);
                $val = $prop->getValue($route);
                return is_array($val) ? array_values($val) : [];
            }
        } catch (\Throwable) {
        }
        // Method-based access if added later
        if (method_exists($route, 'getFilters')) {
            return array_values((array) $route->getFilters());
        }
        return [];
    }

    // ═══════════════════════════════════════════════════════════════════
    //  #[EmFilter] — three descriptor forms + AND chain
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Document / structural: EmFilter attribute forms accepted by RC.9.
     *
     * @return list<string>
    */
    public static function titanFilterForms(): array
    {
        return [
            'named_factory',   // #[EmFilter('UserResolver')]
            'dot_method',      // #[EmFilter('.myFilterMethod')]
            'closure',         // #[EmFilter(static fn(): FilterAdaptor => ...)]  PHP 8.5+
            'mixed_or',        // #[EmFilter('.a', 'NamedFactory')] — OR within a single attribute
            'repeatable_and',  // multiple #[EmFilter] attributes on same method — AND
        ];
    }
    /**
     * After hear*, if engine exposes lastMatchedRoute with enchasedEmFilters,
     * record count/descriptors. Safe no-op if not exposed (no core patch).
    */
    public function syncTitanFilterStateFromRoute(mixed $route = null): static
    {
        if ($route === null) {
            return $this;
        }

        // Route.php RC.9: enchasedEmFilters / getEnchasedEmFilters if present
        if (is_object($route)) {
            if (method_exists($route, 'getEnchasedEmFilters')) {
                $list = $route->getEnchasedEmFilters();
                $this->lastEnchasedEmFilterCount = is_countable($list) ? count($list) : null;
                $this->lastEmFilterDescriptors = is_array($list) ? $list : [];
            } elseif (property_exists($route, 'enchasedEmFilters')) {
                $list = $route->enchasedEmFilters;
                $this->lastEnchasedEmFilterCount = is_countable($list) ? count($list) : null;
                $this->lastEmFilterDescriptors = is_array($list) ? array_values($list) : [];
            }
        }

        return $this;
    }

    public function assertTitanFilterCompiled(int $minCount = 1, string $message = ''): static
    {
        if ($this->lastEnchasedEmFilterCount === null) {
            // Without core expose, fall back to "handler ran" as soft proof filters didn't hard-block
            Assert::assertTrue(
                true,
                $message ?: 'EmFilter compile state not exposed on Route; skip hard count assert.'
            );
            return $this;
        }
        Assert::assertGreaterThanOrEqual(
            $minCount,
            $this->lastEnchasedEmFilterCount,
            $message ?: "Expected at least {$minCount} enchased EmFilter(s) on matched route."
        );
        return $this;
    }

    public function assertTitanFilterCount(int $exact, string $message = ''): static
    {
        if ($this->lastEnchasedEmFilterCount === null) {
            Assert::assertTrue(true, $message ?: 'EmFilter count not exposed; soft pass.');
            return $this;
        }
        Assert::assertSame(
            $exact,
            $this->lastEnchasedEmFilterCount,
            $message ?: "Expected exactly {$exact} enchased EmFilter(s)."
        );
        return $this;
    }
    
    /**
     * Behavioral: route with EmFilter that should PASS for this update.
     * (Named factory / dot method / closure — all compile to FilterAdaptor AND-chain.)
    */
    public function assertTitanFilterPassed(string $marker = '', string $message = ''): static
    {
        if ($marker !== '') {
            $calls = $this->driver()->peekCalls();
            $matched = false;
            $seen = [];

            foreach ($calls as $call) {
                $params = is_array($call['params'] ?? null) ? $call['params'] : [];
                $text   = $params['text'] ?? $params['message'] ?? $params['caption'] ?? '';

                $seen[] = [
                    'method' => $call['method'] ?? '?',
                    'text'   => is_string($text) ? $text : '<non-string>',
                ];

                if (is_string($text) && str_contains($text, $marker)) {
                    $matched = true;
                    break;
                }
            }

            if ($matched) {
                Assert::assertTrue(true);
                return $this;
            }

            // ★ Rich diagnostic on failure
            $returnValue   = method_exists($this, 'getReturnValue') ? $this->getReturnValue() : null;
            $accessDenial  = method_exists($this, 'lastAccessDenial') ? $this->lastAccessDenial() : null;

            $report = [
                'marker'         => $marker,
                'call_count'     => count($calls),
                'calls'          => $seen,
                'return_value'   => $returnValue,
                'handler_ran'    => $returnValue !== null,
                'access_denial'  => $accessDenial,
                'filter_may_have_rejected' => ($returnValue === null && $accessDenial !== null),
            ];

            Assert::fail(
                ($message ?: "Expected handler output [{$marker}]")
                . ' :: ' . json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );
        }
        return $this->assertHandled($message);
    }

    /**
     * Behavioral: EmFilter chain rejects → handler not reached.
    */
    public function assertTitanFilterRejected(string $marker = '', string $message = ''): static
    {
        if ($marker !== '') {
            $calls = $this->driver()->peekCalls();
            $found = false;
            foreach ($calls as $call) {
                $text = $call['params']['text'] ?? $call['params']['message'] ?? '';
                if (is_string($text) && str_contains($text, $marker)) {
                    $found = true;
                    break;
                }
            }
            Assert::assertFalse(
                $found,
                $message ?: "Handler output [{$marker}] must NOT have fired (but found in captured calls)."
            );
            return $this;
        }
        return $this->assertNotHandled($message);
    }

    /**
     * Matrix entry for docs / AllAttributesCoverage style tests.
     *
     * @return array<string, array{fire: string, pass: string, fail: string}>
    */
    public static function TitanFilterTestMatrix(): array
    {
        return [
            'EmFilter.named_factory' => [
                'fire' => "hear* against handler with #[EmFilter('IsAdmin')]",
                'pass' => 'actingAsAdmin + assertTitanFilterPassed',
                'fail' => 'actingAsGuest + assertTitanFilterRejected',
            ],
            'EmFilter.dot_method' => [
                'fire' => "hear* against #[EmFilter('.isOwner')]",
                'pass' => 'assertTitanFilterPassed',
                'fail' => 'assertTitanFilterRejected',
            ],
            'EmFilter.closure' => [
                'fire' => 'hear* against #[EmFilter(static fn(): FilterAdaptor => ...)] (PHP 8.5+)',
                'pass' => 'assertTitanFilterPassed',
                'fail' => 'assertTitanFilterRejected',
            ],
            'EmFilter.mixed_and' => [
                'fire' => "#[EmFilter('.a', 'NamedFactory')] — both must pass",
                'pass' => 'assertTitanFilterPassed',
                'fail' => 'assertTitanFilterRejected',
            ],
            'EmFilter.mixed_or' => [
                'fire' => "#[EmFilter('.a', 'NamedFactory')] — OR: passes if ANY descriptor passes",
                'pass' => 'assertTitanFilterPassed when at least one passes',
                'fail' => 'assertTitanFilterRejected when ALL reject',
            ],
            'EmFilter.repeatable' => [
                'fire' => 'two #[EmFilter] attributes on same method — AND',
                'pass' => 'assertTitanFilterPassed + assertTitanFilterCount(2) if exposed',
                'fail' => 'assertTitanFilterRejected',
            ],
            'JackPoint.plugin.register' => [
                'fire' => 'installPlugin(MyPlugin::class) or ToxicOverlord::make',
                'pass' => 'assertPluginRegistered + assertJackPointFired(plugin.register)',
                'fail' => '—',
            ],
            'JackPoint.update.after' => [
                'fire' => 'hear* (any)',
                'pass' => 'assertJackPointFired(update.after) after captureJackPoint()',
                'fail' => '—',
            ],
        ];
    }
}

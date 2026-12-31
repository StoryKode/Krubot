<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use KrubiK\Facades\CyberSense;
use PHPUnit\Framework\Assert;
use Closure;

use KrubiK\Helpers\JackPoint;
use KrubiK\Extensions\ToxicOverlord;

/**
 * ── JackPoint ,|, ToxicOverlord ───────────────────────────────────────────
 *   plugin.register  — fired by ToxicOverlord::make()
 *   synapses.*       — BlackWire absorption lifecycle
 *   handler.returned / update.after — already used for return capture
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait PluginHypno
{

    // ═══════════════════════════════════════════════════════════════════
    //  TOXIC OVERLORD / plugin.register
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Install plugin via real ToxicOverlord path and assert registration signal.
     *
     * @param  class-string  $pluginClass
    */
    public function installPlugin(string $pluginClass, array $config = []): static
    {
        if (class_exists(ToxicOverlord::class)) {
            ToxicOverlord::make($pluginClass, $config);
        } elseif (method_exists(JackPoint::class, 'install')) {
            JackPoint::install($pluginClass);
        }
        return $this;
    }

    public function assertPluginRegistered(string $pluginClass, string $message = ''): static
    {
        $found = in_array($pluginClass, $this->registeredPlugins, true);

        // Fallback: registry itself
        if (!$found && class_exists(ToxicOverlord::class)) {
            $found = ToxicOverlord::equips($pluginClass)
                || in_array($pluginClass, array_map(
                    static fn($p) => is_object($p) ? $p::class : (string) $p,
                    ToxicOverlord::loadout()
                ), true)
                || in_array($pluginClass, ToxicOverlord::cryptonCodex(), true);
        }

        Assert::assertTrue(
            $found,
            $message ?: "Expected plugin [{$pluginClass}] to be registered (plugin.register / ToxicOverlord)."
        );
        return $this;
    }

    public function assertToxicOverlordRevisionAtLeast(int $min, string $message = ''): static
    {
        if (!class_exists(ToxicOverlord::class)) {
            Assert::markTestSkipped('ToxicOverlord not available');
            return $this;
        }
        Assert::assertGreaterThanOrEqual(
            $min,
            ToxicOverlord::revision(),
            $message ?: "Expected ToxicOverlord revision >= {$min}."
        );
        return $this;
    }

    /**
     * Snapshot registry for debugger-style asserts.
     *
     * @return array{count: int, revision: int, markers?: list<string>, plugins?: list<string>}
    */
    public function toxicOverlordSnapshot(): array
    {
        if (!class_exists(ToxicOverlord::class)) {
            return ['count' => 0, 'revision' => 0];
        }
        return ToxicOverlord::coreDump();
    }
}

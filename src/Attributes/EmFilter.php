<?php

declare(strict_types=1);

namespace KrubiK\Attributes;

use Attribute;

/**
 * ╔══════════════════════════════════════════════════════════════════════════╗
 * ║  #[EmFilter]  —  RC.9 Multi-form Filter Attribute                      ║
 * ╚══════════════════════════════════════════════════════════════════════════╝
 *
 * Attach one or more filter descriptors to a Nexus method (or class).
 * All descriptors are AND-chained: every one must pass for the route to match.
 *
 * ── SUPPORTED FORMS ──────────────────────────────────────────────────────
 *
 *   // PHP 8.5+: closure in constant expression (zero-string overhead)
 *   #[EmFilter(static fn(): FilterAdaptor => F::cmd('go')->and(F::IsUser()))]
 *
 *   // PHP 8.2+: named factory string (registered via JackPoint::F()->rtx())
 *   #[EmFilter('UserResolver')]
 *
 *   // RC.9 NEW: dot-prefixed method reference on the same Nexus class
 *   #[EmFilter('.myFilterMethod')]          // resolves $this->myFilterMethod()
 *   #[EmFilter('.filterA', '.filterB')]     // multiple → AND-chained
 *   #[EmFilter('.filterA', 'NamedFactory')] // mixed forms work too
 *
 *   // Multiple attributes on one method → AND-chained
 *   #[EmFilter('.filterA')]
 *   #[EmFilter('NamedFactory')]
 *   public function handle(...): void {}
 *
 * ── DOT-PREFIX RULES ─────────────────────────────────────────────────────
 *
 *   - String must start with '.'
 *   - The part after '.' must be a valid PHP method name: / [a-zA-Z_][a-zA-Z0-9_] * /
 *   - The method must exist on the Nexus class and return FilterAdaptor
 *   - Best placed on methods that live in the same Nexus (class-level usage)
 *   - Irrelevant in non-class contexts (adapter will throw a clear message)
 *
 * ── PERFORMANCE ──────────────────────────────────────────────────────────
 *
 *   All forms are compiled ONCE in integrateNexus() and stored in
 *   Route::$enchasedEmFilters. Zero reflection in the per-update dispatch loop.
 *
 * @see \KrubiK\Routing\Arcane\TitanTurbine::adaptTitanFilter()
 * @see \KrubiK\Routing\Arcane\TitanTurbine::compileEmFilterAttribute()
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final class EmFilter
{
    /**
     * @var list<mixed> Raw descriptor arguments as given to the attribute.
     *                  Interpreted by TitanTurbine::adaptTitanFilter().
     *                  May be: Closure, FilterAdaptor, string (named factory), string (dot-prefix).
    */
    public readonly array $descriptors;

    /**
     * Accept any number of descriptors:
     *
     *   #[EmFilter('.methodA')]
     *   #[EmFilter('.methodA', '.methodB')]
     *   #[EmFilter(static fn(): Filter => ...)]
     *   #[EmFilter(static fn(): FilterAdaptor => ...)]
     *   #[EmFilter('NamedFactory')]
     *
     * At runtime ReflectionAttribute::getArguments() returns these as an indexed array.
     * The adapter reads them positionally.
    */
    public function __construct(mixed ...$descriptors)
    {
        $this->descriptors = array_values($descriptors);
    }
}

<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Enums;

use KrubiK\Invocation\FlowDNA;

/**
 * ╔═══════════════════════════════════════════════════════════════════════╗
 * ║  MagicDNA  —  RC.9+  MagicFilter chain-invocation DNA-identifier Enum ║
 * ╚═══════════════════════════════════════════════════════════════════════╝
 *
 * Replaces every raw `$this->kind`, `dna:`, `$segment['type']` string literal across
 * FBrain, FCortex, InvocationContext, MagicFilter, and EpicEngine.
 *
 * Oftenly used in ::
 * MagicFilter::pushSegment(), resolve(), isPure(), and __toString().
 *
 * Values are lowercase strings so serialized output, log messages,
 * and legacy string comparisons (`$ctx->kind === 'operator'`) still work
 * after a `->value` or `(string)` cast.
 *
 * ── Usage ──────────────────────────────────────────────────────────
 *
 *   // Build InvocationContext:
 *   InvocationContext::gen(dna: MagicDNA::Examination);
 *   InvocationContext::gen(dna: 'operator');          // still works
 *
 *   // Compare:
 *   if ($ctx->kind === MagicDNA::Provisioner->value) ...
 *   if ($ctx->era  === MagicDNA::Source)         ...  // enum-aware
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
enum MagicDNA: string implements FlowDNA
{
    /** Property / attribute access: `F->text` */
    case Prop     = 'prop';

    /** Registered source root: `F->message` (via FBrain::uplinkSource) */
    case Source      = 'source';

    /** Registered calculation transform: `F->text->lower` (via FBrain::storeMutation) */
    case Mutation     = 'mutation';

    case Examination  = 'examination';

    /** Raw method call: `F->text->someMethod('arg')` */
    case Method   = 'method';

    /** Selector sub-chain gate: `F->message->selector($inner)` */
    case Selector = 'selector';

    case Func     = '__func__';

    case Path       = 'path';     // ← جدید: cascade lookup

    case Extraction = 'wherextractor';

    case RCombinate = 'right_combntor';
    
    case Provisioner = 'provisioner';
    case Filter      = 'filter';
    case Predicate   = 'predicate';
    case Handler     = 'handler';

    // ── Normalisation & Convenience ──────────────────────────────────────────────────
    /**
     * Unifies MagicDNA, and raw string identifiers into a canonical MagicDNA case.
     * Normalize any incoming dna/kind representation into the canonical MagicDNA form.
     *
     * Accept either a string or an enum instance and normalise to the enum.
     * This is the single choke-point for all "string|MagicDNA" inputs.
     * 
     * Throws on unknown values.
    */
    public static function convert(string|FlowDNA $value): self
    {
        if ($value instanceof FlowDNA) {
            return $value;
        }

        // Bridge raw MagicDNA string values (MagicDNA::Source->value, MagicDNA::Examination->value) to MagicDNA
        return self::from(strtolower(trim($value)));
    }

    /**
     * Convenience: Like convert() but returns null on unknown values instead of throwing.
    */
    public static function tryConvert(string|FlowDNA $value): ?self
    {
        if ($value instanceof FlowDNA) {
            return $value;
        }
        return self::tryFrom(strtolower($value));
    }

    /** Alias so `MagicDNA::Examination->label()` gives you a pretty title. */
    public function label(): string
    {
        return ucwords($this->value);   /// ucfirst(...)
    }

    /** Convenience: the string value, identical to ->value but reads like a cast. */
    public function toStr(): string // Enums not-yet-can implement \Stringable|__toString in PHP 8.x^
    {
        return $this->value;
    }
}

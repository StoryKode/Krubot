<?php

declare(strict_types=1);

namespace KrubiK\Filters\Base;

use KrubiK\Invocation\Result;

/**
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  ImportantFilter  —  TitanFilter Always-Run Filter Opt-In Base   ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * Extend this instead of `Filter` when your filter:
 *
 *   a) Provides data to handler parameters via ExtraInjects, AND/OR
 *   b) Must invert / transform a value regardless of earlier rejections
 *      (e.g. logical-NOT wrapping a nullable property).
 *   c) must run even when an earlier sibling in the AND-chain has already rejected.
 *
 * The engine (runTitanFiltersOn) checks `$filter->important()` and,
 * when `true`, will still invoke the filter even if a preceding sibling
 * in the AND-chain returned a soft rejection (not a hard `false`).
 *
 * ── Semantics ─────────────────────────────────────────────────────
 *
 *   "Soft rejection" = a preceding filter returned neither `true` nor
 *   a non-empty array (e.g. it returned `false` for its own predicate).
 *   In a standard AND chain that kills the route, BUT important filters
 *   still run to deliver their data / transformed value into ExtraInjects.
 *
 *   If the overall chain result is still `false` after all important
 *   filters have been consulted, the route is correctly skipped.
 *
 * ── Opt-in ────────────────────────────────────────────────────────
 *
 *   final class UserResolver extends ImportantFilter
 *   {
 *       public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
 *       {
 *           $user = User::find(...);
 *           return $user ? ['user' => $user] : false;
 *       }
 *   }
 * Mirrors `ImportantBaseOperation` from the upstream operation model.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
abstract class ImportantFilter extends Filter
{
    /**
     * Always returns true — this filter MUST run even when earlier
     * siblings in the AND-chain have already soft-rejected.
    */
    final public function important(): bool
    {
        return true;
    }
}

<?php

namespace KrubiK\Drivers\Contracts;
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

use KrubiK\Krubot;

/**
 * The foundational contract for all drivers.
 *
 * This interface defines the essential methods a driver must implement to interact
 * with its specific platform's API. It ensures that Krubot can
 * communicate with any driver in a standardized way.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Official website of engine.
 * @version Krubot: ×RC.8×
 * @license MIT
*/
interface MultiverseEnforcer
{

    public function assignCodeName(string $alias): static;
    public function getCodeName(): string;
    public function setName(string $name): static;
    public function getName(): string;
    public function serve(?Krubot $warlord): static;
    public function warlord(): ?Krubot;

    // The operational regiment/team for this enforcer.
    public function regiment(): string;
    public function operative(): string;
    public function team(): string;
    public function setTeam(string $regiment): static;
    public function assignTo(string $regiment): static;

    /**
     * Normalize outbound params into the platform's wire shape.
     *
     * This is the single normalization hook every enforcer exposes.
     * Platform-specific transformations (keyboard shape, text metadata,
     * strip-fields, file resolution, chat keypad typing) all live here.
     *
     * The method name is stable across all platforms — no more branching
     * between `normalizeParams` and `normalizePayload` in the runtime.
     *
     * $methodName is OPTIONAL context (the *internal* method that is being
     * called, e.g. 'sendMessage'). Platforms that need it (e.g. to decide
     * whether caption-vs-text metadata is required) may use it; platforms
     * that don't simply ignore it. The default null preserves compatibility
     * with all params-only callers.
     *
     * @param array<string, mixed>  $params
     * @param string|null           $methodName   Internal method name (context, optional)
     * @return array<string, mixed>
    */
    public function normalizePayload(array $params, ?string $methodName = null): array;

    /**
     * Normalize outbound params into the platform's wire shape.
     *
     * This is the single normalization hook every enforcer exposes.
     * It performs all platform-specific transformations:
     *   • Keyboard shape translation (inline_keyboard → inline_keypad)
     *   • Text/caption metadata (Rubika)
     *   • Strip-fields (parse_mode, entities, …)
     *   • File inline resolution
     *   • Chat keypad typing
     *
     * The method name is stable across all platforms — no more branching
     * between `normalizeParams` and `normalizePayload` in the runtime.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */

}

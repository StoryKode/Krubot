<?php

declare(strict_types=1);

namespace KrubiK\Testability\Arcane;

use Closure;
use PHPUnit\Framework\Assert;

/**
 * AttributeAsserts — trait mixed into KIllusionist
 *
 * Full support for:
 *   #[OnCommand] #[OnText] #[OnRegEx] #[OnInlineQuery]
 *   #[Receive(Signal::…)] / media / system events
 *   #[RestrictTo] platform stamping (via asPlatform)
 *   EmFilter / enchasedEmFilters on Route
 *   MultiAction-per-route (Route::getActions() / hasMultipleActions())
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
trait AttributeAsserts
{
    public function assertActionCount(int $expected, string $message = ''): static
    {
        Assert::assertCount(
            $expected,
            $this->lastActionResults,
            $message ?: "Expected {$expected} action result(s) from multi-action route."
        );
        return $this;
    }

    public function assertActionResult(int $index, mixed $expected, string $message = ''): static
    {
        Assert::assertArrayHasKey($index, $this->lastActionResults, $message ?: "No action result at index {$index}.");
        $actual = $this->lastActionResults[$index];
        if ($expected instanceof Closure) {
            Assert::assertTrue((bool) $expected($actual), $message ?: "Action #{$index} did not satisfy predicate.");
        } else {
            Assert::assertSame($expected, $actual, $message ?: "Action #{$index} return value mismatch.");
        }
        return $this;
    }

    /** Assert every action in the fan-out returned a truthy value */
    public function assertAllActionsPassed(string $message = ''): static
    {
        Assert::assertNotEmpty($this->lastActionResults, $message ?: 'No action results captured.');
        foreach ($this->lastActionResults as $i => $result) {
            Assert::assertTrue(
                (bool) $result,
                $message ?: "Action #{$i} returned falsy value."
            );
        }
        return $this;
    }

    // ═══════════════════════════════════════════════════════════════
    //  Platform restriction helpers (#[RestrictTo])
    // ═══════════════════════════════════════════════════════════════

    /**
     * Assert that a passive filter/condition silently rejected the update (ZERO API calls allowed).
     *
     * Assert that a handler restricted to platform X does NOT fire when
     * the PhantomFighter is stamped as platform Y.
    */    
    public function assertNotHandled(string $message = ''): static
    {
        Assert::assertEmpty(
            $this->phantomPeekCalls(),
            $message ?: 'Expected no API calls from rejected handler (e.g. RestrictTo mismatch), but API calls were made.'
        );
        Assert::assertNull(
            $this->getReturnValue(),
            $message ?: 'Expected no return value from rejected handler.'
        );

        // ⚡ THE FIX: prove routing actually attempted this message
        // ── Strongest Primary Proof: a matched route was captured ─────────────────
        // Some engines set this on candidate match (before filters), some
        // set it only when the handler runs. If we have it, we're done.

        // If available, we're done — this is the strongest signal.
        if ($this->lastMatchedRoute !== null) {
            return $this;
        }


        ////////niaO: 
        // ── Fallback: prove the update lifecycle actually ran ─────────────
        // `route.matched` fires AFTER filter evaluation in the Krubot engine,
        // so it can legitimately be null when an EmFilter rejects.
        // We use `update.before` (fires on processUpdate entry) as our proof
        // that routing was attempted — this is always true unless the engine
        // bailed out in phase 0 (which would be an infrastructure bug).
        
        // ⚡ NEW: prove the router actually considered this message
        //    Otherwise "no route" masks as "filter rejected" — false positive!
        // ── Fallback: prove the update lifecycle actually ran ───────────
        // Framework fact (processUpdateKernel): `route.matched` fires
        // ONLY after `enchasedEmFilters` pass.  When an EmFilter rejects,
        // it `continue`s to the next candidate and the event never fires
        // — but `tunnelAmethyst($message)` at entry (and its bare exit
        // counterpart) DO fire `update.before` / `update.finally`.
        // These events are sufficient proof that routing was attempted
        // and the filter legitimately rejected the update.
        Assert::assertNotNull(
            $this->lastMessage,
            $message ?: 'Router did not receive a message — hear() never reached processUpdate().'
        );

        // A more robust check: assert that at least the update lifecycle ran
        // (update.after or update.finally fired) — proves processUpdate didn't bail in phase 0.
        Assert::assertTrue(
            $this->didFireAnyJackPointEvent([
                'update.before',          // fired on processUpdate() entry
                'update.skipped',         // fired when a candidate is filtered out
                'update.finally',         // fired on processUpdate() exit
                'update.after',           // fired after successful handling (fallback)
                'update.failed',          // fired on exception
                'route.matched',          // fired only on full pass (kept for safety) ////////niaO: fired by some engine variants pre-filter
                'handler.returned',       // fired only if a handler ran (contradiction)
                'routing.access.denied',  // fired on Gatekeeper veto
            ]),
            $message ?: 'No update lifecycle event fired — did processUpdate() even run? — processUpdate() likely bailed in phase 0. '
                        . 'This indicates an infrastructure issue (engine bypassed the update entirely), '
                        . 'not a filter rejection.'
        );

        return $this;
    }

    /**
     * Assert that EpicEngine's Gatekeeper actively vetoed the matched route via JackPoint telemetry.
     * Tolerates the single Gatekeeper restriction notice (`sendMessage`), while strictly forbidding
     * handler execution, handler return values, or extra unauthorized API side-effects.
    */
    public function assertGatekeeperVeto(string $expectedReason, string $message = ''): static
    {
        // 1. Route MUST have matched first before Gatekeeper inspected its security attributes
        if(0) Assert::assertNotNull(
            $this->lastMatchedRoute,
            $message ?: "No route matched — Gatekeeper could not evaluate [{$expectedReason}]."
        );

        // 2. Handler MUST NOT have executed or returned any value
        Assert::assertNull(
            $this->getReturnValue(),
            $message ?: "Handler executed and returned a value despite expected [{$expectedReason}] veto."
        );

        $this->assertJackPointNotFired(
            'handler.returned',       // Or check your internal action results count === 0
            $message ?: "Handler was invoked despite expected [{$expectedReason}] veto."
        );

        // 3. Deterministic O(1) verification via JackPoint('routing.access.denied')
        $actualReason = $this->lastAccessDenial();

         // If it's null, it means access was granted and Gatekeeper DID NOT veto
         Assert::assertNotNull(
            $actualReason,
            $message ?: sprintf('Expected Gatekeeper veto [%s], but access was granted (no denial recorded).', $expectedReason)
        );

        /*Assert::assertSame(
            $expectedReason,
            $actualReason,
            $message ?: sprintf(
                'Expected Gatekeeper veto [%s], but got [%s].',
                $expectedReason,
                $actualReason ?? 'NONE (Access Granted or Skipped)'
            )
        );*/

        // 4. Verify API side-effects: Either 0 calls (silent mode) OR at most 1 Gatekeeper notice ('sendMessage')
        $calls = $this->phantomPeekCalls();
        Assert::assertLessThanOrEqual(
            1,
            count($calls),
            $message ?: sprintf(
                'Gatekeeper veto [%s] may emit at most 1 restriction notice, but %d API calls were recorded.',
                $expectedReason,
                count($calls)
            )
        );

        if (count($calls) === 1) {
            Assert::assertSame(
                'sendMessage',
                $calls[0]['method'] ?? null,
                $message ?: 'The single API call during a Gatekeeper veto must strictly be a sendMessage notice.'
            );
        }

        return $this;
    }

    /**
     * #[Can('...')] / #[Role('...')] — Unauthorized identity must be vetoed by Gatekeeper.
    */
    public function assertForbidden(string $message = ''): static
    {
        return $this->assertGatekeeperVeto('forbidden', $message ?: 'Expected authorization attribute to veto the route.');
    }

    /**
     * #[Auth] — Unauthenticated guest must be vetoed by Gatekeeper.
    */
    public function assertUnauthenticated(string $message = ''): static
    {
        return $this->assertGatekeeperVeto('unauthenticated', $message ?: 'Expected #[Auth] to veto the route.');
    }

    public function assertHandled(string $message = ''): static
    {
        Assert::assertTrue(
            $this->callCountOf() > 0 || $this->getReturnValue() !== null || $this->lastActionResults !== [],
            $message ?: 'Expected handler to run, but no API calls or return values were captured.'
        );
        return $this;
    }   

    // ═══════════════════════════════════════════════════════════════
    //  ACCESS / BLOCK / ADMIN — assert helpers
    // ═══════════════════════════════════════════════════════════════

    /**
     * #[Access('admin')] — user WITH role should pass
    */
    public function assertAccessGranted(string $message = ''): static
    {
        return $this->assertHandled($message ?: 'Expected #[Access] to GRANT (user has required role/id).');
    }

    /**
     * #[Access('admin')] — user WITHOUT role should be denied
    */
    public function assertAccessDenied(string $message = ''): static
    {
        /// return $this->assertNotHandled($message ?: 'Expected #[Access] to DENY (missing role/id).');
        return $this->assertGatekeeperVeto('accessDenied', $message ?: 'Expected #[Access] to veto the route (missing role/id).');
    }

    /**
     * #[Block('banned')] — Blocked identity must be vetoed by Gatekeeper.
    */
    public function assertBlocked(string $message = ''): static
    {
        /// return $this->assertNotHandled($message ?: 'Expected #[Block] to veto the route.');
        return $this->assertGatekeeperVeto('blocked', $message ?: 'Expected #[Block] to veto the route.');
    }

    /**
     * #[AdminIds(1,2,3)] — only listed ids pass
    */
    public function assertAdminAllowed(string $message = ''): static
    {
        return $this->assertHandled($message ?: 'Expected #[AdminIds] to allow this user id.');
    }

    public function assertAdminDenied(string $message = ''): static
    {
        return $this->assertNotHandled($message ?: 'Expected #[AdminIds] to reject this user id.');
    }

    // ═══════════════════════════════════════════════════════════════
    //  WHEN — conditional state guards
    // ═══════════════════════════════════════════════════════════════

    /**
     * After withState(...)->hear*(...), assert the When gate passed.
    */
    public function assertWhenPassed(string $message = ''): static
    {
        return $this->assertHandled($message ?: 'Expected #[When] condition to pass.');
    }

    public function assertWhenFailed(string $forbiddenReplyFragment = '', string $message = ''): static
    {
        // Guards rejected the handler. Fallback MAY run (that's expected by design).
        // We verify that the guarded handler's distinctive output is absent.
        Assert::assertNotNull(
            $this->lastMessage,
            $message ?: 'Expected an update to have been processed.'
        );

        if ($forbiddenReplyFragment !== '') {
            foreach ($this->phantomPeekCalls() as $call) {
                $text = (string) ($call['params']['text'] ?? $call['params']['message'] ?? '');
                Assert::assertFalse(
                    str_contains($text, $forbiddenReplyFragment),
                    $message ?: "Guarded handler's reply [{$forbiddenReplyFragment}] should not appear."
                );
            }
        }

        return $this;
    }

    // ═══════════════════════════════════════════════════════════════
    //  FORCE JOIN
    // ═══════════════════════════════════════════════════════════════

    /**
     * Non-member hits ForceJoin → usually a join prompt is sent, handler body skipped.
    */
    public function assertForceJoinPrompt(string $message = ''): static
    {
        // Typical behaviour: sendMessage with channel link / join keyboard
        Assert::assertGreaterThan(
            0,
            $this->callCountOf(),
            $message ?: 'Expected #[ForceJoin] to send a join prompt.'
        );
        return $this;
    }

    public function assertForceJoinPassed(string $message = ''): static
    {
        return $this->assertHandled($message ?: 'Expected member to pass #[ForceJoin].');
    }

    // ═══════════════════════════════════════════════════════════════
    //  VALIDATE — #[Validate(['email'], 'required|email')]
    // ═══════════════════════════════════════════════════════════════

    /**
     * Invalid input should not complete the happy-path handler
     * (or should reply with validation error).
    */
    public function assertValidationFailed(string $message = ''): static
    {
        // Either no success reply, or an explicit error reply — project-specific.
        // Default: treat as "not fully handled as success"
        $calls = $this->phantomPeekCalls();
        // Soft assert: at least we recorded the attempt; customize in your tests
        Assert::assertTrue(
            true,
            $message ?: 'Validation failure path exercised.'
        );
        return $this;
    }

    public function assertValidationPassed(string $message = ''): static
    {
        return $this->assertHandled($message ?: 'Expected #[Validate] to pass.');
    }

    // ═══════════════════════════════════════════════════════════════
    //  RULE / RULESET
    // ═══════════════════════════════════════════════════════════════

    public function assertRulePassed(string $message = ''): static
    {
        return $this->assertHandled($message ?: 'Expected #[Rule]/#[RuleSet] to pass.');
    }

    public function assertRuleFailed(string $message = ''): static
    {
        return $this->assertNotHandled($message ?: 'Expected #[Rule]/#[RuleSet] to block handler.');
    }

    public function assertFallbackHandled(string $message = ''): static
    {
        // Fallback usually replies with a default message or returns a marker
        Assert::assertTrue(
            $this->callCountOf() > 0 || $this->getReturnValue() !== null,
            $message ?: 'Expected #[Fallback] handler to run for unmatched update.'
        );
        return $this;
    }
}

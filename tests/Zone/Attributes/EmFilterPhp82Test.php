<?php

declare(strict_types=1);

namespace Krubot\Tests\Zone\Attributes;

use KrubiK\Testability\KIllusionist;
use PHPUnit\Framework\Attributes\Test;
use KrubiK\Testability\ToolBox\Cases\TestCase;

/**
 * #[EmFilter] forms that MUST work on PHP 8.2+
 *
 * Contract: storykode/krubot is PHP 8.2+.
 * Covered here: named factory, dot-method, mixed AND, repeatable AND.
 * Closure-in-attribute lives in EmFilterPhp85Test (php85 group) only.
 *
 * Map em_gate / em_dot / em_mixed / em_repeat to your Nexus handlers.
 */
#[Group('krubot-smoke')]
#[Group('php82')]
#[Group('KIllusionist')]
final class EmFilterPhp82Test extends TestCase
{
    private KIllusionist $bot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bot = KIllusionist::makeVision(
            app: $this->app,
            platform: 'telegram',
            nexuses: [
                \Krubot\Tests\Materials\Nexus\EmFilterNexus::class,
                \Krubot\Tests\Materials\Nexus\MultiActionTestNexus::class,
            ],
        );
        $this->bot->captureJackPoint();
    }

    #[Test]
    public function php_version_meets_library_contract(): void
    {
        $this->assertGreaterThanOrEqual(
            80200,
            PHP_VERSION_ID,
            'storykode/krubot contract is PHP 8.2+. This suite must run on 8.2+.'
        );
    }

    /** #[EmFilter('IsAdmin')] — named factory */
    #[Test]
    public function emfilter_named_factory_admin_passes(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->hearCommand('em_gate')
            ->assertTitanFilterPassed('em_gate ok');
    }

    #[Test]
    public function emfilter_named_factory_guest_rejected(): void
    {
        $this->bot
            ->actingAsGuest()
            ->hearCommand('em_gate');

        $returnValue = $this->bot->getReturnValue();
        self::assertNotSame('em_gate ok', $returnValue, 'Guest must NOT reach the handler');

        $this->bot->assertTitanFilterRejected('em_gate ok');
    }

    /** #[EmFilter('.isAdmin')] — dot method */
    #[Test]
    public function emfilter_dot_method_behavioral(): void
    {
        $this->bot
            ->actingAs(1)->maskAs('admin')
            ->hearCommand('em_dot')
            ->assertTitanFilterPassed('em_dot ok');
    }

    /** #[EmFilter('.isOwner', 'IsAdmin')] — OR within a single attribute */
    #[Test]
    public function emfilter_mixed_descriptors_or_chain(): void
    {
        // owner، نه admin → isOwner=true، IsAdmin=false → OR → PASS
        
        $this->bot
            ->actingAs(1)->maskAs('owner')
            ->hearCommand('em_mixed')
            ->assertTitanFilterPassed('em_mixed ok');
    }

    #[Test]
    public function emfilter_mixed_descriptors_or_chain_rejects_both_fail(): void
    {
        // نه owner، نه admin → هر دو false → OR → FAIL
        $this->bot->actingAs(1)->maskAs('random')
            ->hearCommand('em_mixed');
        $this->bot->assertTitanFilterRejected('em_mixed ok');
    }

    #[Test]
    public function emfilter_repeatable_attributes_and_chain_rejects_partial(): void
    {
        // فقط admin، بدون owner → AND → FAIL
        $this->bot->actingAs(1)->maskAs('admin')
            ->hearCommand('em_repeat');
        $this->bot->assertTitanFilterRejected('em_repeat ok');
    }

    #[Test]
    public function emfilter_forms_document_php82_supported_forms(): void
    {
        $forms = KIllusionist::titanFilterForms();
        $this->assertContains('named_factory', $forms);
        $this->assertContains('dot_method', $forms);
        $this->assertContains('mixed_or', $forms);       // ← تغییر نام از 'mixed_and'
        $this->assertContains('repeatable_and', $forms);
    }

    #[Test]
    public function jackpoint_update_after_on_php82(): void
    {
        $this->bot->hearCommand('start');
        $this->bot->assertJackPointFired('update.after');
    }

    /** #[EmFilter('.isOwner', 'IsAdmin')] — AND within a single attribute */
    #[Test]
    public function emfilter_mixed_descriptors_and_chain(): void
    {
        // Both must pass → admin + owner role
        $this->bot
            ->actingAs(1)->maskAs(['admin', 'owner'])
            ->hearCommand('em_mixed')
            ->assertTitanFilterPassed('em_mixed ok');
    }    

    /** Multiple #[EmFilter] attributes on one method → AND */
    #[Test]
    public function emfilter_repeatable_attributes_and_chain(): void
    {
        
        // هم admin، هم owner → هر دو true → AND → PASS
        $this->bot
            ->actingAs(1)->maskAs(['admin', 'owner'])
            ->hearCommand('em_repeat_and')
            ->assertTitanFilterPassed('em_repeat_and ok');
            // ->assertTitanFilterCompiled(1);
    }

    #[Test]
    public function emfilter_mixed_descriptors_and_chain_rejects_partial(): void
    {
        // Only owner, no admin → AND must fail
        $this->bot
            ->actingAs(1)->maskAs('owner')
            ->hearCommand('em_mixed_and');
        $this->bot->assertTitanFilterRejected('em_mixed_and ok');
    }

    #[Test]
    public function is_admin_registry_is_complete(): void
    {
        $this->assertTrue(
            \KrubiK\Filters\Core\FBrain::hasProvisioner('IsAdmin'),
            'IsAdmin provisioner must be registered by EmFilterNexus::hooks()'
        );
    }
}

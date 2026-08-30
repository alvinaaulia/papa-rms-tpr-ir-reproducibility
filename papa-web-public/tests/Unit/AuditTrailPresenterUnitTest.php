<?php

namespace Tests\Unit;

use App\Models\Rules\RuleAuditLog;
use App\Support\AuditTrailPresenter;
use Tests\TestCase;

class AuditTrailPresenterUnitTest extends TestCase
{
    public function test_it_formats_action_and_entity_labels(): void
    {
        $this->assertSame('Setujui Aturan', AuditTrailPresenter::actionLabel('RULE_VERSION_APPROVE'));
        $this->assertSame('RULE / VERSION', AuditTrailPresenter::entityTypeLabel('RULE_VERSION_APPROVE'));
        $this->assertSame('RATE SETTING', AuditTrailPresenter::entityTypeLabel('PAYROLL_RATE_UPDATE'));
        $this->assertSame('audit-event-danger', AuditTrailPresenter::badgeClass('TAX_REJECT'));
        $this->assertSame('audit-event-success', AuditTrailPresenter::badgeClass('TAX_APPROVE'));
    }

    public function test_it_resolves_entity_id_from_audit_payload(): void
    {
        $log = new RuleAuditLog([
            'action_type' => 'COMPONENT_UPDATE',
            'after_json' => [
                'component' => [
                    'component_id' => 42,
                    'component_code' => 'TRANSPORT',
                ],
            ],
        ]);

        $this->assertSame('42', AuditTrailPresenter::entityId($log));

        $log->forceFill([
            'action_type' => 'RULE_VERSION_APPROVE',
            'rule_version_id' => 17,
        ]);

        $this->assertSame('RV-17', AuditTrailPresenter::entityId($log));
    }

    public function test_it_builds_compact_user_initials(): void
    {
        $this->assertSame('DA', AuditTrailPresenter::initials('Direktur Andi'));
        $this->assertSame('H', AuditTrailPresenter::initials('HRD'));
        $this->assertSame('SY', AuditTrailPresenter::initials(null));
    }
}

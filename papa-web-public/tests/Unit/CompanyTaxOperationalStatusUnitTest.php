<?php

namespace Tests\Unit;

use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use Carbon\Carbon;
use Tests\TestCase;

class CompanyTaxOperationalStatusUnitTest extends TestCase
{
    public function test_approved_active_future_effective_tax_is_scheduled(): void
    {
        $asOf = Carbon::parse('2026-06-25 09:00:00', PayrollRateSetting::businessTimezone());

        $tax = new CompanyTax([
            'approval_status' => CompanyTax::APPROVAL_APPROVED,
            'is_active' => true,
            'effective_date' => '2026-06-27',
        ]);

        $this->assertSame(CompanyTax::OPERATIONAL_SCHEDULED, $tax->operationalStatusKey($asOf));
        $this->assertSame('Scheduled', $tax->operationalStatusLabel($asOf));
        $this->assertSame('status-scheduled', $tax->operationalStatusClass($asOf));
    }

    public function test_approved_active_current_effective_tax_is_active(): void
    {
        $asOf = Carbon::parse('2026-06-27 09:00:00', PayrollRateSetting::businessTimezone());

        $tax = new CompanyTax([
            'approval_status' => CompanyTax::APPROVAL_APPROVED,
            'is_active' => true,
            'effective_date' => '2026-06-27',
        ]);

        $this->assertSame(CompanyTax::OPERATIONAL_ACTIVE, $tax->operationalStatusKey($asOf));
        $this->assertSame('Aktif', $tax->operationalStatusLabel($asOf));
    }
}

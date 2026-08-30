<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Rules\CompanyTax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TaxApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_hrd_can_create_tax_through_web_session(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');

        $this->actingAs($hrd)
            ->get(route('hrd.tax.create'))
            ->assertOk()
            ->assertSee(route('hrd.tax.store'), false)
            ->assertDontSee('/api/hrd/taxes', false);

        $this->actingAs($hrd)
            ->postJson(route('hrd.tax.store'), [
                'tax_code' => 'PPH21-WEB-SESSION',
                'tax_name' => 'PPh 21 Web Session',
                'tax_type' => 'PPH21',
                'employment_scope' => CompanyTax::EMPLOYMENT_SCOPE_ALL,
                'npwp_scope' => CompanyTax::NPWP_SCOPE_ALL,
                'ptkp_scope' => CompanyTax::PTKP_SCOPE_ALL,
                'calculation_method' => 'PERCENTAGE',
                'tax_rate' => 5,
                'income_min' => 1000000,
                'income_max' => 60000000,
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Dibuat melalui sesi login HRD.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.tax_code', 'PPH21-WEB-SESSION')
            ->assertJsonPath('data.approval_status', CompanyTax::APPROVAL_DRAFT);

        $this->assertDatabaseHas('company_taxes', [
            'tax_code' => 'PPH21-WEB-SESSION',
            'approval_status' => CompanyTax::APPROVAL_DRAFT,
            'is_active' => false,
        ]);
    }

    public function test_invalid_tax_scope_is_rejected_instead_of_defaulting_to_all(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');

        $this->actingAs($hrd)
            ->postJson(route('hrd.tax.store'), [
                'tax_code' => 'PPH21-BAD-SCOPE',
                'tax_name' => 'PPh 21 Bad Scope',
                'tax_type' => 'PPH21',
                'employment_scope' => 'pegawai-random',
                'npwp_scope' => 'status-random',
                'ptkp_scope' => 'keluarga-random',
                'calculation_method' => 'PERCENTAGE',
                'tax_rate' => 5,
                'income_min' => 1000000,
                'income_max' => 60000000,
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Invalid scope should not become ALL.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['employment_scope', 'npwp_scope', 'ptkp_scope']);

        $this->assertDatabaseMissing('company_taxes', [
            'tax_code' => 'PPH21-BAD-SCOPE',
        ]);
    }

    public function test_tax_income_max_must_not_be_less_than_income_min(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');

        $this->actingAs($hrd)
            ->postJson(route('hrd.tax.store'), [
                'tax_code' => 'PPH21-BAD-RANGE',
                'tax_name' => 'PPh 21 Bad Range',
                'tax_type' => 'PPH21',
                'employment_scope' => CompanyTax::EMPLOYMENT_SCOPE_ALL,
                'npwp_scope' => CompanyTax::NPWP_SCOPE_ALL,
                'ptkp_scope' => CompanyTax::PTKP_SCOPE_ALL,
                'calculation_method' => 'PERCENTAGE',
                'tax_rate' => 5,
                'income_min' => 60000000,
                'income_max' => 1000000,
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Invalid income range.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['income_max']);

        $this->assertDatabaseMissing('company_taxes', [
            'tax_code' => 'PPH21-BAD-RANGE',
        ]);
    }

    public function test_hrd_can_edit_tax_while_it_is_still_draft(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');
        $tax = $this->createTax(CompanyTax::APPROVAL_DRAFT, 'EDIT-DRAFT');

        $this->actingAs($hrd)
            ->get(route('hrd.tax.detail', $tax))
            ->assertOk()
            ->assertSee(route('hrd.tax.edit', $tax), false)
            ->assertSeeText('Edit');

        $this->actingAs($hrd)
            ->get(route('hrd.tax.edit', $tax))
            ->assertOk()
            ->assertSeeText('Edit Pajak')
            ->assertSeeText('Simpan Perubahan')
            ->assertSee('value="' . $tax->tax_code . '"', false)
            ->assertSee('value="1.000.000"', false);

        $this->actingAs($hrd)
            ->putJson(route('hrd.tax.update', $tax), [
                'tax_code' => $tax->tax_code,
                'tax_name' => 'PPh 21 Draft Diperbarui',
                'tax_type' => 'PPH21',
                'employment_scope' => CompanyTax::EMPLOYMENT_SCOPE_ALL,
                'npwp_scope' => CompanyTax::NPWP_SCOPE_ALL,
                'ptkp_scope' => CompanyTax::PTKP_SCOPE_ALL,
                'calculation_method' => 'PERCENTAGE',
                'tax_rate' => 7.5,
                'income_min' => 1500000,
                'income_max' => 75000000,
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Draft diperbarui sebelum diajukan.',
            ])
            ->assertOk()
            ->assertJsonPath('data.approval_status', CompanyTax::APPROVAL_DRAFT)
            ->assertJsonPath('data.tax_name', 'PPh 21 Draft Diperbarui');

        $this->assertDatabaseHas('company_taxes', [
            'tax_id' => $tax->tax_id,
            'tax_name' => 'PPh 21 Draft Diperbarui',
            'approval_status' => CompanyTax::APPROVAL_DRAFT,
            'submitted_by' => null,
        ]);
    }

    public function test_pending_and_approved_taxes_cannot_be_edited(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');
        $pendingTax = $this->createTax(CompanyTax::APPROVAL_PENDING, 'LOCK-PENDING', $hrd);
        $approvedTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'LOCK-APPROVED', $hrd);

        foreach ([$pendingTax, $approvedTax] as $tax) {
            $this->actingAs($hrd)
                ->get(route('hrd.tax.detail', $tax))
                ->assertOk()
                ->assertDontSee(route('hrd.tax.edit', $tax), false);

            $this->actingAs($hrd)
                ->get(route('hrd.tax.edit', $tax))
                ->assertRedirect(route('hrd.tax.detail', $tax))
                ->assertSessionHas('error', 'Pajak hanya dapat diedit sebelum diajukan untuk approval.');
        }

        $payload = [
            'tax_code' => $pendingTax->tax_code,
            'tax_name' => 'Nama yang tidak boleh tersimpan',
            'tax_type' => 'PPH21',
            'employment_scope' => CompanyTax::EMPLOYMENT_SCOPE_ALL,
            'npwp_scope' => CompanyTax::NPWP_SCOPE_ALL,
            'ptkp_scope' => CompanyTax::PTKP_SCOPE_ALL,
            'calculation_method' => 'PERCENTAGE',
            'tax_rate' => 5,
            'income_min' => 0,
            'income_max' => null,
            'effective_date' => now()->toDateString(),
            'end_date' => null,
            'description' => null,
        ];

        $this->actingAs($hrd)
            ->putJson(route('hrd.tax.update', $pendingTax), $payload)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Pajak sedang menunggu approval direktur dan tidak dapat diedit.');

        $payload['tax_code'] = $approvedTax->tax_code;
        $this->actingAs($hrd)
            ->putJson(route('hrd.tax.update', $approvedTax), $payload)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Pajak yang sudah approved tidak dapat diedit.');

        $this->assertDatabaseMissing('company_taxes', [
            'tax_name' => 'Nama yang tidak boleh tersimpan',
        ]);
    }

    public function test_approved_tax_cannot_be_submitted_again(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');
        $approvedTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'SUBMIT-APPROVED', $hrd);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($hrd)
            ->post(route('hrd.tax.submit', $approvedTax))
            ->assertRedirect(route('hrd.tax.detail', $approvedTax))
            ->assertSessionHas('error', 'Pajak yang sudah approved tidak dapat diajukan ulang. Buat versi baru untuk perubahan.');

        $approvedTax->refresh();

        $this->assertSame(CompanyTax::APPROVAL_APPROVED, $approvedTax->approval_status);
        $this->assertTrue((bool) $approvedTax->is_active);
    }

    public function test_director_approval_automatically_activates_tax(): void
    {
        $this->guardApprovalColumns();

        $director = $this->createUser('direktur');

        $taxPayload = [
            'tax_code' => 'PPH21-APPROVAL-TEST',
            'tax_name' => 'PPh 21 Approval Test',
            'tax_type' => 'PPH21',
            'calculation_method' => 'PERCENTAGE',
            'tax_rate' => 5,
            'income_min' => 0,
            'income_max' => null,
            'effective_date' => now()->subDay()->toDateString(),
            'end_date' => null,
            'is_active' => false,
            'approval_status' => CompanyTax::APPROVAL_PENDING,
            'submitted_by' => $director->id,
            'submitted_at' => now()->subHour(),
        ];

        if (Schema::hasColumn('company_taxes', 'description')) {
            $taxPayload['description'] = 'Regression test';
        }

        $tax = CompanyTax::create($taxPayload);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($director)
            ->post(route('director-tax-approve', $tax), [
                'notes' => 'Approved for payroll.',
            ])
            ->assertRedirect(route('director-tax-detail', $tax));

        $tax->refresh();

        $this->assertSame(CompanyTax::APPROVAL_APPROVED, $tax->approval_status);
        $this->assertTrue((bool) $tax->is_active);
        $this->assertNotNull($tax->approved_at);
    }

    public function test_director_cannot_approve_tax_that_overlaps_active_tax(): void
    {
        $this->guardApprovalColumns();

        $director = $this->createUser('direktur');
        $this->createTax(CompanyTax::APPROVAL_APPROVED, 'ACTIVE-OVERLAP', $director, [
            'income_min' => 1000000,
            'income_max' => 60000000,
            'effective_date' => now()->subMonth()->toDateString(),
            'end_date' => null,
        ]);

        $pendingTax = $this->createTax(CompanyTax::APPROVAL_PENDING, 'PENDING-OVERLAP', $director, [
            'income_min' => 5000000,
            'income_max' => 10000000,
            'effective_date' => now()->toDateString(),
            'end_date' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($director)
            ->post(route('director-tax-approve', $pendingTax), [
                'notes' => 'Should be blocked.',
            ])
            ->assertStatus(422)
            ->assertSee('overlap dengan pajak aktif');

        $pendingTax->refresh();

        $this->assertSame(CompanyTax::APPROVAL_PENDING, $pendingTax->approval_status);
        $this->assertFalse((bool) $pendingTax->is_active);
        $this->assertNull($pendingTax->approved_at);
    }

    public function test_director_can_approve_tax_with_non_overlapping_income_range(): void
    {
        $this->guardApprovalColumns();

        $director = $this->createUser('direktur');
        $this->createTax(CompanyTax::APPROVAL_APPROVED, 'ACTIVE-LOWER-BRACKET', $director, [
            'income_min' => 0,
            'income_max' => 1000000,
            'effective_date' => now()->subMonth()->toDateString(),
            'end_date' => null,
        ]);

        $pendingTax = $this->createTax(CompanyTax::APPROVAL_PENDING, 'PENDING-UPPER-BRACKET', $director, [
            'income_min' => 1000000.01,
            'income_max' => 5000000,
            'effective_date' => now()->toDateString(),
            'end_date' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($director)
            ->post(route('director-tax-approve', $pendingTax), [
                'notes' => 'Different income bracket.',
            ])
            ->assertRedirect(route('director-tax-detail', $pendingTax));

        $pendingTax->refresh();

        $this->assertSame(CompanyTax::APPROVAL_APPROVED, $pendingTax->approval_status);
        $this->assertTrue((bool) $pendingTax->is_active);
    }

    public function test_hrd_can_create_new_draft_version_from_approved_tax(): void
    {
        $this->guardApprovalColumns();
        $this->guardVersionColumns();

        $hrd = $this->createUser('hrd');
        $approvedTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'VERSION-SOURCE', $hrd);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($hrd)
            ->post(route('hrd.tax.versions.store', $approvedTax))
            ->assertRedirect();

        $newVersion = CompanyTax::query()
            ->where('tax_code', $approvedTax->tax_code)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertSame($approvedTax->tax_code, $newVersion->tax_code);
        $this->assertSame(CompanyTax::APPROVAL_DRAFT, $newVersion->approval_status);
        $this->assertSame(CompanyTax::VERSION_DRAFT, $newVersion->version_status);
        $this->assertFalse((bool) $newVersion->is_active);
        $this->assertTrue((bool) $approvedTax->fresh()->is_active);
    }

    public function test_hrd_can_create_new_version_from_inactive_approved_tax(): void
    {
        $this->guardApprovalColumns();
        $this->guardVersionColumns();

        $hrd = $this->createUser('hrd');
        $inactiveTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'VERSION-INACTIVE', $hrd, [
            'is_active' => false,
            'version_status' => CompanyTax::VERSION_INACTIVE,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($hrd)
            ->get(route('hrd.tax.detail', $inactiveTax))
            ->assertOk()
            ->assertSee(route('hrd.tax.versions.store', $inactiveTax), false)
            ->assertSeeText('Buat Versi Baru')
            ->assertDontSeeText('Nonaktifkan');

        $this->actingAs($hrd)
            ->post(route('hrd.tax.versions.store', $inactiveTax))
            ->assertRedirect();

        $newVersion = CompanyTax::query()
            ->where('tax_code', $inactiveTax->tax_code)
            ->where('version', 2)
            ->firstOrFail();

        $this->assertSame($inactiveTax->tax_code, $newVersion->tax_code);
        $this->assertSame(CompanyTax::APPROVAL_DRAFT, $newVersion->approval_status);
        $this->assertSame(CompanyTax::VERSION_DRAFT, $newVersion->version_status);
        $this->assertFalse((bool) $newVersion->is_active);
        $this->assertFalse((bool) $inactiveTax->fresh()->is_active);
    }

    public function test_hrd_cannot_create_new_version_from_superseded_approved_tax(): void
    {
        $this->guardApprovalColumns();
        $this->guardVersionColumns();

        $hrd = $this->createUser('hrd');
        $supersededTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'VERSION-SUPERSEDED', $hrd, [
            'is_active' => false,
            'version_status' => CompanyTax::VERSION_SUPERSEDED,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($hrd)
            ->post(route('hrd.tax.versions.store', $supersededTax))
            ->assertRedirect(route('hrd.tax.detail', $supersededTax))
            ->assertSessionHas('error', 'Versi baru hanya dapat dibuat dari versi pajak approved yang aktif, nonaktif, atau expired.');

        $this->assertSame(1, CompanyTax::query()->where('tax_code', $supersededTax->tax_code)->count());
    }

    public function test_hrd_can_update_new_draft_version_with_same_tax_code(): void
    {
        $this->guardApprovalColumns();
        $this->guardVersionColumns();

        $hrd = $this->createUser('hrd');
        $approvedTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'VERSION-EDIT', $hrd);
        $newVersion = $approvedTax->createDraftVersion();

        $this->actingAs($hrd)
            ->putJson(route('hrd.tax.update', $newVersion), [
                'tax_code' => $approvedTax->tax_code,
                'tax_name' => 'PPh 21 Version Edited',
                'tax_type' => 'PPH21',
                'employment_scope' => CompanyTax::EMPLOYMENT_SCOPE_ALL,
                'npwp_scope' => CompanyTax::NPWP_SCOPE_ALL,
                'ptkp_scope' => CompanyTax::PTKP_SCOPE_ALL,
                'calculation_method' => 'PERCENTAGE',
                'tax_rate' => 7.5,
                'income_min' => 1000000,
                'income_max' => 60000000,
                'effective_date' => now()->toDateString(),
                'end_date' => null,
                'description' => 'Updated draft version.',
            ])
            ->assertOk()
            ->assertJsonPath('data.tax_code', $approvedTax->tax_code)
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.tax_name', $approvedTax->tax_name);

        $this->assertDatabaseHas('company_taxes', [
            'tax_id' => $newVersion->tax_id,
            'tax_code' => $approvedTax->tax_code,
            'version' => 2,
            'tax_name' => $approvedTax->tax_name,
            'tax_rate' => 7.5,
            'description' => 'Updated draft version.',
        ]);
    }

    public function test_approving_new_tax_version_supersedes_previous_active_version(): void
    {
        $this->guardApprovalColumns();
        $this->guardVersionColumns();

        $director = $this->createUser('direktur');
        $activeTax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'VERSION-APPROVE', $director, [
            'version' => 1,
            'version_status' => CompanyTax::VERSION_ACTIVE,
            'effective_date' => now()->subMonth()->toDateString(),
            'end_date' => null,
        ]);

        $pendingTax = $this->createTax(CompanyTax::APPROVAL_PENDING, 'VERSION-APPROVE', $director, [
            'version' => 2,
            'version_status' => CompanyTax::VERSION_DRAFT,
            'effective_date' => now()->toDateString(),
            'end_date' => null,
            'is_active' => false,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($director)
            ->post(route('director-tax-approve', $pendingTax), [
                'notes' => 'Approve new version.',
            ])
            ->assertRedirect(route('director-tax-detail', $pendingTax));

        $activeTax->refresh();
        $pendingTax->refresh();

        $this->assertFalse((bool) $activeTax->is_active);
        $this->assertSame(CompanyTax::VERSION_SUPERSEDED, $activeTax->version_status);
        $this->assertSame($pendingTax->tax_id, $activeTax->superseded_by_tax_id);
        $this->assertSame(now()->subDay()->toDateString(), $activeTax->end_date?->toDateString());

        $this->assertSame(CompanyTax::APPROVAL_APPROVED, $pendingTax->approval_status);
        $this->assertSame(CompanyTax::VERSION_ACTIVE, $pendingTax->version_status);
        $this->assertTrue((bool) $pendingTax->is_active);
    }

    public function test_hrd_can_disable_an_active_approved_tax(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');
        $tax = $this->createTax(CompanyTax::APPROVAL_APPROVED, 'DISABLE', $hrd);

        $this->actingAs($hrd)
            ->post(route('hrd.tax.disable', $tax))
            ->assertRedirect(route('hrd.tax.detail', $tax))
            ->assertSessionHas('success', 'Pajak berhasil dinonaktifkan.');

        $tax->refresh();

        $this->assertFalse((bool) $tax->is_active);
        $this->assertSame(CompanyTax::APPROVAL_APPROVED, $tax->approval_status);

        $this->actingAs($hrd)
            ->post(route('hrd.tax.disable', $tax))
            ->assertRedirect(route('hrd.tax.detail', $tax))
            ->assertSessionHas('error', 'Pajak sudah berstatus nonaktif.');
    }

    public function test_hrd_cannot_disable_a_tax_that_is_not_approved(): void
    {
        $this->guardApprovalColumns();

        $hrd = $this->createUser('hrd');
        $tax = $this->createTax(CompanyTax::APPROVAL_DRAFT, 'DISABLE-DRAFT');
        $tax->update(['is_active' => true]);

        $this->actingAs($hrd)
            ->post(route('hrd.tax.disable', $tax))
            ->assertRedirect(route('hrd.tax.detail', $tax))
            ->assertSessionHas('error', 'Hanya pajak yang sudah approved yang dapat dinonaktifkan.');

        $this->assertTrue((bool) $tax->fresh()->is_active);
    }

    private function createTax(string $approvalStatus, string $suffix, ?User $actor = null, array $overrides = []): CompanyTax
    {
        $payload = [
            'tax_code' => "PPH21-{$suffix}",
            'tax_name' => "PPh 21 {$suffix}",
            'tax_type' => 'PPH21',
            'employment_scope' => CompanyTax::EMPLOYMENT_SCOPE_ALL,
            'npwp_scope' => CompanyTax::NPWP_SCOPE_ALL,
            'ptkp_scope' => CompanyTax::PTKP_SCOPE_ALL,
            'calculation_method' => 'PERCENTAGE',
            'tax_rate' => 5,
            'income_min' => 1000000,
            'income_max' => 60000000,
            'effective_date' => now()->subDay()->toDateString(),
            'end_date' => null,
            'description' => 'Tax workflow test.',
            'is_active' => $approvalStatus === CompanyTax::APPROVAL_APPROVED,
            'approval_status' => $approvalStatus,
            'submitted_by' => $approvalStatus === CompanyTax::APPROVAL_DRAFT ? null : $actor?->id,
            'submitted_at' => $approvalStatus === CompanyTax::APPROVAL_DRAFT ? null : now()->subHour(),
            'approved_by' => $approvalStatus === CompanyTax::APPROVAL_APPROVED ? $actor?->id : null,
            'approved_at' => $approvalStatus === CompanyTax::APPROVAL_APPROVED ? now() : null,
        ];

        return CompanyTax::create(array_merge($payload, $overrides));
    }

    private function createUser(string $role): User
    {
        return User::create([
            'name' => 'Director Tax Test',
            'email' => uniqid("{$role}.", true) . '@example.test',
            'password' => Hash::make('password123'),
            'role' => $role,
        ]);
    }

    private function guardApprovalColumns(): void
    {
        if (
            !Schema::hasColumn('company_taxes', 'approval_status')
            || !Schema::hasColumn('company_taxes', 'submitted_by')
            || !Schema::hasColumn('company_taxes', 'employment_scope')
        ) {
            $this->markTestSkipped('Kolom workflow pajak belum tersedia pada database test.');
        }
    }

    private function guardVersionColumns(): void
    {
        if (
            !Schema::hasColumn('company_taxes', 'version')
            || !Schema::hasColumn('company_taxes', 'version_status')
            || !Schema::hasColumn('company_taxes', 'superseded_by_tax_id')
        ) {
            $this->markTestSkipped('Kolom versioning pajak belum tersedia pada database test.');
        }
    }
}

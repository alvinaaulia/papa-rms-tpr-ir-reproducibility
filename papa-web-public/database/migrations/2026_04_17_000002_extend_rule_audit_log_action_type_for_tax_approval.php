<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $previousActions = [
        'RULE_CREATE',
        'RULE_VERSION_CREATE',
        'RULE_VERSION_ACTIVATE',
        'RULE_VERSION_DISABLE',
        'RULE_EXECUTE',
        'COMPONENT_CREATE',
        'COMPONENT_UPDATE',
        'COMPONENT_DISABLE',
        'AUTO_RULE_INACTIVATE_BY_COMPONENT',
        'TAX_CREATE',
        'TAX_UPDATE',
        'TAX_ACTIVATE',
        'TAX_DISABLE',
        'PAYSLIP_CREATE',
        'PAYSLIP_DELETE',
    ];

    private array $extendedActions = [
        'RULE_CREATE',
        'RULE_VERSION_CREATE',
        'RULE_VERSION_ACTIVATE',
        'RULE_VERSION_DISABLE',
        'RULE_EXECUTE',
        'RULE_VERSION_SUBMIT',
        'RULE_VERSION_APPROVE',
        'RULE_VERSION_REJECT',
        'COMPONENT_CREATE',
        'COMPONENT_UPDATE',
        'COMPONENT_DISABLE',
        'AUTO_RULE_INACTIVATE_BY_COMPONENT',
        'TAX_CREATE',
        'TAX_UPDATE',
        'TAX_ACTIVATE',
        'TAX_DISABLE',
        'TAX_SUBMIT',
        'TAX_APPROVE',
        'TAX_REJECT',
        'PAYSLIP_CREATE',
        'PAYSLIP_DELETE',
    ];

    public function up(): void
    {
        $this->alterActionTypeEnum($this->extendedActions);
    }

    public function down(): void
    {
        $this->alterActionTypeEnum($this->previousActions);
    }

    private function alterActionTypeEnum(array $actions): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $quotedActions = implode(
            ',',
            array_map(fn (string $action) => "'" . $action . "'", $actions)
        );

        DB::statement("ALTER TABLE rule_audit_logs MODIFY action_type ENUM({$quotedActions})");
    }
};

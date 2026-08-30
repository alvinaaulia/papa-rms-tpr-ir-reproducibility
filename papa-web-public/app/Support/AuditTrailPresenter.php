<?php

namespace App\Support;

use App\Models\Rules\RuleAuditLog;
use Illuminate\Support\Str;

class AuditTrailPresenter
{
    public static function actionLabel(?string $action): string
    {
        return match ((string) $action) {
            'RULE_CREATE' => 'Buat Aturan',
            'RULE_VERSION_CREATE' => 'Buat Versi Aturan',
            'RULE_VERSION_SUBMIT' => 'Ajukan Persetujuan Aturan',
            'RULE_VERSION_APPROVE' => 'Setujui Aturan',
            'RULE_VERSION_REJECT' => 'Tolak Aturan',
            'RULE_VERSION_ACTIVATE' => 'Aktifkan Versi Aturan',
            'RULE_VERSION_DISABLE' => 'Nonaktifkan Versi Aturan',
            'RULE_VERSION_UPDATE' => 'Perbarui Draft Aturan',
            'RULE_EXECUTE' => 'Jalankan Aturan',
            'COMPONENT_CREATE' => 'Buat Komponen Gaji',
            'COMPONENT_UPDATE' => 'Perbarui Komponen Gaji',
            'COMPONENT_DISABLE' => 'Nonaktifkan Komponen Gaji',
            'COMPONENT_ACTIVATE' => 'Aktifkan Komponen Gaji',
            'AUTO_RULE_INACTIVATE_BY_COMPONENT' => 'Nonaktifkan Aturan Otomatis',
            'TAX_CREATE' => 'Buat Aturan Pajak',
            'TAX_UPDATE' => 'Perbarui Aturan Pajak',
            'TAX_ACTIVATE' => 'Aktifkan Aturan Pajak',
            'TAX_DISABLE' => 'Nonaktifkan Aturan Pajak',
            'TAX_SUBMIT' => 'Ajukan Persetujuan Pajak',
            'TAX_APPROVE' => 'Setujui Aturan Pajak',
            'TAX_REJECT' => 'Tolak Aturan Pajak',
            'RATE_VERSION_CREATE' => 'Buat Versi Tarif',
            'PAYROLL_RATE_CREATE' => 'Buat Tarif Payroll',
            'PAYROLL_RATE_UPDATE' => 'Perbarui Tarif Payroll',
            'PAYROLL_RATE_SUBMIT' => 'Ajukan Persetujuan Tarif',
            'PAYROLL_RATE_APPROVE' => 'Setujui Tarif Payroll',
            'PAYROLL_RATE_REJECT' => 'Tolak Tarif Payroll',
            'PAYSLIP_CREATE' => 'Buat Slip Gaji',
            'PAYSLIP_DELETE' => 'Hapus Slip Gaji',
            'SALARY_GRADE_CREATE' => 'Buat Tier/Grade Gaji',
            'SALARY_GRADE_UPDATE' => 'Perbarui Tier/Grade Gaji',
            'SALARY_GRADE_DELETE' => 'Hapus Tier/Grade Gaji',
            'SALARY_GRADE_DEACTIVATE' => 'Nonaktifkan Tier/Grade Gaji',
            'MASTER_SALARY_CREATE' => 'Buat Master Gaji',
            'MASTER_SALARY_UPDATE' => 'Perbarui Master Gaji',
            'MASTER_SALARY_DELETE' => 'Hapus Master Gaji',
            'MASTER_SALARY_AUTO_INACTIVATE' => 'Nonaktifkan Master Gaji Lama',
            'TASK_STATUS_REVIEW' => 'Task Menunggu Review',
            'TASK_OVERDUE' => 'Task Melewati Tenggat',
            'LEAVE_SUBMIT' => 'Ajukan Cuti',
            default => Str::headline(strtolower((string) $action)),
        };
    }

    public static function badgeClass(?string $action): string
    {
        $action = strtoupper((string) $action);

        return match (true) {
            str_contains($action, 'REJECT'),
            str_contains($action, 'DELETE'),
            str_contains($action, 'DISABLE'),
            str_contains($action, 'DEACTIVATE'),
            str_contains($action, 'INACTIVATE'),
            str_contains($action, 'OVERDUE') => 'audit-event-danger',
            str_contains($action, 'APPROVE'),
            str_contains($action, 'ACTIVATE') => 'audit-event-success',
            str_contains($action, 'UPDATE') => 'audit-event-warning',
            str_contains($action, 'EXECUTE'),
            str_contains($action, 'CALCULATE'),
            str_contains($action, 'GENERATE') => 'audit-event-purple',
            str_contains($action, 'CREATE') => 'audit-event-info',
            str_contains($action, 'SUBMIT'),
            str_contains($action, 'REVIEW') => 'audit-event-primary',
            default => 'audit-event-neutral',
        };
    }

    public static function entityTypeKey(?string $action): string
    {
        $action = strtoupper((string) $action);

        return match (true) {
            str_starts_with($action, 'COMPONENT') => 'component',
            str_starts_with($action, 'TAX') => 'tax',
            str_starts_with($action, 'PAYROLL_RATE'),
            str_starts_with($action, 'RATE_VERSION') => 'rate_setting',
            str_starts_with($action, 'SALARY_GRADE') => 'salary_grade',
            str_starts_with($action, 'MASTER_SALARY') => 'master_salary',
            str_starts_with($action, 'PAYSLIP') => 'payslip',
            str_starts_with($action, 'LEAVE') => 'leave',
            str_starts_with($action, 'TASK') => 'task',
            str_starts_with($action, 'PAYROLL') => 'payroll',
            str_starts_with($action, 'RULE'),
            str_starts_with($action, 'AUTO_RULE') => 'rule',
            default => 'system',
        };
    }

    public static function entityTypeLabel(?string $action): string
    {
        return match (self::entityTypeKey($action)) {
            'rule' => 'RULE / VERSION',
            'component' => 'COMPONENT',
            'tax' => 'TAX',
            'rate_setting' => 'RATE SETTING',
            'salary_grade' => 'SALARY GRADE',
            'master_salary' => 'MASTER SALARY',
            'payslip' => 'PAYSLIP',
            'leave' => 'LEAVE',
            'task' => 'TASK',
            'payroll' => 'PAYROLL',
            default => 'SYSTEM',
        };
    }

    public static function entityId(RuleAuditLog $log): string
    {
        if ($log->rule_version_id) {
            return 'RV-' . $log->rule_version_id;
        }

        if ($log->rate_version_id) {
            return 'RATE-' . $log->rate_version_id;
        }

        $paths = match (self::entityTypeKey($log->action_type)) {
            'component' => ['component.component_id', 'component.component_code', 'component_id'],
            'tax' => ['tax.tax_id', 'tax.tax_code'],
            'rate_setting' => ['rate_setting.rate_setting_id', 'rate_setting.rate_key', 'rate_key'],
            'salary_grade' => ['salary_grade.id_salary_grade', 'salary_grade.grade_code'],
            'master_salary' => [
                'master_salary.id_master_salary',
                'master_salaries.0.id_master_salary',
                'master_salary.id_user',
            ],
            'payslip' => ['payslip.id_salary', 'salary.id_salary', 'payslip.id'],
            'leave' => ['leave.id_leave', 'leave.leave_id', 'leave.id'],
            'task' => ['task.id_task', 'task.id'],
            'rule' => ['rule_version.id', 'rule.id', 'rule_version_id'],
            default => ['id'],
        };

        foreach ([$log->after_json, $log->before_json] as $payload) {
            if (!is_array($payload)) {
                continue;
            }

            foreach ($paths as $path) {
                $value = data_get($payload, $path);
                if ($value !== null && $value !== '') {
                    return (string) $value;
                }
            }
        }

        if ($log->rate_key) {
            return (string) $log->rate_key;
        }

        return '-';
    }

    public static function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name)) ?: [];
        $initials = collect($words)
            ->filter()
            ->take(2)
            ->map(fn (string $word) => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : 'SY';
    }

    public static function avatarClass(?string $name): string
    {
        $variants = 6;
        $hash = (int) sprintf('%u', crc32((string) $name));

        return 'audit-avatar-' . (($hash % $variants) + 1);
    }
}

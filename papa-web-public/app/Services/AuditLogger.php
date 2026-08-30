<?php

namespace App\Services;

use App\Models\Rules\RuleAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AuditLogger
{
    public static function log(
        ?Request $request,
        string $actionType,
        ?int $ruleVersionId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $notes = null,
        array $context = []
    ): RuleAuditLog {
        $userId = Auth::guard('sanctum')->id()
            ?? Auth::guard('web')->id()
            ?? Auth::id();

        $tableName = (new RuleAuditLog())->getTable();

        $payload = [
            'rule_version_id' => $ruleVersionId,
            'user_id' => $userId,
            'action_type' => $actionType,
            'before_json' => $before,
            'after_json' => $after,
            'notes' => $notes,
            'ip_address' => $request?->ip(),
            'action_date' => now(),
        ];

        if (!Schema::hasTable($tableName)) {
            return new RuleAuditLog($payload);
        }

        if (Schema::hasColumn($tableName, 'reason')) {
            $payload['reason'] = $context['reason'] ?? null;
        }
        if (Schema::hasColumn($tableName, 'rate_key')) {
            $payload['rate_key'] = $context['rate_key'] ?? null;
        }
        if (Schema::hasColumn($tableName, 'rate_version_id')) {
            $payload['rate_version_id'] = $context['rate_version_id'] ?? null;
        }
        if (Schema::hasColumn($tableName, 'old_value')) {
            $payload['old_value'] = $context['old_value'] ?? null;
        }
        if (Schema::hasColumn($tableName, 'new_value')) {
            $payload['new_value'] = $context['new_value'] ?? null;
        }

        return RuleAuditLog::create($payload);
    }
}

<?php

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class RuleAuditLog extends Model
{
    use HasFactory;

    protected $primaryKey = 'audit_log_id';
    protected $table = 'rule_audit_logs';

    protected $fillable = [
        'rule_version_id',
        'rate_key',
        'rate_version_id',
        'old_value',
        'new_value',
        'user_id',
        'action_type',
        'before_json',
        'after_json',
        'notes',
        'reason',
        'ip_address',
        'action_date',
    ];

    protected $casts = [
        'before_json' => 'array',
        'after_json' => 'array',
        'old_value' => 'decimal:4',
        'new_value' => 'decimal:4',
        'action_date' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(RuleVersion::class, 'rule_version_id', 'id');
    }
}

<?php

namespace App\Models\Rules;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Rules\SalaryComponent;
use App\Models\User;
use Illuminate\Support\Facades\DB;


class RuleVersion extends Model
{
    use HasFactory;

    /**
     * Status constants
     */
    const STATUS_DRAFT = 'DRAFT';
    const STATUS_ACTIVE = 'ACTIVE';
    const STATUS_INACTIVE = 'INACTIVE';
    const STATUS_ARCHIVED = 'ARCHIVED';
    const STATUS_EXPIRED = 'EXPIRED';

    const APPROVAL_PENDING = 'PENDING';
    const APPROVAL_APPROVED = 'APPROVED';
    const APPROVAL_REJECTED = 'REJECTED';


    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'rule_id',
        'version',
        'status',
        'approval_status',
        'definition',
        'created_by',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'decision_notes',
        'activated_at',
    ];


    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'definition' => 'array',
        'activated_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    /**
     * Get the rule that owns the version.
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by', 'id');
    }

    /**
     * Scope a query to only include active versions.
     */
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    /**
     * Activate this version.
     */
    public function activate(): self
    {
        return DB::transaction(function (): self {
            // Lock the parent first so concurrent activation requests for the
            // same rule are serialized even when no version is active yet.
            Rule::query()
                ->whereKey($this->rule_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->approval_status !== self::APPROVAL_APPROVED) {
                throw new \RuntimeException('Rule version must be APPROVED before activation.');
            }

            static::query()
                ->where('rule_id', $locked->rule_id)
                ->whereKeyNot($locked->getKey())
                ->where('status', self::STATUS_ACTIVE)
                ->update([
                    'status' => self::STATUS_INACTIVE,
                    'activated_at' => null,
                ]);

            $locked->update([
                'status' => self::STATUS_ACTIVE,
                'activated_at' => now(),
            ]);

            $this->setRawAttributes($locked->fresh()->getAttributes(), true);

            return $this;
        }, 3);
    }



    /**
     * Check if this version is active.
     */
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Check if this version is draft.
     */
    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function getNormalizedDefinitionAttribute(): array
    {
        $definition = $this->definition;

        // Pastikan conditions selalu array
        if (!isset($definition['conditions']) || !is_array($definition['conditions'])) {
            $definition['conditions'] = [];
        }

        foreach ($definition['conditions'] as &$condition) {

            // 1. Field → auto prefix employee.
            // if (isset($condition['field']) && !str_contains($condition['field'], '.')) {
            //     $condition['field'] = 'employee.' . $condition['field'];
            // }

            // 2. Operator → normalisasi
            if (isset($condition['operator'])) {
                if ($condition['operator'] === '=') {
                    $condition['operator'] = '==';
                }
            }

            // 3. Value → tidak perlu diapa-apakan (Go handle quoting)
        }

        // Pastikan action ada
        if (!isset($definition['action'])) {
            $definition['action'] = [
                'type' => 'UNKNOWN',
                'value' => 0
            ];
        }

        return $definition;
    }

    public function components()
    {
        return $this->belongsToMany(
            SalaryComponent::class,
            'rule_version_components',
            'rule_version_id',
            'component_id'
        );
    }

    public function salaryComponents()
    {
        return $this->belongsToMany(
            \App\Models\Rules\SalaryComponent::class,
            'rule_version_components',
            'rule_version_id',
            'component_id'
        );
    }
}

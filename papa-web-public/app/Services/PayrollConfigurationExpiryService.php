<?php

namespace App\Services;

use App\Models\Rules\CompanyTax;
use App\Models\Rules\PayrollRateSetting;
use App\Models\Rules\RuleVersion;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class PayrollConfigurationExpiryService
{
    /**
     * @return array{rates:int,taxes:int,rules:int}
     */
    public function expireExpiredConfigurations(?Carbon $asOf = null): array
    {
        $asOf ??= PayrollRateSetting::businessNow();
        $asOf = $asOf->copy()->startOfDay();

        return [
            'rates' => $this->expireRates($asOf),
            'taxes' => $this->expireTaxes($asOf),
            'rules' => $this->expireRules($asOf),
        ];
    }

    private function expireRates(Carbon $asOf): int
    {
        if (!Schema::hasTable('payroll_rate_settings') || !PayrollRateSetting::tableHasColumn('status')) {
            return 0;
        }

        $date = $asOf->toDateString();
        $endColumns = collect(['effective_until', 'end_date'])
            ->filter(fn (string $column): bool => PayrollRateSetting::tableHasColumn($column))
            ->values()
            ->all();

        if ($endColumns === []) {
            return 0;
        }

        $payload = PayrollRateSetting::filterColumnsForTable([
            'status' => PayrollRateSetting::STATUS_EXPIRED,
            'is_active' => false,
            'active_rate_key' => null,
            'updated_at' => now(),
        ]);

        return PayrollRateSetting::query()
            ->whereIn('status', [PayrollRateSetting::STATUS_ACTIVE, PayrollRateSetting::STATUS_SCHEDULED])
            ->when(
                PayrollRateSetting::tableHasColumn('approval_status'),
                fn ($query) => $query->where('approval_status', PayrollRateSetting::APPROVAL_APPROVED)
            )
            ->where(function ($query) use ($endColumns, $date): void {
                foreach ($endColumns as $index => $column) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $query->{$method}(function ($builder) use ($column, $date): void {
                        $builder->whereNotNull($column)
                            ->whereDate($column, '<', $date);
                    });
                }
            })
            ->update($payload);
    }

    private function expireTaxes(Carbon $asOf): int
    {
        if (!Schema::hasTable('company_taxes') || !Schema::hasColumn('company_taxes', 'end_date')) {
            return 0;
        }

        $payload = [
            'is_active' => false,
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('company_taxes', 'version_status')) {
            $payload['version_status'] = CompanyTax::VERSION_EXPIRED;
        }

        return CompanyTax::query()
            ->whereNotNull('end_date')
            ->whereDate('end_date', '<', $asOf->toDateString())
            ->where(function ($query): void {
                $query->where('is_active', true);

                if (Schema::hasColumn('company_taxes', 'version_status')) {
                    $query->orWhere('version_status', CompanyTax::VERSION_ACTIVE);
                }
            })
            ->when(
                Schema::hasColumn('company_taxes', 'approval_status'),
                fn ($query) => $query->where('approval_status', CompanyTax::APPROVAL_APPROVED)
            )
            ->update($payload);
    }

    private function expireRules(Carbon $asOf): int
    {
        if (!Schema::hasTable('rule_versions')) {
            return 0;
        }

        $expiredCount = 0;

        RuleVersion::query()
            ->where('status', RuleVersion::STATUS_ACTIVE)
            ->where('approval_status', RuleVersion::APPROVAL_APPROVED)
            ->select(['id', 'definition'])
            ->orderBy('id')
            ->chunkById(100, function ($ruleVersions) use ($asOf, &$expiredCount): void {
                foreach ($ruleVersions as $ruleVersion) {
                    $endDate = data_get($ruleVersion->definition, 'meta.end_date');
                    if (blank($endDate)) {
                        continue;
                    }

                    try {
                        $isExpired = Carbon::parse($endDate)->startOfDay()->lt($asOf);
                    } catch (\Throwable) {
                        $isExpired = false;
                    }

                    if (!$isExpired) {
                        continue;
                    }

                    $ruleVersion->update(['status' => RuleVersion::STATUS_EXPIRED]);
                    $expiredCount++;
                }
            });

        return $expiredCount;
    }
}

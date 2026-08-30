<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use App\Models\Rules\PayrollRateSetting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class RateResolverService
{
    public function currentForKey(string $rateKey, ?Carbon $effectiveAt = null): ?PayrollRateSetting
    {
        return PayrollRateSetting::currentForKey($rateKey, $effectiveAt);
    }

    /**
     * @param array<int,string> $rateKeys
     * @return array<string,PayrollRateSetting>
     */
    public function currentMapForKeys(array $rateKeys, ?Carbon $effectiveAt = null): array
    {
        $normalizedKeys = collect($rateKeys)
            ->map(fn (string $rateKey) => PayrollRateSetting::normalizeRateKey($rateKey))
            ->filter()
            ->unique()
            ->values();

        if ($normalizedKeys->isEmpty()) {
            return [];
        }

        if (!Schema::hasTable('payroll_rate_settings')) {
            return [];
        }

        $query = PayrollRateSetting::query()
            ->whereIn('rate_key', $normalizedKeys->all())
            ->usableAt($effectiveAt);

        $this->applyLatestRateOrdering($query);

        /** @var Collection<int,PayrollRateSetting> $rows */
        $rows = $query->get();
        $resolved = [];

        foreach ($rows as $row) {
            $normalizedKey = PayrollRateSetting::normalizeRateKey((string) $row->rate_key);
            if ($normalizedKey === '' || isset($resolved[$normalizedKey])) {
                continue;
            }

            $resolved[$normalizedKey] = $row;
        }

        return $resolved;
    }

    /**
     * @return array<string,bool>
     */
    public function activeRateKeyMap(?Carbon $effectiveAt = null): array
    {
        $resolved = [
            'tax_flat_amount' => true,
        ];

        if (!Schema::hasTable('payroll_rate_settings')) {
            return $resolved;
        }

        $rows = PayrollRateSetting::query()
            ->usableAt($effectiveAt)
            ->tap(fn (Builder $query) => $this->applyLatestRateOrdering($query))
            ->get(['rate_key']);

        foreach ($rows as $row) {
            $normalizedKey = PayrollRateSetting::normalizeRateKey((string) ($row->rate_key ?? ''));

            if ($normalizedKey !== '') {
                $resolved[$normalizedKey] = true;
            }
        }

        return $resolved;
    }

    /**
     * @return array<string,string>
     */
    public function configuredRateValues(?Carbon $effectiveAt = null): array
    {
        if (!Schema::hasTable('payroll_rate_settings')) {
            return [];
        }

        $rows = PayrollRateSetting::query()
            ->usableAt($effectiveAt)
            ->tap(fn (Builder $query) => $this->applyLatestRateOrdering($query))
            ->get(['rate_key', 'rate_value']);

        $resolved = [];
        foreach ($rows as $row) {
            $normalizedKey = PayrollRateSetting::normalizeRateKey((string) ($row->rate_key ?? ''));
            if ($normalizedKey === '' || array_key_exists($normalizedKey, $resolved)) {
                continue;
            }

            if ($row->rate_value === null) {
                continue;
            }

            $value = BigDecimal::of((string) $row->rate_value);
            $resolved[$normalizedKey] = (string) ($value->isLessThan(BigDecimal::zero()) ? BigDecimal::zero() : $value);
        }

        return $resolved;
    }

    private function applyLatestRateOrdering(Builder $query): void
    {
        if (PayrollRateSetting::tableHasColumn('version')) {
            $query->orderByDesc('version');
        }
        if (PayrollRateSetting::tableHasColumn('approved_at')) {
            $query->orderByDesc('approved_at');
        }
        $query->orderByDesc('rate_setting_id');
    }
}

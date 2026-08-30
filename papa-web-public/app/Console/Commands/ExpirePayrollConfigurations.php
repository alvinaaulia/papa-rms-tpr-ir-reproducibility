<?php

namespace App\Console\Commands;

use App\Services\PayrollConfigurationExpiryService;
use Illuminate\Console\Command;

class ExpirePayrollConfigurations extends Command
{
    protected $signature = 'payroll:expire-configurations';

    protected $description = 'Tandai master tarif, pajak, dan aturan yang masa berlakunya sudah habis sebagai expired';

    public function handle(PayrollConfigurationExpiryService $expiryService): int
    {
        $result = $expiryService->expireExpiredConfigurations();

        $this->info("Expired master tarif: {$result['rates']}");
        $this->info("Expired pajak: {$result['taxes']}");
        $this->info("Expired aturan: {$result['rules']}");

        return self::SUCCESS;
    }
}

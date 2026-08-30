<?php

namespace App\Policies;

use App\Models\Payroll\PayrollExecutionManifest;
use App\Models\User;

class PayrollExecutionManifestPolicy
{
    public function view(User $user, PayrollExecutionManifest $manifest): bool
    {
        return $user->hasRole('hrd', 'direktur', 'director');
    }

    public function replay(User $user, PayrollExecutionManifest $manifest): bool
    {
        return $user->hasRole('hrd', 'direktur', 'director');
    }
}

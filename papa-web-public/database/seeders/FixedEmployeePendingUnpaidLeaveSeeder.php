<?php

namespace Database\Seeders;

use App\Models\Leave;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class FixedEmployeePendingUnpaidLeaveSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'rina.wijaya@company.com')
            ->where('role', 'karyawan')
            ->whereHas('profiles', function ($query): void {
                $query->where(function ($q): void {
                    $q->where('employment_status', 'tetap')
                        ->orWhere('type_of_employment', 'tetap');
                });
            })
            ->first();

        if (! $user) {
            $this->call(EmployeeSeeder::class);

            $user = User::where('email', 'rina.wijaya@company.com')
                ->where('role', 'karyawan')
                ->whereHas('profiles', function ($query): void {
                    $query->where(function ($q): void {
                        $q->where('employment_status', 'tetap')
                            ->orWhere('type_of_employment', 'tetap');
                    });
                })
                ->firstOrFail();
        }

        $startDate = Carbon::parse('2026-06-26');
        $endDate = Carbon::parse('2026-06-26');

        Leave::updateOrCreate(
            [
                'id_user' => $user->id,
                'leave_type' => 'Cuti Tanpa Dibayar',
                'start_of_leave' => $startDate->toDateString(),
            ],
            [
                'id_user' => $user->id,
                'leave_type' => 'Cuti Tanpa Dibayar',
                'reason' => 'Data seeder cuti tanpa dibayar pending approval.',
                'start_of_leave' => $startDate->toDateString(),
                'end_of_leave' => $endDate->toDateString(),
                'amount_of_leave' => $startDate->diffInDays($endDate) + 1,
                'notes' => 'Seeder unpaid leave pending approval.',
                'leave_address' => 'Jember',
                'phone_number' => '081234567801',
                'status_pm' => 'approved',
                'status_hrd' => 'pending',
                'status_director' => 'pending',
            ]
        );
    }
}

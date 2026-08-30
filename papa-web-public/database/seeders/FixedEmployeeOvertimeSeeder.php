<?php

namespace Database\Seeders;

use App\Models\Overtime;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class FixedEmployeeOvertimeSeeder extends Seeder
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

        $date = now()->toDateString();
        $start = Carbon::createFromFormat('H:i', '18:00');
        $end = Carbon::createFromFormat('H:i', '20:30');

        $payload = [
            'id_user' => $user->id,
            'date' => $date,
            'start_overtime' => $start->format('H:i'),
            'end_overtime' => $end->format('H:i'),
            'total_overtime' => $start->diffInMinutes($end),
            'description' => 'Data seeder lembur karyawan tetap lebih dari 2 jam.',
            'proof' => null,
            'status' => 'pending',
        ];

        if (Schema::hasColumn('overtime', 'status_pm')) {
            $payload['status_pm'] = 'approved';
        }

        if (Schema::hasColumn('overtime', 'status_hrd')) {
            $payload['status_hrd'] = 'pending';
        }

        if (Schema::hasColumn('overtime', 'status_director')) {
            $payload['status_director'] = 'pending';
        }

        Overtime::updateOrCreate(
            [
                'id_user' => $user->id,
                'date' => $date,
                'start_overtime' => $start->format('H:i:s'),
            ],
            $payload
        );
    }
}

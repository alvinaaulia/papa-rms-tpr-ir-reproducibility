<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            // MasterLeaveTypeSeeder::class,
            // CompanyTaxSeeder::class,
            // PendingTaxApprovalSeeder::class,
            // PayrollRateKeyCatalogSeeder::class,
            // PayrollRateSettingSeeder::class,
            // PendingRateApprovalSeeder::class,
        ]);
        $users = [
            [
                'role' => 'hrd',
                'name' => 'Kurnia Nurhajijah',
                'email' => 'kurnia.nurhajijah@gmail.com',
                'password' => Hash::make('12345678'),
            ],
            [
                'role' => 'direktur',
                'name' => 'Citra Darma Wida',
                'email' => 'citra.darma.wida@gmail.com',
                'password' => Hash::make('12345678'),
            ],

            // [
            //     'role' => 'karyawan',
            //     'name' => 'Ahmad Rizki',
            //     'email' => 'ahmad.rizki@company.com',
            //     'password' => Hash::make('12345678'),
            // ],
            [
                'role' => 'karyawan',
                'name' => 'Bagas Saputra',
                'email' => 'bagas.saputra@company.com',
                'password' => Hash::make('12345678'),
            ],
            [
                'role' => 'karyawan',
                'name' => 'Rina Wijaya',
                'email' => 'rina.wijaya@company.com',
                'password' => Hash::make('12345678'),
            ],
            // [
            //     'role' => 'karyawan',
            //     'name' => 'Dodi Pratama',
            //     'email' => 'dodi.pratama@company.com',
            //     'password' => Hash::make('12345678'),
            // ],
            // [
            //     'role' => 'karyawan',
            //     'name' => 'Fajar Setiawan',
            //     'email' => 'fajar.setiawan@company.com',
            //     'password' => Hash::make('12345678'),
            // ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'role' => $user['role'],
                    'password' => $user['password'],
                    'email_verified_at' => now(),
                ]
            );
        }

        $this->call([
            WorkScheduleSettingSeeder::class,
            EmployeeSeeder::class,
            SalaryGradeSeeder::class,
            MasterSalarySeeder::class,
            // PerformanceScoreSeeder::class,
            // ProjectSeeder::class,
            // WeightPrioritySeeder::class,
            // PresenceSeeder::class,
            // OvertimeSeeder::class,
            // LeaveSeeder::class,
            // ActiveSalaryComponentSeeder::class,
            // ActiveRuleSeeder::class,
            // PendingRuleApprovalSeeder::class,
            // FixedEmployeeOvertimeSeeder::class,
            // FixedEmployeeUnpaidLeaveSeeder::class,
            // FixedEmployeePendingUnpaidLeaveSeeder::class,
        ]);

    }
}

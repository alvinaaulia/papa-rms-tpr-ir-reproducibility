<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\Rules\CompanyTax;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class EmployeeSeeder extends Seeder
{
    /**
     * Seed employee users and their profiles.
     */
    public function run(): void
    {
        $employees = [
            [
                'name' => 'Rina Wijaya',
                'email' => 'rina.wijaya@company.com',
                'nip' => 'EMP-0001',
                'type_of_employment' => 'tetap',
                'npwp_number' => '12.345.678.9-101.000',
                'ptkp_status' => CompanyTax::PTKP_SCOPE_TK0,
                'gender' => 'female',
                'address' => 'Jl. Melati No. 12',
                'sub_district' => 'Sukolilo',
                'regency' => 'Surabaya',
                'province' => 'Jawa Timur',
                'birth_place' => 'Surabaya',
                'date_of_birth' => '1998-04-12',
                'nik' => '3578011204980001',
                'phone_number' => '081234567801',
            ],
            [
                'name' => 'Dodi Pratama',
                'email' => 'dodi.pratama@company.com',
                'nip' => 'EMP-0002',
                'type_of_employment' => 'tetap',
                'npwp_number' => null,
                'ptkp_status' => CompanyTax::PTKP_SCOPE_TK0,
                'gender' => 'male',
                'address' => 'Jl. Kenanga No. 8',
                'sub_district' => 'Lowokwaru',
                'regency' => 'Malang',
                'province' => 'Jawa Timur',
                'birth_place' => 'Malang',
                'date_of_birth' => '1996-10-03',
                'nik' => '3573010310960002',
                'phone_number' => '081234567802',
            ],
            [
                'name' => 'Anita Lestari',
                'email' => 'anita.lestari@company.com',
                'nip' => 'EMP-0003',
                'type_of_employment' => 'tetap',
                'npwp_number' => '98.765.432.1-303.000',
                'ptkp_status' => CompanyTax::PTKP_SCOPE_K0,
                'gender' => 'female',
                'address' => 'Jl. Cempaka No. 21',
                'sub_district' => 'Klojen',
                'regency' => 'Malang',
                'province' => 'Jawa Timur',
                'birth_place' => 'Kediri',
                'date_of_birth' => '1999-01-24',
                'nik' => '3506012401990003',
                'phone_number' => '081234567803',
            ],
            [
                'name' => 'Bagas Saputra',
                'email' => 'bagas.saputra@company.com',
                'nip' => 'EMP-0004',
                'type_of_employment' => 'freelance',
                'npwp_number' => null,
                'ptkp_status' => CompanyTax::PTKP_SCOPE_TK0,
                'gender' => 'male',
                'address' => 'Jl. Anggrek No. 5',
                'sub_district' => 'Blimbing',
                'regency' => 'Malang',
                'province' => 'Jawa Timur',
                'birth_place' => 'Blitar',
                'date_of_birth' => '1997-07-15',
                'nik' => '3505021507970004',
                'phone_number' => '081234567804',
            ],
            [
                'name' => 'Nadia Putri',
                'email' => 'nadia.putri@company.com',
                'nip' => 'EMP-0005',
                'type_of_employment' => 'freelance',
                'npwp_number' => '67.890.123.4-505.000',
                'ptkp_status' => CompanyTax::PTKP_SCOPE_TK1,
                'gender' => 'female',
                'address' => 'Jl. Mawar No. 3',
                'sub_district' => 'Tegalsari',
                'regency' => 'Surabaya',
                'province' => 'Jawa Timur',
                'birth_place' => 'Madiun',
                'date_of_birth' => '2000-12-09',
                'nik' => '3577090912000005',
                'phone_number' => '081234567805',
            ],
        ];

        foreach ($employees as $employee) {
            $user = User::firstOrCreate(
                ['email' => $employee['email']],
                [
                    'name' => $employee['name'],
                    'role' => 'karyawan',
                    'password' => Hash::make('12345678'),
                ]
            );

            $user->update([
                'name' => $employee['name'],
                'role' => 'karyawan',
            ]);

            $employmentType = $this->normalizeEmploymentType((string) ($employee['type_of_employment'] ?? ''));
            $ptkpStatus = $this->normalizePtkpStatus((string) ($employee['ptkp_status'] ?? CompanyTax::PTKP_SCOPE_TK0));

            Profile::updateOrCreate(
                ['id_user' => $user->id],
                [
                    'name' => $employee['name'],
                    'nip' => $employee['nip'],
                    'type_of_employment' => $employmentType,
                    'employment_status' => $employmentType,
                    'npwp_number' => $employee['npwp_number'],
                    'ptkp_status' => $ptkpStatus,
                    'gender' => $employee['gender'],
                    'address' => $employee['address'],
                    'sub_district' => $employee['sub_district'],
                    'regency' => $employee['regency'],
                    'province' => $employee['province'],
                    'birth_place' => $employee['birth_place'],
                    'date_of_birth' => $employee['date_of_birth'],
                    'nik' => $employee['nik'],
                    'phone_number' => $employee['phone_number'],
                ]
            );
        }
    }

    private function normalizeEmploymentType(string $employmentType): string
    {
        $normalized = strtolower(trim($employmentType));

        return $normalized === 'freelance' ? 'freelance' : 'tetap';
    }

    private function normalizePtkpStatus(string $ptkpStatus): string
    {
        $normalized = CompanyTax::normalizePtkpScope($ptkpStatus);
        if ($normalized === CompanyTax::PTKP_SCOPE_ALL) {
            return CompanyTax::PTKP_SCOPE_TK0;
        }

        return $normalized;
    }
}

<?php

namespace Database\Seeders;

use App\Models\SalaryGrade;
use Illuminate\Database\Seeder;

class SalaryGradeSeeder extends Seeder
{
    /**
     * Seed salary grade master data.
     */
    public function run(): void
    {
        $grades = [
            [
                'grade_code' => 'KT-A',
                'grade_name' => 'Junior Tetap',
                'employment_category' => 'karyawan_tetap',
                'min_score' => 0,
                'max_score' => 39,
                'base_salary' => 5000000,
                'status' => 'active',
                'description' => 'Grade awal untuk karyawan tetap dengan kompetensi dasar sesuai posisi.',
            ],
            [
                'grade_code' => 'KT-B',
                'grade_name' => 'Associate Tetap',
                'employment_category' => 'karyawan_tetap',
                'min_score' => 40,
                'max_score' => 59,
                'base_salary' => 7000000,
                'status' => 'active',
                'description' => 'Grade menengah untuk karyawan tetap dengan pengalaman relevan.',
            ],
            [
                'grade_code' => 'KT-C',
                'grade_name' => 'Senior Tetap',
                'employment_category' => 'karyawan_tetap',
                'min_score' => 60,
                'max_score' => 79,
                'base_salary' => 9500000,
                'status' => 'active',
                'description' => 'Grade senior untuk karyawan tetap dengan kontribusi tinggi.',
            ],
            [
                'grade_code' => 'KT-D',
                'grade_name' => 'Lead Tetap',
                'employment_category' => 'karyawan_tetap',
                'min_score' => 80,
                'max_score' => 100,
                'base_salary' => 12500000,
                'status' => 'active',
                'description' => 'Grade lead/expert untuk karyawan tetap dengan peran strategis.',
            ],
            [
                'grade_code' => 'FL-A',
                'grade_name' => 'Junior Freelancer',
                'employment_category' => 'freelancer',
                'min_score' => 0,
                'max_score' => 39,
                'base_salary' => 3500000,
                'status' => 'active',
                'description' => 'Grade awal freelancer untuk kontribusi dasar sesuai proyek.',
            ],
            [
                'grade_code' => 'FL-B',
                'grade_name' => 'Associate Freelancer',
                'employment_category' => 'freelancer',
                'min_score' => 40,
                'max_score' => 59,
                'base_salary' => 5000000,
                'status' => 'active',
                'description' => 'Grade menengah freelancer dengan pengalaman proyek yang cukup relevan.',
            ],
            [
                'grade_code' => 'FL-C',
                'grade_name' => 'Senior Freelancer',
                'employment_category' => 'freelancer',
                'min_score' => 60,
                'max_score' => 79,
                'base_salary' => 7000000,
                'status' => 'active',
                'description' => 'Grade senior freelancer dengan kualitas delivery kuat.',
            ],
            [
                'grade_code' => 'FL-D',
                'grade_name' => 'Lead Freelancer',
                'employment_category' => 'freelancer',
                'min_score' => 80,
                'max_score' => 100,
                'base_salary' => 9000000,
                'status' => 'active',
                'description' => 'Grade lead freelancer untuk spesialis berpengalaman dan mandiri.',
            ],
        ];

        foreach ($grades as $grade) {
            SalaryGrade::updateOrCreate(
                ['grade_code' => $grade['grade_code']],
                $grade
            );
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\MasterSalary;
use App\Models\Profile;
use App\Models\SalaryGrade;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class MasterSalarySeeder extends Seeder
{
    /**
     * Seed master salary data for existing employees.
     */
    public function run(): void
    {
        $employees = User::query()
            ->where('role', 'karyawan')
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($employees->isEmpty()) {
            return;
        }

        $activeGrades = SalaryGrade::query()
            ->where('status', 'active')
            ->orderBy('employment_category')
            ->orderBy('min_score')
            ->get();

        if ($activeGrades->isEmpty()) {
            return;
        }

        $scoreSamples = [88, 76, 65, 57, 44, 38];
        $periodStart = Carbon::now()->startOfMonth()->toDateString();
        $periodEnd = Carbon::now()->endOfMonth()->toDateString();
        $employeeIds = $employees->pluck('id')->all();
        $profileByUserId = Profile::query()
            ->whereIn('id_user', $employeeIds)
            ->get(['id_user', 'employment_status', 'type_of_employment'])
            ->keyBy(fn (Profile $profile) => (string) $profile->id_user);

        foreach ($employees as $index => $employee) {
            $score = $scoreSamples[$index % count($scoreSamples)];
            $employeeCategory = $this->resolveEmployeeCategory(
                $profileByUserId->get((string) $employee->id),
                $index
            );

            $categoryGrades = $activeGrades->where('employment_category', $employeeCategory)->values();
            if ($categoryGrades->isEmpty()) {
                $categoryGrades = $activeGrades->where('employment_category', 'karyawan_tetap')->values();
                $employeeCategory = 'karyawan_tetap';
            }

            $grade = $categoryGrades->first(function ($item) use ($score) {
                return $score >= (int) $item->min_score && $score <= (int) $item->max_score;
            }) ?? $categoryGrades->last();

            if (!$grade) {
                continue;
            }

            $salaryAmount = (float) $grade->base_salary + (($index % 3) * 250000);

            MasterSalary::updateOrCreate(
                [
                    'id_user' => $employee->id,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                ],
                [
                    'employee_category' => $employeeCategory,
                    'salary_amount' => $salaryAmount,
                    'pph21' => 0,
                    'net_salary' => $salaryAmount,
                    'tier_grade' => $grade->grade_code,
                    'evaluation_score' => $score,
                    'assessment_notes' => $this->buildAssessmentNote($employee->name, $employeeCategory, $score, $grade->grade_code),
                    'status' => 'active',
                ]
            );
        }
    }

    /**
     * Build sample notes for CV-based salary evaluation.
     */
    private function buildAssessmentNote(string $employeeName, string $employeeCategory, int $score, string $gradeCode): string
    {
        $categoryLabel = $employeeCategory === 'freelancer' ? 'Freelancer' : 'Karyawan Tetap';

        return "[Seeder CV] Penilaian untuk {$employeeName}: kategori {$categoryLabel}, skor akhir {$score}/100, tier {$gradeCode}. Data dihasilkan untuk kebutuhan demo pengaturan gaji.";
    }

    private function resolveEmployeeCategory(?Profile $profile, int $index): string
    {
        $rawEmployment = strtolower(trim((string) (
            $profile?->employment_status
            ?? $profile?->type_of_employment
            ?? ''
        )));

        if (in_array($rawEmployment, ['freelance', 'freelancer', 'kontrak', 'contract'], true)) {
            return 'freelancer';
        }

        if (in_array($rawEmployment, ['tetap', 'karyawan_tetap', 'pegawai_tetap', 'permanent'], true)) {
            return 'karyawan_tetap';
        }

        $fallbackCategories = ['karyawan_tetap', 'freelancer'];

        return $fallbackCategories[$index % count($fallbackCategories)];
    }
}

<?php

namespace Database\Seeders;

use App\Models\MasterSalary;
use App\Models\Profile;
use App\Models\SalaryGrade;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class PerformanceScoreSeeder extends Seeder
{
    /**
     * Seed/backfill nilai kinerja (evaluation_score) untuk data master_salary.
     */
    public function run(): void
    {
        $masterSalaries = MasterSalary::query()
            ->orderBy('id_master_salary')
            ->get();

        if ($masterSalaries->isEmpty()) {
            return;
        }

        $profileByUserId = Profile::query()
            ->whereIn('id_user', $masterSalaries->pluck('id_user')->all())
            ->get(['id_user', 'employment_status', 'type_of_employment'])
            ->keyBy(fn (Profile $profile) => (string) $profile->id_user);

        $activeGrades = SalaryGrade::query()
            ->where('status', 'active')
            ->orderBy('employment_category')
            ->orderBy('min_score')
            ->get();

        $scoreSamples = [92, 86, 79, 73, 67, 61, 55, 49, 43, 37];

        foreach ($masterSalaries as $index => $masterSalary) {
            $currentScore = $masterSalary->evaluation_score !== null
                ? (float) $masterSalary->evaluation_score
                : null;

            $score = $currentScore ?? (float) $scoreSamples[$index % count($scoreSamples)];
            $score = max(0, min(100, round($score, 2)));

            $employeeCategory = $this->resolveEmployeeCategory(
                (string) $masterSalary->employee_category,
                $profileByUserId->get((string) $masterSalary->id_user)
            );

            $resolvedGradeCode = $this->resolveGradeCode(
                $activeGrades,
                $employeeCategory,
                $score
            ) ?? $masterSalary->tier_grade;

            $periodStart = $masterSalary->period_start
                ? Carbon::parse((string) $masterSalary->period_start)->toDateString()
                : null;
            $periodEnd = $masterSalary->period_end
                ? Carbon::parse((string) $masterSalary->period_end)->toDateString()
                : null;

            $masterSalary->update([
                'employee_category' => $employeeCategory,
                'evaluation_score' => $score,
                'tier_grade' => $resolvedGradeCode,
                'assessment_notes' => $this->buildAssessmentNote(
                    (string) $masterSalary->id_user,
                    $employeeCategory,
                    $score,
                    (string) ($resolvedGradeCode ?? '-'),
                    $periodStart,
                    $periodEnd
                ),
            ]);
        }
    }

    private function resolveGradeCode($activeGrades, string $employeeCategory, float $score): ?string
    {
        $grades = $activeGrades
            ->where('employment_category', $employeeCategory)
            ->values();

        if ($grades->isEmpty()) {
            return null;
        }

        $grade = $grades->first(function ($item) use ($score) {
            return $score >= (float) $item->min_score && $score <= (float) $item->max_score;
        }) ?? $grades->last();

        return $grade?->grade_code;
    }

    private function buildAssessmentNote(
        string $userId,
        string $employeeCategory,
        float $score,
        string $gradeCode,
        ?string $periodStart,
        ?string $periodEnd
    ): string {
        $categoryLabel = $employeeCategory === 'freelancer' ? 'Freelancer' : 'Karyawan Tetap';
        $periodLabel = $periodStart && $periodEnd
            ? "{$periodStart} s.d {$periodEnd}"
            : 'periode tidak ditentukan';
        $formattedScore = number_format($score, 2, '.', '');

        return "[Seeder Kinerja] User {$userId}, kategori {$categoryLabel}, skor {$formattedScore}/100, grade {$gradeCode}, periode {$periodLabel}.";
    }

    private function resolveEmployeeCategory(string $currentCategory, ?Profile $profile): string
    {
        $normalizedCurrent = strtolower(trim($currentCategory));
        if (in_array($normalizedCurrent, ['karyawan_tetap', 'freelancer'], true)) {
            return $normalizedCurrent;
        }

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

        return 'karyawan_tetap';
    }
}

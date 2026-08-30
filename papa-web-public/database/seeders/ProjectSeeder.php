<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\ProjectTeam;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $pmUsers = User::where('role', 'project manager')->get();
        if ($pmUsers->isEmpty()) {
            $this->command->warn('Tidak ada user dengan role project manager. Jalankan User seeder terlebih dahulu.');
            return;
        }

        $projects = [
            [
                'name' => 'Website E-commerce Development',
                'start_date' => Carbon::now()->subMonths(1)->format('Y-m-d'),
                'end_date' => Carbon::now()->addMonths(3)->format('Y-m-d'),
            ],
            [
                'name' => 'Mobile App Banking',
                'start_date' => Carbon::now()->subMonths(2)->format('Y-m-d'),
                'end_date' => Carbon::now()->addMonths(6)->format('Y-m-d'),
            ],
            [
                'name' => 'HR Management System',
                'start_date' => Carbon::now()->subWeeks(2)->format('Y-m-d'),
                'end_date' => Carbon::now()->addMonths(2)->format('Y-m-d'),
            ],
            [
                'name' => 'Data Analytics Dashboard',
                'start_date' => Carbon::now()->subMonths(1)->format('Y-m-d'),
                'end_date' => Carbon::now()->addMonths(4)->format('Y-m-d'),
            ],
            [
                'name' => 'Company Profile Website',
                'start_date' => Carbon::now()->format('Y-m-d'),
                'end_date' => Carbon::now()->addMonths(1)->format('Y-m-d'),
            ],
        ];

        foreach ($projects as $index => $data) {
            $project = Project::create($data);

            // Assign PM (rotasi dari daftar PM)
            $pm = $pmUsers[$index % $pmUsers->count()];
            ProjectTeam::create([
                'id_project' => $project->id_project,
                'id_user' => $pm->id,
                'role_in_project' => 'Project Manager',
                'is_project_manager' => true,
            ]);

            // Tambah 1–2 anggota tim (karyawan) ke beberapa proyek
            $karyawan = User::where('role', 'karyawan')->inRandomOrder()->limit(2)->get();
            foreach ($karyawan as $member) {
                ProjectTeam::firstOrCreate(
                    [
                        'id_project' => $project->id_project,
                        'id_user' => $member->id,
                    ],
                    [
                        'role_in_project' => 'Developer',
                        'is_project_manager' => false,
                    ]
                );
            }
        }
    }
}

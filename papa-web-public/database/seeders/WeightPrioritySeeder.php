<?php

namespace Database\Seeders;

use App\Models\Priority;
use App\Models\Weight;
use Illuminate\Support\Str;
use Illuminate\Database\Seeder;

class WeightPrioritySeeder extends Seeder
{
    public function run(): void
    {
        Weight::insert([
            ['id_weight' => Str::uuid(), 'name' => 'Low', 'score' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id_weight' => Str::uuid(), 'name' => 'Medium', 'score' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['id_weight' => Str::uuid(), 'name' => 'High', 'score' => 3, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Priority::insert([
            ['id_priority' => Str::uuid(), 'name' => 'Low', 'score' => 5, 'created_at' => now(), 'updated_at' => now()],
            ['id_priority' => Str::uuid(), 'name' => 'Medium', 'score' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['id_priority' => Str::uuid(), 'name' => 'High', 'score' => 15, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}

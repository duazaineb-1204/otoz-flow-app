<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call(LookupSeeder::class);

        // Local-only admin, so the team-access page can be tried.
        User::factory()->admin()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Fictional demo team and cars, on a local machine only.
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}

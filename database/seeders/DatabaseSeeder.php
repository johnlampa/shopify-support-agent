<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        foreach ([['Ada Moss', 'agent', 5000], ['Ben Carter', 'lead', 50000]] as [$name, $role, $limit]) {
            User::firstOrCreate(
                ['email' => "{$role}@fernwood.test"],
                ['name' => $name, 'password' => 'password', 'refund_limit' => $limit],
            );
        }
    }
}

<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production seed: the single Team Leader account and the default platforms.
     * Safe to run more than once.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'kholoudmahmoud121@gmail.com'],
            [
                'name' => 'خلود',
                'password' => '12345678',
                'role' => Role::Lead,
                'active' => true,
                'must_change_password' => true,
                'is_owner' => true,
            ],
        );

        $platforms = [
            'Instagram', 'Facebook', 'TikTok', 'X', 'YouTube',
            'LinkedIn', 'Snapchat', 'Threads', 'Pinterest', 'WhatsApp Business',
        ];

        foreach ($platforms as $i => $name) {
            Platform::firstOrCreate(['name' => $name], ['sort' => $i + 1, 'active' => true]);
        }
    }
}

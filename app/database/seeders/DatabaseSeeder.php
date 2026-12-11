<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Create or update the single owner account from ADMIN_EMAIL / ADMIN_PASSWORD.
     * Idempotent: safe to run on every init and once by hand in production.
     */
    public function run(): void
    {
        $email = config('site.admin.email');
        $password = config('site.admin.password');

        if (blank($email) || blank($password)) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in the root .env first.');
        }

        User::updateOrCreate(
            ['email' => $email],
            ['name' => 'Owner', 'password' => $password],
        );
    }
}

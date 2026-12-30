<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['site.admin.email' => 'owner@example.com', 'site.admin.password' => 'first-password']);
    }

    public function test_seeding_again_keeps_the_password_hash_so_logins_survive_a_redeploy(): void
    {
        $this->seed(DatabaseSeeder::class);
        $hash = User::sole()->password;
        $this->assertTrue(Hash::check('first-password', $hash));

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($hash, User::sole()->password);
    }

    public function test_a_changed_password_is_saved(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['site.admin.password' => 'second-password']);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('second-password', User::sole()->password));
    }
}

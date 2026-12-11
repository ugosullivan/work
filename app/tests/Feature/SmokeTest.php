<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmokeTest extends TestCase
{
    public function test_admin_login_page_loads(): void
    {
        $this->get('/admin/login')->assertOk();
    }
}

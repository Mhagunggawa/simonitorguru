<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cannot_access_super_admin_only_master_data_routes(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $restrictedRoutes = [
            '/jurusan',
            '/tingkat-kelas',
            '/kelas',
            '/titik',
            '/jam-pelajaran',
        ];

        foreach ($restrictedRoutes as $uri) {
            $this->actingAs($admin)->get($uri)->assertForbidden();
        }
    }

    public function test_super_admin_can_access_super_admin_only_master_data_routes(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super admin',
        ]);

        $restrictedRoutes = [
            '/jurusan',
            '/tingkat-kelas',
            '/kelas',
            '/titik',
            '/jam-pelajaran',
        ];

        foreach ($restrictedRoutes as $uri) {
            $this->actingAs($superAdmin)->get($uri)->assertOk();
        }
    }

    public function test_admin_can_still_access_allowed_master_data_routes(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        foreach (['/users', '/pegawai-administrasi', '/mata-pelajaran'] as $uri) {
            $this->actingAs($admin)->get($uri)->assertOk();
        }
    }
}

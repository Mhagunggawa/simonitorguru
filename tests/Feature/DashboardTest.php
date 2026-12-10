<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_admin_dashboard_only_receives_accessible_data(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('counts.users')
            ->has('counts.pegawai_administrasi')
            ->has('counts.mata_pelajaran')
            ->has('counts.jadwal_mapel')
            ->has('counts.jadwal_piket')
            ->has('counts.jadwal_gms')
            ->has('adminData.hari_ini')
            ->has('adminData.jadwal_piket_hari_ini')
            ->has('adminData.konfirmasi_gms_hari_ini')
            ->has('adminData.upacara_hari_ini')
            ->has('adminData.users_terbaru')
            ->missing('counts.kelas')
            ->missing('counts.jurusan')
            ->missing('counts.laporan_piket')
            ->missing('counts.laporan_gms')
            ->where('recentUsers', [])
            ->where('recentPiket', [])
            ->where('recentGms', [])
            ->where('wakasekData', null)
            ->where('kepsekData', null)
            ->where('myDrive', null)
            ->where('observedDrives', [])
            ->where('pending_approvals_count', 0)
        );
    }

    public function test_super_admin_dashboard_receives_super_admin_data(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'super admin',
        ]);

        $response = $this->actingAs($superAdmin)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('counts.users')
            ->has('counts.pegawai_administrasi')
            ->has('counts.mata_pelajaran')
            ->has('counts.kelas')
            ->has('counts.jurusan')
            ->has('counts.jadwal_piket')
            ->has('counts.jadwal_gms')
            ->has('counts.laporan_piket')
            ->has('counts.laporan_gms')
            ->where('adminData', null)
        );
    }
}

<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IbadahRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_for_ibadah_routes(): void
    {
        $this->get('/ibadah/shalat')->assertRedirect(route('login'));
        $this->get('/ibadah/dzikir')->assertRedirect(route('login'));
        $this->get('/ibadah/quran')->assertRedirect(route('login'));
        $this->get('/admin/ibadah/shalat')->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_access_user_ibadah_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/ibadah/shalat')
            ->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)')
            ->assertInertia(fn (Assert $page) => $page->component('User/Ibadah/Shalat', false));

        $this->actingAs($user)
            ->get('/ibadah/dzikir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Ibadah/Dzikir', false));

        $this->actingAs($user)
            ->get('/ibadah/quran')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Ibadah/Quran', false));

        $this->actingAs($user)
            ->get('/ibadah/quran/18')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('User/Ibadah/QuranSurah', false)
                ->where('nomor', 18)
            );

        $this->actingAs($user)
            ->get('/ibadah/quran/999')
            ->assertNotFound();
    }

    public function test_authenticated_admin_can_access_admin_ibadah_routes(): void
    {
        $admin = Admin::factory()->create();

        $this->actingAs($admin, 'admin')
            ->get('/admin/ibadah/shalat')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Ibadah/Shalat', false));

        $this->actingAs($admin, 'admin')
            ->get('/admin/ibadah/dzikir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Ibadah/Dzikir', false));

        $this->actingAs($admin, 'admin')
            ->get('/admin/ibadah/quran')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Ibadah/Quran', false));

        $this->actingAs($admin, 'admin')
            ->get('/admin/ibadah/quran/18')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Ibadah/QuranSurah', false)
                ->where('nomor', 18)
            );

        $this->actingAs($admin, 'admin')
            ->get('/admin/ibadah/quran/0')
            ->assertNotFound();
    }
}

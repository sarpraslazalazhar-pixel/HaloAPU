<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SystemConfig;
use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AccountSessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_password_change_revokes_both_tokens_and_the_previous_web_session(): void
    {
        $user = User::factory()->create();
        $token = $this->loginToken($user, 'test-phone');
        $secondToken = $this->loginToken($user, 'test-phone');

        $this->withToken($token)->postJson('/api/user/change-password', [
            'current_password' => 'not-the-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        Auth::forgetGuards();
        $this->withToken($secondToken)->getJson('/api/user')->assertOk();

        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/user/change-password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));

        foreach ([$token, $secondToken] as $revokedToken) {
            Auth::forgetGuards();
            $this->withToken($revokedToken)->getJson('/api/user')->assertUnauthorized();
        }

        $this->withoutHeader('Authorization')->actingAs($user->fresh(), 'web')
            ->withSession(['user_session_version' => 0])
            ->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_admin_reset_link_for_shared_email_changes_only_admin_credentials(): void
    {
        $this->withoutVite();
        Notification::fake();
        $user = User::factory()->create(['email' => 'shared@example.test']);
        $admin = Admin::factory()->create(['email' => $user->email]);
        $userReset = Password::broker('users')->createToken($user);
        $userToken = $this->loginToken($user, 'test-user-phone');
        $adminToken = $this->loginToken($admin, 'test-admin-phone');

        $this->postJson('/api/forgot-password', ['email' => $admin->email, 'is_admin' => true])->assertOk();
        $notice = Notification::sent($admin, CustomResetPasswordNotification::class)->sole();
        $link = parse_url($notice->toMail($admin)->actionUrl);
        parse_str($link['query'], $query);
        $this->get($link['path'].'?'.$link['query'])->assertInertia(
            fn (AssertableInertia $page) => $page->component('Auth/ResetPassword')->where('broker', 'admins'),
        );

        $this->post('/reset-password', [
            'email' => $query['email'],
            'broker' => $query['broker'],
            'token' => $notice->token,
            'password' => 'new-admin-password',
            'password_confirmation' => 'new-admin-password',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-admin-password', $admin->fresh()->password));
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertTrue(Password::broker('users')->tokenExists($user, $userReset));
        Auth::forgetGuards();
        $this->withToken($adminToken)->getJson('/api/user')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($userToken)->getJson('/api/user')->assertOk();
        $this->withoutHeader('Authorization')->actingAs($admin->fresh(), 'admin')
            ->withSession(['admin_session_version' => 0])
            ->get('/admin/dashboard')->assertRedirect(route('login'));
    }

    public function test_mobile_token_expires_after_thirty_days(): void
    {
        $token = $this->loginToken(User::factory()->create(), 'test-phone');
        $this->travel(29)->days();
        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->travel(2)->days();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_enabling_device_lock_requires_a_new_bound_session(): void
    {
        $user = User::factory()->create();
        SystemConfig::setValue('device_lock_enabled', false);
        $token = $this->loginToken($user, null);
        $this->withToken($token)->getJson('/api/user')->assertOk();
        Auth::forgetGuards();
        SystemConfig::setValue('device_lock_enabled', true);
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
        $this->withoutHeader('Authorization')->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonPath('error_code', 'DEVICE_REQUIRED');
    }

    public function test_device_lock_setting_requires_configuration_permission(): void
    {
        SystemConfig::setValue('device_lock_enabled', true);
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/settings/device-lock', ['enabled' => false])
            ->assertForbidden();
        $this->assertTrue((bool) SystemConfig::getValue('device_lock_enabled'));

        $admin->givePermissionTo(Permission::findOrCreate('akses-konfigurasi', 'admin'));
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/settings/device-lock', ['enabled' => false])
            ->assertOk()->assertJsonPath('enabled', false);
        $this->assertFalse((bool) SystemConfig::getValue('device_lock_enabled'));
    }

    private function loginToken(User|Admin $account, ?string $deviceId): string
    {
        return $this->postJson('/api/login', [
            'email' => $account->email,
            'password' => 'password',
            'is_admin' => $account instanceof Admin,
            'device_id' => $deviceId,
        ])->assertOk()->json('data.token');
    }
}

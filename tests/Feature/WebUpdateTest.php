<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Models\WebUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WebUpdateTest extends TestCase
{
    use RefreshDatabase;

    private Admin $configAdmin;

    private Admin $plainOperator;

    private User $userA;

    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $perm = Permission::firstOrCreate(['name' => 'akses-konfigurasi', 'guard_name' => 'admin']);
        $roleConfig = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'admin']);
        $roleConfig->givePermissionTo($perm);

        Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);

        $this->configAdmin = Admin::factory()->create(['username' => 'cfg_admin_wu']);
        $this->configAdmin->assignRole($roleConfig);

        $this->plainOperator = Admin::factory()->create(['username' => 'plain_op_wu']);
        $this->plainOperator->assignRole('Operator');

        $this->userA = User::factory()->create(['username' => 'user_a_wu']);
        $this->userB = User::factory()->create(['username' => 'user_b_wu']);
    }

    public function test_config_admin_can_crud_web_update_with_image_and_unauthorized_actors_are_blocked(): void
    {
        Storage::fake('public');

        $payload = [
            'version' => 'v2.8',
            'title' => 'Live Tiketing & Pembaca Pengajuan',
            'summary' => 'Pembaruan khusus portal web HaloAPU.',
            'target_audience' => 'admins',
            'show_popup' => '1',
            'is_published' => '1',
            'features' => json_encode([
                [
                    'category' => 'new',
                    'title' => 'Tiket masuk otomatis',
                    'description' => 'Tiket baru tampil langsung tanpa refresh manual.',
                ],
                [
                    'category' => 'improved',
                    'title' => 'Modal Data Pengajuan',
                    'description' => 'Klik baris pengajuan untuk membaca lebih nyaman.',
                ],
            ]),
            'image' => UploadedFile::fake()->image('fitur-baru.png', 800, 450),
        ];

        // Plain operator without `akses-konfigurasi` is forbidden
        $this->actingAs($this->plainOperator, 'admin')
            ->post(route('admin.web-updates.store'), $payload)
            ->assertForbidden();

        // Reset auth guards so `userA` acts strictly on the `web` guard
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        // Plain web user cannot hit admin CRUD
        $this->actingAs($this->userA, 'web')
            ->post(route('admin.web-updates.store'), $payload)
            ->assertRedirect();

        // Config admin creates web update with image
        $this->actingAs($this->configAdmin, 'admin')
            ->post(route('admin.web-updates.store'), $payload)
            ->assertRedirect();

        $created = WebUpdate::firstOrFail();
        $this->assertSame('v2.8', $created->version);
        $this->assertSame('admins', $created->target_audience);
        $this->assertTrue($created->is_published);
        $this->assertTrue($created->show_popup);
        $this->assertCount(2, $created->features);
        $this->assertNotNull($created->image_path);
        Storage::disk('public')->assertExists((string) $created->image_path);

        $oldImagePath = (string) $created->image_path;

        // Invalid extension rejected
        $this->actingAs($this->configAdmin, 'admin')
            ->post(route('admin.web-updates.store'), [
                ...$payload,
                'image' => UploadedFile::fake()->create('script.php', 10, 'text/x-php'),
            ])
            ->assertSessionHasErrors('image');

        // Config admin updates title, changes target to `all`, and removes image
        $this->actingAs($this->configAdmin, 'admin')
            ->put(route('admin.web-updates.update', $created->id), [
                'version' => 'v2.8.1',
                'title' => 'Update Web Revisi',
                'summary' => 'Ringkasan terbaru',
                'target_audience' => 'all',
                'show_popup' => '0',
                'is_published' => '1',
                'remove_image' => '1',
                'features' => [
                    [
                        'category' => 'fixed',
                        'title' => 'Perbaikan navigasi kembali',
                        'description' => 'Tombol kembali memuat data terbaru.',
                    ],
                ],
            ])
            ->assertRedirect();

        $created->refresh();
        $this->assertSame('Update Web Revisi', $created->title);
        $this->assertSame('all', $created->target_audience);
        $this->assertFalse($created->show_popup);
        $this->assertNull($created->image_path);
        Storage::disk('public')->assertMissing($oldImagePath);

        // Toggle publish to draft
        $this->actingAs($this->configAdmin, 'admin')
            ->patch(route('admin.web-updates.toggle-publish', $created->id))
            ->assertRedirect();
        $this->assertFalse($created->fresh()->is_published);

        // Konfigurasi page renders webUpdates prop
        $this->actingAs($this->configAdmin, 'admin')
            ->get(route('admin.konfigurasi.index', ['tab' => 'update_web']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Konfigurasi/Index')
                ->has('webUpdates', 1)
                ->where('webUpdates.0.title', 'Update Web Revisi')
            );

        // Delete web update
        $this->actingAs($this->configAdmin, 'admin')
            ->delete(route('admin.web-updates.destroy', $created->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('web_updates', ['id' => $created->id]);
    }

    public function test_audience_isolation_and_read_tracking_with_one_time_popup(): void
    {
        $adminOnlyPopup = WebUpdate::create([
            'version' => 'v3.0-adm',
            'title' => 'Fitur Khusus Admin',
            'summary' => 'Untuk tim operasional',
            'features' => [['category' => 'new', 'title' => 'Antrean Petugas', 'description' => 'Lebih cepat']],
            'target_audience' => 'admins',
            'show_popup' => true,
            'is_published' => true,
            'published_at' => now()->subMinutes(10),
        ]);

        $userOnlyNoPopup = WebUpdate::create([
            'version' => 'v3.0-usr',
            'title' => 'Fitur Khusus Pengaju',
            'summary' => 'Untuk seluruh user',
            'features' => [['category' => 'improved', 'title' => 'Lacak Tiket', 'description' => 'Lebih jelas']],
            'target_audience' => 'users',
            'show_popup' => false,
            'is_published' => true,
            'published_at' => now()->subMinutes(5),
        ]);

        $bothPopup = WebUpdate::create([
            'version' => 'v3.1',
            'title' => 'Pembaruan Bersama',
            'summary' => 'Berlaku untuk Admin & User',
            'features' => [['category' => 'new', 'title' => 'Pembaca Form', 'description' => 'Modal lebar']],
            'target_audience' => 'all',
            'show_popup' => true,
            'is_published' => true,
            'published_at' => now(),
        ]);

        // Draft update must never appear
        WebUpdate::create([
            'version' => 'v9.9',
            'title' => 'Draf Rahasia',
            'features' => [['category' => 'new', 'title' => 'Draft', 'description' => 'Belum rilis']],
            'target_audience' => 'all',
            'show_popup' => true,
            'is_published' => false,
            'published_at' => null,
        ]);

        // Admin sees `all` + `admins` (2 items), latest popup is $bothPopup
        $this->actingAs($this->plainOperator, 'admin')
            ->get(route('admin.tiket.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('webUpdateSummary.total_count', 2)
                ->where('webUpdateSummary.unread_count', 2)
                ->where('webUpdateSummary.popup_update.id', $bothPopup->id)
            );

        $this->actingAs($this->plainOperator, 'admin')
            ->getJson(route('admin.web-updates.feed'))
            ->assertOk()
            ->assertJsonCount(2, 'updates')
            ->assertJsonPath('updates.0.id', $bothPopup->id)
            ->assertJsonPath('updates.1.id', $adminOnlyPopup->id);

        // User A sees `all` + `users` (2 items), latest popup is $bothPopup (userOnly has show_popup=false)
        $this->actingAs($this->userA, 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('webUpdateSummary.total_count', 2)
                ->where('webUpdateSummary.unread_count', 2)
                ->where('webUpdateSummary.popup_update.id', $bothPopup->id)
            );

        $this->actingAs($this->userA, 'web')
            ->getJson(route('web-updates.feed'))
            ->assertOk()
            ->assertJsonCount(2, 'updates')
            ->assertJsonPath('updates.0.id', $bothPopup->id)
            ->assertJsonPath('updates.1.id', $userOnlyNoPopup->id);

        // User A marks $bothPopup as read -> popup_update becomes null ($userOnlyNoPopup has show_popup=false), unread_count = 1
        $this->actingAs($this->userA, 'web')
            ->postJson(route('web-updates.mark-read'), ['update_ids' => [$bothPopup->id]])
            ->assertOk()
            ->assertJsonPath('summary.unread_count', 1)
            ->assertJsonPath('summary.popup_update', null);

        // User B still has unread_count = 2 and popup_update = $bothPopup (per-account isolation)
        $this->actingAs($this->userB, 'web')
            ->getJson(route('web-updates.feed'))
            ->assertOk()
            ->assertJsonPath('summary.unread_count', 2)
            ->assertJsonPath('summary.popup_update.id', $bothPopup->id);

        // User A marks all remaining as read -> unread_count = 0
        $this->actingAs($this->userA, 'web')
            ->postJson(route('web-updates.mark-read'), [])
            ->assertOk()
            ->assertJsonPath('summary.unread_count', 0)
            ->assertJsonPath('summary.popup_update', null);

        // Admin marks $bothPopup as read -> next unread popup is $adminOnlyPopup
        $this->actingAs($this->plainOperator, 'admin')
            ->postJson(route('admin.web-updates.mark-read'), ['update_ids' => [$bothPopup->id]])
            ->assertOk()
            ->assertJsonPath('summary.unread_count', 1)
            ->assertJsonPath('summary.popup_update.id', $adminOnlyPopup->id);
    }
}

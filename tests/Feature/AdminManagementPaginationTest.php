<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminManagementPaginationTest extends TestCase
{
    use RefreshDatabase;

    private Admin $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $permission = Permission::findOrCreate('akses-manajemen-akun', 'admin');
        $this->actor = Admin::factory()->create([
            'name' => 'Super Admin Utama',
            'username' => 'superadmin-utama',
            'email' => 'superadmin-utama@example.test',
        ]);
        $this->actor->givePermissionTo($permission);

        for ($i = 1; $i <= 17; $i++) {
            Admin::factory()->create([
                'name' => sprintf('Operator Test %02d', $i),
                'username' => sprintf('operator-test-%02d', $i),
                'email' => sprintf('operator-test-%02d@example.test', $i),
            ]);
        }
    }

    public function test_operator_index_paginates_more_than_15_operators_across_pages_without_overlap(): void
    {
        $page1Ids = [];

        $this->actingAs($this->actor, 'admin')
            ->get(route('admin.manajemen-operator.index'))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$page1Ids) {
                $page->component('Admin/ManajemenOperator/Index')
                    ->where('admins.total', 18)
                    ->where('admins.per_page', 15)
                    ->where('admins.current_page', 1)
                    ->where('admins.last_page', 2)
                    ->where('admins.from', 1)
                    ->where('admins.to', 15)
                    ->has('admins.data', 15)
                    ->where('admins.links', function ($links) {
                        $linksArray = is_array($links) ? $links : $links->toArray();
                        foreach ($linksArray as $link) {
                            if (($link['label'] ?? null) === '2' && ! empty($link['url'])) {
                                return true;
                            }
                        }

                        return false;
                    });

                $page1Ids = collect($page->toArray()['props']['admins']['data'])->pluck('id')->all();
            });

        $page2Ids = [];

        $this->actingAs($this->actor, 'admin')
            ->get(route('admin.manajemen-operator.index', ['page' => 2]))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$page2Ids) {
                $page->component('Admin/ManajemenOperator/Index')
                    ->where('admins.total', 18)
                    ->where('admins.current_page', 2)
                    ->where('admins.from', 16)
                    ->where('admins.to', 18)
                    ->has('admins.data', 3);

                $page2Ids = collect($page->toArray()['props']['admins']['data'])->pluck('id')->all();
            });

        $this->assertCount(15, $page1Ids);
        $this->assertCount(3, $page2Ids);
        $this->assertSame([], array_values(array_intersect($page1Ids, $page2Ids)));
    }

    public function test_operator_index_pagination_preserves_search_query_string(): void
    {
        $this->actingAs($this->actor, 'admin')
            ->get(route('admin.manajemen-operator.index', ['search' => 'operator-test']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/ManajemenOperator/Index')
                ->where('admins.total', 17)
                ->where('admins.last_page', 2)
                ->has('admins.data', 15)
                ->where('admins.links', function ($links) {
                    $linksArray = is_array($links) ? $links : $links->toArray();
                    foreach ($linksArray as $link) {
                        if (($link['label'] ?? null) === '2') {
                            return ! empty($link['url'])
                                && str_contains($link['url'], 'search=operator-test')
                                && str_contains($link['url'], 'page=2');
                        }
                    }

                    return false;
                })
            );
    }
}

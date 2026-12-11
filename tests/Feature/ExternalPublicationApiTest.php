<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ExternalAuthorAlias;
use App\Models\ExternalPublication;
use App\Models\User;
use App\Services\ExternalPublications\AlAzharPeduliScraperService;
use App\Services\ExternalPublications\ExternalAuthorMatcherService;
use App\Services\ExternalPublications\ExternalPublicationSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExternalPublicationApiTest extends TestCase
{
    use RefreshDatabase;

    private Admin $authorizedAdmin;

    private Admin $unauthorizedAdmin;

    private User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'admin']);
        Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);
        Permission::firstOrCreate(['name' => 'akses-laporan', 'guard_name' => 'admin']);

        $this->authorizedAdmin = Admin::factory()->create([
            'name' => 'Super Administrator',
            'username' => 'superadmin',
            'email' => 'superadmin@example.com',
        ]);
        $this->authorizedAdmin->assignRole('superadmin');
        $this->authorizedAdmin->givePermissionTo('akses-laporan');

        $this->unauthorizedAdmin = Admin::factory()->create([
            'name' => 'Operator Biasa',
            'username' => 'op_biasa',
            'email' => 'op_biasa@example.com',
        ]);
        $this->unauthorizedAdmin->assignRole('Operator');

        $this->regularUser = User::factory()->create([
            'name' => 'Pemohon Reguler',
            'username' => 'pemohon',
            'email' => 'pemohon@example.com',
        ]);
    }

    private function buildSampleHtml(string $channel, int $activePage, int $lastPage, array $articles): string
    {
        $cards = '';
        foreach ($articles as $a) {
            $tagHtml = '';
            foreach ($a['tags'] ?? [] as $t) {
                $tagHtml .= '<a href="https://alazharpeduli.or.id/publikasi/artikel-berita/tags/' . urlencode($t) . '">' . htmlspecialchars($t) . '</a>';
            }

            $cards .= <<<HTML
<article class="az-post az-post--row">
    <a class="az-post__media" href="{$a['url']}">
        <img src="{$a['thumbnail']}" alt="{$a['title']}" loading="lazy">
        <span class="az-tag az-tag--soft">{$a['category']}</span>
    </a>
    <div class="az-post__body">
        <a class="az-post__title" href="{$a['url']}">{$a['title']}</a>
        <div class="az-meta">
            <span><svg width="13" height="13"></svg>{$a['author']}</span>
            <span><svg width="13" height="13"></svg>{$a['date']}</span>
        </div>
        <p class="az-body az-clamp-3">{$a['excerpt']}</p>
        <div class="az-tags">{$tagHtml}</div>
    </div>
</article>
HTML;
        }

        $nextPage = min($activePage + 1, $lastPage);

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><title>Publikasi</title></head>
<body>
    {$cards}
    <div class="az-pager">
        <ul class="pagination">
            <li class="page-item active"><a class="page-link" href="https://alazharpeduli.or.id/publikasi/artikel-berita/category/{$channel}?page_publikasi={$activePage}">{$activePage}</a></li>
            <li class="page-item"><a class="page-link" href="https://alazharpeduli.or.id/publikasi/artikel-berita/category/{$channel}?page_publikasi={$nextPage}">&gt;</a></li>
            <li class="page-item"><a class="page-link" href="https://alazharpeduli.or.id/publikasi/artikel-berita/category/{$channel}?page_publikasi={$lastPage}">&gt;&gt;</a></li>
        </ul>
    </div>
</body>
</html>
HTML;
    }

    public function test_scraper_parses_berita_and_artikel_html_and_detects_clamped_pages(): void
    {
        $html = $this->buildSampleHtml('berita', 1, 175, [
            [
                'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/audit-dana-zis-2026',
                'thumbnail' => 'https://cdn.example.com/img1.jpg',
                'category' => 'Berita',
                'title' => 'Perkuat Transparansi — Audit Dana ZIS',
                'author' => 'Risdawati',
                'date' => '11/12/2026',
                'excerpt' => 'Rangkaian audit laporan keuangan KAP Mucharam &amp;amp; Rekan di Jawa Tengah.',
                'tags' => ['LAZ Al Azhar', 'Audit keuangan'],
            ],
            [
                'url' => '/publikasi/artikel/p/rijalul-fajr-pemuda-masjid',
                'thumbnail' => '/uploads/img2.jpg',
                'category' => 'Artikel',
                'title' => 'Rijalul Fajr untuk Pemuda',
                'author' => 'Ahmad Fauzi',
                'date' => '09/12/2026',
                'excerpt' => 'Gerakan anak muda ramaikan subuh.',
                'tags' => ['Pemuda', 'Masjid', 'Pemuda'],
            ],
        ]);

        $scraper = new AlAzharPeduliScraperService('https://alazharpeduli.or.id');
        $parsed = $scraper->parseListingHtml($html, 'berita', 1);

        $this->assertSame('berita', $parsed['channel']);
        $this->assertSame(1, $parsed['current_page']);
        $this->assertSame(175, $parsed['last_page']);
        $this->assertFalse($parsed['clamped']);
        $this->assertCount(2, $parsed['items']);

        $first = $parsed['items'][0];
        $this->assertSame('berita/audit-dana-zis-2026', $first['external_key']);
        $this->assertSame('audit-dana-zis-2026', $first['slug']);
        $this->assertSame('Berita', $first['category']);
        $this->assertSame('Perkuat Transparansi — Audit Dana ZIS', $first['title']);
        $this->assertSame('Risdawati', $first['author_name']);
        $this->assertSame('2026-12-11', $first['published_at']);
        $this->assertSame('Rangkaian audit laporan keuangan KAP Mucharam & Rekan di Jawa Tengah.', $first['excerpt']);
        $this->assertSame(['LAZ Al Azhar', 'Audit keuangan'], $first['tags']);

        $second = $parsed['items'][1];
        $this->assertSame('https://alazharpeduli.or.id/publikasi/artikel/p/rijalul-fajr-pemuda-masjid', $second['url']);
        $this->assertSame('https://alazharpeduli.or.id/uploads/img2.jpg', $second['thumbnail_url']);
        $this->assertSame('artikel/rijalul-fajr-pemuda-masjid', $second['external_key']);
        $this->assertSame(['Pemuda', 'Masjid'], $second['tags']);

        // Clamped page detection when server returns page 175 for ?page_publikasi=999
        $clampedHtml = $this->buildSampleHtml('berita', 175, 175, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/lama',
            'thumbnail' => 'https://cdn.example.com/old.jpg',
            'category' => 'Berita',
            'title' => 'Berita Lama',
            'author' => 'Siti Adidah',
            'date' => '30/03/2022',
            'excerpt' => 'Arsip',
            'tags' => [],
        ]]);
        $clampedParsed = $scraper->parseListingHtml($clampedHtml, 'berita', 999);
        $this->assertTrue($clampedParsed['clamped']);
        $this->assertSame(175, $clampedParsed['current_page']);
    }

    public function test_author_matcher_prioritizes_alias_handles_ambiguity_and_rematches(): void
    {
        $risda = Admin::factory()->create(['name' => 'Risdawati', 'username' => 'risdawati_humas']);
        $fauzi = Admin::factory()->create(['name' => 'Ahmad Fauzi M', 'username' => 'fauzi_writer']);

        // Ambiguous admins sharing exact same name "Budi Santoso"
        Admin::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi1']);
        $budi2 = Admin::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi2']);

        $pubAutoName = ExternalPublication::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'external_key' => 'berita/1',
            'slug' => '1',
            'category' => 'Berita',
            'title' => 'Berita 1',
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/1',
            'author_name' => '  risdawati ',
            'normalized_author_name' => 'risdawati',
            'published_at' => '2026-12-10',
        ]);

        $pubUsername = ExternalPublication::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'external_key' => 'artikel/2',
            'slug' => '2',
            'category' => 'Artikel',
            'title' => 'Artikel 2',
            'url' => 'https://alazharpeduli.or.id/publikasi/artikel/p/2',
            'author_name' => 'FAUZI_WRITER',
            'normalized_author_name' => 'fauzi_writer',
            'published_at' => '2026-12-09',
        ]);

        $pubAmbiguous = ExternalPublication::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'external_key' => 'berita/3',
            'slug' => '3',
            'category' => 'Berita',
            'title' => 'Berita 3',
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/3',
            'author_name' => 'Budi Santoso',
            'normalized_author_name' => 'budi santoso',
            'published_at' => '2026-12-08',
        ]);

        $matcher = app(ExternalAuthorMatcherService::class);
        $updated = $matcher->rematchAll();
        $this->assertSame(2, $updated);

        $pubAutoName->refresh();
        $pubUsername->refresh();
        $pubAmbiguous->refresh();

        $this->assertSame($risda->id, $pubAutoName->matched_admin_id);
        $this->assertSame(ExternalPublication::MATCH_AUTO_NAME, $pubAutoName->match_source);

        $this->assertSame($fauzi->id, $pubUsername->matched_admin_id);
        $this->assertSame(ExternalPublication::MATCH_AUTO_USERNAME, $pubUsername->match_source);

        // Ambiguous name must remain unmatched until explicit alias exists
        $this->assertNull($pubAmbiguous->matched_admin_id);
        $this->assertNull($pubAmbiguous->match_source);

        // Creating alias resolves ambiguity and overrides auto-match
        ExternalAuthorAlias::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'author_name' => 'Budi Santoso',
            'normalized_author_name' => 'budi santoso',
            'admin_id' => $budi2->id,
        ]);

        $this->assertSame(1, $matcher->rematchAuthor(ExternalPublication::SOURCE_ALAZHARPEDULI, 'budi santoso'));
        $pubAmbiguous->refresh();
        $this->assertSame($budi2->id, $pubAmbiguous->matched_admin_id);
        $this->assertSame(ExternalPublication::MATCH_ALIAS, $pubAmbiguous->match_source);
    }

    public function test_sync_service_fetches_multi_channel_stops_incrementally_and_respects_since(): void
    {
        $risda = Admin::factory()->create(['name' => 'Risdawati', 'username' => 'risdawati']);

        $beritaP1 = $this->buildSampleHtml('berita', 1, 2, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/berita-baru',
            'thumbnail' => 'https://cdn.example.com/b1.jpg',
            'category' => 'Berita',
            'title' => 'Berita Baru Desember',
            'author' => 'Risdawati',
            'date' => '11/12/2026',
            'excerpt' => 'Berita terbaru.',
            'tags' => ['Zakat'],
        ]]);

        $beritaP2 = $this->buildSampleHtml('berita', 2, 2, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/berita-lama',
            'thumbnail' => 'https://cdn.example.com/b2.jpg',
            'category' => 'Berita',
            'title' => 'Berita Lama November',
            'author' => 'Penulis Tamu',
            'date' => '15/11/2026',
            'excerpt' => 'Berita lama.',
            'tags' => ['Infak'],
        ]]);

        $artikelP1 = $this->buildSampleHtml('artikel', 1, 1, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/artikel/p/artikel-baru',
            'thumbnail' => 'https://cdn.example.com/a1.jpg',
            'category' => 'Artikel',
            'title' => 'Artikel Hikmah',
            'author' => 'Risdawati',
            'date' => '10/12/2026',
            'excerpt' => 'Artikel inspirasi.',
            'tags' => ['Artikel'],
        ]]);

        Http::fake(function ($request) use ($beritaP1, $beritaP2, $artikelP1) {
            $url = $request->url();
            if (str_contains($url, '/category/berita') && str_contains($url, 'page_publikasi=1')) {
                return Http::response($beritaP1, 200);
            }
            if (str_contains($url, '/category/berita') && str_contains($url, 'page_publikasi=2')) {
                return Http::response($beritaP2, 200);
            }
            if (str_contains($url, '/category/artikel') && str_contains($url, 'page_publikasi=1')) {
                return Http::response($artikelP1, 200);
            }

            return Http::response('', 404);
        });

        $sync = app(ExternalPublicationSyncService::class);
        $firstRun = $sync->sync(['max_pages' => 5]);

        $this->assertSame(3, $firstRun['pages_scanned']);
        $this->assertSame(3, $firstRun['fetched']);
        $this->assertSame(3, $firstRun['created']);
        $this->assertSame(0, $firstRun['updated']);
        $this->assertSame(2, $firstRun['matched']);
        $this->assertSame(1, $firstRun['unmatched']);

        $this->assertDatabaseHas('external_publications', [
            'external_key' => 'berita/berita-baru',
            'matched_admin_id' => $risda->id,
            'match_source' => ExternalPublication::MATCH_AUTO_NAME,
        ]);

        // Incremental second run: stops on berita page 1 (already known), does NOT hit berita page 2 again
        Http::fake(function ($request) use ($beritaP1, $artikelP1) {
            $url = $request->url();
            if (str_contains($url, '/category/berita') && str_contains($url, 'page_publikasi=1')) {
                return Http::response($beritaP1, 200);
            }
            if (str_contains($url, '/category/berita') && str_contains($url, 'page_publikasi=2')) {
                $this->fail('Incremental sync should stop before fetching berita page 2.');
            }
            if (str_contains($url, '/category/artikel') && str_contains($url, 'page_publikasi=1')) {
                return Http::response($artikelP1, 200);
            }

            return Http::response('', 404);
        });

        $secondRun = $sync->sync(['max_pages' => 5]);
        $this->assertSame(2, $secondRun['pages_scanned']);
        $this->assertSame(0, $secondRun['created']);
        $this->assertSame(2, $secondRun['updated']);
    }

    public function test_admin_web_and_sanctum_endpoints_enforce_permissions_and_serve_kpi_and_aliases(): void
    {
        $risda = Admin::factory()->create(['name' => 'Risdawati', 'username' => 'risdawati']);
        $ali = Admin::factory()->create(['name' => 'Ali', 'username' => 'ali_humas']);

        ExternalPublication::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'external_key' => 'berita/b1',
            'slug' => 'b1',
            'category' => 'Berita',
            'title' => 'Berita Risda',
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/b1',
            'author_name' => 'Risdawati',
            'normalized_author_name' => 'risdawati',
            'matched_admin_id' => $risda->id,
            'match_source' => ExternalPublication::MATCH_AUTO_NAME,
            'published_at' => '2026-12-11',
            'synced_at' => now(),
        ]);

        ExternalPublication::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'external_key' => 'artikel/a1',
            'slug' => 'a1',
            'category' => 'Artikel',
            'title' => 'Artikel Ali Pena',
            'url' => 'https://alazharpeduli.or.id/publikasi/artikel/p/a1',
            'author_name' => 'Ali Al-Azhar',
            'normalized_author_name' => 'ali al-azhar',
            'matched_admin_id' => null,
            'match_source' => null,
            'published_at' => '2026-12-05',
            'synced_at' => now(),
        ]);

        // Unauthorized operator (no akses-laporan) and regular web user are rejected
        $this->actingAs($this->unauthorizedAdmin, 'admin')
            ->getJson(route('admin.api.external-publications.kpi'))
            ->assertForbidden();

        Sanctum::actingAs($this->regularUser);
        $this->getJson('/api/external-publications/kpi')->assertForbidden();

        // Authorized admin gets KPI summary
        $this->actingAs($this->authorizedAdmin, 'admin')
            ->getJson(route('admin.api.external-publications.kpi', ['year' => '2026']))
            ->assertOk()
            ->assertJsonPath('summary.total_publications', 2)
            ->assertJsonPath('summary.total_berita', 1)
            ->assertJsonPath('summary.total_artikel', 1)
            ->assertJsonPath('summary.matched_publications', 1)
            ->assertJsonPath('summary.unmatched_publications', 1)
            ->assertJsonPath('by_admin.0.admin_id', $risda->id)
            ->assertJsonPath('by_admin.0.total', 1)
            ->assertJsonPath('unmatched_authors.0.author_name', 'Ali Al-Azhar')
            ->assertJsonPath('monthly_trend.0.month', '2026-12');

        // Store alias via API -> automatically rematches stored publication for Ali Al-Azhar
        $aliasResp = $this->actingAs($this->authorizedAdmin, 'admin')
            ->postJson(route('admin.api.external-publications.aliases.store'), [
                'author_name' => 'Ali Al-Azhar',
                'admin_id' => $ali->id,
            ]);

        $aliasResp->assertCreated()
            ->assertJsonPath('rematched_count', 1)
            ->assertJsonPath('alias.admin_id', $ali->id);

        $aliasId = (int) $aliasResp->json('alias.id');

        // Sanctum API as authorized admin now reflects both matched authors in KPI
        Sanctum::actingAs($this->authorizedAdmin);
        $this->getJson('/api/external-publications/kpi?year=2026')
            ->assertOk()
            ->assertJsonPath('summary.matched_publications', 2)
            ->assertJsonPath('summary.unmatched_publications', 0)
            ->assertJsonCount(2, 'by_admin');

        $this->getJson('/api/external-publications?admin_id=' . $ali->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.external_key', 'artikel/a1');

        // Delete alias -> unmatched again after rematch
        $this->actingAs($this->authorizedAdmin, 'admin')
            ->deleteJson(route('admin.api.external-publications.aliases.destroy', $aliasId))
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('rematched_count', 1);

        $this->assertDatabaseHas('external_publications', [
            'external_key' => 'artikel/a1',
            'matched_admin_id' => null,
            'match_source' => null,
        ]);
    }

    public function test_live_and_sync_endpoints_and_artisan_command_work(): void
    {
        Admin::factory()->create(['name' => 'Risdawati', 'username' => 'risdawati']);

        $beritaP1 = $this->buildSampleHtml('berita', 1, 1, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/live-1',
            'thumbnail' => 'https://cdn.example.com/live1.jpg',
            'category' => 'Berita',
            'title' => 'Publikasi Live',
            'author' => 'Risdawati',
            'date' => '11/12/2026',
            'excerpt' => 'Ringkasan live.',
            'tags' => ['Live'],
        ]]);

        Http::fake([
            'https://alazharpeduli.or.id/publikasi/artikel-berita/category/berita*' => Http::response($beritaP1, 200),
            'https://alazharpeduli.or.id/publikasi/artikel-berita/category/artikel*' => Http::response($this->buildSampleHtml('artikel', 1, 1, []), 200),
        ]);

        $this->actingAs($this->authorizedAdmin, 'admin')
            ->getJson(route('admin.api.external-publications.live', ['channel' => 'berita', 'page' => 1]))
            ->assertOk()
            ->assertJsonPath('channel', 'berita')
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.author_name', 'Risdawati');

        $this->actingAs($this->authorizedAdmin, 'admin')
            ->postJson(route('admin.api.external-publications.sync'), [
                'channels' => ['berita'],
                'max_pages' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.matched', 1);

        $this->artisan('publications:sync-external', ['--rematch' => true])
            ->assertExitCode(0);

        $this->artisan('publications:sync-external', ['--since' => 'invalid-date'])
            ->assertExitCode(1);
    }

    public function test_multi_platform_manual_items_source_all_and_rematch_protection(): void
    {
        $op = Admin::factory()->create(['name' => 'Konten Kreator', 'username' => 'kreator']);

        // Create manual Instagram Reels attributed directly to admin
        $manualResp = $this->actingAs($this->authorizedAdmin, 'admin')
            ->postJson(route('admin.api.external-publications.items.store'), [
                'source' => 'Instagram',
                'category' => 'Reels',
                'title' => 'Reels Laporan Ramadhan',
                'published_at' => '2026-12-10',
                'admin_id' => $op->id,
                'url' => 'https://instagram.com/reel/xyz',
            ]);

        $manualResp->assertCreated()
            ->assertJsonPath('item.source', 'instagram')
            ->assertJsonPath('item.source_label', 'Instagram')
            ->assertJsonPath('item.is_manual', true)
            ->assertJsonPath('item.matched_admin_id', $op->id);

        $manualId = (int) $manualResp->json('item.id');

        // Auto-synced scraped item (alazharpeduli)
        $synced = ExternalPublication::create([
            'source' => ExternalPublication::SOURCE_ALAZHARPEDULI,
            'external_key' => 'berita/scraped-1',
            'slug' => 'scraped-1',
            'category' => 'Berita',
            'title' => 'Berita Scraped',
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/scraped-1',
            'author_name' => 'Konten Kreator',
            'normalized_author_name' => 'konten kreator',
            'matched_admin_id' => $op->id,
            'match_source' => ExternalPublication::MATCH_AUTO_NAME,
            'published_at' => '2026-12-11',
            'synced_at' => now(),
        ]);

        // source=all returns both platforms
        $this->actingAs($this->authorizedAdmin, 'admin')
            ->getJson(route('admin.api.external-publications.index', ['source' => 'all', 'admin_id' => $op->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // rematchAll must NOT overwrite match_source=manual on Instagram even if author_name differs
        $manualModel = ExternalPublication::findOrFail($manualId);
        $manualModel->update(['author_name' => 'Nama Panggung', 'normalized_author_name' => 'nama panggung']);
        app(ExternalAuthorMatcherService::class)->rematchAll('instagram');
        $manualModel->refresh();
        $this->assertSame($op->id, $manualModel->matched_admin_id);
        $this->assertSame(ExternalPublication::MATCH_MANUAL, $manualModel->match_source);

        // destroyItem allows deleting manual items, rejects auto-synced items
        $this->actingAs($this->authorizedAdmin, 'admin')
            ->deleteJson(route('admin.api.external-publications.items.destroy', $synced->id))
            ->assertStatus(422);

        $this->actingAs($this->authorizedAdmin, 'admin')
            ->deleteJson(route('admin.api.external-publications.items.destroy', $manualId))
            ->assertOk()
            ->assertJsonPath('deleted', true);
    }

    public function test_sync_supports_start_page_chunking_with_has_more_progress(): void
    {
        Admin::factory()->create(['name' => 'Risdawati', 'username' => 'risdawati']);

        $page2 = $this->buildSampleHtml('berita', 2, 5, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/chunk-p2',
            'thumbnail' => 'https://cdn.example.com/p2.jpg',
            'category' => 'Berita',
            'title' => 'Chunk Halaman 2',
            'author' => 'Risdawati',
            'date' => '10/12/2026',
            'excerpt' => 'Ringkasan',
            'tags' => [],
        ]]);

        $page3 = $this->buildSampleHtml('berita', 3, 5, [[
            'url' => 'https://alazharpeduli.or.id/publikasi/berita/p/chunk-p3',
            'thumbnail' => 'https://cdn.example.com/p3.jpg',
            'category' => 'Berita',
            'title' => 'Chunk Halaman 3',
            'author' => 'Risdawati',
            'date' => '09/12/2026',
            'excerpt' => 'Ringkasan',
            'tags' => [],
        ]]);

        Http::fake([
            'https://alazharpeduli.or.id/publikasi/artikel-berita/category/berita?page_publikasi=2' => Http::response($page2, 200),
            'https://alazharpeduli.or.id/publikasi/artikel-berita/category/berita?page_publikasi=3' => Http::response($page3, 200),
        ]);

        $resp = $this->actingAs($this->authorizedAdmin, 'admin')
            ->postJson(route('admin.api.external-publications.sync'), [
                'channels' => ['berita'],
                'start_page' => 2,
                'max_pages' => 2,
                'full' => true,
            ]);

        $resp->assertOk()
            ->assertJsonPath('data.fetched', 2)
            ->assertJsonPath('data.has_more', true)
            ->assertJsonPath('data.channel_progress.berita.start_page', 2)
            ->assertJsonPath('data.channel_progress.berita.end_page', 3)
            ->assertJsonPath('data.channel_progress.berita.last_page', 5)
            ->assertJsonPath('data.channel_progress.berita.next_page', 4);
    }

    public function test_null_or_zero_max_pages_syncs_all_available_pages(): void
    {
        Admin::factory()->create(['name' => 'Risdawati', 'username' => 'risdawati']);

        Http::fake(function ($request) {
            $url = $request->url();
            $page = 1;
            if (preg_match('/page_publikasi=(\d+)/', $url, $m)) {
                $page = (int) $m[1];
            }

            if (str_contains($url, '/category/berita') && $page >= 1 && $page <= 6) {
                return Http::response($this->buildSampleHtml('berita', $page, 6, [[
                    'url' => "https://alazharpeduli.or.id/publikasi/berita/p/all-p{$page}",
                    'thumbnail' => 'https://cdn.example.com/a.jpg',
                    'category' => 'Berita',
                    'title' => "Berita Page {$page}",
                    'author' => 'Risdawati',
                    'date' => '01/12/2026',
                    'excerpt' => 'Konten',
                    'tags' => [],
                ]]), 200);
            }

            return Http::response($this->buildSampleHtml('artikel', 1, 1, []), 200);
        });

        $this->artisan('publications:sync-external', [
            '--channel' => 'berita',
            '--max-pages' => '0',
            '--full' => true,
        ])->assertExitCode(0);

        $this->assertSame(6, ExternalPublication::where('source', ExternalPublication::SOURCE_ALAZHARPEDULI)->count());
    }
}

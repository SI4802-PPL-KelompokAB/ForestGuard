<?php

namespace Tests\Browser;

use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DuskTestCase;

class Pbi18OfflineStorageTest extends DuskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
        $this->seed([
            RoleSeeder::class,
            CaseStatusSeeder::class,
            IncidentTypeSeeder::class,
            RiskLevelSeeder::class,
            ForestAreaSeeder::class,
        ]);
    }

    #[TestDox('TC-PBI18-01: Ranger records patrol start, checkpoint, observation, and finish offline with reload persistence')]
    public function test_ranger_can_execute_patrol_and_record_field_data_offline_across_reload(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $cp1 = Checkpoint::factory()->for($area)->create(['name' => 'Pos Offline 1', 'code' => 'CP-OFF-01']);
        $cp2 = Checkpoint::factory()->for($area)->create(['name' => 'Pos Offline 2', 'code' => 'CP-OFF-02']);

        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create();
        $patrol->patrolCheckpoints()->create(['client_uuid' => (string) Str::uuid(), 'checkpoint_id' => $cp1->id, 'sequence' => 1]);
        $patrol->patrolCheckpoints()->create(['client_uuid' => (string) Str::uuid(), 'checkpoint_id' => $cp2->id, 'sequence' => 2]);

        $this->browse(function (Browser $browser) use ($ranger, $patrol): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);

                $browser->visitRoute('ranger.patrols.show', $patrol)
                    ->waitFor('[data-connectivity-badge]')
                    ->assertSeeIn('[data-connectivity-badge]', 'Online');

                $this->waitForOfflineBootstrapAndSw($browser, [
                    '/ranger',
                    '/ranger/patroli',
                    "/ranger/patroli/{$patrol->id}",
                    '/ranger/laporan/buat',
                ]);

                // Put browser genuinely offline using Chrome DevTools Protocol
                $this->setNetworkOffline($browser, true);

                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "offline"')
                    ->assertSeeIn('[data-connectivity-badge]', 'Offline');

                // Reload cached patrol page while offline
                $browser->refresh()
                    ->waitFor('[data-patrol-execution]')
                    ->waitUntil('Boolean(window.ForestGuardOffline)')
                    ->assertSeeIn('[data-patrol-status-badge]', 'Ditugaskan');

                // 1. Start patrol offline
                $browser->scrollIntoView('[data-patrol-mutation] button')
                    ->press('Mulai patroli')
                    ->waitFor('[data-finish-open]')
                    ->assertSeeIn('[data-patrol-status-badge]', 'Berlangsung')
                    ->assertSee('Tersimpan di perangkat (tertunda)');

                // 2. Record 1 checkpoint offline (stub GPS)
                $this->stubGeolocation($browser, -6.9012345, 107.6512345);
                $browser->scrollIntoView('[data-checkpoint-form] button')
                    ->click('[data-checkpoint-form] button')
                    ->waitForText('Kunjungan checkpoint tersimpan di perangkat (tertunda).')
                    ->assertSeeIn('[data-checkpoint-progress]', '1/2 dikunjungi');

                // 3. Observation validation offline (< 5 chars rejected) + valid save
                $browser->scrollIntoView('[data-observation-details] summary')
                    ->click('[data-observation-details] summary')
                    ->select('category', 'Temuan satwa')
                    ->type('description', 'abc')
                    ->type('latitude', '-6.9012345')
                    ->type('longitude', '107.6512345')
                    ->scrollIntoView('[data-observation-submit]')
                    ->click('[data-observation-submit]')
                    ->waitForText('Catatan observasi minimal 5 karakter setelah trim.');

                $browser->type('description', 'Temuan jejak satwa di jalur barat')
                    ->scrollIntoView('[data-observation-submit]')
                    ->click('[data-observation-submit]')
                    ->waitForText('Observasi lapangan tersimpan di perangkat (tertunda).')
                    ->assertSeeIn('[data-observations-list]', 'Temuan jejak satwa di jalur barat');

                // 4. Reload while STILL OFFLINE -> state hydrated cleanly from IndexedDB
                $browser->refresh()
                    ->waitFor('[data-finish-open]')
                    ->assertSeeIn('[data-patrol-status-badge]', 'Berlangsung')
                    ->assertSeeIn('[data-checkpoint-progress]', '1/2 dikunjungi')
                    ->assertSeeIn('[data-observations-list]', 'Temuan jejak satwa di jalur barat');

                // 4b. Buffer a GPS route track point while patrol is active offline
                $browser->script("return await window.ForestGuardOffline.bufferTrackPointOffline({ patrolId: {$patrol->id}, latitude: -6.9020000, longitude: 107.6520000 });");

                // 5. Finish patrol offline even though 1 checkpoint remains unvisited
                $browser->scrollIntoView('[data-finish-open]')
                    ->press('Akhiri patroli')
                    ->waitFor('dialog[open]')
                    ->assertSeeIn('dialog', 'Masih ada 1 checkpoint belum dikunjungi.')
                    ->press('Ya, akhiri patroli')
                    ->waitUntilMissing('[data-finish-open]')
                    ->assertSeeIn('[data-patrol-status-badge]', 'Selesai')
                    ->assertSee('Belum dikunjungi');

                // 6. Inspect IndexedDB sync_queue entries
                $queue = $browser->script('return await window.ForestGuardOffline.getSyncQueue();')[0];
                $types = array_column($queue, 'entity_type');
                $this->assertContains('patrol_start', $types);
                $this->assertContains('patrol_checkpoint', $types);
                $this->assertContains('patrol_track', $types);
                $this->assertContains('observation', $types);
                $this->assertContains('patrol_finish', $types);

                foreach ($queue as $item) {
                    $this->assertSame('pending', $item['status']);
                    $this->assertSame(0, $item['attempts']);
                    $this->assertMatchesRegularExpression(
                        '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
                        $item['client_uuid']
                    );
                }

                // Server database remains untouched while offline
                $this->assertSame('Ditugaskan', $patrol->fresh()->status->value);
                $this->assertDatabaseCount('observations', 0);
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    #[TestDox('TC-PBI18-02: Only one patrol may be Berlangsung per Ranger while offline')]
    public function test_ranger_cannot_start_second_patrol_offline_while_first_is_active(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrolA = Patrol::factory()->for($ranger, 'ranger')->for($area)->create();
        $patrolB = Patrol::factory()->for($ranger, 'ranger')->for($area)->create();

        $this->browse(function (Browser $browser) use ($ranger, $patrolA, $patrolB): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);

                $browser->visitRoute('ranger.patrols.show', $patrolA)
                    ->waitFor('[data-connectivity-badge]');

                $this->waitForOfflineBootstrapAndSw($browser, [
                    "/ranger/patroli/{$patrolA->id}",
                    "/ranger/patroli/{$patrolB->id}",
                ]);

                $this->setNetworkOffline($browser, true);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "offline"');

                $browser->scrollIntoView('[data-patrol-mutation] button')
                    ->press('Mulai patroli')
                    ->waitFor('[data-finish-open]');

                $browser->visitRoute('ranger.patrols.show', $patrolB)
                    ->waitFor('[data-patrol-mutation] button')
                    ->scrollIntoView('[data-patrol-mutation] button')
                    ->press('Mulai patroli')
                    ->waitForText('Selesaikan patroli yang sedang berlangsung')
                    ->assertSeeIn('[data-patrol-status-badge]', 'Ditugaskan');
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    #[TestDox('TC-PBI18-03: Ranger creates incident report with compressed photo offline and sees pending summary on home')]
    public function test_ranger_can_submit_incident_report_offline_and_view_home_summary(): void
    {
        $ranger = User::factory()->ranger()->create();
        $type = IncidentType::firstOrFail();
        $area = ForestArea::firstOrFail();
        $testImagePath = base_path('tests/Browser/fixtures/test-photo.jpg');

        $this->browse(function (Browser $browser) use ($ranger, $type, $area, $testImagePath): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);

                $browser->visitRoute('ranger.incidents.create')
                    ->waitFor('#incidentForm');

                $this->waitForOfflineBootstrapAndSw($browser, [
                    '/ranger',
                    '/ranger/laporan/buat',
                ]);

                $this->setNetworkOffline($browser, true);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "offline"');

                $browser->refresh()
                    ->waitFor('#incidentForm');

                // Offline business validation (< 15 chars rejected)
                $browser->radio('incident_type_id', (string) $type->id)
                    ->select('forest_area_id', (string) $area->id)
                    ->type('description', 'Terlalu pendek')
                    ->attach('photo', $testImagePath)
                    ->script("document.querySelector('input[name=latitude]').value='-6.9000';document.querySelector('input[name=longitude]').value='107.6500';");

                $browser->scrollIntoView('#btnSubmit')
                    ->press('Kirim Laporan')
                    ->waitForText('Uraian kejadian minimal harus 15 karakter.');

                // Valid offline incident report
                $browser->type('description', 'Ditemukan pembalakan liar di sektor selatan kawasan konservasi.')
                    ->attach('photo', $testImagePath)
                    ->script("document.querySelector('input[name=latitude]').value='-6.9000';document.querySelector('input[name=longitude]').value='107.6500';");

                $browser->scrollIntoView('#btnSubmit')
                    ->press('Kirim Laporan')
                    ->waitForText('Tersimpan di perangkat (tertunda)')
                    ->assertPresent('[data-offline-incident-uuid]');

                $incidents = $browser->script('return await window.ForestGuardOffline.getAllFromStore("incidents");')[0];
                $evidences = $browser->script('return await window.ForestGuardOffline.getAllFromStore("evidences");')[0];
                $this->assertCount(1, $incidents);
                $this->assertCount(1, $evidences);
                $this->assertSame('pending', $incidents[0]['sync_status']);
                $this->assertGreaterThan(0, $evidences[0]['file_size']);
                $this->assertLessThanOrEqual(5 * 1024 * 1024, $evidences[0]['file_size']);
                $this->assertNotEmpty($incidents[0]['occurred_at']);
                $this->assertNotEmpty($incidents[0]['reported_at']);

                // Verify Ranger Home summary reflects IndexedDB pending count offline
                $browser->visitRoute('ranger.home')
                    ->waitFor('[data-ranger-offline-summary]')
                    ->waitUntil('document.querySelector("[data-offline-pending-count]")?.textContent === "1"')
                    ->assertSeeIn('[data-offline-pending-count]', '1')
                    ->assertSee('Laporan Insiden');
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    #[TestDox('TC-PBI18-04: Logout warns on pending data, clears caches, and isolates IndexedDB per user')]
    public function test_logout_warns_and_preserves_pending_data_isolated_from_other_rangers(): void
    {
        $ranger1 = User::factory()->ranger()->create();
        $ranger2 = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrol1 = Patrol::factory()->for($ranger1, 'ranger')->for($area)->create();

        $this->browse(function (Browser $browser) use ($ranger1, $ranger2, $patrol1): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger1)->resize(1280, 900);

                $browser->visitRoute('ranger.patrols.show', $patrol1)
                    ->waitFor('[data-connectivity-badge]');

                $this->waitForOfflineBootstrapAndSw($browser, [
                    '/ranger',
                    "/ranger/patroli/{$patrol1->id}",
                ]);

                $this->setNetworkOffline($browser, true);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "offline"');

                $browser->scrollIntoView('[data-patrol-mutation] button')
                    ->press('Mulai patroli')
                    ->waitFor('[data-finish-open]');

                // Hold sync lock briefly so PBI-19 auto-sync does not clear the pending item before logout guard is tested
                $browser->script(<<<'JS'
const lockName = `fg-sync-u${window.ForestGuardOffline.userId}`;
if (navigator.locks && typeof navigator.locks.request === 'function') {
    window.__fgReleaseTestLock = null;
    navigator.locks.request(lockName, () => new Promise((resolve) => {
        window.__fgReleaseTestLock = resolve;
    }));
}
JS);

                // Back online -> attempt logout -> confirmation warning appears
                $this->setNetworkOffline($browser, false);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "online"')
                    ->press('Keluar')
                    ->waitFor('#crud-confirmation.flex')
                    ->assertSee('Masih ada 1 data tertunda')
                    ->click('[data-confirm-continue]')
                    ->waitForRoute('login');

                // Login as Ranger 2 -> must see 0 pending and isolated DB
                $browser->visitRoute('login')
                    ->type('email', $ranger2->email)
                    ->type('password', 'Password123!')
                    ->press('Masuk')
                    ->waitForRoute('ranger.home')
                    ->waitFor('[data-ranger-offline-summary]')
                    ->assertSeeIn('[data-offline-pending-count]', '0');

                $dbName2 = $browser->script('return window.ForestGuardOffline.getDatabaseName();')[0];
                $queue2 = $browser->script('return await window.ForestGuardOffline.getSyncQueue();')[0];
                $this->assertSame("forestguard_ranger_u{$ranger2->id}", $dbName2);
                $this->assertCount(0, $queue2);
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    private function setNetworkOffline(Browser $browser, bool $offline): void
    {
        $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
            'cmd' => 'Network.enable',
            'params' => (object) [],
        ]);

        $browser->driver->executeCustomCommand('/session/:sessionId/goog/cdp/execute', 'POST', [
            'cmd' => 'Network.emulateNetworkConditions',
            'params' => [
                'offline' => $offline,
                'latency' => 0,
                'downloadThroughput' => $offline ? 0 : -1,
                'uploadThroughput' => $offline ? 0 : -1,
            ],
        ]);
    }

    private function stubGeolocation(Browser $browser, float $latitude, float $longitude): void
    {
        $browser->script("
            navigator.geolocation.getCurrentPosition = (success) => success({
                coords: { latitude: {$latitude}, longitude: {$longitude}, accuracy: 5 },
                timestamp: Date.now(),
            });
        ");
    }

    private function resetBrowserOfflineState(Browser $browser): void
    {
        $this->setNetworkOffline($browser, false);
        $browser->logout();
        $browser->driver->manage()->deleteAllCookies();
        $browser->visit('/offline')->script(<<<'JS'
return (async () => {
    if ('serviceWorker' in navigator) {
        const regs = await navigator.serviceWorker.getRegistrations();
        await Promise.all(regs.map(r => r.unregister()));
    }
    if ('caches' in window) {
        const keys = await caches.keys();
        await Promise.all(keys.map(k => caches.delete(k)));
    }
    if (indexedDB && typeof indexedDB.databases === 'function') {
        const dbs = await indexedDB.databases();
        await Promise.all(dbs.filter(d => d.name && d.name.startsWith('forestguard_')).map(d => new Promise(res => {
            const req = indexedDB.deleteDatabase(d.name);
            req.onsuccess = req.onerror = req.onblocked = () => res();
        })));
    }
})();
JS);
    }

    private function waitForOfflineBootstrapAndSw(Browser $browser, array $expectedPages): void
    {
        $browser->waitUntil('Boolean(window.ForestGuardOffline)');
        $pagesJson = json_encode($expectedPages, JSON_THROW_ON_ERROR);
        $browser->script(<<<JS
window.__fgSwAndCacheReady = false;
(async () => {
    await window.ForestGuardOffline.refreshBootstrap();
    if ('serviceWorker' in navigator) {
        const reg = await navigator.serviceWorker.ready;
        const worker = reg.active || navigator.serviceWorker.controller;
        if (worker) {
            const channel = new MessageChannel();
            await new Promise(resolve => {
                channel.port1.onmessage = () => resolve();
                worker.postMessage({
                    type: 'SET_ACTIVE_USER',
                    userId: window.ForestGuardOffline.userId,
                    precachePages: {$pagesJson},
                }, [channel.port2]);
                setTimeout(resolve, 4000);
            });
        }
    }
    window.__fgSwAndCacheReady = true;
})();
JS);
        $browser->waitUntil('window.__fgSwAndCacheReady === true && (!("serviceWorker" in navigator) || Boolean(navigator.serviceWorker.controller))');
    }
}

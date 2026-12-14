<?php

namespace Tests\Browser;

use App\Enums\PatrolStatus;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Observation;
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

class Pbi19SyncTest extends DuskTestCase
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

    #[TestDox('TC-PBI19-01: Offline patrol, checkpoint, observation, track, and incident report sync cleanly on reconnect')]
    public function test_offline_workflow_syncs_to_server_and_releases_photo_blob(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $type = IncidentType::firstOrFail();
        $cp1 = Checkpoint::factory()->for($area)->create(['name' => 'Pos Sync 1', 'code' => 'CP-SYNC-01']);

        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);
        $planned = $patrol->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $cp1->id,
            'sequence' => 1,
        ]);

        $testImagePath = base_path('tests/Browser/fixtures/test-photo.jpg');

        $this->browse(function (Browser $browser) use ($admin, $ranger, $patrol, $planned, $area, $type, $testImagePath): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);

                $browser->visitRoute('ranger.patrols.show', $patrol)
                    ->waitFor('[data-connectivity-badge]');

                $this->waitForOfflineBootstrapAndSw($browser, [
                    '/ranger',
                    "/ranger/patroli/{$patrol->id}",
                    '/ranger/laporan/buat',
                ]);

                // Go offline via CDP
                $this->setNetworkOffline($browser, true);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "offline"');

                // Start patrol -> record checkpoint -> record observation -> buffer track -> finish patrol
                $browser->scrollIntoView('[data-patrol-mutation] button')
                    ->press('Mulai patroli')
                    ->waitFor('[data-finish-open]');

                $this->stubGeolocation($browser, -6.9012345, 107.6512345);
                $browser->scrollIntoView('[data-checkpoint-form] button')
                    ->click('[data-checkpoint-form] button')
                    ->waitForText('Kunjungan checkpoint tersimpan di perangkat (tertunda).');

                $browser->scrollIntoView('[data-observation-details] summary')
                    ->click('[data-observation-details] summary')
                    ->select('category', 'Temuan satwa')
                    ->type('description', 'Jejak satwa liar ditemukan di jalur timur')
                    ->type('latitude', '-6.9012345')
                    ->type('longitude', '107.6512345')
                    ->scrollIntoView('[data-observation-submit]')
                    ->click('[data-observation-submit]')
                    ->waitForText('Observasi lapangan tersimpan di perangkat (tertunda).');

                $browser->script("return await window.ForestGuardOffline.bufferTrackPointOffline({ patrolId: {$patrol->id}, latitude: -6.9020000, longitude: 107.6520000 });");

                $browser->scrollIntoView('[data-finish-open]')
                    ->press('Akhiri patroli')
                    ->waitFor('dialog[open]')
                    ->press('Ya, akhiri patroli')
                    ->waitUntilMissing('[data-finish-open]');

                // Submit offline incident report with photo
                $browser->visitRoute('ranger.incidents.create')
                    ->waitFor('#incidentForm')
                    ->radio('incident_type_id', (string) $type->id)
                    ->select('forest_area_id', (string) $area->id)
                    ->type('description', 'Laporan pembalakan liar yang dibuat saat kondisi offline.')
                    ->attach('photo', $testImagePath)
                    ->script("document.querySelector('input[name=latitude]').value='-6.9000';document.querySelector('input[name=longitude]').value='107.6500';");

                $browser->scrollIntoView('#btnSubmit')
                    ->press('Kirim Laporan')
                    ->waitForText('Tersimpan di perangkat (tertunda)');

                // While offline, server remains untouched
                $this->assertSame(PatrolStatus::Assigned, $patrol->fresh()->status);
                $this->assertDatabaseCount('observations', 0);
                $this->assertDatabaseCount('incidents', 0);

                // Reconnect and wait for auto-sync (or trigger sync if idle) to finish all pending records
                $this->setNetworkOffline($browser, false);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "online"');
                $browser->script('window.ForestGuardSync.syncNow().catch(() => null);');
                $browser->waitUntil('window.ForestGuardOffline && document.querySelector("[data-offline-pending-count]")?.textContent !== "..."', 15);
                $browser->waitUsing(20, 250, function () use ($browser): bool {
                    $counts = $browser->script('return await window.ForestGuardSync.getCounts();')[0];

                    return is_array($counts) && ($counts['pending'] ?? 1) === 0;
                });

                $queue = $browser->script('return await window.ForestGuardOffline.getSyncQueue();')[0];
                $evidences = $browser->script('return await window.ForestGuardOffline.getAllFromStore("evidences");')[0];

                $this->assertNotEmpty($queue);
                foreach ($queue as $item) {
                    $this->assertSame('synced', $item['status'], "Item {$item['entity_type']} failed: ".($item['error_message'] ?? ''));
                    $this->assertNotNull($item['synced_at']);
                    $this->assertNotNull($item['server_id']);
                }

                // Released photo Blob after sync while retaining metadata
                $this->assertCount(1, $evidences);
                $this->assertTrue((bool) ($evidences[0]['blob_released'] ?? false));
                $this->assertNull($evidences[0]['blob']);

                // Verify server database
                $this->assertSame(PatrolStatus::Completed, $patrol->fresh()->status);
                $this->assertNotNull($planned->fresh()->visited_at);
                $this->assertDatabaseCount('observations', 1);
                $this->assertDatabaseCount('incidents', 1);
                $incident = Incident::firstOrFail();
                $this->assertStringStartsWith('INC-', $incident->code);
                $this->assertDatabaseHas('evidences', ['incident_id' => $incident->id]);
                $this->assertDatabaseHas('notifications', ['user_id' => $admin->id]);
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    #[TestDox('TC-PBI19-02: Resending identical client_uuid produces duplicate status with zero duplicate server rows')]
    public function test_duplicate_sync_does_not_create_duplicate_rows(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::InProgress]);

        $this->browse(function (Browser $browser) use ($ranger, $patrol): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);
                $browser->visitRoute('ranger.patrols.show', $patrol)
                    ->waitFor('[data-connectivity-badge]');

                $this->waitForOfflineBootstrapAndSw($browser, ["/ranger/patroli/{$patrol->id}"]);

                // Create local observation record & sync once
                $obs = $browser->script("return await window.ForestGuardOffline.recordObservationOffline({
                    patrolId: {$patrol->id},
                    category: 'Temuan satwa',
                    description: 'Observasi unik uji idempotensi',
                    latitude: -6.901,
                    longitude: 107.651,
                    locationRecordedAt: new Date().toISOString(),
                });")[0];

                $uuid = $obs['record']['client_uuid'];
                $first = $browser->script('return await window.ForestGuardSync.syncNow();')[0];
                $this->assertSame(1, $first['synced']);

                // Force retry same UUID and sync again
                $browser->script("return await window.ForestGuardSync.retryRecord('{$uuid}');");
                $second = $browser->script('return await window.ForestGuardSync.syncNow();')[0];
                $this->assertSame(1, $second['duplicate']);
                $this->assertSame(1, Observation::where('client_uuid', $uuid)->count());
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    #[TestDox('TC-PBI19-03: Failed record can be fixed, retried, and preserves attempt history')]
    public function test_failed_record_retry_preserves_history_and_succeeds_after_fix(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::InProgress]);

        $this->browse(function (Browser $browser) use ($ranger, $patrol): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);
                $browser->visitRoute('ranger.home')->waitFor('[data-connectivity-badge]');
                $this->waitForOfflineBootstrapAndSw($browser, ['/ranger']);

                // Insert an invalid observation directly into sync_queue (description < 5 chars)
                $uuid = $browser->script(<<<JS
return await (async () => {
    const uuid = window.ForestGuardOffline.generateUuid();
    const db = await window.ForestGuardOffline.openDatabase();
    await new Promise((resolve, reject) => {
        const tx = db.transaction(['sync_queue'], 'readwrite');
        tx.objectStore('sync_queue').put({
            user_id: window.ForestGuardOffline.userId,
            entity_type: 'observation',
            client_uuid: uuid,
            entity_uuid: uuid,
            server_id: null,
            payload: {
                patrol_id: {$patrol->id},
                category: 'Kondisi hutan',
                description: 'abc',
                latitude: -6.901,
                longitude: 107.651,
                location_recorded_at: new Date().toISOString(),
            },
            status: 'pending',
            attempts: 0,
            attempt_history: [],
            created_at: new Date().toISOString(),
            last_attempt_at: null,
            synced_at: null,
            error_message: null,
        });
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
    db.close();
    return uuid;
})();
JS)[0];

                $failSummary = $browser->script('return await window.ForestGuardSync.syncNow();')[0];
                $this->assertSame(1, $failSummary['failed']);

                $failedRecord = $browser->script("return (await window.ForestGuardSync.listRecords({ status: 'failed' }))[0];")[0];
                $this->assertSame($uuid, $failedRecord['client_uuid']);
                $this->assertSame(1, $failedRecord['attempts']);
                $this->assertNotEmpty($failedRecord['error_message']);

                // Fix payload & retry
                $browser->script(<<<JS
return await (async () => {
    const db = await window.ForestGuardOffline.openDatabase();
    await new Promise((resolve, reject) => {
        const tx = db.transaction(['sync_queue'], 'readwrite');
        const store = tx.objectStore('sync_queue');
        const req = store.get('{$uuid}');
        req.onsuccess = () => {
            const rec = req.result;
            rec.payload.description = 'Deskripsi sudah diperbaiki dan valid';
            store.put(rec);
        };
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
    });
    db.close();
    return await window.ForestGuardSync.retryRecord('{$uuid}');
})();
JS);

                $successSummary = $browser->script('return await window.ForestGuardSync.syncNow();')[0];
                $this->assertSame(1, $successSummary['synced']);

                $syncedRecord = $browser->script("return (await window.ForestGuardSync.listRecords({ status: 'synced' }))[0];")[0];
                $this->assertSame(2, $syncedRecord['attempts']);
                $this->assertCount(2, $syncedRecord['attempt_history']);
                $this->assertDatabaseHas('observations', ['client_uuid' => $uuid]);
            } finally {
                $this->setNetworkOffline($browser, false);
            }
        });
    }

    #[TestDox('TC-PBI19-04: Reloading while online with pending records triggers automatic sync')]
    public function test_reload_online_automatically_syncs_pending_records(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);

        $this->browse(function (Browser $browser) use ($ranger, $patrol): void {
            try {
                $this->resetBrowserOfflineState($browser);
                $browser->loginAs($ranger)->resize(1280, 900);
                $browser->visitRoute('ranger.patrols.show', $patrol)
                    ->waitFor('[data-connectivity-badge]');

                $this->waitForOfflineBootstrapAndSw($browser, ['/ranger', "/ranger/patroli/{$patrol->id}"]);

                $this->setNetworkOffline($browser, true);
                $browser->waitUntil('document.querySelector("[data-connectivity-badge]")?.dataset.state === "offline"')
                    ->scrollIntoView('[data-patrol-mutation] button')
                    ->press('Mulai patroli')
                    ->waitFor('[data-finish-open]');

                // Reconnect and immediately reload /ranger -> auto-sync triggers
                $this->setNetworkOffline($browser, false);
                $browser->visitRoute('ranger.home')
                    ->waitFor('[data-ranger-offline-summary]')
                    ->waitUntil('document.querySelector("[data-offline-synced-count]")?.textContent === "1"', 15)
                    ->assertSeeIn('[data-offline-pending-count]', '0')
                    ->assertSeeIn('[data-offline-synced-count]', '1');

                $this->assertSame(PatrolStatus::InProgress, $patrol->fresh()->status);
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
        $browser->waitUntil('Boolean(window.ForestGuardOffline) && Boolean(window.ForestGuardSync)');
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

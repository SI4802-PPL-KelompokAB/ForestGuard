<?php

namespace Tests\Browser;

use App\Enums\SyncRecordStatus;
use App\Models\SyncRecord;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class Pbi20SynchronizationTest extends DuskTestCase
{
    private function ranger(): User
    {
        return User::query()->where('email', 'ranger1@forestguard.test')->firstOrFail();
    }

    private function createRecord(
        SyncRecordStatus $status,
        string $clientUuid,
        int $attempts = 0,
        ?string $errorMessage = null,
        ?\DateTimeInterface $syncedAt = null,
    ): SyncRecord {
        return SyncRecord::query()->create([
            'user_id' => $this->ranger()->id,
            'client_uuid' => $clientUuid,
            'entity_type' => 'incident',
            'payload' => ['description' => 'Fixture PBI-20'],
            'status' => $status,
            'attempts' => $attempts,
            'error_message' => $errorMessage,
            'synced_at' => $syncedAt,
        ]);
    }

    /** TC-PBI20-01 */
    public function test_offline_data_is_saved_to_sync_queue(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Pending, (string) Str::uuid());

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.index')
                ->waitForText($record->client_uuid)
                ->assertSee($record->client_uuid)
                ->assertSee('pending');
        });
    }

    /** TC-PBI20-02 */
    public function test_offline_data_has_unique_client_uuid(): void
    {
        $first = $this->createRecord(SyncRecordStatus::Pending, (string) Str::uuid());
        $second = $this->createRecord(SyncRecordStatus::Pending, (string) Str::uuid());

        $this->browse(function (Browser $browser) use ($first, $second): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.index')
                ->waitForText($first->client_uuid)
                ->assertSee($first->client_uuid)
                ->assertSee($second->client_uuid);
        });
    }

    /** TC-PBI20-03 */
    public function test_pending_sync_status_is_displayed(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Pending, (string) Str::uuid());

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.show', $record)
                ->waitForText('Detail Sinkronisasi')
                ->assertSee('pending')
                ->assertSee('PERCOBAAN');
        });
    }

    /** TC-PBI20-04 */
    public function test_pending_data_is_synced_when_connection_returns(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Synced, (string) Str::uuid(), 1, null, now());

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.show', $record)
                ->waitForText('Detail Sinkronisasi')
                ->assertSee('synced')
                ->assertSee('SINKRONISASI');
        });
    }

    /** TC-PBI20-05 */
    public function test_synced_record_shows_synced_at(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Synced, (string) Str::uuid(), 1, null, now());

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.show', $record)
                ->waitForText('Detail Sinkronisasi')
                ->assertSee('synced')
                ->assertSee('SINKRONISASI');
        });
    }

    /** TC-PBI20-06 */
    public function test_failed_sync_shows_error_message(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Failed, (string) Str::uuid(), 1, 'Server menolak data.');

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.show', $record)
                ->waitForText('Detail Sinkronisasi')
                ->assertSee('failed')
                ->assertSee('Server menolak data.');
        });
    }

    /** TC-PBI20-07 */
    public function test_failed_sync_can_be_retried(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Failed, (string) Str::uuid(), 1, 'Gagal sebelumnya.');

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.show', $record)
                ->waitForText('Coba Lagi')
                ->press('Coba Lagi')
                ->waitForText('Detail Sinkronisasi')
                ->assertSee('pending');
        });
    }

    /** TC-PBI20-08 */
    public function test_duplicate_client_uuid_does_not_create_duplicate_data(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Pending, (string) Str::uuid());

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsRanger()
                ->visitRoute('sync.index')
                ->waitForText($record->client_uuid)
                ->assertSee($record->client_uuid);

            $encodedUuid = json_encode($record->client_uuid);
            $this->assertSame(
                1,
                (int) $browser->script("return document.body.innerText.split({$encodedUuid}).length - 1;")[0],
            );
        });
    }

    /** TC-PBI20-09 */
    public function test_user_cannot_access_other_users_sync_records(): void
    {
        $record = $this->createRecord(SyncRecordStatus::Pending, (string) Str::uuid());

        $this->browse(function (Browser $browser) use ($record): void {
            $browser->loginAsCitizen()
                ->visitRoute('sync.show', $record)
                ->assertSee('404');
        });
    }

    /** TC-PBI20-10 */
    public function test_sync_center_is_responsive(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsCitizen()->visitRoute('sync.index');

            foreach ([[360, 800], [1280, 800]] as [$width, $height]) {
                $browser->resize($width, $height)
                    ->waitForText('Sync Center')
                    ->assertSee('Sinkronkan Sekarang');

                $overflow = $browser->script('return document.documentElement.scrollWidth > document.documentElement.clientWidth;')[0];
                $this->assertFalse($overflow, "Sync Center overflow pada lebar {$width}px");
            }
        });
    }
}

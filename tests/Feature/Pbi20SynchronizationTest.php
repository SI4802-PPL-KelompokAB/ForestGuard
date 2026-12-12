<?php

namespace Tests\Feature;

use App\Enums\SyncRecordStatus;
use App\Jobs\ProcessSyncRecord;
use App\Models\ForestArea;
use App\Models\IncidentType;
use App\Models\SyncRecord;
use App\Models\User;
use App\Services\SyncRecordProcessor;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pbi20SynchronizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleSeeder::class,
            CaseStatusSeeder::class,
            IncidentTypeSeeder::class,
            ForestAreaSeeder::class,
        ]);
    }

    public function test_user_can_view_only_their_own_sync_queue_and_all_statuses(): void
    {
        $user = User::factory()->citizen()->create();
        $otherUser = User::factory()->ranger()->create();
        $ownPendingUuid = (string) Str::uuid();
        $otherPendingUuid = (string) Str::uuid();

        $this->record($user, SyncRecordStatus::Pending, $ownPendingUuid);
        $this->record($user, SyncRecordStatus::Synced);
        $this->record($user, SyncRecordStatus::Failed);
        $this->record($otherUser, SyncRecordStatus::Pending, $otherPendingUuid);

        $this->actingAs($user)
            ->get(route('sync.index'))
            ->assertOk()
            ->assertSee('Pending')
            ->assertSee('Synced')
            ->assertSee('Failed')
            ->assertSee($ownPendingUuid)
            ->assertDontSee($otherPendingUuid);
    }

    public function test_offline_payload_is_stored_as_pending_and_dispatched(): void
    {
        Queue::fake();
        $user = User::factory()->citizen()->create();

        $response = $this->actingAs($user)->postJson(route('sync.store'), [
            'client_uuid' => (string) Str::uuid(),
            'entity_type' => 'incident',
            'payload' => $this->incidentPayload(),
        ]);

        $response->assertAccepted()->assertJsonPath('record.status', SyncRecordStatus::Pending->value);
        $record = SyncRecord::query()->sole();
        Queue::assertPushed(ProcessSyncRecord::class, fn (ProcessSyncRecord $job): bool => $job->syncRecordId === $record->id);
    }

    public function test_duplicate_client_uuid_does_not_create_a_second_sync_record(): void
    {
        Queue::fake();
        $user = User::factory()->citizen()->create();
        $clientUuid = (string) Str::uuid();
        $payload = [
            'client_uuid' => $clientUuid,
            'entity_type' => 'incident',
            'payload' => $this->incidentPayload(),
        ];

        $this->actingAs($user)->postJson(route('sync.store'), $payload)->assertAccepted();
        $this->actingAs($user)->postJson(route('sync.store'), $payload)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('sync_records', 1);
    }

    public function test_processor_marks_valid_data_as_synced_after_server_persistence(): void
    {
        $user = User::factory()->citizen()->create();
        $record = $this->record($user, SyncRecordStatus::Pending);
        $record->update([
            'entity_type' => 'incident',
            'payload' => $this->incidentPayload(),
        ]);

        $processed = app(SyncRecordProcessor::class)->process($record->fresh());

        $this->assertSame(SyncRecordStatus::Synced, $processed->status);
        $this->assertNotNull($processed->synced_at);
        $this->assertSame(1, $processed->attempts);
        $this->assertDatabaseCount('incidents', 1);
    }

    public function test_processor_marks_invalid_data_as_failed_with_error_message(): void
    {
        $user = User::factory()->citizen()->create();
        $record = $this->record($user, SyncRecordStatus::Pending);
        $record->update(['entity_type' => 'incident', 'payload' => []]);

        $processed = app(SyncRecordProcessor::class)->process($record->fresh());

        $this->assertSame(SyncRecordStatus::Failed, $processed->status);
        $this->assertNotNull($processed->error_message);
        $this->assertSame(1, $processed->attempts);
    }

    public function test_failed_record_can_be_retried_and_attempts_are_incremented(): void
    {
        Queue::fake();
        $user = User::factory()->citizen()->create();
        $record = $this->record($user, SyncRecordStatus::Failed);
        $record->update(['error_message' => 'Gagal sebelumnya', 'attempts' => 1]);

        $this->actingAs($user)
            ->post(route('sync.retry', $record))
            ->assertRedirect();

        $this->assertDatabaseHas('sync_records', [
            'id' => $record->id,
            'status' => SyncRecordStatus::Pending->value,
            'error_message' => null,
            'attempts' => 1,
        ]);
        Queue::assertPushed(ProcessSyncRecord::class);
    }

    public function test_processing_the_same_record_twice_is_idempotent(): void
    {
        $user = User::factory()->citizen()->create();
        $record = $this->record($user, SyncRecordStatus::Pending);
        $record->update(['entity_type' => 'incident', 'payload' => $this->incidentPayload()]);
        $processor = app(SyncRecordProcessor::class);

        $processor->process($record->fresh());
        $processor->process($record->fresh());

        $this->assertDatabaseCount('incidents', 1);
        $this->assertDatabaseHas('sync_records', ['attempts' => 1, 'status' => SyncRecordStatus::Synced->value]);
    }

    public function test_guest_and_other_users_cannot_access_sync_records(): void
    {
        $owner = User::factory()->citizen()->create();
        $other = User::factory()->ranger()->create();
        $record = $this->record($owner, SyncRecordStatus::Pending);

        $this->get(route('sync.index'))->assertRedirect(route('login'));
        $this->actingAs($other)->get(route('sync.show', $record))->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function incidentPayload(): array
    {
        return [
            'incident_type_id' => IncidentType::firstOrFail()->id,
            'forest_area_id' => ForestArea::firstOrFail()->id,
            'description' => 'Laporan insiden yang dibuat ketika perangkat offline.',
            'latitude' => -6.9000,
            'longitude' => 107.6000,
            'occurred_at' => now()->subHour()->toISOString(),
        ];
    }

    private function record(User $user, SyncRecordStatus $status, ?string $clientUuid = null): SyncRecord
    {
        $record = $user->syncRecords()->create([
            'client_uuid' => $clientUuid ?? (string) Str::uuid(),
            'entity_type' => 'incident',
            'payload' => [],
            'status' => $status,
            'attempts' => 0,
        ]);

        return $record;
    }
}

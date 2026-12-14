<?php

namespace Tests\Feature;

use App\Enums\ObservationCategory;
use App\Enums\PatrolStatus;
use App\Enums\SyncRecordStatus;
use App\Jobs\ClusterIncidentsJob;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Observation;
use App\Models\Patrol;
use App\Models\PatrolTrack;
use App\Models\SyncRecord;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pbi19SyncApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleSeeder::class,
            CaseStatusSeeder::class,
            IncidentTypeSeeder::class,
            RiskLevelSeeder::class,
            ForestAreaSeeder::class,
        ]);
    }

    public function test_sync_endpoint_requires_ranger_role(): void
    {
        $citizen = User::factory()->citizen()->create();
        $admin = User::factory()->admin()->create();
        $payload = [
            'entity_type' => 'patrol_start',
            'client_uuid' => (string) Str::uuid(),
            'payload' => ['patrol_id' => 1],
        ];

        $this->postJson(route('ranger.sync.store'), $payload)->assertUnauthorized();
        $this->actingAs($citizen)->postJson(route('ranger.sync.store'), $payload)->assertForbidden();
        $this->actingAs($admin)->postJson(route('ranger.sync.store'), $payload)->assertForbidden();
    }

    public function test_ranger_cannot_sync_into_another_rangers_patrol(): void
    {
        $rangerA = User::factory()->ranger()->create();
        $rangerB = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrolB = Patrol::factory()->for($rangerB, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);

        $response = $this->actingAs($rangerA)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_start',
            'client_uuid' => (string) Str::uuid(),
            'payload' => [
                'patrol_id' => $patrolB->id,
                'user_id' => $rangerB->id, // spoofing attempt must be ignored
                'status' => 'Berlangsung',
            ],
        ]);

        $response->assertForbidden()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('retryable', false);

        $this->assertSame(PatrolStatus::Assigned, $patrolB->fresh()->status);
    }

    public function test_patrol_start_and_finish_are_idempotent_and_enforce_single_active_patrol(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrol1 = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);
        $patrol2 = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);
        $startUuid = (string) Str::uuid();

        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_start',
            'client_uuid' => $startUuid,
            'payload' => [
                'patrol_id' => $patrol1->id,
                'started_at' => '2026-12-10T01:00:00Z',
            ],
        ])->assertOk()->assertJsonPath('status', 'synced')->assertJsonPath('server_id', $patrol1->id);

        // Duplicate retry returns duplicate 200 OK
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_start',
            'client_uuid' => $startUuid,
            'payload' => ['patrol_id' => $patrol1->id],
        ])->assertOk()->assertJsonPath('status', 'duplicate');

        // Starting second patrol rejected with 409
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_start',
            'client_uuid' => (string) Str::uuid(),
            'payload' => ['patrol_id' => $patrol2->id],
        ])->assertConflict()->assertJsonPath('status', 'failed');

        // Finish patrol1
        $finishUuid = (string) Str::uuid();
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_finish',
            'client_uuid' => $finishUuid,
            'payload' => [
                'patrol_id' => $patrol1->id,
                'ended_at' => '2026-12-10T02:00:00Z',
            ],
        ])->assertOk()->assertJsonPath('status', 'synced');

        $this->assertSame(PatrolStatus::Completed, $patrol1->fresh()->status);
        $this->assertDatabaseHas('sync_records', [
            'client_uuid' => $startUuid,
            'user_id' => $ranger->id,
            'status' => SyncRecordStatus::Synced->value,
        ]);
    }

    public function test_child_records_return_parent_missing_when_patrol_not_started_or_missing(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);

        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'observation',
            'client_uuid' => (string) Str::uuid(),
            'payload' => [
                'patrol_id' => $patrol->id,
                'category' => ObservationCategory::WildlifeFinding->value,
                'description' => 'Catatan observasi sebelum patroli dimulai',
                'latitude' => -6.9000,
                'longitude' => 107.6500,
                'location_recorded_at' => now()->subMinute()->toISOString(),
            ],
        ])->assertConflict()
            ->assertJsonPath('status', 'parent_missing')
            ->assertJsonPath('retryable', true);

        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'evidence',
            'client_uuid' => (string) Str::uuid(),
            'payload' => [
                'parent_type' => 'incident',
                'parent_uuid' => (string) Str::uuid(),
            ],
        ])->assertConflict()
            ->assertJsonPath('status', 'parent_missing')
            ->assertJsonPath('retryable', true);

        $this->assertDatabaseCount('observations', 0);
    }

    public function test_full_patrol_checkpoint_observation_track_sync_and_idempotency(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $checkpoint = Checkpoint::factory()->for($area)->create();
        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::InProgress]);
        $planned = $patrol->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $checkpoint->id,
            'sequence' => 1,
        ]);

        // Checkpoint
        $cpUuid = (string) Str::uuid();
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_checkpoint',
            'client_uuid' => $cpUuid,
            'payload' => [
                'patrol_id' => $patrol->id,
                'planned_checkpoint_id' => $planned->id,
                'latitude' => -6.902476,
                'longitude' => 107.618721,
                'visited_at' => '2026-12-10T01:10:00Z',
            ],
        ])->assertOk()->assertJsonPath('status', 'synced');

        // Observation without photo
        $obsUuid = (string) Str::uuid();
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'observation',
            'client_uuid' => $obsUuid,
            'payload' => [
                'patrol_id' => $patrol->id,
                'category' => ObservationCategory::ForestCondition->value,
                'description' => 'Tutupan hutan sangat rapat dan aman',
                'latitude' => -6.902476,
                'longitude' => 107.618721,
                'location_recorded_at' => now()->subMinutes(2)->toISOString(),
            ],
        ])->assertOk()->assertJsonPath('status', 'synced');

        // Resend same observation UUID -> duplicate
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'observation',
            'client_uuid' => $obsUuid,
            'payload' => [
                'patrol_id' => $patrol->id,
                'category' => ObservationCategory::ForestCondition->value,
                'description' => 'Tutupan hutan sangat rapat dan aman',
                'latitude' => -6.902476,
                'longitude' => 107.618721,
                'location_recorded_at' => now()->subMinutes(2)->toISOString(),
            ],
        ])->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, Observation::where('patrol_id', $patrol->id)->count());

        // Track point
        $trackUuid = (string) Str::uuid();
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'patrol_track',
            'client_uuid' => $trackUuid,
            'payload' => [
                'patrol_id' => $patrol->id,
                'latitude' => -6.900400,
                'longitude' => 107.618721,
                'recorded_at' => '2026-12-10T01:15:00Z',
            ],
        ])->assertOk()->assertJsonPath('status', 'synced');

        $this->assertGreaterThan(0, (float) $patrol->fresh()->total_distance_km);
        $this->assertSame(1, PatrolTrack::where('client_uuid', $trackUuid)->count());
    }

    public function test_incident_sync_stores_private_photo_notifies_admin_dispatches_clustering_and_deduplicates(): void
    {
        Storage::fake('local');
        config()->set('filesystems.evidence_disk', 'local');
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $type = IncidentType::firstOrFail();
        $patrol = Patrol::factory()->for($ranger, 'ranger')->for($area)->create(['status' => PatrolStatus::InProgress]);
        $obsUuid = (string) Str::uuid();
        Observation::create([
            'client_uuid' => $obsUuid,
            'patrol_id' => $patrol->id,
            'category' => ObservationCategory::SuspiciousActivity->value,
            'description' => 'Temuan alat pembalakan liar di jalur',
            'latitude' => -6.9000,
            'longitude' => 107.6500,
            'observed_at' => now()->subMinutes(5),
            'location_recorded_at' => now()->subMinutes(5),
        ]);

        $fixturePath = base_path('tests/Browser/fixtures/test-photo.jpg');
        $tempCopy = sys_get_temp_dir().'/pbi19-test-'.Str::random(6).'.jpg';
        copy($fixturePath, $tempCopy);
        $photo = new UploadedFile($tempCopy, 'bukti.jpg', 'image/jpeg', null, true);

        $incidentUuid = (string) Str::uuid();
        $response = $this->actingAs($ranger)->post(route('ranger.sync.store'), [
            'entity_type' => 'incident',
            'client_uuid' => $incidentUuid,
            'payload' => json_encode([
                'incident_type_id' => $type->id,
                'forest_area_id' => $area->id,
                'source_observation_uuid' => $obsUuid,
                'description' => 'Pembalakan liar terdeteksi di sektor selatan hutan lindung.',
                'latitude' => -6.9000,
                'longitude' => 107.6500,
                'occurred_at' => now()->subMinutes(10)->toISOString(),
            ], JSON_THROW_ON_ERROR),
            'photo' => $photo,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('status', 'synced')
            ->assertJsonPath('meta.status', 'Reported');

        $incident = Incident::where('client_uuid', $incidentUuid)->firstOrFail();
        $this->assertSame($patrol->id, $incident->patrol_id);
        $this->assertStringStartsWith('INC-', $incident->code);
        $this->assertDatabaseHas('evidences', ['incident_id' => $incident->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $admin->id]);
        Queue::assertPushed(ClusterIncidentsJob::class, fn (ClusterIncidentsJob $job): bool => $job->incidentIds === [$incident->id]);

        // Retry same UUID without re-uploading photo returns duplicate
        $this->actingAs($ranger)->postJson(route('ranger.sync.store'), [
            'entity_type' => 'incident',
            'client_uuid' => $incidentUuid,
            'payload' => ['description' => 'Duplicate retry'],
        ])->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, Incident::where('client_uuid', $incidentUuid)->count());
        @unlink($tempCopy);
    }

    public function test_invalid_incident_photo_marks_sync_record_failed_without_orphan_data(): void
    {
        Storage::fake('local');
        config()->set('filesystems.evidence_disk', 'local');

        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::firstOrFail();
        $type = IncidentType::firstOrFail();
        $badFile = UploadedFile::fake()->create('bukan-gambar.txt', 10, 'text/plain');
        $incidentUuid = (string) Str::uuid();

        $this->actingAs($ranger)->post(route('ranger.sync.store'), [
            'entity_type' => 'incident',
            'client_uuid' => $incidentUuid,
            'payload' => json_encode([
                'incident_type_id' => $type->id,
                'forest_area_id' => $area->id,
                'description' => 'Deskripsi cukup panjang untuk pengujian gagal foto.',
                'latitude' => -6.9000,
                'longitude' => 107.6500,
                'occurred_at' => now()->subMinutes(5)->toISOString(),
            ], JSON_THROW_ON_ERROR),
            'photo' => $badFile,
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('retryable', false);

        $this->assertDatabaseCount('incidents', 0);
        $this->assertDatabaseCount('evidences', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $ledger = SyncRecord::where('client_uuid', $incidentUuid)->firstOrFail();
        $this->assertSame(SyncRecordStatus::Failed, $ledger->status);
        $this->assertSame(1, $ledger->attempts);
    }
}

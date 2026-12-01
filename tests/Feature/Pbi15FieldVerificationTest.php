<?php

namespace Tests\Feature;

use App\Actions\Evidence\StoreEvidence;
use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\User;
use App\Notifications\FieldInvestigationUpdated;
use App\Notifications\FieldVerificationStarted;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class Pbi15FieldVerificationTest extends TestCase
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

    private function makeIncident(string $statusName, ?User $ranger = null): Incident
    {
        $incident = Incident::factory()->create([
            'case_status_id' => CaseStatus::where('name', $statusName)->value('id'),
            'description' => 'DUSK-PBI15 deskripsi kasus uji.',
        ]);

        if ($ranger) {
            IncidentAssignment::create([
                'incident_id' => $incident->id,
                'ranger_id' => $ranger->id,
                'assigned_by' => User::factory()->admin()->create()->id,
                'assigned_at' => now(),
            ]);
        }

        return $incident;
    }

    public function test_assigned_ranger_sees_only_assigned_cases_and_detail_is_private(): void
    {
        $ranger = User::factory()->ranger()->create();
        $otherRanger = User::factory()->ranger()->create();
        $assigned = $this->makeIncident('Assigned', $ranger);
        $other = $this->makeIncident('Assigned', $otherRanger);

        $this->actingAs($ranger)
            ->get(route('ranger.cases.index'))
            ->assertOk()
            ->assertSee($assigned->code)
            ->assertDontSee($other->code);

        $this->actingAs($ranger)
            ->get(route('ranger.cases.show', $assigned))
            ->assertOk()
            ->assertSee('Warga (identitas dirahasiakan)')
            ->assertDontSee($assigned->reporter->name);

        $this->actingAs($ranger)
            ->get(route('ranger.cases.show', $other))
            ->assertForbidden();
    }

    public function test_start_verification_changes_status_records_history_and_notifies(): void
    {
        $ranger = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncident('Assigned', $ranger);

        $this->actingAs($ranger)
            ->post(route('ranger.cases.start-verification', $incident))
            ->assertRedirect(route('ranger.cases.show', $incident));

        $this->assertSame('Investigation/Response', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseHas('status_histories', [
            'incident_id' => $incident->id,
            'changed_by' => $ranger->id,
            'note' => 'Verifikasi lapangan dimulai.',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => FieldVerificationStarted::class,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $incident->reporter_id,
            'type' => FieldVerificationStarted::class,
        ]);
    }

    public function test_start_verification_rejects_other_ranger_and_non_assigned_status(): void
    {
        $ranger = User::factory()->ranger()->create();
        $other = $this->makeIncident('Assigned');
        $assigned = $this->makeIncident('Monitoring', $ranger);

        $this->actingAs($ranger)
            ->post(route('ranger.cases.start-verification', $other))
            ->assertForbidden();

        $this->actingAs($ranger)
            ->post(route('ranger.cases.start-verification', $assigned))
            ->assertSessionHasErrors('status');

        $this->assertSame('Monitoring', $assigned->fresh()->caseStatus->name);
    }

    public function test_investigation_update_saves_note_and_current_status(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncident('Investigation/Response', $ranger);
        $uuid = (string) Str::uuid();

        $this->actingAs($ranger)
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => $uuid,
                'note' => 'Temuan lapangan dan tindakan awal telah dicatat.',
                'handling_status_id' => $incident->caseStatus->id,
            ])
            ->assertRedirect(route('ranger.cases.show', $incident))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('investigation_updates', [
            'incident_id' => $incident->id,
            'ranger_id' => $ranger->id,
            'client_uuid' => $uuid,
            'note' => 'Temuan lapangan dan tindakan awal telah dicatat.',
        ]);
    }

    public function test_investigation_update_accepts_jpg_and_links_evidence_to_update(): void
    {
        Storage::fake('s3');
        config(['filesystems.evidence_disk' => 's3']);

        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncident('Investigation/Response', $ranger);

        $this->actingAs($ranger)
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'Ada bukti tambahan dari lokasi.',
                'handling_status_id' => $incident->caseStatus->id,
                'photo' => UploadedFile::fake()->image('lapangan.jpg', 300, 200),
            ])
            ->assertRedirect(route('ranger.cases.show', $incident));

        $this->assertDatabaseHas('evidences', [
            'uploaded_by' => $ranger->id,
            'incident_id' => null,
            'observation_id' => null,
        ]);
        $update = $incident->investigationUpdates()->firstOrFail();
        $this->assertSame($update->id, $update->evidences()->value('update_id'));
        $evidencePath = $update->evidences()->value('file_path');
        Storage::disk('s3')->assertExists($evidencePath);
    }

    public function test_investigation_update_rejects_empty_note_invalid_status_and_invalid_file(): void
    {
        Storage::fake('s3');
        config(['filesystems.evidence_disk' => 's3']);

        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncident('Investigation/Response', $ranger);
        $resolved = CaseStatus::where('name', 'Resolved')->firstOrFail();

        $this->actingAs($ranger)
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => '',
                'handling_status_id' => $incident->caseStatus->id,
            ])
            ->assertSessionHasErrors('note');

        $this->actingAs($ranger)
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'Percobaan status tidak sah.',
                'handling_status_id' => $resolved->id,
            ])
            ->assertSessionHasErrors('handling_status_id');

        $this->actingAs($ranger)
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'Percobaan unggah PDF.',
                'handling_status_id' => $incident->caseStatus->id,
                'photo' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('photo');

        $this->assertDatabaseCount('investigation_updates', 0);
        $this->assertSame('Investigation/Response', $incident->fresh()->caseStatus->name);
    }

    public function test_investigation_update_moves_to_next_status_and_records_history(): void
    {
        $ranger = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncident('Investigation/Response', $ranger);
        $monitoring = CaseStatus::where('name', 'Monitoring')->firstOrFail();

        $this->actingAs($ranger)
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'Lokasi telah ditangani dan dialihkan ke pemantauan.',
                'handling_status_id' => $monitoring->id,
            ])
            ->assertRedirect(route('ranger.cases.show', $incident));

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseHas('status_histories', [
            'incident_id' => $incident->id,
            'to_status_id' => $monitoring->id,
            'changed_by' => $ranger->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $admin->id,
            'type' => FieldInvestigationUpdated::class,
        ]);
    }

    public function test_duplicate_client_uuid_does_not_create_duplicate_update(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncident('Investigation/Response', $ranger);
        $uuid = (string) Str::uuid();

        $payload = [
            'client_uuid' => $uuid,
            'note' => 'Pembaruan idempotent.',
            'handling_status_id' => $incident->caseStatus->id,
        ];

        $this->actingAs($ranger)->post(route('ranger.cases.investigation-update', $incident), $payload)->assertRedirect();
        $this->actingAs($ranger)->post(route('ranger.cases.investigation-update', $incident), $payload)->assertRedirect();

        $this->assertDatabaseCount('investigation_updates', 1);
    }

    public function test_admin_citizen_and_guest_cannot_use_ranger_endpoints(): void
    {
        $admin = User::factory()->admin()->create();
        $citizen = User::factory()->citizen()->create();
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncident('Assigned', $ranger);

        $this->actingAs($admin)
            ->post(route('ranger.cases.start-verification', $incident))
            ->assertForbidden();
        $this->actingAs($citizen)
            ->post(route('ranger.cases.start-verification', $incident))
            ->assertForbidden();

        Auth::logout();
        $this->assertGuest();

        $this->post(route('ranger.cases.start-verification', $incident))
            ->assertRedirect(route('login'));
    }

    public function test_tc_15_14_storage_failure_rolls_back_update_and_shows_failure_message(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncident('Investigation/Response', $ranger);
        $storeEvidence = \Mockery::mock(StoreEvidence::class);
        $storeEvidence->shouldReceive('handle')
            ->once()
            ->andThrow(new RuntimeException('Simulated evidence storage failure.'));
        $this->app->instance(StoreEvidence::class, $storeEvidence);

        $this->actingAs($ranger)
            ->from(route('ranger.cases.show', $incident))
            ->post(route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'Catatan ini harus di-rollback.',
                'handling_status_id' => CaseStatus::where('name', 'Monitoring')->value('id'),
                'photo' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertRedirect(route('ranger.cases.show', $incident))
            ->assertSessionHas('error', 'Pembaruan investigasi gagal disimpan. Silakan coba lagi.');

        $this->assertDatabaseCount('investigation_updates', 0);
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertSame('Investigation/Response', $incident->fresh()->caseStatus->name);
    }
}

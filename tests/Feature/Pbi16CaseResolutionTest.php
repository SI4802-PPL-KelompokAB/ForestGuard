<?php

namespace Tests\Feature;

use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-16: Pemantauan dan Penyelesaian Kasus — Feature Tests
 */
class Pbi16CaseResolutionTest extends TestCase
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

    /**
     * Buat incident dengan status tertentu dan ranger yang sudah ditugaskan.
     */
    private function makeIncidentWithStatus(string $statusName, ?User $assignedRanger = null): Incident
    {
        $statusId = CaseStatus::where('name', $statusName)->value('id');

        $incident = Incident::factory()->create([
            'case_status_id' => $statusId,
        ]);

        if ($assignedRanger) {
            IncidentAssignment::create([
                'incident_id' => $incident->id,
                'ranger_id' => $assignedRanger->id,
                'assigned_by' => User::factory()->admin()->create()->id,
                'assigned_at' => now(),
            ]);
        }

        return $incident;
    }

    // ─── Admin: Investigation/Response → Monitoring ───────────────────────────

    public function test_admin_can_move_incident_from_investigation_to_monitoring(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Investigation/Response');

        $response = $this->actingAs($admin)
            ->from(route('admin.incidents.show', $incident))
            ->post(route('admin.incidents.update-status', $incident), [
                'to_status' => 'Monitoring',
            ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHas('status');

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
    }

    public function test_ranger_can_move_incident_from_investigation_to_monitoring(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncidentWithStatus('Investigation/Response', $ranger);

        $response = $this->actingAs($ranger)
            ->from(route('ranger.incidents.show', $incident))
            ->post(route('ranger.cases.update-status', $incident), [
                'to_status' => 'Monitoring',
            ]);

        $response->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
    }

    // ─── Admin: Monitoring → Resolved ─────────────────────────────────────────

    public function test_admin_can_resolve_incident_with_valid_note(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Monitoring');

        $note = 'Kasus telah diselesaikan setelah patroli intensif dilaksanakan.';

        $response = $this->actingAs($admin)
            ->from(route('admin.incidents.show', $incident))
            ->post(route('admin.incidents.update-status', $incident), [
                'to_status' => 'Resolved',
                'resolution_note' => $note,
            ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHas('status');

        $fresh = $incident->fresh();
        $this->assertSame('Resolved', $fresh->caseStatus->name);
        $this->assertSame($note, $fresh->resolution_note);
        $this->assertNotNull($fresh->resolved_at);
    }

    public function test_resolve_fails_validation_when_resolution_note_is_empty(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Monitoring');

        $response = $this->actingAs($admin)
            ->from(route('admin.incidents.show', $incident))
            ->post(route('admin.incidents.update-status', $incident), [
                'to_status' => 'Resolved',
                'resolution_note' => '',
            ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHasErrors('resolution_note');

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
    }

    public function test_resolve_fails_validation_when_resolution_note_is_too_short(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Monitoring');

        $response = $this->actingAs($admin)
            ->from(route('admin.incidents.show', $incident))
            ->post(route('admin.incidents.update-status', $incident), [
                'to_status' => 'Resolved',
                'resolution_note' => 'Singkat',
            ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHasErrors('resolution_note');

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
    }

    // ─── Terminal lock: Resolved tidak bisa diubah ─────────────────────────────

    public function test_resolved_incident_cannot_change_status_anymore(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Resolved');

        $response = $this->actingAs($admin)
            ->from(route('admin.incidents.show', $incident))
            ->post(route('admin.incidents.update-status', $incident), [
                'to_status' => 'Monitoring',
            ]);

        // Karena status terminal, akan diredirect dengan error/exception
        $response->assertRedirect();
        $this->assertSame('Resolved', $incident->fresh()->caseStatus->name);
    }

    // ─── Ranger hanya bisa Investigation/Response → Monitoring ────────────────

    public function test_ranger_cannot_resolve_incident_directly(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncidentWithStatus('Monitoring', $ranger);

        $this->actingAs($ranger)
            ->post(route('ranger.cases.update-status', $incident), [
                'to_status' => 'Resolved',
                'resolution_note' => 'Ranger mencoba resolve langsung.',
            ])
            ->assertForbidden();

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
    }

    // ─── Ranger melihat show view dengan status yang benar ────────────────────

    public function test_ranger_can_view_assigned_case_detail_with_correct_status(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncidentWithStatus('Assigned', $ranger);

        $this->actingAs($ranger)
            ->get(route('ranger.incidents.show', $incident))
            ->assertOk()
            ->assertSee($incident->code)
            ->assertSee('Kasus Ditugaskan Kepada Anda');
    }

    public function test_ranger_can_view_investigation_case_with_monitoring_action(): void
    {
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncidentWithStatus('Investigation/Response', $ranger);

        $this->actingAs($ranger)
            ->get(route('ranger.incidents.show', $incident))
            ->assertOk()
            ->assertSee($incident->code)
            ->assertSee('Tindakan')
            ->assertSee('Status penanganan')
            ->assertSee('Monitoring');
    }

    // ─── Admin melihat panel Monitoring dan Resolved ───────────────────────────

    public function test_admin_sees_resolve_form_on_monitoring_incident(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Monitoring');

        $this->actingAs($admin)
            ->get(route('admin.incidents.show', $incident))
            ->assertOk()
            ->assertSee('Selesaikan dan Tutup Kasus')
            ->assertSee('resolution_note');
    }

    public function test_admin_sees_resolution_note_and_resolved_at_on_resolved_incident(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Resolved');
        $incident->update([
            'resolution_note' => 'Ancaman telah berhasil dipadamkan oleh tim gabungan.',
            'resolved_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.incidents.show', $incident))
            ->assertOk()
            ->assertSee('Ancaman telah berhasil dipadamkan oleh tim gabungan.')
            ->assertSee('Catatan Penyelesaian');
    }
}

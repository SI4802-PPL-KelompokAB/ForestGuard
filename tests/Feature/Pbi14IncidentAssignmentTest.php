<?php

namespace Tests\Feature;

use App\Actions\Incidents\TransitionIncidentStatus;
use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Pbi14IncidentAssignmentTest extends TestCase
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

    private function makeIncidentWithStatus(string $statusName): Incident
    {
        $statusId = CaseStatus::where('name', $statusName)->value('id');

        return Incident::factory()->create([
            'case_status_id' => $statusId,
        ]);
    }

    public function test_admin_sees_only_active_rangers_in_assignment_form_for_verified_incident(): void
    {
        $admin = User::factory()->admin()->create();
        $activeRanger = User::factory()->ranger()->create(['name' => 'Ranger Aktif Satu']);
        $inactiveRanger = User::factory()->ranger()->inactive()->create(['name' => 'Ranger Nonaktif']);
        $citizen = User::factory()->citizen()->create(['name' => 'Warga Biasa']);
        $incident = $this->makeIncidentWithStatus('Verified');

        $response = $this->actingAs($admin)->get(route('admin.incidents.show', $incident));

        $response->assertOk()
            ->assertSee('Penugasan Ranger')
            ->assertSee($activeRanger->name)
            ->assertDontSee($inactiveRanger->name)
            ->assertDontSee($citizen->name);
    }

    public function test_admin_can_assign_multiple_active_rangers_to_verified_incident(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger1 = User::factory()->ranger()->create(['name' => 'Budi Ranger']);
        $ranger2 = User::factory()->ranger()->create(['name' => 'Andi Ranger']);
        $incident = $this->makeIncidentWithStatus('Verified');

        $response = $this->actingAs($admin)->post(route('admin.incidents.assign', $incident), [
            'ranger_ids' => [$ranger1->id, $ranger2->id],
            'note' => 'Segera cek titik koordinat.',
        ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHas('status');

        $incident->refresh()->load('caseStatus');
        $this->assertSame('Assigned', $incident->caseStatus->name);

        $this->assertDatabaseHas('incident_assignments', [
            'incident_id' => $incident->id,
            'ranger_id' => $ranger1->id,
            'assigned_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('incident_assignments', [
            'incident_id' => $incident->id,
            'ranger_id' => $ranger2->id,
            'assigned_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('status_histories', [
            'incident_id' => $incident->id,
            'from_status_id' => CaseStatus::where('name', 'Verified')->value('id'),
            'to_status_id' => CaseStatus::where('name', 'Assigned')->value('id'),
            'changed_by' => $admin->id,
            'note' => 'Segera cek titik koordinat.',
        ]);
    }

    public function test_assignment_fails_validation_when_no_ranger_is_selected(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Verified');

        $response = $this->actingAs($admin)
            ->from(route('admin.incidents.show', $incident))
            ->post(route('admin.incidents.assign', $incident), [
                'ranger_ids' => [],
            ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHasErrors('ranger_ids');

        $this->assertSame('Verified', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseCount('incident_assignments', 0);
    }

    public function test_assignment_rejects_inactive_ranger_or_non_ranger_user(): void
    {
        $admin = User::factory()->admin()->create();
        $inactiveRanger = User::factory()->ranger()->inactive()->create();
        $citizen = User::factory()->citizen()->create();
        $incident = $this->makeIncidentWithStatus('Verified');

        $this->actingAs($admin)
            ->post(route('admin.incidents.assign', $incident), [
                'ranger_ids' => [$inactiveRanger->id],
            ])
            ->assertSessionHasErrors('ranger_ids.0');

        $this->actingAs($admin)
            ->post(route('admin.incidents.assign', $incident), [
                'ranger_ids' => [$citizen->id],
            ])
            ->assertSessionHasErrors('ranger_ids.0');

        $this->assertSame('Verified', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseCount('incident_assignments', 0);
    }

    public function test_assignment_is_rejected_when_incident_status_is_not_verified(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $incident = $this->makeIncidentWithStatus('Reported');

        $response = $this->actingAs($admin)->post(route('admin.incidents.assign', $incident), [
            'ranger_ids' => [$ranger->id],
        ]);

        $response->assertRedirect(route('admin.incidents.show', $incident))
            ->assertSessionHasErrors('to_status');

        $this->assertSame('Reported', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseCount('incident_assignments', 0);
    }

    public function test_non_admin_cannot_assign_rangers(): void
    {
        $ranger = User::factory()->ranger()->create();
        $otherRanger = User::factory()->ranger()->create();
        $citizen = User::factory()->citizen()->create();
        $incident = $this->makeIncidentWithStatus('Verified');

        $this->actingAs($ranger)
            ->post(route('admin.incidents.assign', $incident), ['ranger_ids' => [$otherRanger->id]])
            ->assertForbidden();

        $this->actingAs($citizen)
            ->post(route('admin.incidents.assign', $incident), ['ranger_ids' => [$otherRanger->id]])
            ->assertForbidden();
    }

    public function test_assigned_ranger_sees_case_in_task_list_and_unassigned_ranger_does_not(): void
    {
        $admin = User::factory()->admin()->create();
        $assignedRanger = User::factory()->ranger()->create();
        $unassignedRanger = User::factory()->ranger()->create();
        $incident = $this->makeIncidentWithStatus('Verified');

        $this->actingAs($admin)->post(route('admin.incidents.assign', $incident), [
            'ranger_ids' => [$assignedRanger->id],
        ]);

        $this->actingAs($assignedRanger)
            ->get(route('ranger.cases.index'))
            ->assertOk()
            ->assertSee($incident->code);

        $this->actingAs($assignedRanger)
            ->get(route('ranger.incidents.show', $incident))
            ->assertOk()
            ->assertSee($incident->code);

        $this->actingAs($unassignedRanger)
            ->get(route('ranger.cases.index'))
            ->assertOk()
            ->assertDontSee($incident->code);

        $this->actingAs($unassignedRanger)
            ->get(route('ranger.incidents.show', $incident))
            ->assertNotFound();
    }

    public function test_transition_to_assigned_without_assignments_is_blocked(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->makeIncidentWithStatus('Verified');

        $this->expectException(ValidationException::class);

        app(TransitionIncidentStatus::class)->handle($admin, $incident, 'Assigned');
    }
}

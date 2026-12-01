<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentType;
use App\Models\StatusHistory;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-14: Penugasan Ranger pada Kasus — Laravel Dusk (tanpa DatabaseMigrations agar data Supabase aman)
 */
class Pbi14IncidentAssignmentTest extends DuskTestCase
{
    /** @var array<int, int> */
    private array $createdIncidentIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureSeededDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->createdIncidentIds !== []) {
            StatusHistory::whereIn('incident_id', $this->createdIncidentIds)->delete();
            IncidentAssignment::whereIn('incident_id', $this->createdIncidentIds)->delete();
            Incident::whereIn('id', $this->createdIncidentIds)->delete();
            $this->createdIncidentIds = [];
        }

        parent::tearDown();
    }

    private function makeVerifiedIncident(): Incident
    {
        $verifiedId = CaseStatus::where('name', 'Verified')->value('id');
        $citizen = User::where('email', 'citizen1@forestguard.test')->firstOrFail();
        $incidentType = IncidentType::firstOrFail();
        $forestArea = ForestArea::firstOrFail();

        $incident = Incident::factory()->create([
            'case_status_id' => $verifiedId,
            'reporter_id' => $citizen->id,
            'incident_type_id' => $incidentType->id,
            'forest_area_id' => $forestArea->id,
        ]);

        $this->createdIncidentIds[] = $incident->id;

        return $incident;
    }

    public function test_admin_can_view_assignment_form_on_verified_incident(): void
    {
        $incident = $this->makeVerifiedIncident();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($incident, $ranger): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Penugasan Ranger')
                ->assertSee($ranger->name)
                ->assertSee('Tugaskan Ranger');
        });
    }

    public function test_admin_can_assign_ranger_and_ranger_can_view_assigned_case(): void
    {
        $incident = $this->makeVerifiedIncident();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($incident, $ranger): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Penugasan Ranger')
                ->check('input[name="ranger_ids[]"][value="'.$ranger->id.'"]')
                ->type('note', 'Tindak lanjuti segera di lapangan.')
                ->press('Tugaskan Ranger')
                ->waitForText('Status: Assigned')
                ->assertSee('Ranger Ditugaskan')
                ->assertSee($ranger->name);

            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.index')
                ->waitForText($incident->code)
                ->assertSee($incident->code)
                ->visitRoute('ranger.incidents.show', $incident)
                ->waitForText('Kasus Ditugaskan Kepada Anda')
                ->assertSee($incident->code);
        });
    }

    public function test_admin_cannot_submit_assignment_without_selecting_ranger(): void
    {
        $incident = $this->makeVerifiedIncident();

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Penugasan Ranger')
                ->press('Tugaskan Ranger')
                ->waitForText('Minimal satu Ranger harus dipilih.')
                ->assertSee('Status: Verified');
        });
    }
}

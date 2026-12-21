<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentType;
use App\Models\StatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-14: Penugasan Ranger pada Kasus — Laravel Dusk (tanpa DatabaseMigrations agar data Supabase aman)
 */
class Pbi14IncidentAssignmentTest extends DuskTestCase
{
    // Test incident IDs (seeded by TestIncidentSeeder)
    private const TEST_INCIDENT_VERIFIED_SINGLE = 100;
    private const TEST_INCIDENT_VERIFIED_MULTIPLE = 101;
    private const TEST_INCIDENT_VERIFIED_VALIDATION = 102;
    private const TEST_INCIDENT_REPORTED = 103;
    private const TEST_INCIDENT_ASSIGNED = 104;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetTestIncidents();
    }

    protected function tearDown(): void
    {
        $this->resetTestIncidents();
        parent::tearDown();
    }

    /**
     * Reset test incidents to initial state for reusable testing.
     */
    private function resetTestIncidents(): void
    {
        $statuses = CaseStatus::pluck('id', 'name');

        // Reset incident 100-102 to Verified status
        Incident::whereIn('id', [self::TEST_INCIDENT_VERIFIED_SINGLE, self::TEST_INCIDENT_VERIFIED_MULTIPLE, self::TEST_INCIDENT_VERIFIED_VALIDATION])
            ->update(['case_status_id' => $statuses['Verified']]);

        // Reset incident 103 to Reported status
        Incident::where('id', self::TEST_INCIDENT_REPORTED)
            ->update(['case_status_id' => $statuses['Reported']]);

        // Reset incident 104 to Assigned status (but clean assignments)
        Incident::where('id', self::TEST_INCIDENT_ASSIGNED)
            ->update(['case_status_id' => $statuses['Assigned']]);

        // Clean up assignments and status histories for all test incidents
        $testIncidentIds = [
            self::TEST_INCIDENT_VERIFIED_SINGLE,
            self::TEST_INCIDENT_VERIFIED_MULTIPLE,
            self::TEST_INCIDENT_VERIFIED_VALIDATION,
            self::TEST_INCIDENT_REPORTED,
            self::TEST_INCIDENT_ASSIGNED,
        ];

        StatusHistory::whereIn('incident_id', $testIncidentIds)
            ->where('case_status_id', '!=', DB::raw('(SELECT case_status_id FROM incidents WHERE incidents.id = status_histories.incident_id)'))
            ->delete();

        IncidentAssignment::whereIn('incident_id', $testIncidentIds)->delete();
    }

    /**
     * Get test incident by ID.
     */
    private function getTestIncident(int $id): Incident
    {
        return Incident::findOrFail($id);
    }

    private function scrollAndCheckRanger(Browser $browser, User $ranger): void
    {
        $selector = 'input[name="ranger_ids[]"][value="'.$ranger->id.'"]';
        $browser->script("document.querySelector('{$selector}')?.scrollIntoView({ behavior: 'instant', block: 'center' });");
        $browser->pause(200)->check($selector);
    }

    public function test_tc14_01_admin_can_view_form_and_assign_single_ranger_to_verified_incident(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_VERIFIED_SINGLE);
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($incident, $ranger): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Penugasan Ranger')
                ->assertSee($ranger->name)
                ->assertSee('Tugaskan Ranger');

            $this->scrollAndCheckRanger($browser, $ranger);

            $browser->type('note', 'Tindak lanjuti segera di lapangan.')
                ->press('Tugaskan Ranger')
                ->waitForText('Status: Assigned')
                ->assertSee('Ranger Ditugaskan')
                ->assertSee($ranger->name);
        });
    }

    public function test_tc14_02_admin_can_view_form_and_assign_multiple_rangers_to_verified_incident(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_VERIFIED_MULTIPLE);
        $ranger1 = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $ranger2 = User::where('email', 'ranger2@forestguard.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($incident, $ranger1, $ranger2): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Penugasan Ranger')
                ->assertSee($ranger1->name)
                ->assertSee($ranger2->name)
                ->assertSee('Tugaskan Ranger');

            $this->scrollAndCheckRanger($browser, $ranger1);
            $this->scrollAndCheckRanger($browser, $ranger2);

            $browser->type('note', 'Tim gabungan dua Ranger.')
                ->press('Tugaskan Ranger')
                ->waitForText('Status: Assigned')
                ->assertSee('Ranger Ditugaskan')
                ->assertSee($ranger1->name)
                ->assertSee($ranger2->name);
        });
    }

    public function test_tc14_03_admin_cannot_submit_assignment_without_selecting_ranger(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_VERIFIED_VALIDATION);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Penugasan Ranger')
                ->press('Tugaskan Ranger')
                ->waitForText('Minimal satu Ranger harus dipilih.')
                ->assertSee('Status: Verified');
        });
    }

    public function test_tc14_04_assignment_form_is_hidden_on_non_verified_incident(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_REPORTED);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText($incident->code)
                ->assertSee('Status: Reported')
                ->assertDontSee('Penugasan Ranger')
                ->assertDontSee('Tugaskan Ranger');
        });
    }

    public function test_tc14_05_assigned_ranger_can_view_assigned_case_in_task_list(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_ASSIGNED);
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();

        IncidentAssignment::create([
            'incident_id' => $incident->id,
            'ranger_id' => $ranger->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.index')
                ->waitForText($incident->code)
                ->assertSee($incident->code)
                ->visitRoute('ranger.incidents.show', $incident)
                ->waitForText('Kasus Ditugaskan Kepada Anda')
                ->assertSee($incident->code);
        });
    }
}

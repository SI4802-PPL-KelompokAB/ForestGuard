<?php

namespace Tests\Browser;

use App\Models\AppNotification;
use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentType;
use App\Models\InvestigationUpdate;
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\FieldInvestigationUpdated;
use App\Notifications\FieldVerificationStarted;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-16: Pemantauan dan Penyelesaian Kasus — Dusk Browser Tests
 * (tanpa DatabaseMigrations agar data Supabase aman)
 */
class Pbi16CaseResolutionTest extends DuskTestCase
{
    // Test incident IDs (seeded by TestIncidentSeeder)
    private const TEST_INCIDENT_INVESTIGATION = 110;
    private const TEST_INCIDENT_MONITORING_FOR_RESOLUTION = 111;
    private const TEST_INCIDENT_MONITORING_VALIDATION = 112;
    private const TEST_INCIDENT_ASSIGNED_FOR_INVESTIGATION = 113;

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

        // Reset incident 110 to Investigation/Response status
        Incident::where('id', self::TEST_INCIDENT_INVESTIGATION)
            ->update(['case_status_id' => $statuses['Investigation/Response']]);

        // Reset incident 111-112 to Monitoring status
        Incident::whereIn('id', [self::TEST_INCIDENT_MONITORING_FOR_RESOLUTION, self::TEST_INCIDENT_MONITORING_VALIDATION])
            ->update(['case_status_id' => $statuses['Monitoring']]);

        // Reset incident 113 to Assigned status
        Incident::where('id', self::TEST_INCIDENT_ASSIGNED_FOR_INVESTIGATION)
            ->update(['case_status_id' => $statuses['Assigned']]);

        // Clean up status histories, investigation updates, assignments, and notifications
        $testIncidentIds = [
            self::TEST_INCIDENT_INVESTIGATION,
            self::TEST_INCIDENT_MONITORING_FOR_RESOLUTION,
            self::TEST_INCIDENT_MONITORING_VALIDATION,
            self::TEST_INCIDENT_ASSIGNED_FOR_INVESTIGATION,
        ];

        StatusHistory::whereIn('incident_id', $testIncidentIds)
            ->where('case_status_id', '!=', DB::raw('(SELECT case_status_id FROM incidents WHERE incidents.id = status_histories.incident_id)'))
            ->delete();

        InvestigationUpdate::whereIn('incident_id', $testIncidentIds)->delete();
        IncidentAssignment::whereIn('incident_id', $testIncidentIds)->delete();

        $notificationIds = AppNotification::query()
            ->whereIn('type', [
                FieldInvestigationUpdated::class,
                FieldVerificationStarted::class,
            ])
            ->get()
            ->filter(fn (AppNotification $notification): bool => in_array(
                (int) ($notification->data['incident_id'] ?? 0),
                $testIncidentIds,
                true,
            ))
            ->modelKeys();
        AppNotification::query()->whereKey($notificationIds)->delete();
    }

    /**
     * Get test incident by ID.
     */
    private function getTestIncident(int $id): Incident
    {
        return Incident::findOrFail($id);
    }

    /**
     * Tambahkan penugasan ranger ke incident yang sudah ada.
     */
    private function assignRangerToIncident(Incident $incident, User $ranger, User $admin): void
    {
        IncidentAssignment::firstOrCreate(
            ['incident_id' => $incident->id, 'ranger_id' => $ranger->id],
            ['assigned_by' => $admin->id, 'assigned_at' => now()]
        );
    }

    public function test_tc16_01_admin_can_move_to_monitoring_and_resolve_case_as_readonly(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_INVESTIGATION);
        $note = 'Ancaman telah dipadamkan setelah operasi penanganan selesai.';

        $this->browse(function (Browser $browser) use ($incident, $note): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Tahap Investigasi Lapangan Selesai?')
                ->press('Pindahkan ke Monitoring')
                ->waitForText('Status: Monitoring')
                ->waitForText('Tutup & Selesaikan Kasus (Resolved)')
                ->type('resolution_note', $note)
                ->press('Selesaikan dan Tutup Kasus')
                ->waitForText('Status: Resolved')
                ->assertSee('Resolved')
                ->assertSee($note)
                ->assertSee('Ditutup pada:')
                ->assertDontSee('Pindahkan ke Monitoring')
                ->assertDontSee('Selesaikan dan Tutup Kasus');
        });
    }

    public function test_tc16_02_admin_cannot_resolve_case_with_short_resolution_note(): void
    {
        $incident = $this->getTestIncident(self::TEST_INCIDENT_MONITORING_VALIDATION);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Tutup & Selesaikan Kasus (Resolved)')
                ->type('resolution_note', 'Singkat')
                ->press('Selesaikan dan Tutup Kasus')
                ->waitForText('Catatan penyelesaian minimal harus 10 karakter.')
                ->assertSee('Status: Monitoring');
        });
    }

    public function test_tc16_03_ranger_can_move_assigned_case_to_investigation(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $incident = $this->getTestIncident(self::TEST_INCIDENT_ASSIGNED_FOR_INVESTIGATION);
        $this->assignRangerToIncident($incident, $ranger, $admin);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.incidents.show', $incident)
                ->waitForText('Mulai verifikasi lapangan')
                ->press('Mulai verifikasi lapangan')
                ->waitForText('Verifikasi lapangan dimulai.')
                ->assertSee('Investigation/Response');
        });
    }

    public function test_tc16_04_ranger_can_move_investigation_case_to_monitoring(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $incident = $this->getTestIncident(self::TEST_INCIDENT_INVESTIGATION);
        $this->assignRangerToIncident($incident, $ranger, $admin);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.incidents.show', $incident)
                ->waitFor('#handling_status_id')
                ->type('note', 'DUSK-PBI16 Pembaruan menuju Monitoring.')
                ->select('handling_status_id', (string) CaseStatus::where('name', 'Monitoring')->value('id'))
                ->press('Kirim pembaruan')
                ->waitForText('Pembaruan hasil investigasi berhasil dikirim.')
                ->assertSee('Monitoring');
        });
    }

    /** TC-PBI16-05: Ranger cannot resolve incident directly (only admin) */
    public function test_tc16_05_ranger_cannot_resolve_incident_directly(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $incident = $this->getTestIncident(self::TEST_INCIDENT_MONITORING_FOR_RESOLUTION);
        
        // Ensure incident is in Monitoring status
        $statuses = CaseStatus::pluck('id', 'name');
        $incident->update(['case_status_id' => $statuses['Monitoring']]);
        
        $this->assignRangerToIncident($incident, $ranger, $admin);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.incidents.show', $incident)
                ->waitForText('Status: Monitoring')
                // Verify ranger DOES NOT see "Selesaikan dan Tutup Kasus" button
                ->assertDontSee('Selesaikan dan Tutup Kasus')
                ->assertDontSee('Tutup & Selesaikan Kasus (Resolved)');
        });
    }

    /** TC-PBI16-06: Resolved incident is read-only (terminal state) */
    public function test_tc16_06_resolved_incident_is_readonly_and_terminal(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $statuses = CaseStatus::pluck('id', 'name');
        $incident = $this->getTestIncident(self::TEST_INCIDENT_MONITORING_FOR_RESOLUTION);
        
        // Manually resolve the incident
        $incident->update([
            'case_status_id' => $statuses['Resolved'],
            'resolution_note' => 'Kasus telah diselesaikan dengan baik.',
            'resolved_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Status: Resolved')
                // Verify resolved status displayed
                ->assertSee('Resolved')
                ->assertSee('Kasus telah diselesaikan dengan baik.')
                ->assertSee('Ditutup pada:')
                // Verify NO action buttons (read-only)
                ->assertDontSee('Pindahkan ke Monitoring')
                ->assertDontSee('Selesaikan dan Tutup Kasus')
                ->assertDontSee('Tugaskan Ranger')
                ->assertDontSee('Mulai verifikasi lapangan');
        });
    }
}

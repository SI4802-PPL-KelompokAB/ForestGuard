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
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-16: Pemantauan dan Penyelesaian Kasus — Dusk Browser Tests
 * (tanpa DatabaseMigrations agar data Supabase aman)
 */
class Pbi16CaseResolutionTest extends DuskTestCase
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
            InvestigationUpdate::whereIn('incident_id', $this->createdIncidentIds)->delete();
            IncidentAssignment::whereIn('incident_id', $this->createdIncidentIds)->delete();

            $notificationIds = AppNotification::query()
                ->whereIn('type', [
                    FieldInvestigationUpdated::class,
                    FieldVerificationStarted::class,
                ])
                ->get()
                ->filter(fn (AppNotification $notification): bool => in_array(
                    (int) ($notification->data['incident_id'] ?? 0),
                    $this->createdIncidentIds,
                    true,
                ))
                ->modelKeys();
            AppNotification::query()->whereKey($notificationIds)->delete();

            Incident::whereIn('id', $this->createdIncidentIds)->delete();
            $this->createdIncidentIds = [];
        }

        parent::tearDown();
    }

    /**
     * Buat incident dengan status tertentu menggunakan data Supabase yang ada.
     */
    private function makeIncidentWithStatus(string $statusName): Incident
    {
        $statusId = CaseStatus::where('name', $statusName)->value('id');
        $citizen = User::where('email', 'citizen1@forestguard.test')->firstOrFail();
        $incidentType = IncidentType::firstOrFail();
        $forestArea = ForestArea::firstOrFail();

        $incident = Incident::factory()->create([
            'case_status_id' => $statusId,
            'reporter_id' => $citizen->id,
            'incident_type_id' => $incidentType->id,
            'forest_area_id' => $forestArea->id,
        ]);

        $this->createdIncidentIds[] = $incident->id;

        return $incident;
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

    public function test_admin_can_move_investigation_case_to_monitoring(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Tahap Investigasi Lapangan Selesai?')
                ->press('Pindahkan ke Monitoring')
                ->waitForText('Status: Monitoring')
                ->assertSee('Monitoring');
        });
    }

    public function test_admin_can_resolve_monitoring_case_with_valid_note(): void
    {
        $incident = $this->makeIncidentWithStatus('Monitoring');
        $note = 'Ancaman telah dipadamkan setelah operasi penanganan selesai.';

        $this->browse(function (Browser $browser) use ($incident, $note): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText('Tutup & Selesaikan Kasus (Resolved)')
                ->type('resolution_note', $note)
                ->press('Selesaikan dan Tutup Kasus')
                ->waitForText('Status: Resolved')
                ->assertSee('Resolved')
                ->assertSee($note);
        });
    }

    public function test_admin_cannot_resolve_case_with_short_resolution_note(): void
    {
        $incident = $this->makeIncidentWithStatus('Monitoring');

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

    public function test_ranger_can_move_assigned_case_to_investigation(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $incident = $this->makeIncidentWithStatus('Assigned');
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

    public function test_ranger_can_move_investigation_case_to_monitoring(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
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
}

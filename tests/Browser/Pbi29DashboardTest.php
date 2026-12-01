<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\User;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-29: Dashboard per Periode, Visualisasi Cluster, dan Filter Dropdown Cluster
 * (tanpa DatabaseMigrations agar data Supabase aman)
 */
class Pbi29DashboardTest extends DuskTestCase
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
            Incident::whereIn('id', $this->createdIncidentIds)->delete();
            $this->createdIncidentIds = [];
        }

        parent::tearDown();
    }

    public function test_admin_can_view_dashboard_with_period_filters_and_metrics(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard')
                ->waitForText('Dasbor Pemantauan')
                ->assertSee('TOTAL INSIDEN')
                ->assertSee('DIPROSES')
                ->assertSee('SELESAI')
                ->assertSee('DITOLAK')
                ->assertPresent('select#year')
                ->assertPresent('select#month')
                ->assertPresent('#dashboard-map');
        });
    }

    public function test_admin_can_filter_dashboard_by_year_and_month(): void
    {
        $reportedId = CaseStatus::where('name', 'Reported')->value('id');
        $citizen = User::where('email', 'citizen1@forestguard.test')->firstOrFail();
        $incidentType = IncidentType::firstOrFail();
        $forestArea = ForestArea::firstOrFail();

        $incident = Incident::factory()->create([
            'case_status_id' => $reportedId,
            'reporter_id' => $citizen->id,
            'incident_type_id' => $incidentType->id,
            'forest_area_id' => $forestArea->id,
            'created_at' => now()->setYear(2025)->setMonth(1)->startOfMonth(),
        ]);
        $this->createdIncidentIds[] = $incident->id;

        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard', ['year' => 2025, 'month' => 1])
                ->waitForText('Dasbor Pemantauan')
                ->assertSelected('year', '2025')
                ->assertSelected('month', '1')
                ->assertSee('Peta Sebaran Insiden');
        });
    }
}

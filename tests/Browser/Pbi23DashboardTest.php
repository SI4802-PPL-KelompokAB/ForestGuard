<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\RiskLevel;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-23: Dashboard Pemantauan Eksekutif, Grafik, Area Berisiko Tinggi, dan Antrean Tindakan
 * (tanpa DatabaseMigrations agar data Supabase aman)
 */
class Pbi23DashboardTest extends DuskTestCase
{
    /** @var array<int, int> */
    private array $createdIncidentIds = [];

    /** @var array<int, int> */
    private array $createdPatrolIds = [];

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

        if ($this->createdPatrolIds !== []) {
            Patrol::whereIn('id', $this->createdPatrolIds)->delete();
            $this->createdPatrolIds = [];
        }

        parent::tearDown();
    }

    public function test_tc23_01_and_tc23_02_guest_and_non_admin_cannot_access_dashboard(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->logout();
            $browser->driver->manage()->deleteAllCookies();

            $browser->visit('/admin/dashboard')
                ->waitForRoute('login')
                ->assertRouteIs('login');

            $browser->loginAsRanger()
                ->visit('/admin/dashboard')
                ->assertSee('403');
        });
    }

    public function test_tc23_03_to_tc23_08_admin_views_kpis_charts_risk_areas_and_action_queue(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $areas = ForestArea::query()->take(2)->get();
        $priorityArea = $areas[0];
        $secondaryArea = $areas[1] ?? $areas[0];
        $type = IncidentType::query()->firstOrFail();

        $reportedStatusId = (int) CaseStatus::where('name', 'Reported')->value('id');
        $verifiedStatusId = (int) CaseStatus::where('name', 'Verified')->value('id');
        $criticalRiskId = (int) RiskLevel::where('name', 'Kritis')->value('id');

        $patrol = Patrol::factory()->completed()->create([
            'code' => 'P-DUSK23-'.strtoupper(Str::random(4)),
            'ranger_id' => $ranger->id,
            'created_by' => $admin->id,
            'forest_area_id' => $priorityArea->id,
        ]);
        $this->createdPatrolIds[] = $patrol->id;

        $activeHighRiskIncident = Incident::factory()->create([
            'code' => 'INC-D23-HR-'.strtoupper(Str::random(4)),
            'reporter_id' => $admin->id,
            'incident_type_id' => $type->id,
            'forest_area_id' => $priorityArea->id,
            'case_status_id' => $verifiedStatusId,
            'risk_level_id' => $criticalRiskId,
        ]);
        $this->createdIncidentIds[] = $activeHighRiskIncident->id;

        $pendingIncident = Incident::factory()->create([
            'code' => 'INC-D23-PD-'.strtoupper(Str::random(4)),
            'reporter_id' => $admin->id,
            'incident_type_id' => $type->id,
            'forest_area_id' => $secondaryArea->id,
            'case_status_id' => $reportedStatusId,
        ]);
        $this->createdIncidentIds[] = $pendingIncident->id;

        $this->browse(function (Browser $browser) use ($priorityArea, $pendingIncident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard')
                ->waitForText('Dasbor Pemantauan')
                ->assertPresent('[data-dashboard-kpi-summary]')
                ->assertSee('PATROLI SELESAI')
                ->assertSee('INSIDEN TERCATAT')
                ->assertSee('KASUS AKTIF')
                ->assertSee('KASUS SELESAI')
                ->assertSee('MENUNGGU VERIFIKASI')
                ->assertSee('Insiden per kategori')
                ->assertSee('Laporan masuk 7 hari')
                ->waitFor('canvas#insiden-kategori-chart[data-chart-rendered="true"]')
                ->waitFor('canvas#laporan-7hari-chart[data-chart-rendered="true"]')
                ->assertPresent('[data-high-risk-areas]')
                ->assertSee('Area berisiko tinggi')
                ->assertSee('Prioritas patroli berikutnya:')
                ->assertSee($priorityArea->name)
                ->assertPresent('[data-action-needed]')
                ->assertSee('Perlu tindakan')
                ->assertSee($pendingIncident->code)
                ->clickLink($pendingIncident->code)
                ->waitForRoute('admin.incidents.show', ['incident' => $pendingIncident->id])
                ->assertSee($pendingIncident->code);
        });
    }
}

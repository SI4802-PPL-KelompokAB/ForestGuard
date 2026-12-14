<?php

namespace Tests\Feature;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\RiskLevel;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * PBI-23: Dashboard Pemantauan Eksekutif, Grafik Tren, Area Berisiko Tinggi, dan Antrean Tindakan
 */
class Pbi23DashboardTest extends TestCase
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

    private function statusId(string $name): int
    {
        return (int) CaseStatus::where('name', $name)->value('id');
    }

    private function riskId(string $name): int
    {
        return (int) RiskLevel::where('name', $name)->value('id');
    }

    public function test_tc23_01_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_tc23_02_non_admin_cannot_access_admin_dashboard(): void
    {
        $ranger = User::factory()->ranger()->create();
        $citizen = User::factory()->citizen()->create();

        $this->actingAs($ranger)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($citizen)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_tc23_03_dashboard_displays_all_five_executive_kpis_with_accurate_database_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::query()->firstOrFail();

        Patrol::factory()->completed()->count(2)->create([
            'ranger_id' => $ranger->id,
            'created_by' => $admin->id,
            'forest_area_id' => $area->id,
        ]);
        Patrol::factory()->inProgress()->create([
            'ranger_id' => $ranger->id,
            'created_by' => $admin->id,
            'forest_area_id' => $area->id,
        ]);

        Incident::factory()->create(['case_status_id' => $this->statusId('Reported')]);
        Incident::factory()->create(['case_status_id' => $this->statusId('Under Verification')]);
        Incident::factory()->create(['case_status_id' => $this->statusId('Verified')]);
        Incident::factory()->create(['case_status_id' => $this->statusId('Assigned')]);
        Incident::factory()->create(['case_status_id' => $this->statusId('Resolved')]);
        Incident::factory()->create(['case_status_id' => $this->statusId('Rejected')]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertViewHas('patroliSelesai', 2)
            ->assertViewHas('insidenTercatat', 6)
            ->assertViewHas('kasusAktif', 2)
            ->assertViewHas('kasusSelesai', 1)
            ->assertViewHas('menungguVerifikasi', 2)
            ->assertSeeText('Patroli selesai')
            ->assertSeeText('Insiden tercatat')
            ->assertSeeText('Kasus aktif')
            ->assertSeeText('Kasus selesai')
            ->assertSeeText('Menunggu verifikasi');
    }

    public function test_tc23_04_kpis_increment_when_new_patrol_or_incident_is_created(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::query()->firstOrFail();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertViewHas('patroliSelesai', 0)
            ->assertViewHas('insidenTercatat', 0)
            ->assertViewHas('menungguVerifikasi', 0);

        Patrol::factory()->completed()->create([
            'ranger_id' => $ranger->id,
            'created_by' => $admin->id,
            'forest_area_id' => $area->id,
        ]);

        Incident::factory()->create([
            'case_status_id' => $this->statusId('Reported'),
            'forest_area_id' => $area->id,
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertViewHas('patroliSelesai', 1)
            ->assertViewHas('insidenTercatat', 1)
            ->assertViewHas('menungguVerifikasi', 1);
    }

    public function test_tc23_05_dashboard_provides_incident_category_and_7_day_trend_chart_data(): void
    {
        $admin = User::factory()->admin()->create();
        $types = IncidentType::query()->take(2)->get();
        $firstType = $types[0];
        $secondType = $types[1];

        Incident::factory()->count(2)->create([
            'incident_type_id' => $firstType->id,
            'created_at' => now()->subDay(),
        ]);

        Incident::factory()->create([
            'incident_type_id' => $secondType->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk()
            ->assertSee('insiden-kategori-chart', false)
            ->assertSee('laporan-7hari-chart', false);

        /** @var Collection<int, array{label: string, total: int}> $categories */
        $categories = $response->viewData('kategoriKeseluruhan');
        $this->assertSame(2, $categories->firstWhere('label', $firstType->name)['total'] ?? null);
        $this->assertSame(1, $categories->firstWhere('label', $secondType->name)['total'] ?? null);

        /** @var Collection<int, array{date: string, label: string, full_label: string, total: int}> $last7Days */
        $last7Days = $response->viewData('laporan7Hari');
        $this->assertCount(7, $last7Days);
        $this->assertSame(2, $last7Days->firstWhere('date', now()->subDay()->toDateString())['total'] ?? null);
        $this->assertSame(1, $last7Days->firstWhere('date', now()->toDateString())['total'] ?? null);
    }

    public function test_tc23_06_high_risk_areas_are_ranked_by_cumulative_risk_score_with_priority_recommendation(): void
    {
        $admin = User::factory()->admin()->create();
        $areas = ForestArea::query()->take(2)->get();
        $highArea = $areas[0];
        $lowArea = $areas[1];

        Incident::factory()->create([
            'forest_area_id' => $highArea->id,
            'case_status_id' => $this->statusId('Verified'),
            'risk_level_id' => $this->riskId('Kritis'),
        ]);
        Incident::factory()->create([
            'forest_area_id' => $highArea->id,
            'case_status_id' => $this->statusId('Assigned'),
            'risk_level_id' => $this->riskId('Tinggi'),
        ]);

        Incident::factory()->create([
            'forest_area_id' => $lowArea->id,
            'case_status_id' => $this->statusId('Monitoring'),
            'risk_level_id' => $this->riskId('Rendah'),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk()
            ->assertViewHas('prioritasPatroliArea', $highArea->name)
            ->assertSeeText('Area berisiko tinggi')
            ->assertSeeText('Prioritas patroli berikutnya: '.$highArea->name);

        /** @var Collection<int, array{forest_area_id: int, name: string, active_count: int, risk_score: int}> $ranked */
        $ranked = $response->viewData('areaBerisikoTinggi');
        $this->assertSame($highArea->name, $ranked->first()['name'] ?? null);
        $this->assertSame(7, $ranked->first()['risk_score'] ?? null);
    }

    public function test_tc23_07_pending_verification_queue_lists_reported_and_under_verification_incidents_with_links(): void
    {
        $admin = User::factory()->admin()->create();

        $reported = Incident::factory()->create([
            'code' => 'INC-TEST-REP1',
            'case_status_id' => $this->statusId('Reported'),
            'created_at' => now()->subMinutes(10),
        ]);

        $underVerification = Incident::factory()->create([
            'code' => 'INC-TEST-VER1',
            'case_status_id' => $this->statusId('Under Verification'),
            'created_at' => now()->subMinutes(5),
        ]);

        $resolved = Incident::factory()->create([
            'code' => 'INC-TEST-RES1',
            'case_status_id' => $this->statusId('Resolved'),
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSeeText('Perlu tindakan')
            ->assertSeeText($reported->code)
            ->assertSeeText($underVerification->code)
            ->assertSee(route('admin.incidents.show', $reported), false)
            ->assertSee(route('admin.incidents.show', $underVerification), false);

        /** @var Collection<int, Incident> $actionQueue */
        $actionQueue = $response->viewData('perluTindakan');
        $this->assertTrue($actionQueue->contains('id', $reported->id));
        $this->assertTrue($actionQueue->contains('id', $underVerification->id));
        $this->assertFalse($actionQueue->contains('id', $resolved->id));
    }

    public function test_tc23_08_dashboard_remains_accessible_and_safe_when_no_active_risk_or_pending_data_exists(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSeeText('Tidak ada kawasan dengan insiden aktif berisiko saat ini.')
            ->assertSeeText('Semua laporan telah ditangani');
    }
}

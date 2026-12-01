<?php

namespace Tests\Feature;

use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PBI-29: Dashboard per Periode, Visualisasi Cluster, dan Filter Dropdown Cluster
 */
class Pbi29DashboardTest extends TestCase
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

    private function makeAdmin(): User
    {
        return User::factory()->admin()->create();
    }

    private function makeIncidentInPeriod(string $statusName, int $year, int $month): Incident
    {
        $statusId = CaseStatus::where('name', $statusName)->value('id');

        return Incident::factory()->create([
            'case_status_id' => $statusId,
            'created_at' => now()->setYear($year)->setMonth($month)->startOfMonth(),
        ]);
    }

    // ─── Autentikasi & akses ───────────────────────────────────────────────────

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_admin_can_access_dashboard(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dasbor Pemantauan');
    }

    // ─── Filter periode ────────────────────────────────────────────────────────

    public function test_dashboard_shows_metrics_for_selected_period(): void
    {
        $admin = $this->makeAdmin();

        // Buat 2 insiden di Nov 2026 dan 1 insiden di Dec 2026
        $this->makeIncidentInPeriod('Reported', 2026, 11);
        $this->makeIncidentInPeriod('Resolved', 2026, 11);
        $this->makeIncidentInPeriod('Reported', 2026, 12);

        $response = $this->actingAs($admin)
            ->get(route('admin.dashboard', ['year' => 2026, 'month' => 11]));

        $response->assertOk()
            ->assertSee('Total Insiden')
            ->assertSee('Dasbor Pemantauan');
    }

    public function test_dashboard_defaults_to_current_year_and_month(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee((string) now()->year);
    }

    public function test_dashboard_shows_year_month_dropdowns(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('name="year"', false)
            ->assertSee('name="month"', false);
    }

    // ─── Widget metrik ─────────────────────────────────────────────────────────

    public function test_resolved_incidents_appear_in_selesai_widget(): void
    {
        $admin = $this->makeAdmin();

        $this->makeIncidentInPeriod('Resolved', 2026, 11);
        $this->makeIncidentInPeriod('Reported', 2026, 11);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['year' => 2026, 'month' => 11]))
            ->assertOk()
            ->assertSee('Selesai')
            ->assertSee('Ditolak');
    }

    // ─── Cluster section ───────────────────────────────────────────────────────

    public function test_dashboard_shows_cluster_section_when_table_exists(): void
    {
        $admin = $this->makeAdmin();

        // Buat cluster dummy
        IncidentCluster::create([
            'fingerprint' => 'test-fp-001',
            'centroid_latitude' => -6.9147,
            'centroid_longitude' => 107.6098,
            'report_count' => 5,
            'radius_km' => 2.0,
            'status' => 'processed',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pengelompokan Insiden (Cluster)');
    }

    public function test_dashboard_shows_cluster_detail_when_cluster_id_is_selected(): void
    {
        $admin = $this->makeAdmin();

        $cluster = IncidentCluster::create([
            'fingerprint' => 'test-fp-002',
            'centroid_latitude' => -6.9147,
            'centroid_longitude' => 107.6098,
            'report_count' => 3,
            'radius_km' => 1.5,
            'status' => 'processed',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['cluster_id' => $cluster->id]))
            ->assertOk()
            ->assertSee('Cluster ID:')
            ->assertSee((string) $cluster->id);
    }

    // ─── Ranger tidak bisa akses ───────────────────────────────────────────────

    public function test_ranger_cannot_access_admin_dashboard(): void
    {
        $ranger = User::factory()->ranger()->create();

        $this->actingAs($ranger)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }
}

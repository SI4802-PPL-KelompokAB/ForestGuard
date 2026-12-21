<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentCluster;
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

    /** @var array<int, int> */
    private array $createdClusterIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureSeededDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->createdClusterIds !== []) {
            IncidentCluster::whereIn('id', $this->createdClusterIds)->each(function (IncidentCluster $cluster): void {
                $cluster->incidents()->detach();
                $cluster->delete();
            });
            $this->createdClusterIds = [];
        }

        if ($this->createdIncidentIds !== []) {
            Incident::whereIn('id', $this->createdIncidentIds)->delete();
            $this->createdIncidentIds = [];
        }

        parent::tearDown();
    }

    private function createIncidentForPeriod(int $year, int $month): Incident
    {
        $incident = Incident::factory()->create([
            'case_status_id' => CaseStatus::where('name', 'Reported')->value('id'),
            'reporter_id' => User::where('email', 'citizen1@forestguard.test')->firstOrFail()->id,
            'incident_type_id' => IncidentType::firstOrFail()->id,
            'forest_area_id' => ForestArea::firstOrFail()->id,
            'occurred_at' => now()->setYear($year)->setMonth($month)->startOfMonth()->addDay(),
            'created_at' => now()->setYear($year)->setMonth($month)->startOfMonth()->addDay(),
        ]);

        $this->createdIncidentIds[] = $incident->id;

        return $incident;
    }

    private function createCluster(int $reportCount = 1, ?Incident $incident = null): IncidentCluster
    {
        $cluster = IncidentCluster::create([
            'fingerprint' => 'dusk-cluster-'.uniqid('', true),
            'status' => 'processed',
            'centroid_latitude' => -6.8565000,
            'centroid_longitude' => 107.6325000,
            'radius_km' => 1.5,
            'report_count' => $reportCount,
        ]);

        if ($incident !== null) {
            $cluster->incidents()->attach($incident->id);
        }

        $this->createdClusterIds[] = $cluster->id;

        return $cluster;
    }

    public function test_tc29_01_admin_can_view_default_metrics_without_all_option_and_filter_period(): void
    {
        $this->createIncidentForPeriod(2026, 11);

        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard')
                ->waitForText('Dasbor Pemantauan')
                ->assertSelected('year', (string) now()->year)
                ->assertSelected('month', (string) now()->month)
                ->assertSee('TOTAL INSIDEN')
                ->assertSee('DIPROSES')
                ->assertSee('SELESAI')
                ->assertSee('DITOLAK')
                ->assertPresent('#dashboard-map')
                ->assertScript(
                    "Array.from(document.querySelectorAll('#year option, #month option')).some(o => o.value === '' || o.textContent.trim().toLowerCase() === 'semua')",
                    false
                )
                ->select('year', '2026')
                ->waitForText('Dasbor Pemantauan')
                ->select('month', '11')
                ->waitForText('Dasbor Pemantauan')
                ->assertSelected('year', '2026')
                ->assertSelected('month', '11')
                ->assertSee('Per Jenis Insiden')
                ->assertSee('Peta Sebaran Insiden');
        });
    }

    public function test_tc29_02_admin_can_filter_dashboard_by_cluster(): void
    {
        $incident = $this->createIncidentForPeriod(2026, 11);
        $cluster = $this->createCluster(1, $incident);

        $this->browse(function (Browser $browser) use ($cluster): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard', ['year' => 2026, 'month' => 11])
                ->waitFor('#cluster_id')
                ->select('cluster_id', (string) $cluster->id)
                ->waitForText('Cluster ID:')
                ->assertSee((string) $cluster->id)
                ->assertSee('Jumlah Laporan:')
                ->assertSee('Sentroid:');
        });
    }

    public function test_tc29_03_admin_can_view_empty_cluster_gracefully(): void
    {
        $incident = $this->createIncidentForPeriod(2026, 11);
        $this->createCluster(1, $incident);
        $emptyCluster = $this->createCluster(0);

        $this->browse(function (Browser $browser) use ($emptyCluster): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard', ['year' => 2026, 'month' => 11, 'cluster_id' => $emptyCluster->id])
                ->waitForText('Cluster ID:')
                ->assertSee('Jumlah Laporan: 0');
        });
    }

    public function test_tc29_04_empty_period_shows_empty_messages_gracefully(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard', ['year' => 2024, 'month' => 1])
                ->waitForText('Dasbor Pemantauan')
                ->assertSee('Tidak ada data untuk periode ini.');
        });
    }

    public function test_tc29_05_dashboard_period_filter_renders_within_three_seconds(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard', ['year' => 2026, 'month' => 11])
                ->waitForText('Dasbor Pemantauan');

            $duration = $browser->script('return Math.round(performance.getEntriesByType("navigation")[0]?.duration ?? 0);')[0] ?? 0;
            $this->assertLessThanOrEqual(3000, $duration);
        });
    }

    /** TC-PBI29-06: Constraint - No "Semua" option in dropdowns */
    public function test_tc29_06_no_all_option_in_period_dropdowns(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard')
                ->waitForText('Dasbor Pemantauan');

            // Verify year dropdown has no empty or "Semua" option
            $yearOptions = $browser->elements('#year option');
            foreach ($yearOptions as $option) {
                $value = $option->getAttribute('value');
                $text = $option->getText();
                
                $this->assertNotEmpty($value, 'Year dropdown should not have empty value option');
                $this->assertNotEquals('', $value, 'Year dropdown should not have empty string value');
                $this->assertStringNotContainsStringIgnoringCase('semua', $text, 'Year dropdown should not have "Semua" option');
            }

            // Verify month dropdown has no empty or "Semua" option
            $monthOptions = $browser->elements('#month option');
            foreach ($monthOptions as $option) {
                $value = $option->getAttribute('value');
                $text = $option->getText();
                
                $this->assertNotEmpty($value, 'Month dropdown should not have empty value option');
                $this->assertNotEquals('', $value, 'Month dropdown should not have empty string value');
                $this->assertStringNotContainsStringIgnoringCase('semua', $text, 'Month dropdown should not have "Semua" option');
            }

            // Verify both dropdowns have values selected (not empty)
            $selectedYear = $browser->value('#year');
            $selectedMonth = $browser->value('#month');
            
            $this->assertNotEmpty($selectedYear, 'Year must be selected by default');
            $this->assertNotEmpty($selectedMonth, 'Month must be selected by default');
        });
    }
}

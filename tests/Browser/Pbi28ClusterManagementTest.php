<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\User;
use App\Services\IncidentClusteringService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class Pbi28ClusterManagementTest extends DuskTestCase
{
    use DatabaseTruncation;

    /** FG-28 / TC-PBI28-01a — Admin menelusuri cluster dan laporan dari Dasbor. */
    public function test_admin_reviews_a_cluster_and_opens_an_individual_member_report(): void
    {
        $first = $this->incidentAt(-6.9, 107.6, 'Assigned');
        $second = $this->incidentAt(-6.902, 107.602, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$first->id, $second->id], 1)[0];
        $ranger = User::where('email', 'ranger1@forestguard.test')->sole();
        $first->assignments()->create([
            'ranger_id' => $ranger->id,
            'assigned_by' => User::where('email', 'admin@forestguard.test')->sole()->id,
            'assigned_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($cluster, $first, $second, $ranger): void {
            $browser->loginAsAdmin()
                ->clickLink('Lihat cluster insiden')
                ->waitForRoute('admin.incident-clusters.index')
                ->assertSee($first->forestArea->name)
                ->clickLink('Detail cluster #'.$cluster->id)
                ->waitForRoute('admin.incident-clusters.show', $cluster)
                ->assertSeeIn('@cluster-centroid', '-6.9010000, 107.6010000')
                ->assertSeeIn('@cluster-member-count', '2 laporan')
                ->assertSee('Assigned · 1 laporan')
                ->assertSee('Reported · 1 laporan')
                ->assertSee($ranger->name)
                ->assertSeeLink($second->code)
                ->clickLink($first->code)
                ->waitForRoute('admin.incidents.show', $first)
                ->assertSee('Foto Bukti')
                ->back()
                ->waitForRoute('admin.incident-clusters.show', $cluster)
                ->refresh()
                ->waitFor('@cluster-member-count')
                ->assertSeeIn('@cluster-member-count', '2 laporan');
        });
    }

    /** FG-28 / TC-PBI28-01b — Admin melihat keadaan kosong melalui Dasbor. */
    public function test_admin_sees_an_empty_state_when_no_clusters_are_available(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->loginAsAdmin()
                ->clickLink('Lihat cluster insiden')
                ->waitForRoute('admin.incident-clusters.index')
                ->assertSee('Belum ada cluster aktif.');
        });
    }

    /** FG-28 / TC-PBI28-09a — Guest dan peran lain tidak dapat membuka halaman cluster. */
    public function test_guest_ranger_and_citizen_cannot_open_cluster_pages(): void
    {
        $incident = $this->incidentAt(-6.9, 107.6, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$incident->id], 1)[0];

        $this->browse(function (Browser $browser) use ($cluster): void {
            $browser->logout()
                ->visitRoute('admin.incident-clusters.index')
                ->waitForRoute('login')
                ->visitRoute('admin.incident-clusters.show', $cluster)
                ->waitForRoute('login')
                ->loginAsRanger()
                ->visitRoute('admin.incident-clusters.index')
                ->assertSee('403')
                ->visitRoute('admin.incident-clusters.show', $cluster)
                ->assertSee('403')
                ->loginAsCitizen()
                ->visitRoute('admin.incident-clusters.index')
                ->assertSee('403')
                ->visitRoute('admin.incident-clusters.show', $cluster)
                ->assertSee('403');
        });
    }

    private function incidentAt(float $latitude, float $longitude, string $status): Incident
    {
        return Incident::factory()->create([
            'reporter_id' => User::where('email', 'citizen1@forestguard.test')->sole()->id,
            'forest_area_id' => ForestArea::orderBy('id')->firstOrFail()->id,
            'case_status_id' => CaseStatus::where('name', $status)->sole()->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\ClusterIncidentsJob;
use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Models\IncidentType;
use App\Models\User;
use App\Services\IncidentClusteringService;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Pbi27IncidentClusteringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RoleSeeder::class,
            CaseStatusSeeder::class,
            IncidentTypeSeeder::class,
            ForestAreaSeeder::class,
        ]);
    }

    public function test_haversine_returns_distance_in_kilometers(): void
    {
        $service = app(IncidentClusteringService::class);

        $distance = $service->distanceKm(-6.9000, 107.6000, -6.9010, 107.6000);

        $this->assertGreaterThan(0.1, $distance);
        $this->assertLessThan(0.2, $distance);
    }

    /** TC-PBI27-01: laporan dengan koordinat valid dapat diproses. */
    public function test_incident_with_valid_coordinates_can_be_processed(): void
    {
        $incident = $this->createIncident('CLUSTER-VALID', -6.9000, 107.6000);

        app(IncidentClusteringService::class)->cluster([$incident->id], 5.0);

        $this->assertDatabaseHas('incident_cluster_incident', [
            'incident_id' => $incident->id,
        ]);
        $this->assertDatabaseHas('incident_clusters', [
            'report_count' => 1,
            'radius_km' => 5.0,
        ]);
    }

    /** TC-PBI27-04: laporan di luar radius tidak masuk kelompok yang sama. */
    public function test_incidents_outside_radius_are_not_grouped_together(): void
    {
        $first = $this->createIncident('CLUSTER-FAR-01', -6.9000, 107.6000);
        $second = $this->createIncident('CLUSTER-FAR-02', -6.9500, 107.6000);

        $clusters = app(IncidentClusteringService::class)->cluster([], 1.0);

        $this->assertCount(2, $clusters);
        $this->assertSame(1, $clusters[0]->incidents()->count());
        $this->assertSame(1, $clusters[1]->incidents()->count());
        $this->assertDatabaseHas('incident_cluster_incident', ['incident_id' => $first->id]);
        $this->assertDatabaseHas('incident_cluster_incident', ['incident_id' => $second->id]);
    }

    public function test_incidents_within_radius_share_a_cluster_and_centroid_is_calculated(): void
    {
        $nearbyOne = $this->createIncident('CLUSTER-01', -6.9000, 107.6000);
        $nearbyTwo = $this->createIncident('CLUSTER-02', -6.9010, 107.6000);
        $farAway = $this->createIncident('CLUSTER-03', -6.9500, 107.6000);

        $clusters = app(IncidentClusteringService::class)->cluster([], 1.0);

        $this->assertCount(2, $clusters);
        $cluster = IncidentCluster::query()->where('report_count', 2)->firstOrFail();
        $this->assertEqualsWithDelta(-6.9005, (float) $cluster->centroid_latitude, 0.00001);
        $this->assertEqualsWithDelta(107.6000, (float) $cluster->centroid_longitude, 0.00001);
        $this->assertDatabaseHas('incident_cluster_incident', [
            'incident_id' => $nearbyOne->id,
        ]);
        $this->assertDatabaseHas('incident_cluster_incident', [
            'incident_id' => $nearbyTwo->id,
        ]);
        $this->assertDatabaseHas('incident_cluster_incident', [
            'incident_id' => $farAway->id,
        ]);
    }

    public function test_invalid_coordinates_are_not_clustered(): void
    {
        $invalid = $this->createIncident('CLUSTER-INVALID', 100.0, 107.6000);

        app(IncidentClusteringService::class)->cluster([], 5.0);

        $this->assertDatabaseMissing('incident_cluster_incident', [
            'incident_id' => $invalid->id,
        ]);
        $this->assertDatabaseCount('incident_clusters', 0);
    }

    public function test_reprocessing_is_idempotent_and_does_not_duplicate_clusters(): void
    {
        $incidentOne = $this->createIncident('CLUSTER-IDEMPOTENT-01', -6.9000, 107.6000);
        $incidentTwo = $this->createIncident('CLUSTER-IDEMPOTENT-02', -6.9010, 107.6000);
        $service = app(IncidentClusteringService::class);

        $service->cluster([$incidentOne->id, $incidentTwo->id], 1.0);
        $service->cluster([$incidentOne->id, $incidentTwo->id], 1.0);

        $this->assertDatabaseCount('incident_clusters', 1);
        $this->assertDatabaseCount('incident_cluster_incident', 2);
    }

    public function test_clustering_is_dispatched_to_queue(): void
    {
        Queue::fake();

        ClusterIncidentsJob::dispatch([123], 5.0);

        Queue::assertPushed(ClusterIncidentsJob::class, function (ClusterIncidentsJob $job): bool {
            return $job->incidentIds === [123] && $job->radiusKm === 5.0;
        });
    }

    public function test_admin_can_view_cluster_table_and_non_admin_is_forbidden(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();

        $this->actingAs($admin)
            ->get(route('admin.incident-clusters.index'))
            ->assertOk()
            ->assertSee('Pengelompokan Insiden')
            ->assertSee('Proses clustering')
            ->assertSee('Peta hasil clustering');

        $this->actingAs($ranger)
            ->get(route('admin.incident-clusters.index'))
            ->assertForbidden();
    }

    public function test_admin_can_dispatch_clustering_from_the_page(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.incident-clusters.process'))
            ->assertRedirect(route('admin.incident-clusters.index'))
            ->assertSessionHas('status');

        Queue::assertPushed(ClusterIncidentsJob::class);
    }

    public function test_clustering_does_not_modify_source_incidents_and_count_matches_memberships(): void
    {
        $one = $this->createIncident('CLUSTER-SOURCE-01', -6.9000, 107.6000);
        $two = $this->createIncident('CLUSTER-SOURCE-02', -6.9010, 107.6000);
        $before = [$one->fresh()->getAttributes(), $two->fresh()->getAttributes()];

        app(IncidentClusteringService::class)->cluster([], 1.0);

        $cluster = IncidentCluster::query()->firstOrFail();
        $this->assertSame(2, $cluster->incidents()->count());
        $this->assertSame(2, $cluster->report_count);
        $this->assertSame($before[0], $one->fresh()->getAttributes());
        $this->assertSame($before[1], $two->fresh()->getAttributes());
    }

    private function createIncident(string $code, float $latitude, float $longitude): Incident
    {
        return Incident::factory()
            ->for(User::factory()->admin(), 'reporter')
            ->for(IncidentType::firstOrFail(), 'incidentType')
            ->for(ForestArea::firstOrFail(), 'forestArea')
            ->for(CaseStatus::where('name', 'Reported')->firstOrFail(), 'caseStatus')
            ->state([
                'code' => $code,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ])
            ->create();
    }
}

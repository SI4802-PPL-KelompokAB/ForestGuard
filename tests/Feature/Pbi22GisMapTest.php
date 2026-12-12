<?php

namespace Tests\Feature;

use App\Enums\PatrolStatus;
use App\Models\CaseStatus;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentCluster;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\PatrolTrack;
use App\Models\RiskLevel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class Pbi22GisMapTest extends TestCase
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

    #[TestDox('TC22-01: Guest and unauthorized roles cannot access Admin GIS Map or Ranger Task Map')]
    public function test_tc22_01_enforces_auth_and_rbac_for_gis_routes(): void
    {
        $citizen = User::factory()->citizen()->create();
        $ranger = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();

        $this->get(route('admin.gis.index'))->assertRedirect(route('login'));
        $this->getJson(route('admin.gis.data'))->assertUnauthorized();
        $this->get(route('ranger.gis.index'))->assertRedirect(route('login'));
        $this->getJson(route('ranger.gis.data'))->assertUnauthorized();

        $this->actingAs($citizen)->get(route('admin.gis.index'))->assertForbidden();
        $this->actingAs($citizen)->getJson(route('admin.gis.data'))->assertForbidden();
        $this->actingAs($citizen)->get(route('ranger.gis.index'))->assertForbidden();
        $this->actingAs($citizen)->getJson(route('ranger.gis.data'))->assertForbidden();

        $this->actingAs($ranger)->get(route('admin.gis.index'))->assertForbidden();
        $this->actingAs($ranger)->getJson(route('admin.gis.data'))->assertForbidden();

        $this->actingAs($admin)->get(route('ranger.gis.index'))->assertForbidden();
        $this->actingAs($admin)->getJson(route('ranger.gis.data'))->assertForbidden();
    }

    #[TestDox('TC22-02 & TC22-03: Admin GIS Map renders Leaflet workspace and returns GeoJSON polygons, routes, checkpoints, and weighted heatmap points')]
    public function test_tc22_02_and_tc22_03_admin_gis_loads_spatial_layers_and_heatmap_weights(): void
    {
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::query()->firstOrFail();

        $checkpoint = Checkpoint::factory()->for($area)->create([
            'code' => 'CP-GIS-01',
            'name' => 'Pos Pantau Barat',
            'latitude' => -6.8560000,
            'longitude' => 107.6320000,
        ]);

        $patrol = Patrol::factory()->completed()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-GIS-101',
            'total_distance_km' => 3.500,
        ]);
        PatrolTrack::factory()->for($patrol)->create(['latitude' => -6.8560000, 'longitude' => 107.6320000]);
        PatrolTrack::factory()->for($patrol)->create(['latitude' => -6.8600000, 'longitude' => 107.6360000]);

        $fireType = IncidentType::query()->where('name', 'Kebakaran hutan')->firstOrFail();
        $verifiedStatus = CaseStatus::query()->where('name', 'Verified')->firstOrFail();
        $highRisk = RiskLevel::query()->where('name', 'Tinggi')->firstOrFail();

        $incident = Incident::factory()->create([
            'code' => 'FG-GIS-901',
            'incident_type_id' => $fireType->id,
            'case_status_id' => $verifiedStatus->id,
            'risk_level_id' => $highRisk->id,
            'forest_area_id' => $area->id,
            'latitude' => -6.8580000,
            'longitude' => 107.6340000,
        ]);

        $this->actingAs($admin)->get(route('admin.gis.index'))
            ->assertOk()
            ->assertSee('Peta GIS')
            ->assertSee('id="gis-map"', false)
            ->assertSee('data-gis-layer="routes"', false)
            ->assertSee('data-gis-layer="checkpoints"', false)
            ->assertSee('data-gis-layer="incidents"', false)
            ->assertSee('data-gis-layer="heatmap"', false);

        $response = $this->actingAs($admin)->getJson(route('admin.gis.data'));

        $response->assertOk()
            ->assertJsonPath('summary.routes_count', 1)
            ->assertJsonPath('summary.checkpoints_count', 1)
            ->assertJsonPath('summary.incidents_count', 1)
            ->assertJsonPath('patrol_routes.0.code', 'P-GIS-101')
            ->assertJsonPath('checkpoints.0.code', $checkpoint->code)
            ->assertJsonPath('incidents.0.code', $incident->code)
            ->assertJsonPath('incidents.0.detail_url', route('admin.incidents.show', $incident));

        $data = $response->json();
        $this->assertGreaterThanOrEqual(3, count($data['forest_areas']));
        $this->assertSame('Polygon', $data['forest_areas'][0]['boundary']['type']);
        $this->assertCount(1, $data['heatmap_points']);
        $this->assertEqualsWithDelta(-6.858, $data['heatmap_points'][0][0], 0.001);
        $this->assertEqualsWithDelta(107.634, $data['heatmap_points'][0][1], 0.001);
        $this->assertSame(0.75, $data['heatmap_points'][0][2]);
    }

    #[TestDox('TC22-04, TC22-05 & Period/Cluster Filter: Dynamic filters accurately narrow incidents and heatmap points')]
    public function test_tc22_04_and_tc22_05_filters_incidents_by_type_status_period_and_cluster(): void
    {
        $admin = User::factory()->admin()->create();
        $area = ForestArea::query()->firstOrFail();

        $fireType = IncidentType::query()->where('name', 'Kebakaran hutan')->firstOrFail();
        $loggingType = IncidentType::query()->where('name', 'Dugaan illegal logging')->firstOrFail();
        $verifiedStatus = CaseStatus::query()->where('name', 'Verified')->firstOrFail();
        $resolvedStatus = CaseStatus::query()->where('name', 'Resolved')->firstOrFail();

        $now = CarbonImmutable::now(config('app.timezone'));

        $incFireThisMonth = Incident::factory()->create([
            'code' => 'FG-FIRE-NOW',
            'incident_type_id' => $fireType->id,
            'case_status_id' => $verifiedStatus->id,
            'forest_area_id' => $area->id,
            'occurred_at' => $now->subHour()->utc(),
        ]);

        $incLoggingOld = Incident::factory()->create([
            'code' => 'FG-LOG-OLD',
            'incident_type_id' => $loggingType->id,
            'case_status_id' => $resolvedStatus->id,
            'forest_area_id' => $area->id,
            'occurred_at' => $now->subYears(2)->utc(),
        ]);

        $cluster = IncidentCluster::query()->create([
            'fingerprint' => 'gis-cluster-01',
            'centroid_latitude' => -6.856,
            'centroid_longitude' => 107.632,
            'report_count' => 1,
            'radius_km' => 2.0,
            'status' => 'processed',
        ]);
        $cluster->incidents()->attach($incFireThisMonth->id);

        // Filter tipe insiden: Kebakaran hutan
        $this->actingAs($admin)->getJson(route('admin.gis.data', ['incident_type_id' => $fireType->id]))
            ->assertOk()
            ->assertJsonPath('summary.incidents_count', 1)
            ->assertJsonPath('incidents.0.code', $incFireThisMonth->code)
            ->assertJsonCount(1, 'heatmap_points');

        // Filter status kasus: Resolved
        $this->actingAs($admin)->getJson(route('admin.gis.data', ['case_status_id' => $resolvedStatus->id]))
            ->assertOk()
            ->assertJsonPath('summary.incidents_count', 1)
            ->assertJsonPath('incidents.0.code', $incLoggingOld->code);

        // Filter periode: Bulan ini (hanya FG-FIRE-NOW)
        $this->actingAs($admin)->getJson(route('admin.gis.data', ['period' => 'month']))
            ->assertOk()
            ->assertJsonPath('summary.incidents_count', 1)
            ->assertJsonPath('incidents.0.code', $incFireThisMonth->code);

        // Filter cluster
        $this->actingAs($admin)->getJson(route('admin.gis.data', ['cluster_id' => $cluster->id]))
            ->assertOk()
            ->assertJsonPath('summary.incidents_count', 1)
            ->assertJsonPath('incidents.0.code', $incFireThisMonth->code);
    }

    #[TestDox('FR-11: Ranger Task Map scopes routes, checkpoints, and incidents strictly to assigned tasks')]
    public function test_ranger_task_map_only_includes_assigned_patrols_and_cases(): void
    {
        $rangerA = User::factory()->ranger()->create();
        $rangerB = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();
        $area = ForestArea::query()->firstOrFail();

        $cpA = Checkpoint::factory()->for($area)->create(['code' => 'CP-RGR-A']);
        $cpB = Checkpoint::factory()->for($area)->create(['code' => 'CP-RGR-B']);

        $patrolA = Patrol::factory()->inProgress()->for($rangerA, 'ranger')->for($area)->create(['code' => 'P-RGR-A']);
        $patrolA->patrolCheckpoints()->create(['client_uuid' => (string) Str::uuid(), 'checkpoint_id' => $cpA->id, 'sequence' => 1]);
        PatrolTrack::factory()->for($patrolA)->create();

        $patrolB = Patrol::factory()->inProgress()->for($rangerB, 'ranger')->for($area)->create(['code' => 'P-RGR-B', 'status' => PatrolStatus::InProgress]);
        $patrolB->patrolCheckpoints()->create(['client_uuid' => (string) Str::uuid(), 'checkpoint_id' => $cpB->id, 'sequence' => 1]);
        PatrolTrack::factory()->for($patrolB)->create();

        $assignedIncident = Incident::factory()->create(['code' => 'FG-RGR-A', 'forest_area_id' => $area->id]);
        IncidentAssignment::query()->create([
            'incident_id' => $assignedIncident->id,
            'ranger_id' => $rangerA->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);

        $otherIncident = Incident::factory()->create(['code' => 'FG-RGR-B', 'forest_area_id' => $area->id]);
        IncidentAssignment::query()->create([
            'incident_id' => $otherIncident->id,
            'ranger_id' => $rangerB->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($rangerA)->get(route('ranger.gis.index'))
            ->assertOk()
            ->assertSee('Peta Tugas')
            ->assertDontSee('data-gis-layer="heatmap"', false);

        $this->actingAs($rangerA)->getJson(route('ranger.gis.data'))
            ->assertOk()
            ->assertJsonPath('summary.routes_count', 1)
            ->assertJsonPath('patrol_routes.0.code', 'P-RGR-A')
            ->assertJsonPath('summary.checkpoints_count', 1)
            ->assertJsonPath('checkpoints.0.code', 'CP-RGR-A')
            ->assertJsonPath('summary.incidents_count', 1)
            ->assertJsonPath('incidents.0.code', 'FG-RGR-A')
            ->assertJsonMissing(['code' => 'P-RGR-B'])
            ->assertJsonMissing(['code' => 'FG-RGR-B']);
    }
}

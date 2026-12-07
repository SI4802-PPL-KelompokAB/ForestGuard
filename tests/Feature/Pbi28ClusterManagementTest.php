<?php

namespace Tests\Feature;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\User;
use App\Services\IncidentClusteringService;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pbi28ClusterManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CaseStatusSeeder::class, IncidentTypeSeeder::class]);
    }

    /** FG-28 / TC-PBI28-01a — Akses cluster dan bukti anggota tanpa mutasi. */
    public function test_admin_can_review_cluster_members_and_evidence_without_changing_case_data(): void
    {
        config(['filesystems.evidence_disk' => 'local']);
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create();
        $first = $this->incidentAt(-6.9, 107.6, 'Assigned', 'Kawasan Utara');
        $second = $this->incidentAt(-6.902, 107.602, 'Reported', 'Kawasan Timur');
        $cluster = app(IncidentClusteringService::class)->cluster([$first->id, $second->id], 1)[0];
        $cluster->update(['report_count' => 99]);
        $first->assignments()->create([
            'ranger_id' => $ranger->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);
        $evidencePath = 'evidences/incident-reports/cluster-example.png';
        Storage::disk('local')->put($evidencePath, 'private image');
        $evidence = $first->evidences()->create([
            'client_uuid' => Str::uuid()->toString(),
            'uploaded_by' => $first->reporter_id,
            'file_path' => $evidencePath,
            'mime_type' => 'image/png',
            'file_size' => 13,
        ]);

        $this->actingAs($admin)->get(route('admin.incident-clusters.index'))
            ->assertOk()->assertSee('Kawasan Timur, Kawasan Utara')
            ->assertSee(route('admin.incident-clusters.show', $cluster))
            ->assertSee(route('admin.incidents.show', $second));
        $this->get(route('admin.incident-clusters.show', $cluster))
            ->assertOk()->assertSee('-6.9010000, 107.6010000')->assertSee('2 laporan')
            ->assertSee('Assigned · 1 laporan')->assertSee('Reported · 1 laporan')
            ->assertSee($ranger->name)->assertSee('Belum ditugaskan')
            ->assertSee(route('admin.incidents.show', $first));
        $this->get(route('admin.incidents.show', $first))
            ->assertOk()->assertSee($first->code)->assertSee(route('evidence.show', $evidence));
        $this->get(route('evidence.show', $evidence))->assertRedirect();

        $this->assertDatabaseHas('incident_clusters', ['id' => $cluster->id, 'report_count' => 99]);
        $this->assertDatabaseHas('incident_cluster_incident', ['incident_cluster_id' => $cluster->id, 'incident_id' => $first->id]);
        $this->assertDatabaseHas('incident_cluster_incident', ['incident_cluster_id' => $cluster->id, 'incident_id' => $second->id]);
        $this->assertDatabaseHas('incident_assignments', ['incident_id' => $first->id, 'ranger_id' => $ranger->id]);
        $this->assertDatabaseHas('evidences', ['id' => $evidence->id, 'incident_id' => $first->id]);
        $this->assertSame('Assigned', $first->fresh()->caseStatus->name);
        $this->assertSame('Reported', $second->fresh()->caseStatus->name);
        $this->assertDatabaseCount('status_histories', 0);
    }

    /** FG-28 / TC-PBI28-01b — Cluster kosong dan hasil yang belum diproses dikecualikan. */
    public function test_empty_and_unavailable_clusters_do_not_appear_in_the_list_or_detail(): void
    {
        $first = $this->incidentAt(-6.9, 107.6, 'Reported', 'Kawasan Utara');
        $second = $this->incidentAt(-6.902, 107.602, 'Reported', 'Kawasan Timur');
        $clustering = app(IncidentClusteringService::class);
        $empty = $clustering->cluster([$first->id], 1)[0];
        $empty->incidents()->detach($first);
        $unavailable = $clustering->cluster([$second->id], 1)[0];
        $unavailable->update(['status' => 'inactive']);

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.incident-clusters.index'))
            ->assertOk()->assertSee('Belum ada cluster aktif.')
            ->assertDontSee(route('admin.incident-clusters.show', $empty))
            ->assertDontSee(route('admin.incident-clusters.show', $unavailable));
        $this->get(route('admin.incident-clusters.show', $empty))->assertNotFound();
        $this->get(route('admin.incident-clusters.show', $unavailable))->assertNotFound();
    }

    /** FG-28 / TC-PBI28-09a — Akses daftar dan detail memerlukan Admin aktif. */
    public function test_cluster_pages_require_an_active_admin_account(): void
    {
        $incident = $this->incidentAt(-6.9, 107.6, 'Reported', 'Kawasan Utara');
        $cluster = app(IncidentClusteringService::class)->cluster([$incident->id], 1)[0];
        $index = route('admin.incident-clusters.index');
        $detail = route('admin.incident-clusters.show', $cluster);

        $this->get($index)->assertRedirect(route('login'));
        $this->get($detail)->assertRedirect(route('login'));
        foreach ([User::factory()->ranger()->create(), User::factory()->citizen()->create()] as $user) {
            $this->actingAs($user)->get($index)->assertForbidden();
            $this->get($detail)->assertForbidden();
        }
        $inactive = User::factory()->admin()->inactive()->create();
        $this->actingAs($inactive)->get($index)->assertRedirect(route('login'));
        $this->actingAs($inactive)->get($detail)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function incidentAt(float $latitude, float $longitude, string $status, string $areaName): Incident
    {
        return Incident::factory()->create([
            'reporter_id' => User::factory()->citizen(),
            'forest_area_id' => ForestArea::factory(['name' => $areaName]),
            'case_status_id' => CaseStatus::where('name', $status)->sole()->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);
    }
}

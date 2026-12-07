<?php

namespace Tests\Feature;

use App\Jobs\ClusterIncidentsJob;
use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Models\User;
use App\Services\IncidentClusteringService;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class Pbi28ClusterCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private IncidentClusteringService $clustering;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CaseStatusSeeder::class, IncidentTypeSeeder::class]);
        $this->clustering = app(IncidentClusteringService::class);
        $this->admin = User::factory()->admin()->create();
    }

    /** FG-28 / TC-PBI28-07a, 07b — Tolak target tidak sah dan anggota cluster lain di server. */
    public function test_invalid_targets_and_foreign_members_are_rejected(): void
    {
        [$first, $source] = $this->cluster(-6.9);
        [$second, $target] = $this->cluster(-6.902);
        [, $far] = $this->cluster(-7.5);
        [, $inactive] = $this->cluster(-6.901);
        $inactive->update(['status' => 'inactive']);
        $revision = $this->clustering->revision();
        $url = route('admin.incident-clusters.correct', $source);
        $this->actingAs($this->admin);

        foreach ([$source->id, $far->id, $inactive->id, $inactive->id + 100] as $invalidTarget) {
            $this->postJson($url, ['operation' => 'merge', 'target_cluster_id' => $invalidTarget, 'revision' => $revision])
                ->assertUnprocessable()->assertJsonValidationErrors('target_cluster_id');
        }
        $this->postJson($url, [
            'operation' => 'move', 'target_cluster_id' => $target->id, 'incident_ids' => [$second->id], 'revision' => $revision,
        ])->assertUnprocessable()->assertJsonValidationErrors('incident_ids');

        $this->assertSame([$first->id], $source->incidents()->allRelatedIds()->all());
        $this->assertSame([$second->id], $target->incidents()->allRelatedIds()->all());
        $this->assertDatabaseCount('incident_cluster_corrections', 0);
        $this->assertSame($revision, $this->clustering->revision());
    }

    /** FG-28 / TC-PBI28-07c — Satu dari dua form dengan snapshot yang sama boleh disimpan. */
    public function test_second_admin_with_the_same_revision_cannot_overwrite_first_correction(): void
    {
        [$incident, $source] = $this->cluster(-6.9);
        [, $target] = $this->cluster(-6.902);
        [, $otherTarget] = $this->cluster(-6.903);
        $data = ['operation' => 'move', 'incident_ids' => [$incident->id], 'revision' => $this->clustering->revision()];
        $url = route('admin.incident-clusters.correct', $source);

        $this->actingAs($this->admin)->post($url, $data + ['target_cluster_id' => $target->id])
            ->assertRedirect(route('admin.incident-clusters.show', $target));
        $this->actingAs(User::factory()->admin()->create())->postJson($url, $data + ['target_cluster_id' => $otherTarget->id])
            ->assertUnprocessable()->assertJsonValidationErrors('revision');

        $this->assertSame([$target->id], $incident->clusters()->allRelatedIds()->all());
        $this->assertDatabaseCount('incident_cluster_corrections', 1);
    }

    /** FG-28 / TC-PBI28-08 — Kegagalan setelah perubahan anggota membatalkan seluruh koreksi. */
    public function test_failed_cluster_update_rolls_back_membership_aggregates_and_history(): void
    {
        [$first, $source] = $this->cluster(-6.9);
        [$second, $target] = $this->cluster(-6.902);
        $revision = $this->clustering->revision();

        IncidentCluster::updated(function (IncidentCluster $updated) use ($target): void {
            if ($updated->is($target)) {
                throw new RuntimeException('Simulasi kegagalan setelah pembaruan cluster tujuan.');
            }
        });

        $this->actingAs($this->admin)->postJson(route('admin.incident-clusters.correct', $source), [
            'operation' => 'merge', 'target_cluster_id' => $target->id, 'revision' => $revision,
        ])->assertServerError();

        $this->assertSame([$first->id], $source->incidents()->allRelatedIds()->all());
        $this->assertSame([$second->id], $target->incidents()->allRelatedIds()->all());
        $this->assertDatabaseHas('incident_clusters', ['id' => $source->id, 'status' => 'processed', 'report_count' => 1]);
        $this->assertDatabaseHas('incident_clusters', ['id' => $target->id, 'status' => 'processed', 'report_count' => 1]);
        $this->assertDatabaseHas('incidents', ['id' => $first->id, 'cluster_manually_managed' => false]);
        $this->assertDatabaseCount('incident_cluster_corrections', 0);
        $this->assertSame($revision, $this->clustering->revision());
    }

    /** FG-28 / TC-PBI28-03b, 08 — Job dan retry mempertahankan laporan yang sengaja dipisah dan cluster yang dikoreksi. */
    public function test_automatic_jobs_preserve_manual_memberships_and_archived_clusters(): void
    {
        [$first, $source] = $this->cluster(-6.9);
        [$second, $target] = $this->cluster(-6.902);
        [$third, $detached] = $this->cluster(-6.903);
        [$fresh] = $this->cluster(-6.904);
        $this->actingAs($this->admin);

        $this->post(route('admin.incident-clusters.correct', $source), [
            'operation' => 'merge', 'target_cluster_id' => $target->id, 'revision' => $this->clustering->revision(),
        ])->assertRedirect(route('admin.incident-clusters.show', $target));
        $this->post(route('admin.incident-clusters.correct', $detached), [
            'operation' => 'split', 'incident_ids' => [$third->id], 'revision' => $this->clustering->revision(),
        ])->assertRedirect(route('admin.incident-clusters.index'));

        (new ClusterIncidentsJob)->handle($this->clustering);
        (new ClusterIncidentsJob([$first->id, $second->id, $third->id, $fresh->id], 5.0))->handle($this->clustering);

        $this->assertSame([$target->id], $first->clusters()->allRelatedIds()->all());
        $this->assertSame([$target->id], $second->clusters()->allRelatedIds()->all());
        $this->assertSame([], $third->clusters()->allRelatedIds()->all());
        $this->assertCount(1, $fresh->clusters()->allRelatedIds());
        $this->assertNotSame([$target->id], $fresh->clusters()->allRelatedIds()->all());
        foreach ([$source, $detached] as $inactive) {
            $this->assertDatabaseHas('incident_clusters', [
                'id' => $inactive->id, 'status' => 'inactive', 'report_count' => 0, 'centroid_latitude' => null, 'centroid_longitude' => null,
            ]);
        }
        $this->assertDatabaseCount('incident_cluster_corrections', 2);
    }

    /** FG-28 / TC-PBI28-09a — Guest, Ranger, Citizen, dan Admin nonaktif tidak bisa menyimpan koreksi. */
    public function test_only_active_admins_can_submit_cluster_corrections(): void
    {
        [$incident, $source] = $this->cluster(-6.9);
        $url = route('admin.incident-clusters.correct', $source);
        $data = ['operation' => 'split', 'incident_ids' => [$incident->id], 'revision' => $this->clustering->revision()];

        $this->post($url, $data)->assertRedirect(route('login'));
        foreach ([User::factory()->ranger()->create(), User::factory()->citizen()->create()] as $user) {
            $this->actingAs($user)->post($url, $data)->assertForbidden();
        }
        $this->actingAs(User::factory()->admin()->inactive()->create())->post($url, $data)->assertRedirect(route('login'));
        $this->assertDatabaseCount('incident_cluster_corrections', 0);
    }

    /** @return array{Incident, IncidentCluster} */
    private function cluster(float $latitude): array
    {
        $incident = Incident::factory()->create([
            'reporter_id' => User::factory()->citizen(),
            'forest_area_id' => ForestArea::factory(),
            'case_status_id' => CaseStatus::where('name', 'Reported')->sole()->id,
            'latitude' => $latitude,
            'longitude' => 107.6,
        ]);

        return [$incident, $this->clustering->cluster([$incident->id], 1)[0]];
    }
}

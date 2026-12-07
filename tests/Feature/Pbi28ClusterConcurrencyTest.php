<?php

namespace Tests\Feature;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Models\User;
use App\Services\IncidentClusterCorrectionService;
use App\Services\IncidentClusteringService;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class Pbi28ClusterConcurrencyTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as private migrateConcurrencyDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (getenv('FG28_CONCURRENCY_TEST') !== '1' || ! in_array(DB::connection()->getDriverName(), ['pgsql', 'mysql'], true)) {
            $this->markTestSkipped('Set FG28_CONCURRENCY_TEST=1 with an isolated PostgreSQL or MySQL test database.');
        }

        $this->migrateConcurrencyDatabase();
    }

    /** FG-28 / TC-PBI28-07c — Dua proses mencoba memindahkan anggota yang sama dengan target berbeda. */
    public function test_competing_corrections_across_database_connections_have_one_winner(): void
    {
        $this->seed([RoleSeeder::class, CaseStatusSeeder::class, IncidentTypeSeeder::class]);
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $service = app(IncidentClusteringService::class);
        $incidents = collect([-6.9, -6.902, -6.903])->map(fn (float $latitude): Incident => Incident::factory()->create([
            'reporter_id' => User::factory()->citizen(),
            'forest_area_id' => ForestArea::factory(),
            'case_status_id' => CaseStatus::where('name', 'Reported')->sole()->id,
            'latitude' => $latitude,
            'longitude' => 107.6,
        ]));
        [$source, $firstTarget, $secondTarget] = $incidents->map(
            fn (Incident $incident): IncidentCluster => $service->cluster([$incident->id], 1)[0],
        )->all();
        $revision = $service->revision();
        $incidentId = $incidents[0]->id;
        $sourceId = $source->id;
        $barrier = 'fg28-correction-'.Str::uuid();
        Cache::store('database')->put($barrier, 0, 30);

        $worker = static function (int $adminId, int $targetId) use ($sourceId, $incidentId, $revision, $barrier): \Closure {
            return static function () use ($adminId, $targetId, $sourceId, $incidentId, $revision, $barrier): string {
                $cache = Cache::store('database');
                $cache->increment($barrier);
                $deadline = microtime(true) + 8;
                while ($cache->get($barrier) < 2) {
                    if (microtime(true) > $deadline) {
                        throw new RuntimeException('Neither correction can start until both workers are ready.');
                    }

                    usleep(10000);
                }

                try {
                    app(IncidentClusterCorrectionService::class)->apply(User::findOrFail($adminId), $sourceId, [
                        'operation' => 'move',
                        'target_cluster_id' => $targetId,
                        'incident_ids' => [$incidentId],
                        'revision' => $revision,
                    ]);

                    return 'saved';
                } catch (ValidationException $exception) {
                    return array_key_first($exception->errors());
                }
            };
        };

        [$first, $second] = Concurrency::driver('process')->run([
            $worker($admin->id, $firstTarget->id),
            $worker($otherAdmin->id, $secondTarget->id),
        ], timeout: 20);

        $this->assertEqualsCanonicalizing(['saved', 'revision'], [$first, $second]);
        $winner = $first === 'saved' ? $firstTarget : $secondTarget;
        $loser = $first === 'saved' ? $secondTarget : $firstTarget;
        $this->assertSame([$winner->id], $incidents[0]->clusters()->allRelatedIds()->all());
        $this->assertSame(2, $winner->fresh()->report_count);
        $this->assertSame(1, $loser->fresh()->report_count);
        $this->assertSame('inactive', $source->fresh()->status);
        $this->assertDatabaseCount('incident_cluster_corrections', 1);
    }
}

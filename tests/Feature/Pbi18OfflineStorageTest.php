<?php

namespace Tests\Feature;

use App\Enums\PatrolStatus;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\User;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pbi18OfflineStorageTest extends TestCase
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

    public function test_pwa_manifest_service_worker_and_offline_fallback_exist(): void
    {
        $this->get('/offline')
            ->assertOk()
            ->assertSee('Koneksi Internet Tidak Tersedia')
            ->assertSee('/ranger/patroli');

        $manifestPath = public_path('manifest.webmanifest');
        $swPath = public_path('sw.js');

        $this->assertFileExists($manifestPath);
        $this->assertFileExists($swPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertSame('/ranger', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
    }

    public function test_pwa_metadata_and_connectivity_badge_render_only_for_ranger(): void
    {
        $ranger = User::factory()->ranger()->create();
        $citizen = User::factory()->citizen()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($ranger)
            ->get(route('ranger.home'))
            ->assertOk()
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('name="fg-user-id" content="'.$ranger->id.'"', false)
            ->assertSee('name="fg-user-role" content="ranger"', false)
            ->assertSee('data-connectivity-badge', false)
            ->assertSee('Status Penyimpanan Lokal (Offline)');

        $this->actingAs($citizen)
            ->get(route('citizen.home'))
            ->assertOk()
            ->assertDontSee('manifest.webmanifest', false)
            ->assertDontSee('fg-user-role', false)
            ->assertDontSee('data-connectivity-badge', false);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('manifest.webmanifest', false)
            ->assertDontSee('fg-user-role', false)
            ->assertDontSee('data-connectivity-badge', false);
    }

    public function test_offline_bootstrap_requires_ranger_and_isolates_reference_data_per_ranger(): void
    {
        $rangerA = User::factory()->ranger()->create();
        $rangerB = User::factory()->ranger()->create();
        $citizen = User::factory()->citizen()->create();
        $admin = User::factory()->admin()->create();

        $area = ForestArea::firstOrFail();
        $checkpoint = Checkpoint::factory()->for($area)->create();

        $patrolA = Patrol::factory()->for($rangerA, 'ranger')->for($area)->create(['status' => PatrolStatus::Assigned]);
        $patrolA->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $checkpoint->id,
            'sequence' => 1,
        ]);

        $patrolB = Patrol::factory()->for($rangerB, 'ranger')->for($area)->create(['status' => PatrolStatus::InProgress]);

        $incidentA = Incident::factory()->for($area)->for(IncidentType::firstOrFail())->create();
        IncidentAssignment::create([
            'incident_id' => $incidentA->id,
            'ranger_id' => $rangerA->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);

        $this->get(route('ranger.offline.bootstrap'))->assertRedirect(route('login'));
        $this->actingAs($citizen)->getJson(route('ranger.offline.bootstrap'))->assertForbidden();
        $this->actingAs($admin)->getJson(route('ranger.offline.bootstrap'))->assertForbidden();

        $response = $this->actingAs($rangerA)->getJson(route('ranger.offline.bootstrap'));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('user.id', $rangerA->id)
            ->assertJsonPath('user.role', 'ranger')
            ->assertJsonCount(1, 'patrols')
            ->assertJsonPath('patrols.0.id', $patrolA->id)
            ->assertJsonPath('patrols.0.checkpoints.0.checkpoint_id', $checkpoint->id)
            ->assertJsonCount(1, 'assigned_cases')
            ->assertJsonPath('assigned_cases.0.id', $incidentA->id);

        $patrolIds = collect($response->json('patrols'))->pluck('id')->all();
        $this->assertNotContains($patrolB->id, $patrolIds);
        $this->assertNotEmpty($response->json('incident_types'));
        $this->assertNotEmpty($response->json('forest_areas'));
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ObservationCategory;
use App\Enums\PatrolStatus;
use App\Models\Checkpoint;
use App\Models\Evidence;
use App\Models\ForestArea;
use App\Models\Observation;
use App\Models\Patrol;
use App\Models\PatrolTrack;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class Pbi21PatrolHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    #[TestDox('TC21-01: Guest cannot access ranger or admin patrol history routes')]
    public function test_tc21_01_guest_cannot_access_patrol_history(): void
    {
        $patrol = Patrol::factory()->completed()->create();

        $this->get(route('ranger.patrols.index'))->assertRedirect(route('login'));
        $this->get(route('ranger.patrols.show', $patrol))->assertRedirect(route('login'));
        $this->get(route('admin.patrols.index'))->assertRedirect(route('login'));
        $this->get(route('admin.patrols.show', $patrol))->assertRedirect(route('login'));

        $this->getJson(route('ranger.patrols.show', $patrol))->assertUnauthorized();
        $this->getJson(route('admin.patrols.tracks.index', $patrol))->assertUnauthorized();
    }

    #[TestDox('TC21-02: Other ranger, citizen, and wrong roles cannot inspect another ranger patrol history')]
    public function test_tc21_02_enforces_rbac_and_ranger_isolation_on_patrol_history(): void
    {
        $ownerRanger = User::factory()->ranger()->create();
        $otherRanger = User::factory()->ranger()->create();
        $citizen = User::factory()->citizen()->create();

        $completedPatrol = Patrol::factory()->completed()->for($ownerRanger, 'ranger')->create([
            'code' => 'P-HIST-01',
        ]);

        // Citizen ditolak pada rute ranger & admin (HTTP 403 Forbidden)
        $this->actingAs($citizen)->get(route('ranger.patrols.index'))->assertForbidden();
        $this->actingAs($citizen)->get(route('ranger.patrols.show', $completedPatrol))->assertForbidden();
        $this->actingAs($citizen)->get(route('admin.patrols.index'))->assertForbidden();
        $this->actingAs($citizen)->get(route('admin.patrols.show', $completedPatrol))->assertForbidden();

        // Ranger ditolak mengakses halaman audit admin (HTTP 403 Forbidden)
        $this->actingAs($otherRanger)->get(route('admin.patrols.index'))->assertForbidden();
        $this->actingAs($otherRanger)->get(route('admin.patrols.show', $completedPatrol))->assertForbidden();

        // Ranger lain tidak melihat riwayat milik ranger A & ditolak mengakses detailnya tanpa membocorkan metadata
        $this->actingAs($otherRanger)->get(route('ranger.patrols.index'))
            ->assertOk()
            ->assertDontSee($completedPatrol->code);
        $this->actingAs($otherRanger)->get(route('ranger.patrols.show', $completedPatrol))
            ->assertNotFound()
            ->assertDontSee($completedPatrol->code);
    }

    #[TestDox('TC21-03 & TC21-04: Ranger index separates active assignments from completed patrol history')]
    public function test_tc21_03_and_tc21_04_ranger_history_only_includes_completed_patrols(): void
    {
        $ranger = User::factory()->ranger()->create();
        $area = ForestArea::factory()->create(['name' => 'Blok Cikole']);

        $assigned = Patrol::factory()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-ASSIGNED-01',
        ]);
        $inProgress = Patrol::factory()->inProgress()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-ACTIVE-01',
        ]);
        $completed = Patrol::factory()->completed()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-DONE-01',
            'total_distance_km' => 6.400,
        ]);

        $checkpoint = Checkpoint::factory()->for($area)->create();
        $completed->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $checkpoint->id,
            'sequence' => 1,
            'visited_at' => now('UTC')->subMinutes(30),
        ]);

        $response = $this->actingAs($ranger)->get(route('ranger.patrols.index'));

        $response->assertOk()
            ->assertSee('Ditugaskan kepada saya')
            ->assertSee('Riwayat patroli saya')
            ->assertSee('6,4 km')
            ->assertViewHas('assignedPatrols', fn ($items) => $items->pluck('id')->all() === [$inProgress->id, $assigned->id])
            ->assertViewHas('completedPatrols', fn ($items) => $items->pluck('id')->all() === [$completed->id]);
    }

    #[TestDox('TC21-05: Admin can view and filter all completed patrol histories across rangers')]
    public function test_tc21_05_admin_can_view_and_filter_completed_patrol_histories(): void
    {
        $admin = User::factory()->admin()->create();
        $rangerA = User::factory()->ranger()->create(['name' => 'Budi Santoso']);
        $rangerB = User::factory()->ranger()->create(['name' => 'Rini Hartati']);
        $areaA = ForestArea::factory()->create(['name' => 'Blok Situgunung']);
        $areaB = ForestArea::factory()->create(['name' => 'Blok Burangrang']);

        $doneA = Patrol::factory()->completed()->for($rangerA, 'ranger')->for($areaA)->create([
            'code' => 'P-ADM-DONE-A',
            'ended_at' => now('UTC')->subHours(2),
            'total_distance_km' => 5.800,
        ]);
        $doneB = Patrol::factory()->completed()->for($rangerB, 'ranger')->for($areaB)->create([
            'code' => 'P-ADM-DONE-B',
            'ended_at' => now('UTC')->subHour(),
            'total_distance_km' => 7.900,
        ]);
        $active = Patrol::factory()->inProgress()->for($rangerA, 'ranger')->for($areaA)->create([
            'code' => 'P-ADM-ACTIVE',
        ]);

        // Tanpa filter: semua patroli terlihat
        $this->actingAs($admin)->get(route('admin.patrols.index'))
            ->assertOk()
            ->assertSee($doneA->code)
            ->assertSee($doneB->code)
            ->assertSee($active->code);

        // Filter Riwayat Selesai: hanya patroli completed terurut dari yang paling baru selesai
        $this->actingAs($admin)->get(route('admin.patrols.index', ['status' => PatrolStatus::Completed->value]))
            ->assertOk()
            ->assertSeeInOrder([$doneB->code, $doneA->code])
            ->assertSee('7,9 km')
            ->assertSee('5,8 km')
            ->assertDontSee($active->code);

        // Filter berdasarkan area hutan & pencarian nama ranger
        $this->actingAs($admin)->get(route('admin.patrols.index', [
            'status' => 'completed',
            'forest_area_id' => $areaB->id,
            'q' => 'Rini',
        ]))
            ->assertOk()
            ->assertSee($doneB->code)
            ->assertDontSee($doneA->code);
    }

    #[TestDox('TC21-06 & TC21-07: Completed patrol detail shows duration, distance, tracks, and visited/unvisited checkpoints')]
    public function test_tc21_06_and_tc21_07_completed_detail_displays_metrics_tracks_and_checkpoints(): void
    {
        $ranger = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();
        $area = ForestArea::factory()->create(['name' => 'Blok Cikole']);

        $startedAt = CarbonImmutable::parse('2026-10-11 00:00:00', 'UTC');
        $endedAt = $startedAt->addHour()->addMinutes(15)->addSeconds(30);

        $patrol = Patrol::factory()->completed()->for($ranger, 'ranger')->for($admin, 'creator')->for($area)->create([
            'code' => 'P-DETAIL-100',
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'total_distance_km' => 6.400,
        ]);

        $cp1 = Checkpoint::factory()->for($area)->create(['code' => 'CP-01', 'name' => 'Pos Jaga Timur']);
        $cp2 = Checkpoint::factory()->for($area)->create(['code' => 'CP-02', 'name' => 'Pos Mata Air']);

        $patrol->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $cp1->id,
            'sequence' => 1,
            'visited_at' => $startedAt->addMinutes(25),
            'latitude' => -6.8123456,
            'longitude' => 107.6123456,
        ]);
        $patrol->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $cp2->id,
            'sequence' => 2,
            'visited_at' => null,
        ]);

        PatrolTrack::factory()->for($patrol)->count(3)->create();

        foreach ([[$ranger, 'ranger.patrols.show'], [$admin, 'admin.patrols.show']] as [$user, $routeName]) {
            $this->actingAs($user)->get(route($routeName, $patrol))
                ->assertOk()
                ->assertSee('Selesai')
                ->assertSee('01:15:30')
                ->assertSee('6,4 km')
                ->assertSee('1/2')
                ->assertSee('Pos Jaga Timur')
                ->assertSee('Sudah dikunjungi')
                ->assertSee('Pos Mata Air')
                ->assertSee('Belum dikunjungi')
                ->assertDontSee('Checkpoint berikutnya')
                ->assertDontSee('data-gps-indicator', false);
        }

        $this->actingAs($admin)->getJson(route('admin.patrols.tracks.index', $patrol))
            ->assertOk()
            ->assertJsonPath('patrol_id', $patrol->id)
            ->assertJsonCount(3, 'tracks');
    }

    #[TestDox('TC21-08: Observation notes and protected evidence photos load securely for ranger and admin')]
    public function test_tc21_08_completed_patrol_observation_evidence_loads_via_protected_route(): void
    {
        Storage::fake('private');
        config(['filesystems.evidence_disk' => 'private']);

        $ranger = User::factory()->ranger()->create();
        $otherRanger = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();
        $patrol = Patrol::factory()->completed()->for($ranger, 'ranger')->for($admin, 'creator')->create();

        $observation = Observation::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'patrol_id' => $patrol->id,
            'category' => ObservationCategory::ForestCondition,
            'description' => 'Kondisi vegetasi rapat dan aman terkendali.',
            'latitude' => -6.8200000,
            'longitude' => 107.6200000,
            'observed_at' => now('UTC')->subHours(2),
        ]);

        $filePath = 'evidences/observations/sample-hist.jpg';
        Storage::disk('private')->put($filePath, 'fake-image-content');

        $evidence = Evidence::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'observation_id' => $observation->id,
            'uploaded_by' => $ranger->id,
            'file_path' => $filePath,
            'mime_type' => 'image/jpeg',
            'file_size' => 18,
            'latitude' => -6.8200000,
            'longitude' => 107.6200000,
            'captured_at' => now('UTC')->subHours(2),
        ]);

        $evidenceUrl = route('evidence.show', $evidence);

        $this->actingAs($ranger)->get(route('ranger.patrols.show', $patrol))
            ->assertOk()
            ->assertSee('Kondisi vegetasi rapat dan aman terkendali.')
            ->assertSee($evidenceUrl, false);

        $this->actingAs($admin)->get(route('admin.patrols.show', $patrol))
            ->assertOk()
            ->assertSee('Kondisi vegetasi rapat dan aman terkendali.')
            ->assertSee($evidenceUrl, false);

        $this->actingAs($ranger)->get($evidenceUrl)->assertRedirect();
        $this->actingAs($admin)->get($evidenceUrl)->assertRedirect();
        $this->actingAs($otherRanger)->get($evidenceUrl)->assertForbidden();
    }
}

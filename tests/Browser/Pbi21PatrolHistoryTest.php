<?php

namespace Tests\Browser;

use App\Enums\ObservationCategory;
use App\Models\Checkpoint;
use App\Models\Evidence;
use App\Models\ForestArea;
use App\Models\Observation;
use App\Models\Patrol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DuskTestCase;

class Pbi21PatrolHistoryTest extends DuskTestCase
{
    use DatabaseMigrations;

    #[TestDox('TC21-01 & TC21-02: Guest redirected to login and unauthorized roles blocked from patrol history')]
    public function test_tc21_01_and_tc21_02_guest_and_unauthorized_roles_cannot_access_history(): void
    {
        $this->seed(RoleSeeder::class);
        $ownerRanger = User::factory()->ranger()->create();
        $otherRanger = User::factory()->ranger()->create();
        $citizen = User::factory()->citizen()->create();
        $patrol = Patrol::factory()->completed()->for($ownerRanger, 'ranger')->create([
            'code' => 'P-DUSK-ISO',
        ]);

        $this->browse(function (Browser $browser) use ($otherRanger, $citizen, $patrol): void {
            $browser->logout()
                ->visitRoute('ranger.patrols.index')
                ->assertRouteIs('login');

            $browser->loginAs($citizen)
                ->visit('/ranger/patroli/'.$patrol->id)
                ->assertSee('403')
                ->assertSee('Akses ditolak');

            $browser->loginAs($otherRanger)
                ->visitRoute('ranger.patrols.index')
                ->assertSee('Riwayat patroli saya')
                ->assertDontSee($patrol->code);
        });
    }

    #[TestDox('TC21-03, TC21-04, TC21-06, TC21-07 & TC21-08: Ranger views history section and opens completed detail with map, checkpoints, and evidence')]
    public function test_tc21_03_to_tc21_08_ranger_history_and_detail_rendering(): void
    {
        $this->seed(RoleSeeder::class);
        $ranger = User::factory()->ranger()->create();
        $admin = User::factory()->admin()->create();
        $area = ForestArea::factory()->create([
            'name' => 'Blok Cikole',
            'center_lat' => -6.8050000,
            'center_lng' => 107.6450000,
        ]);

        $activePatrol = Patrol::factory()->inProgress()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-AKTIF-99',
        ]);

        $startedAt = CarbonImmutable::parse('2026-10-11 00:00:00', 'UTC');
        $endedAt = $startedAt->addHour()->addMinutes(15)->addSeconds(30);

        $completedPatrol = Patrol::factory()->completed()->for($ranger, 'ranger')->for($admin, 'creator')->for($area)->create([
            'code' => 'P-RIWAYAT-100',
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'total_distance_km' => 6.400,
        ]);

        $cpVisited = Checkpoint::factory()->for($area)->create([
            'code' => 'CP-01',
            'name' => 'Pos Jaga Timur',
            'latitude' => -6.8050000,
            'longitude' => 107.6450000,
        ]);
        $cpMissed = Checkpoint::factory()->for($area)->create([
            'code' => 'CP-02',
            'name' => 'Pos Mata Air',
            'latitude' => -6.8090000,
            'longitude' => 107.6490000,
        ]);

        $completedPatrol->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $cpVisited->id,
            'sequence' => 1,
            'visited_at' => $startedAt->addMinutes(20),
            'latitude' => -6.8050000,
            'longitude' => 107.6450000,
        ]);
        $completedPatrol->patrolCheckpoints()->create([
            'client_uuid' => (string) Str::uuid(),
            'checkpoint_id' => $cpMissed->id,
            'sequence' => 2,
            'visited_at' => null,
        ]);

        $completedPatrol->tracks()->create([
            'client_uuid' => (string) Str::uuid(),
            'latitude' => -6.8050000,
            'longitude' => 107.6450000,
            'recorded_at' => $startedAt->addMinutes(5),
        ]);
        $completedPatrol->tracks()->create([
            'client_uuid' => (string) Str::uuid(),
            'latitude' => -6.8080000,
            'longitude' => 107.6480000,
            'recorded_at' => $startedAt->addMinutes(40),
        ]);

        $observation = Observation::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'patrol_id' => $completedPatrol->id,
            'category' => ObservationCategory::WildlifeFinding,
            'description' => 'Jejak satwa liar teramati dekat jalur patroli.',
            'latitude' => -6.8065000,
            'longitude' => 107.6465000,
            'observed_at' => $startedAt->addMinutes(30),
        ]);

        Storage::disk('private')->put('evidences/observations/dusk-hist.jpg', 'img');
        $evidence = Evidence::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'observation_id' => $observation->id,
            'uploaded_by' => $ranger->id,
            'file_path' => 'evidences/observations/dusk-hist.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 3,
            'latitude' => -6.8065000,
            'longitude' => 107.6465000,
            'captured_at' => $startedAt->addMinutes(30),
        ]);

        $this->browse(function (Browser $browser) use ($ranger, $activePatrol, $completedPatrol, $evidence): void {
            $browser->loginAs($ranger)
                ->visitRoute('ranger.patrols.index')
                ->waitFor('[data-patrol-history]')
                ->assertSeeIn('[data-patrol-assignments]', $activePatrol->code)
                ->assertDontSeeIn('[data-patrol-history]', $activePatrol->code)
                ->assertSeeIn('[data-patrol-history]', $completedPatrol->code)
                ->assertSeeIn('[data-patrol-history]', '6,4 km')
                ->assertSeeIn('[data-patrol-history]', 'Selesai')
                ->click('[data-history-card="'.$completedPatrol->code.'"] a')
                ->waitForText('Peta Rute Patroli')
                ->assertSeeIn('strong', 'Selesai')
                ->assertSeeIn('[data-patrol-duration]', '01:15:30')
                ->assertSeeIn('[data-patrol-distance]', '6,4 km')
                ->assertSeeIn('[data-patrol-tracks-count]', '2')
                ->assertSeeIn('[data-patrol-checkpoint-kpi]', '1/2')
                ->assertMissing('[data-gps-indicator]')
                ->assertPresent('#patrol-map.leaflet-container')
                ->waitFor('#patrol-map svg.leaflet-zoom-animated path')
                ->assertSeeIn('[data-checkpoints-card]', 'Pos Jaga Timur')
                ->assertSeeIn('[data-checkpoints-card]', 'Sudah dikunjungi')
                ->assertSeeIn('[data-checkpoints-card]', 'Pos Mata Air')
                ->assertSeeIn('[data-checkpoints-card]', 'Belum dikunjungi')
                ->assertDontSeeIn('[data-checkpoints-card]', 'Checkpoint berikutnya')
                ->assertSeeIn('[data-observations-list]', 'Jejak satwa liar teramati dekat jalur patroli.')
                ->assertPresent('[data-observations-list] a[href$="/bukti/'.$evidence->id.'"]');
        });
    }

    #[TestDox('TC21-05: Admin can filter completed patrol histories and inspect route detail in browser')]
    public function test_tc21_05_admin_filters_and_audits_completed_patrol_history(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->admin()->create();
        $ranger = User::factory()->ranger()->create(['name' => 'Budi Santoso']);
        $area = ForestArea::factory()->create(['name' => 'Blok Burangrang']);

        $active = Patrol::factory()->inProgress()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-ADM-LIVE',
        ]);
        $done = Patrol::factory()->completed()->for($ranger, 'ranger')->for($area)->create([
            'code' => 'P-ADM-HIST',
            'total_distance_km' => 5.800,
        ]);

        $done->tracks()->create([
            'client_uuid' => (string) Str::uuid(),
            'latitude' => -6.7800000,
            'longitude' => 107.5500000,
            'recorded_at' => now('UTC')->subMinutes(30),
        ]);
        $done->tracks()->create([
            'client_uuid' => (string) Str::uuid(),
            'latitude' => -6.7850000,
            'longitude' => 107.5550000,
            'recorded_at' => now('UTC')->subMinutes(15),
        ]);

        $this->browse(function (Browser $browser) use ($admin, $active, $done): void {
            $browser->loginAs($admin)
                ->visitRoute('admin.patrols.index')
                ->waitFor('[data-admin-patrol-table]')
                ->assertSeeIn('[data-admin-patrol-table]', $active->code)
                ->assertSeeIn('[data-admin-patrol-table]', $done->code)
                ->clickLink('Riwayat Selesai')
                ->waitFor('[data-admin-patrol-table]')
                ->assertSeeIn('[data-admin-patrol-table]', $done->code)
                ->assertSeeIn('[data-admin-patrol-table]', '5,8 km')
                ->assertDontSeeIn('[data-admin-patrol-table]', $active->code)
                ->clickLink($done->code)
                ->waitFor('#patrol-map.leaflet-container')
                ->assertSee('Selesai')
                ->assertSeeIn('[data-patrol-distance]', '5,8 km')
                ->waitFor('#patrol-map svg.leaflet-zoom-animated path');
        });
    }
}

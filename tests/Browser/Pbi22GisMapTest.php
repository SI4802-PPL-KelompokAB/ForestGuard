<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\Checkpoint;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Patrol;
use App\Models\PatrolTrack;
use App\Models\RiskLevel;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\DuskTestCase;

class Pbi22GisMapTest extends DuskTestCase
{
    /** @var list<int> */
    private array $createdIncidentIds = [];

    /** @var list<int> */
    private array $createdPatrolIds = [];

    /** @var list<int> */
    private array $createdCheckpointIds = [];

    protected function tearDown(): void
    {
        if ($this->createdIncidentIds !== []) {
            Incident::whereIn('id', $this->createdIncidentIds)->delete();
            $this->createdIncidentIds = [];
        }

        if ($this->createdPatrolIds !== []) {
            PatrolTrack::whereIn('patrol_id', $this->createdPatrolIds)->delete();
            Patrol::whereIn('id', $this->createdPatrolIds)->delete();
            $this->createdPatrolIds = [];
        }

        if ($this->createdCheckpointIds !== []) {
            Checkpoint::whereIn('id', $this->createdCheckpointIds)->forceDelete();
            $this->createdCheckpointIds = [];
        }

        parent::tearDown();
    }

    #[TestDox('TC22-01: Guest is redirected to login when opening GIS Map')]
    public function test_tc22_01_guest_redirected_from_gis_map(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->logout()
                ->visitRoute('admin.gis.index')
                ->assertRouteIs('login');
        });
    }

    #[TestDox('TC22-02 to TC22-08: Admin explores GIS Map layers, heatmap toggle, dynamic filters, incident popup, and Buka kasus navigation')]
    public function test_tc22_02_to_tc22_08_admin_gis_map_layers_filters_heatmap_and_popup(): void
    {
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $citizen = User::where('email', 'citizen1@forestguard.test')->firstOrFail();
        $area = ForestArea::query()->where('name', 'Taman Hutan Raya Ir. H. Djuanda')->first()
            ?? ForestArea::query()->firstOrFail();

        $fireType = IncidentType::where('name', 'Kebakaran hutan')->firstOrFail();
        $loggingType = IncidentType::where('name', 'Dugaan illegal logging')->firstOrFail();
        $verifiedStatus = CaseStatus::where('name', 'Verified')->firstOrFail();
        $resolvedStatus = CaseStatus::where('name', 'Resolved')->firstOrFail();
        $rejectedStatus = CaseStatus::where('name', 'Rejected')->firstOrFail();
        $highRisk = RiskLevel::where('name', 'Tinggi')->firstOrFail();
        $mediumRisk = RiskLevel::where('name', 'Sedang')->firstOrFail();

        $checkpoint = Checkpoint::factory()->for($area)->create([
            'code' => 'CP-GIS-'.Str::upper(Str::random(4)),
            'name' => 'Pos GIS Uji',
            'latitude' => -6.8560000,
            'longitude' => 107.6320000,
        ]);
        $this->createdCheckpointIds[] = $checkpoint->id;

        $patrol = Patrol::factory()->completed()->for($ranger, 'ranger')->for($admin, 'creator')->for($area)->create([
            'code' => 'P-GIS-'.Str::upper(Str::random(5)),
            'total_distance_km' => 1.500,
        ]);
        $this->createdPatrolIds[] = $patrol->id;

        PatrolTrack::factory()->for($patrol)->create(['latitude' => -6.8560000, 'longitude' => 107.6320000]);
        PatrolTrack::factory()->for($patrol)->create(['latitude' => -6.8590000, 'longitude' => 107.6350000]);

        $incFire = Incident::factory()->create([
            'code' => 'FG-GISF-'.Str::upper(Str::random(4)),
            'reporter_id' => $citizen->id,
            'incident_type_id' => $fireType->id,
            'case_status_id' => $verifiedStatus->id,
            'risk_level_id' => $highRisk->id,
            'forest_area_id' => $area->id,
            'latitude' => -7.1500000,
            'longitude' => 107.4500000,
            'occurred_at' => now('UTC')->subMinutes(30),
        ]);
        $this->createdIncidentIds[] = $incFire->id;

        $incLog = Incident::factory()->create([
            'code' => 'FG-GISL-'.Str::upper(Str::random(4)),
            'reporter_id' => $citizen->id,
            'incident_type_id' => $loggingType->id,
            'case_status_id' => $resolvedStatus->id,
            'risk_level_id' => $mediumRisk->id,
            'forest_area_id' => $area->id,
            'latitude' => -6.7100000,
            'longitude' => 106.5500000,
            'occurred_at' => now('UTC')->subHour(),
        ]);
        $this->createdIncidentIds[] = $incLog->id;

        $this->browse(function (Browser $browser) use ($checkpoint, $fireType, $resolvedStatus, $rejectedStatus, $incFire, $incLog): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.gis.index')
                ->waitFor('#gis-map.leaflet-container')
                ->waitFor('[data-incident-marker="'.$incFire->code.'"]')
                ->assertPresent('[data-incident-marker="'.$incLog->code.'"]')
                ->assertPresent('[data-checkpoint-marker="'.$checkpoint->code.'"]')
                ->assertPresent('#gis-map path.gis-route-line')
                ->assertPresent('#gis-map path.gis-area-polygon')
                ->assertMissing('[data-heatmap-canvas]');

            // TC22-03: Aktifkan layer Peta risiko (Heatmap)
            $browser->check('input[data-gis-layer="heatmap"]')
                ->waitFor('[data-heatmap-canvas]')
                ->assertVisible('[data-gis-heatmap-legend]');

            // TC22-08: Matikan layer Rute dan Checkpoint tanpa reload
            $browser->uncheck('input[data-gis-layer="routes"]')
                ->uncheck('input[data-gis-layer="checkpoints"]')
                ->waitUntilMissing('#gis-map path.gis-route-line')
                ->assertMissing('[data-checkpoint-marker="'.$checkpoint->code.'"]');

            // Nyalakan lagi Rute dan Checkpoint
            $browser->check('input[data-gis-layer="routes"]')
                ->check('input[data-gis-layer="checkpoints"]')
                ->waitFor('#gis-map path.gis-route-line')
                ->waitFor('[data-checkpoint-marker="'.$checkpoint->code.'"]');

            // TC22-04: Filter Tipe insiden = Kebakaran hutan
            $browser->select('incident_type_id', (string) $fireType->id)
                ->waitUntilMissing('[data-incident-marker="'.$incLog->code.'"]')
                ->assertPresent('[data-incident-marker="'.$incFire->code.'"]');

            // TC22-05: Filter kombinasi menyembunyikan kedua marker, lalu filter status Resolved
            $browser->select('case_status_id', (string) $rejectedStatus->id)
                ->waitUntilMissing('[data-incident-marker="'.$incFire->code.'"]')
                ->assertMissing('[data-incident-marker="'.$incLog->code.'"]')
                ->select('incident_type_id', '')
                ->select('case_status_id', (string) $resolvedStatus->id)
                ->waitFor('[data-incident-marker="'.$incLog->code.'"]')
                ->assertMissing('[data-incident-marker="'.$incFire->code.'"]');

            // Reset filter & uji TC22-06 + TC22-07: Klik marker -> Popup & Buka kasus
            $browser->click('[data-gis-reset]')
                ->waitFor('[data-incident-marker="'.$incFire->code.'"]')
                ->click('[data-incident-marker="'.$incFire->code.'"]')
                ->waitFor('[data-gis-popup-open-case]')
                ->assertSeeIn('.leaflet-popup-content', $incFire->code)
                ->assertVisible('[data-gis-selected-incident]')
                ->click('[data-gis-open-case]')
                ->waitForLocation('/admin/kasus/'.$incFire->id)
                ->assertSee($incFire->code);
        });
    }
}

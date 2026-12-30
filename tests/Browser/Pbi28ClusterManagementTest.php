<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentCluster;
use App\Models\User;
use App\Services\IncidentClusteringService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\DuskTestCase;

class Pbi28ClusterManagementTest extends DuskTestCase
{
    use DatabaseTruncation;
    use PreservesIncidentTestData;

    private const REVIEW_PBI = 'PBI-28';

    private const REVIEW_TABLES = [
        'incident_clusters', 'incident_cluster_incident', 'incident_cluster_corrections',
        'incident_cluster_state', 'incident_assignments', 'evidences',
    ];

    /** FG-28 / TC-PBI28-01a — Admin menelusuri cluster dan laporan dari Dasbor. */
    public function test_admin_reviews_a_cluster_and_opens_an_individual_member_report(): void
    {
        $first = $this->incidentAt(-6.9, 107.6, 'Assigned');
        $second = $this->incidentAt(-6.902, 107.602, 'Reported');
        $secondArea = ForestArea::factory()->create(['name' => 'Kawasan Timur']);
        $second->update(['forest_area_id' => $secondArea->id]);
        $cluster = app(IncidentClusteringService::class)->cluster([$first->id, $second->id], 1)[0];
        $cluster->update(['report_count' => 99]);
        $ranger = User::where('email', 'ranger1@forestguard.test')->sole();
        $first->assignments()->create([
            'ranger_id' => $ranger->id,
            'assigned_by' => User::where('email', 'admin@forestguard.test')->sole()->id,
            'assigned_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($cluster, $first, $second, $ranger, $secondArea): void {
            $browser->loginAsAdmin()
                ->clickLink('Lihat cluster insiden')
                ->waitForRoute('admin.incident-clusters.index')
                ->assertSee($first->forestArea->name)
                ->assertSee($secondArea->name)
                ->clickLink('Detail cluster #'.$cluster->id)
                ->waitForRoute('admin.incident-clusters.show', $cluster)
                ->assertSeeIn('@cluster-centroid', '-6.9010000, 107.6010000')
                ->assertSeeIn('@cluster-member-count', '2 laporan')
                ->assertSee($secondArea->name)
                ->assertSee('Assigned · 1 laporan')
                ->assertSee('Reported · 1 laporan')
                ->assertSee($ranger->name)
                ->assertSee('Belum ditugaskan')
                ->assertSeeLink($second->code)
                ->clickLink($first->code)
                ->waitForRoute('admin.incidents.show', $first)
                ->assertSee('Foto Bukti')
                ->back()
                ->waitForRoute('admin.incident-clusters.show', $cluster)
                ->refresh()
                ->waitFor('@cluster-member-count')
                ->assertSeeIn('@cluster-member-count', '2 laporan')
                ->assertSee($ranger->name)
                ->assertSeeLink($first->code)
                ->assertSeeLink($second->code);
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

    /** FG-28 / TC-PBI28-01a, 01b — Daftar menampilkan cluster yang tersedia untuk ditinjau. */
    public function test_cluster_list_excludes_inactive_and_empty_clusters_and_their_details_return_404(): void
    {
        $reported = $this->incidentAt(-6.9, 107.6, 'Reported');
        $inactiveMember = $this->incidentAt(-7.0, 107.6, 'Reported');
        $detachedMember = $this->incidentAt(-7.1, 107.6, 'Reported');
        [$active, $inactive, $empty] = app(IncidentClusteringService::class)
            ->cluster([$reported->id, $inactiveMember->id, $detachedMember->id], 1);
        $inactive->update(['status' => 'inactive']);
        $empty->incidents()->detach($detachedMember);

        $this->browse(function (Browser $browser) use ($active, $inactive, $empty, $reported): void {
            $browser->loginAsAdmin()
                ->clickLink('Lihat cluster insiden')
                ->waitForRoute('admin.incident-clusters.index')
                ->assertSeeLink('Detail cluster #'.$active->id)
                ->assertSeeLink($reported->code)
                ->assertDontSeeLink('Detail cluster #'.$inactive->id)
                ->assertDontSeeLink('Detail cluster #'.$empty->id)
                ->visitRoute('admin.incident-clusters.show', $inactive)
                ->assertSee('404')
                ->visitRoute('admin.incident-clusters.show', $empty)
                ->assertSee('404');
        });
    }

    /** FG-28 / TC-PBI28-01a — Marker centroid di peta membuka informasi cluster. */
    public function test_admin_can_open_the_cluster_centroid_popup_on_the_map(): void
    {
        $first = $this->incidentAt(-6.9, 107.6, 'Reported');
        $second = $this->incidentAt(-6.902, 107.602, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$first->id, $second->id], 1)[0];

        $this->browse(function (Browser $browser) use ($cluster): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.index')
                ->within('#incident-cluster-map', function (Browser $map) use ($cluster): void {
                    $centroid = '.leaflet-overlay-pane path.leaflet-interactive:nth-of-type(2)';

                    $map->waitFor($centroid)
                        ->click($centroid)
                        ->waitFor('.leaflet-popup-content')
                        ->assertSeeIn('.leaflet-popup-content', 'Centroid Cluster #'.$cluster->id)
                        ->assertSeeIn('.leaflet-popup-content', '-6.9010000, 107.6010000');
                });
        });
    }

    /** FG-28 / TC-PBI28-01a — Admin membuka detail dari halaman kedua daftar. */
    public function test_admin_can_follow_pagination_to_open_an_older_cluster(): void
    {
        $incidentIds = [];
        for ($index = 0; $index < 11; $index++) {
            $incidentIds[] = $this->incidentAt(-6.9 - ($index / 10), 107.6, 'Reported')->id;
        }
        $clusters = app(IncidentClusteringService::class)->cluster($incidentIds, 1);
        $oldestCluster = $clusters[0];
        $latestCluster = $clusters[10];
        $oldestLink = 'a[href="'.route('admin.incident-clusters.show', $oldestCluster).'"]';
        $latestLink = 'a[href="'.route('admin.incident-clusters.show', $latestCluster).'"]';
        $nextPage = 'a[href="'.route('admin.incident-clusters.index', ['page' => 2]).'"]:not([rel])';

        $this->browse(function (Browser $browser) use ($oldestCluster, $oldestLink, $latestLink, $nextPage): void {
            $browser->loginAsAdmin()->resize(1280, 900)->visitRoute('admin.incident-clusters.index')
                ->assertVisible($latestLink)
                ->assertMissing($oldestLink)
                ->click($nextPage)
                ->waitFor($oldestLink)
                ->assertQueryStringHas('page', '2')
                ->assertMissing($latestLink)
                ->click($oldestLink)
                ->waitForRoute('admin.incident-clusters.show', $oldestCluster)
                ->assertSeeIn('@cluster-member-count', '1 laporan');
        });
    }

    /** FG-28 / TC-PBI28-01a — Foto anggota berhasil dimuat dan rute bukti tetap berotorisasi. */
    public function test_admin_can_view_member_evidence_but_another_user_cannot_open_its_route(): void
    {
        $incident = $this->incidentAt(-6.9, 107.6, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$incident->id], 1)[0];
        $fixture = file_get_contents(base_path('tests/Browser/fixtures/test-photo.jpg'));
        $disk = config('filesystems.evidence_disk') === 'local' ? 'local' : 'public';
        $prefix = $disk === 'local' ? 'evidences/incident-reports' : 'evidences/incidents';
        $path = $prefix.'/dusk-pbi28-'.Str::uuid().'.jpg';
        $evidence = $incident->evidences()->create([
            'client_uuid' => Str::uuid()->toString(),
            'uploaded_by' => $incident->reporter_id,
            'file_path' => $path,
            'mime_type' => 'image/jpeg',
            'file_size' => strlen($fixture),
        ]);

        $this->assertTrue(Storage::disk($disk)->put($path, $fixture));

        try {
            $evidenceUrl = route('evidence.show', $evidence);
            $photo = 'img[src="'.$evidenceUrl.'"]';
            $photoSelector = json_encode($photo, JSON_THROW_ON_ERROR);

            $this->browse(function (Browser $browser) use ($cluster, $incident, $evidenceUrl, $photo, $photoSelector): void {
                $browser->loginAsAdmin()
                    ->visitRoute('admin.incident-clusters.show', $cluster)
                    ->clickLink($incident->code)
                    ->waitForRoute('admin.incidents.show', $incident)
                    ->scrollIntoView($photo)
                    ->waitUntil('document.querySelector('.$photoSelector.')?.naturalWidth > 0')
                    ->assertVisible($photo)
                    ->loginAsRanger()
                    ->visit($evidenceUrl)
                    ->assertSee('403');
            });
        } finally {
            Storage::disk($disk)->delete($path);
        }
    }

    /** FG-28 / TC-PBI28-09a — Guest dialihkan ke login dari daftar dan detail. */
    public function test_guest_is_redirected_to_login_from_cluster_pages(): void
    {
        $incident = $this->incidentAt(-6.9, 107.6, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$incident->id], 1)[0];

        $this->browse(function (Browser $browser) use ($cluster): void {
            $browser->logout()
                ->visitRoute('admin.incident-clusters.index')
                ->waitForRoute('login')
                ->visitRoute('admin.incident-clusters.show', $cluster)
                ->waitForRoute('login');
        });
    }

    /** FG-28 / TC-PBI28-09a — Ranger dan Citizen menerima penolakan akses. */
    #[TestWith(['ranger1@forestguard.test'])]
    #[TestWith(['citizen1@forestguard.test'])]
    public function test_non_admin_cannot_open_cluster_pages(string $email): void
    {
        $incident = $this->incidentAt(-6.9, 107.6, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$incident->id], 1)[0];
        $user = User::where('email', $email)->sole();

        $this->browse(function (Browser $browser) use ($cluster, $user): void {
            $browser->loginAs($user)
                ->visitRoute('admin.incident-clusters.index')
                ->assertSee('403')
                ->visitRoute('admin.incident-clusters.show', $cluster)
                ->assertSee('403');
        });
    }

    /** FG-28 / TC-PBI28-09a — Sesi Admin dinonaktifkan sebelum membuka detail. */
    public function test_an_admin_with_an_inactive_account_cannot_continue_reviewing_clusters(): void
    {
        $incident = $this->incidentAt(-6.9, 107.6, 'Reported');
        $cluster = app(IncidentClusteringService::class)->cluster([$incident->id], 1)[0];
        $admin = User::where('email', 'admin@forestguard.test')->sole();

        $this->browse(function (Browser $browser) use ($cluster, $admin): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incident-clusters.index')
                ->assertSeeLink('Detail cluster #'.$cluster->id);

            $admin->update(['is_active' => false]);

            $browser->clickLink('Detail cluster #'.$cluster->id)
                ->waitForRoute('login')
                ->assertSee('Akun Anda tidak aktif.')
                ->visitRoute('admin.incident-clusters.index')
                ->waitForRoute('login');
        });
    }

    /** FG-28 / TC-PBI28-02, 09b — Validasi tujuan, gabung, lalu muat ulang detail. */
    public function test_admin_corrects_a_missing_destination_and_merges_clusters(): void
    {
        [$source, $target, $first, $second, $third] = $this->correctionClusters();

        $this->browse(function (Browser $browser) use ($source, $target, $first, $second, $third): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $source)
                ->select('@cluster-operation', 'merge')->click('@cluster-save')
                ->waitForText('Pilih cluster tujuan.')
                ->select('@cluster-operation', 'merge')->select('@cluster-target', $target->id)->click('@cluster-save')
                ->waitForRoute('admin.incident-clusters.show', $target)
                ->assertSee('Perubahan cluster berhasil disimpan.')
                ->refresh()->waitFor('@cluster-member-count')
                ->assertSeeIn('@cluster-member-count', '3 laporan')
                ->assertSeeIn('@cluster-centroid', '-6.9016667, 107.6016667')
                ->assertSeeLink($first->code)->assertSeeLink($second->code)->assertSeeLink($third->code)
                ->visitRoute('admin.incident-clusters.index')
                ->assertMissing('a[href="'.route('admin.incident-clusters.show', $source).'"]');
        });
    }

    /** FG-28 / TC-PBI28-03a, 09b — Validasi anggota, pisah satu laporan, dan buka detailnya. */
    public function test_admin_corrects_missing_members_and_splits_a_report(): void
    {
        [$source, , $first, $second] = $this->correctionClusters();

        $this->browse(function (Browser $browser) use ($source, $first, $second): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $source)
                ->select('@cluster-operation', 'split')->click('@cluster-save')
                ->waitForText('Pilih minimal satu laporan anggota.')
                ->select('@cluster-operation', 'split')->check('@member-'.$first->id)->click('@cluster-save')
                ->waitForText('Perubahan cluster berhasil disimpan.')
                ->refresh()->waitFor('@cluster-member-count')
                ->assertSeeIn('@cluster-member-count', '1 laporan')
                ->assertSeeIn('@cluster-centroid', '-6.9020000, 107.6020000')
                ->assertDontSeeLink($first->code)->assertSeeLink($second->code)
                ->visitRoute('admin.incidents.show', $first)->assertSee('Foto Bukti');
        });
    }

    /** FG-28 / TC-PBI28-03b — Pisah anggota terakhir dan buka riwayat koreksi. */
    public function test_splitting_the_last_member_archives_the_cluster(): void
    {
        [, $target, , , $third] = $this->correctionClusters();

        $this->browse(function (Browser $browser) use ($target, $third): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $target)
                ->select('@cluster-operation', 'split')->check('@member-'.$third->id)->click('@cluster-save')
                ->waitForRoute('admin.incident-clusters.index')
                ->assertMissing('a[href="'.route('admin.incident-clusters.show', $target).'"]')
                ->clickLink('Riwayat koreksi cluster')
                ->waitForRoute('admin.incident-clusters.history')
                ->assertSee('Pisah Cluster #'.$target->id)->assertSee('1 laporan diproses')
                ->visitRoute('admin.dashboard')
                ->assertMissing('#cluster_id option[value="'.$target->id.'"]');
        });
    }

    /** FG-28 / TC-PBI28-04 — Muat ulang dan periksa kedua cluster setelah memindahkan satu anggota. */
    public function test_admin_moves_only_the_selected_report(): void
    {
        [$source, $target, $first, $second, $third] = $this->correctionClusters();

        $this->browse(function (Browser $browser) use ($source, $target, $first, $second, $third): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $source)
                ->select('@cluster-operation', 'move')->check('@member-'.$second->id)
                ->select('@cluster-target', $target->id)->click('@cluster-save')
                ->waitForRoute('admin.incident-clusters.show', $target)
                ->refresh()->waitFor('@cluster-member-count')
                ->assertSeeIn('@cluster-member-count', '2 laporan')
                ->assertSeeIn('@cluster-centroid', '-6.9025000, 107.6025000')
                ->assertSeeLink($second->code)->assertSeeLink($third->code)->assertDontSeeLink($first->code)
                ->visitRoute('admin.incident-clusters.show', $source)
                ->assertSeeIn('@cluster-centroid', '-6.9000000, 107.6000000')
                ->assertSeeIn('@cluster-member-count', '1 laporan')->assertSeeLink($first->code);
        });
    }

    /** FG-28 / TC-PBI28-06a, 06b — Admin melihat dampak dan membatalkan atau memilih Ranger. */
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_admin_can_confirm_or_cancel_a_merge_with_assignments(bool $confirm): void
    {
        [$source, $target, $first, , $third] = $this->correctionClusters();
        [$ranger, $otherRanger] = $this->assignCorrectionRangers($first, $third);

        $this->browse(function (Browser $browser) use ($source, $target, $first, $third, $ranger, $otherRanger, $confirm): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $source)
                ->select('@cluster-operation', 'merge')->select('@cluster-target', $target->id)->click('@cluster-save')
                ->waitFor('@assignment-impact')->assertSeeIn('@assignment-impact', $ranger->name)
                ->assertSeeIn('@assignment-impact', $otherRanger->name);

            if ($confirm) {
                $browser->select('@cluster-ranger', $ranger->id)->click('@cluster-confirm')
                    ->waitForRoute('admin.incident-clusters.show', $target)
                    ->assertSeeIn('@cluster-lead', $ranger->name)
                    ->assertSeeIn('@cluster-member-count', '3 laporan')->assertSeeLink($first->code)
                    ->assertSeeIn('tbody', $otherRanger->name);

                return;
            }

            $browser->click('@cluster-cancel')->waitForRoute('admin.incident-clusters.show', $source)
                ->assertSeeIn('@cluster-member-count', '2 laporan')->assertSeeLink($first->code)
                ->visitRoute('admin.incident-clusters.show', $target)
                ->assertSeeIn('@cluster-member-count', '1 laporan')->assertSeeLink($third->code)
                ->assertSeeIn('@cluster-lead', 'Belum dipilih');
        });
    }

    /** FG-28 / TC-PBI28-06c — Perubahan penugasan setelah pratinjau membuat konfirmasi usang. */
    public function test_admin_cannot_confirm_an_outdated_assignment_preview(): void
    {
        [$source, $target, $first, , $third] = $this->correctionClusters();
        [$ranger, $otherRanger] = $this->assignCorrectionRangers($first, $third);

        $this->browse(function (Browser $browser) use ($source, $target, $first, $ranger, $otherRanger): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $source)
                ->select('@cluster-operation', 'merge')->select('@cluster-target', $target->id)->click('@cluster-save')
                ->waitFor('@assignment-impact')->select('@cluster-ranger', $ranger->id);

            $first->assignments()->update(['ranger_id' => $otherRanger->id]);

            $browser->click('@cluster-confirm')->waitForText('Konfirmasi sudah usang.')
                ->assertSeeIn('@cluster-member-count', '2 laporan')
                ->visitRoute('admin.incident-clusters.show', $target)->assertSeeIn('@cluster-member-count', '1 laporan');
        });
    }

    /** FG-28 / TC-PBI28-07c, 09b — Dua Admin membuka form yang sama, lalu form lama ditolak. */
    public function test_second_admin_cannot_submit_an_outdated_cluster_form(): void
    {
        [$source, $target, $first, $second] = $this->correctionClusters();
        $otherAdmin = User::factory()->admin()->create();

        $this->browse(function (Browser $browser, Browser $otherBrowser) use ($source, $target, $first, $second, $otherAdmin): void {
            $browser->loginAsAdmin()->visitRoute('admin.incident-clusters.show', $source);
            $otherBrowser->loginAs($otherAdmin)->visitRoute('admin.incident-clusters.show', $source);

            $browser->select('@cluster-operation', 'move')->check('@member-'.$first->id)
                ->select('@cluster-target', $target->id)->click('@cluster-save')
                ->waitForRoute('admin.incident-clusters.show', $target)
                ->assertSeeIn('@cluster-member-count', '2 laporan');

            $otherBrowser->select('@cluster-operation', 'split')->check('@member-'.$second->id)->click('@cluster-save')
                ->waitForText('Data cluster sudah berubah.')
                ->assertSeeIn('@cluster-member-count', '1 laporan')->assertSeeLink($second->code);
        });
    }

    /** @return array{IncidentCluster, IncidentCluster, Incident, Incident, Incident} */
    private function correctionClusters(): array
    {
        $first = $this->incidentAt(-6.9, 107.6, 'Reported');
        $second = $this->incidentAt(-6.902, 107.602, 'Reported');
        $third = $this->incidentAt(-6.903, 107.603, 'Reported');
        $clustering = app(IncidentClusteringService::class);

        return [$clustering->cluster([$first->id, $second->id], 1)[0], $clustering->cluster([$third->id], 1)[0], $first, $second, $third];
    }

    /** @return array{User, User} */
    private function assignCorrectionRangers(Incident $first, Incident $third): array
    {
        $admin = User::where('email', 'admin@forestguard.test')->sole();
        $ranger = User::where('email', 'ranger1@forestguard.test')->sole();
        $otherRanger = User::where('email', 'ranger2@forestguard.test')->sole();

        $first->assignments()->create(['ranger_id' => $ranger->id, 'assigned_by' => $admin->id, 'assigned_at' => now()]);
        $third->assignments()->create(['ranger_id' => $otherRanger->id, 'assigned_by' => $admin->id, 'assigned_at' => now()]);

        return [$ranger, $otherRanger];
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

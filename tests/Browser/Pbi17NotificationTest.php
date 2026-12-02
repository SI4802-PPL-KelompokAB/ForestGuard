<?php

namespace Tests\Browser;

use App\Models\AppNotification;
use App\Models\CaseStatus;
use App\Models\Evidence;
use App\Models\ForestArea;
use App\Models\Incident;
use App\Models\IncidentAssignment;
use App\Models\IncidentType;
use App\Models\InvestigationUpdate;
use App\Models\Role;
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use App\Support\NotificationDispatcher;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * PBI-17: Notifikasi dalam aplikasi.
 *
 * TS17-01 = TC17-01, TC17-02, TC17-12; TS17-02 = TC17-03, TC17-04;
 * TS17-03 = TC17-05; TS17-04 = TC17-06..TC17-09; TS17-05 = TC17-10..TC17-11;
 * TS17-06 = TC17-13; TS17-07 = TC17-14.
 *
 * @coversNothing
 */
class Pbi17NotificationTest extends DuskTestCase
{
    /** @var list<int> */
    private array $createdUserIds = [];

    /** @var list<int> */
    private array $createdIncidentIds = [];

    /** @var list<string> */
    private array $createdIncidentClientUuids = [];

    /** @var list<string> */
    private array $createdNotificationIds = [];

    protected function tearDown(): void
    {
        try {
            $incidentIds = Incident::query()
                ->whereIn('client_uuid', $this->createdIncidentClientUuids)
                ->pluck('id')
                ->merge($this->createdIncidentIds)
                ->unique()
                ->values()
                ->all();
            $updateIds = InvestigationUpdate::query()
                ->whereIn('incident_id', $incidentIds)
                ->pluck('id');
            $evidences = Evidence::query()
                ->whereIn('incident_id', $incidentIds)
                ->orWhereIn('update_id', $updateIds)
                ->get();

            if ($evidences->isNotEmpty()) {
                Storage::disk(config('filesystems.evidence_disk', 's3'))
                    ->delete($evidences->pluck('file_path')->all());
                Evidence::query()->whereKey($evidences->modelKeys())->delete();
            }

            InvestigationUpdate::query()
                ->whereIn('incident_id', $incidentIds)
                ->delete();
            StatusHistory::query()
                ->whereIn('incident_id', $incidentIds)
                ->delete();
            IncidentAssignment::query()
                ->whereIn('incident_id', $incidentIds)
                ->delete();

            $adminIds = User::query()
                ->whereHas('role', fn ($query) => $query->where('name', Role::ADMIN))
                ->pluck('id');
            $recipientIds = $adminIds->merge($this->createdUserIds)->unique();
            $notificationIds = AppNotification::query()
                ->whereIn('user_id', $recipientIds)
                ->get()
                ->filter(fn (AppNotification $notification): bool => in_array(
                    (int) ($notification->data['incident_id'] ?? 0),
                    $incidentIds,
                    true,
                ))
                ->modelKeys();

            AppNotification::query()
                ->whereKey(array_unique([...$notificationIds, ...$this->createdNotificationIds]))
                ->delete();
            Incident::query()->whereKey($incidentIds)->delete();
            User::query()->whereKey($this->createdUserIds)->get()->each->forceDelete();
        } finally {
            parent::tearDown();
        }
    }

    public function test_tc17_01_unread_badge_shows_the_correct_count(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $this->createNotification($citizen, 'PBI17 badge unread one');
        $this->createNotification($citizen, 'PBI17 badge unread two');

        $this->browse(function (Browser $browser) use ($citizen): void {
            $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index')
                ->assertSeeIn('[dusk="notification-badge"]', '2')
                ->assertSee('2 belum dibaca');
        });
    }

    public function test_tc17_02_notifications_are_newest_first_and_unread_are_marked(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $older = $this->createNotification($citizen, 'PBI17 older notification', now()->subDay());
        $newer = $this->createNotification($citizen, 'PBI17 newest notification');

        $this->browse(function (Browser $browser) use ($citizen, $older, $newer): void {
            $browser = $this->loginAs($browser, $citizen)->visitRoute('notifications.index');
            $browser->assertPresent('[dusk="notification-item-'.$newer->id.'"]')
                ->assertPresent('[dusk="notification-item-'.$older->id.'"]')
                ->assertSeeIn('[dusk="notification-item-'.$newer->id.'"]', 'BARU')
                ->assertSeeIn('[dusk="notification-item-'.$older->id.'"]', 'BARU');

            $orderedIds = $browser->script('return Array.from(document.querySelectorAll("button[dusk^=\\"notification-item-\\"]")).map((item) => item.getAttribute("dusk"));')[0];
            $this->assertSame(
                ['notification-item-'.$newer->id, 'notification-item-'.$older->id],
                $orderedIds,
            );
        });
    }

    public function test_tc17_03_opening_case_notification_marks_read_and_opens_case(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $incident = $this->createIncident($citizen, 'Investigation/Response');
        $notification = $this->createNotification($citizen, "Laporan {$incident->code} kini berstatus Investigation/Response.", incident: $incident);

        $this->browse(function (Browser $browser) use ($citizen, $incident, $notification): void {
            $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index')
                ->click('[dusk="notification-item-'.$notification->id.'"]')
                ->waitForText($incident->code)
                ->assertPathIs('/citizen/laporan/'.$incident->id);
        });

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame(0, $citizen->notifications()->unread()->count());
    }

    public function test_tc17_04_notification_without_case_is_only_marked_read(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $notification = $this->createNotification($citizen, 'PBI17 no related case');

        $this->browse(function (Browser $browser) use ($citizen, $notification): void {
            $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index')
                ->click('[dusk="notification-item-'.$notification->id.'"]')
                ->waitForRoute('notifications.index')
                ->assertSee('Notifikasi ditandai dibaca.');
        });

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_tc17_05_mark_all_read_clears_the_users_unread_notifications(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $first = $this->createNotification($citizen, 'PBI17 mark all one');
        $second = $this->createNotification($citizen, 'PBI17 mark all two');

        $this->browse(function (Browser $browser) use ($citizen): void {
            $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index')
                ->press('Tandai semua dibaca')
                ->waitForText('Semua notifikasi telah ditandai dibaca.')
                ->assertSee('0 belum dibaca')
                ->assertMissing('[dusk="notification-badge"]');
        });

        $this->assertNotNull($first->fresh()->read_at);
        $this->assertNotNull($second->fresh()->read_at);
    }

    public function test_tc17_06_rejected_report_notifies_its_citizen_reporter(): void
    {
        $admin = $this->createUser(Role::ADMIN);
        $citizen = $this->createUser(Role::CITIZEN);
        $incident = $this->createIncident($citizen, 'Under Verification');
        $reason = 'Lokasi laporan berada di luar kawasan hutan.';

        $this->browse(function (Browser $browser) use ($admin, $citizen, $incident, $reason): void {
            $this->loginAs($browser, $admin)
                ->visitRoute('admin.incidents.show', $incident)
                ->type('reject_reason', $reason)
                ->press('Tolak Laporan Ini')
                ->waitForText('Status kasus berhasil diperbarui.');

            $browser = $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index')
                ->assertSee("Laporan {$incident->code} ditolak: {$reason}");
            $notification = $citizen->notifications()->latest('created_at')->firstOrFail();
            $browser->click('[dusk="notification-item-'.$notification->id.'"]')
                ->waitForText($reason)
                ->assertPathIs('/citizen/laporan/'.$incident->id);
        });

        $this->assertSame('Rejected', $incident->fresh()->caseStatus->name);
        $this->assertSame('incident.verification_decided', $citizen->notifications()->latest('created_at')->firstOrFail()->data['event']);
    }

    public function test_tc17_07_new_ranger_report_notifies_active_admins(): void
    {
        $ranger = $this->createUser(Role::RANGER);
        $admin = $this->createUser(Role::ADMIN);
        $incidentType = IncidentType::query()->firstOrFail();
        $forestArea = ForestArea::query()->firstOrFail();

        $this->browse(function (Browser $browser) use ($ranger, $incidentType, $forestArea): void {
            $this->loginAs($browser, $ranger)
                ->visitRoute('ranger.incidents.create')
                ->radio('incident_type_id', (string) $incidentType->id)
                ->select('forest_area_id', (string) $forestArea->id)
                ->type('description', 'PBI17 Dusk laporan Ranger baru untuk pengujian notifikasi.')
                ->attach('photo', base_path('tests/Browser/fixtures/test-photo.jpg'));

            $browser->script(<<<'JS'
                const occurredAt = document.querySelector('#occurred_at');
                occurredAt.value = occurredAt.max;
                occurredAt.dispatchEvent(new Event('input', { bubbles: true }));

                const latitude = document.querySelector('#latitude');
                const longitude = document.querySelector('#longitude');
                latitude.value = '-6.9000000';
                longitude.value = '107.6000000';
                latitude.dispatchEvent(new Event('input', { bubbles: true }));
                longitude.dispatchEvent(new Event('input', { bubbles: true }));
            JS);

            $clientUuid = $browser->value('#client_uuid');
            if (! is_string($clientUuid) || $clientUuid === '') {
                throw new \RuntimeException('Client UUID laporan Ranger tidak ditemukan pada form.');
            }

            $this->createdIncidentClientUuids[] = $clientUuid;
            $browser->press('Kirim Laporan')
                ->waitForText('Laporan insiden berhasil dikirim.');
        });

        $incident = Incident::query()->where('reporter_id', $ranger->id)->latest('id')->firstOrFail();
        $this->createdIncidentIds[] = $incident->id;

        $this->browse(function (Browser $browser) use ($admin, $incident): void {
            $this->loginAs($browser, $admin)
                ->visitRoute('notifications.index')
                ->assertSee("Laporan {$incident->code} baru dikirim dan menunggu verifikasi.");
        });

        $this->assertTrue($admin->notifications()->where('data->incident_id', $incident->id)->exists());
    }

    public function test_tc17_08_case_assignment_notifies_the_assigned_ranger(): void
    {
        $admin = $this->createUser(Role::ADMIN);
        $ranger = $this->createUser(Role::RANGER);
        $citizen = $this->createUser(Role::CITIZEN);
        $incident = $this->createIncident($citizen, 'Verified');

        $this->browse(function (Browser $browser) use ($admin, $ranger, $incident): void {
            $this->loginAs($browser, $admin)
                ->visitRoute('admin.incidents.show', $incident)
                ->check('input[name="ranger_ids[]"][value="'.$ranger->id.'"]')
                ->press('Tugaskan Ranger')
                ->waitForText('Ranger berhasil ditugaskan dan status kasus diperbarui menjadi Assigned.');

            $browser = $this->loginAs($browser, $ranger)
                ->visitRoute('notifications.index')
                ->assertSee("Kasus {$incident->code} baru ditugaskan kepada Anda.");
        });

        $this->assertTrue($ranger->notifications()->where('data->incident_id', $incident->id)->exists());
        $this->assertTrue($citizen->notifications()->where('data->incident_id', $incident->id)->exists());
    }

    public function test_tc17_09_ranger_investigation_update_notifies_admin(): void
    {
        $admin = $this->createUser(Role::ADMIN);
        $ranger = $this->createUser(Role::RANGER);
        $citizen = $this->createUser(Role::CITIZEN);
        $incident = $this->createIncident($citizen, 'Investigation/Response');
        $this->assignIncident($incident, $ranger, $admin);

        $this->browse(function (Browser $browser) use ($admin, $ranger, $incident): void {
            $this->loginAs($browser, $ranger)
                ->visitRoute('ranger.cases.show', $incident)
                ->type('note', 'PBI17 Dusk laporan perkembangan investigasi.');
            $browser->select('handling_status_id', (string) $incident->case_status_id)
                ->press('Kirim pembaruan')
                ->waitForText('Pembaruan hasil investigasi berhasil dikirim.');

            $this->loginAs($browser, $admin)
                ->visitRoute('notifications.index')
                ->assertSee("Pembaruan investigasi kasus {$incident->code} diterima.");
        });

        $this->assertTrue($admin->notifications()->where('data->incident_id', $incident->id)->exists());
    }

    public function test_tc17_10_other_citizen_cannot_read_or_mark_another_users_notification(): void
    {
        $owner = $this->createUser(Role::CITIZEN);
        $otherCitizen = $this->createUser(Role::CITIZEN);
        $notification = $this->createNotification($owner, 'PBI17 private notification');

        $this->browse(function (Browser $browser) use ($otherCitizen, $notification): void {
            $this->loginAs($browser, $otherCitizen)
                ->visitRoute('notifications.index')
                ->assertDontSee('PBI17 private notification');
            $this->submitDirectPost($browser, route('notifications.open', $notification->id));
            $browser->waitForText('404');
        });

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_tc17_11_guest_is_redirected_from_notification_pages_and_actions(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $notification = $this->createNotification($citizen, 'PBI17 guest must not read');

        $this->browse(function (Browser $browser) use ($notification): void {
            $browser->visitRoute('notifications.index')
                ->waitForRoute('login')
                ->assertPresent('input#email');
            $this->submitDirectPost($browser, route('notifications.open', $notification->id));
            $browser->waitForRoute('login')
                ->assertPresent('input#email');
        });

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_tc17_12_empty_notification_list_has_an_empty_state(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);

        $this->browse(function (Browser $browser) use ($citizen): void {
            $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index')
                ->assertPresent('[dusk="notification-empty"]')
                ->assertSee('Belum ada notifikasi')
                ->assertSee('0 belum dibaca')
                ->assertMissing('[dusk="notification-badge"]');
        });
    }

    public function test_tc17_13_storage_failure_rolls_back_notification_read_and_shows_error(): void
    {
        $citizen = $this->createUser(Role::CITIZEN);
        $notification = $this->createNotification($citizen, 'PBI17 simulated notification write failure');

        $this->browse(function (Browser $browser) use ($citizen, $notification): void {
            $this->loginAs($browser, $citizen)
                ->visitRoute('notifications.index');
            $browser->script('const form = document.querySelector(\'form[dusk="notification-item-form-'.$notification->id.'"]\'); const input = document.createElement("input"); input.type = "hidden"; input.name = "_simulate_notification_failure"; input.value = "1"; form.appendChild(input);');
            $browser->click('[dusk="notification-item-'.$notification->id.'"]')
                ->waitForText('Notifikasi gagal diperbarui. Silakan coba lagi.')
                ->assertPresent('[dusk="notification-error"]')
                ->assertDontSee('Notifikasi ditandai dibaca.');
        });

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_tc17_14_ranger_notification_does_not_expose_citizen_identity(): void
    {
        $admin = $this->createUser(Role::ADMIN);
        $ranger = $this->createUser(Role::RANGER);
        $citizen = $this->createUser(Role::CITIZEN, 'PBI17_PRIVATE_CITIZEN_NAME');
        $incident = $this->createIncident($citizen, 'Verified');
        $this->assignIncident($incident, $ranger, $admin);
        app(NotificationDispatcher::class)->incidentAssigned($incident);

        $notification = $ranger->notifications()->latest('created_at')->firstOrFail();
        $serializedData = json_encode($notification->data, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString($citizen->name, $serializedData);
        $this->assertStringNotContainsString($citizen->email, $serializedData);

        $this->browse(function (Browser $browser) use ($ranger, $incident, $citizen): void {
            $this->loginAs($browser, $ranger)
                ->visitRoute('notifications.index')
                ->assertSee("Kasus {$incident->code} baru ditugaskan kepada Anda.")
                ->assertDontSee($citizen->name)
                ->assertDontSee($citizen->email);
        });
    }

    private function createUser(string $role, ?string $name = null): User
    {
        $email = 'pbi17-'.Str::uuid().'@forestguard.test';
        $attributes = [
            'name' => $name ?? 'PBI17 '.$role.' '.Str::random(6),
            'email' => $email,
            'password' => UserSeeder::DEV_PASSWORD,
        ];

        $user = match ($role) {
            Role::ADMIN => User::factory()->admin()->create($attributes),
            Role::RANGER => User::factory()->ranger()->create($attributes),
            default => User::factory()->citizen()->create($attributes),
        };
        $this->createdUserIds[] = $user->id;

        return $user;
    }

    private function createIncident(User $reporter, string $status): Incident
    {
        $incident = Incident::factory()->create([
            'code' => 'PBI17-'.Str::upper(Str::random(8)),
            'client_uuid' => (string) Str::uuid(),
            'reporter_id' => $reporter->id,
            'incident_type_id' => IncidentType::query()->firstOrFail()->id,
            'forest_area_id' => ForestArea::query()->firstOrFail()->id,
            'case_status_id' => CaseStatus::query()->where('name', $status)->firstOrFail()->id,
        ]);
        $this->createdIncidentIds[] = $incident->id;

        return $incident;
    }

    private function createNotification(
        User $user,
        string $message,
        ?Carbon $createdAt = null,
        ?Incident $incident = null,
    ): AppNotification {
        $data = [
            'event' => 'pbi17.test',
            'message' => $message,
        ];
        if ($incident) {
            $data['incident_id'] = $incident->id;
            $data['code'] = $incident->code;
        }

        $notification = $user->notifications()->create([
            'type' => WorkflowNotification::class,
            'data' => $data,
            'read_at' => null,
        ]);
        if ($createdAt) {
            $notification->forceFill(['created_at' => $createdAt])->save();
        }
        $this->createdNotificationIds[] = $notification->id;

        return $notification;
    }

    private function assignIncident(Incident $incident, User $ranger, User $admin): void
    {
        IncidentAssignment::query()->create([
            'incident_id' => $incident->id,
            'ranger_id' => $ranger->id,
            'assigned_by' => $admin->id,
            'assigned_at' => now(),
        ]);
    }

    private function loginAs(Browser $browser, User $user): Browser
    {
        $browser->logout();
        $browser->driver->manage()->deleteAllCookies();

        $route = match (true) {
            $user->isAdmin() => 'admin.dashboard',
            $user->isRanger() => 'ranger.home',
            default => 'citizen.home',
        };

        return $browser->visit('/login')
            ->waitFor('input#email')
            ->type('email', $user->email)
            ->type('password', UserSeeder::DEV_PASSWORD)
            ->press('Masuk')
            ->waitForRoute($route);
    }

    private function submitDirectPost(Browser $browser, string $url): void
    {
        $escapedUrl = json_encode($url, JSON_THROW_ON_ERROR);
        $browser->script("
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = {$escapedUrl};
            const token = document.querySelector('meta[name=\"csrf-token\"]')?.content
                ?? document.querySelector('input[name=\"_token\"]')?.value;
            if (!token) {
                throw new Error('CSRF token tidak ditemukan pada halaman.');
            }
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_token';
            input.value = token;
            form.appendChild(input);
            document.body.appendChild(form);
            form.submit();
        ");
    }
}

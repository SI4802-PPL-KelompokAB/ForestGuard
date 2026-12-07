<?php

namespace Tests\Feature;

use App\Actions\Incidents\TransitionIncidentStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\AppNotification;
use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\RiskLevel;
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class Pbi13IncidentVerificationTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RoleSeeder::class, CaseStatusSeeder::class, IncidentTypeSeeder::class, RiskLevelSeeder::class]);
    }

    /** FG-13 / TC-PBI13-01a, TC-PBI13-01b, TC-PBI13-01d — Antrean dan akses bukti tanpa mutasi. */
    public function test_queue_shows_pending_reports_and_admin_can_review_private_evidence_without_starting(): void
    {
        $this->freezeSecond();
        $reported = $this->report('Reported', User::factory()->citizen()->create());
        $pending = $this->report('Under Verification', User::factory()->ranger()->create());
        $verified = $this->report('Verified');
        $rejected = $this->report('Rejected');
        $admin = User::factory()->admin()->create();

        config(['filesystems.evidence_disk' => 'local']);
        Storage::fake('local')->buildTemporaryUrlsUsing(
            fn ($path, $expiration) => url(URL::temporarySignedRoute('storage.local', $expiration, ['path' => $path], absolute: false)),
        );
        Storage::fake('public');
        $evidence = $reported->evidences()->create([
            'client_uuid' => Str::uuid()->toString(),
            'uploaded_by' => $reported->reporter_id,
            'file_path' => 'evidences/incident-reports/photo.png',
            'mime_type' => 'image/png',
            'file_size' => 10,
        ]);
        Storage::disk('local')->put($evidence->file_path, 'test image');

        $this->actingAs($admin)->get(route('admin.incidents.index', ['status' => 'needs-verification']))
            ->assertOk()->assertSee($reported->code)->assertSee($pending->code)
            ->assertDontSee($verified->code)->assertDontSee($rejected->code);

        $this->get(route('admin.incidents.show', $reported))
            ->assertOk()->assertSee('Dugaan')->assertSee($reported->description)
            ->assertSee('dusk="suspected-status"', false)
            ->assertSee($reported->occurred_at->format('d M Y, H:i'))
            ->assertSee((string) $reported->latitude)->assertSee(route('evidence.show', $evidence));
        $this->get(route('admin.incidents.show', $pending))->assertOk()->assertSee('dusk="suspected-status"', false);
        $signedUrl = $this->get(route('evidence.show', $evidence))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($signedUrl, PHP_URL_QUERY), $signedQuery);
        $this->assertSame((string) now()->addMinutes(5)->timestamp, $signedQuery['expires']);
        $this->get($signedUrl)->assertOk()->assertStreamedContent('test image');

        $evidence->update(['file_path' => 'evidences/incidents/historical.png']);
        $signedUrl = $this->get(route('evidence.show', $evidence))->assertRedirect()->headers->get('Location');
        $this->get($signedUrl)->assertNotFound();

        Storage::disk('local')->put($evidence->file_path, 'older private image');
        $this->get($signedUrl)->assertOk()->assertStreamedContent('older private image');
        $this->actingAs($pending->reporter)->get(route('evidence.show', $evidence))->assertForbidden();

        Storage::disk('local')->delete($evidence->file_path);
        Storage::disk('public')->put($evidence->file_path, 'historical image');
        $this->actingAs($admin)->get(route('evidence.show', $evidence))->assertOk()->assertStreamedContent('historical image');

        $this->assertSame('Reported', $reported->fresh()->caseStatus->name);
        $this->assertSame('Under Verification', $pending->fresh()->caseStatus->name);
        $this->assertDatabaseCount('status_histories', 0);
    }

    /** FG-13 / TC-PBI13-01c — Filter menampilkan pesan saat antrean kosong. */
    public function test_verification_queue_shows_an_empty_state_when_reports_are_final(): void
    {
        $verified = $this->report('Verified');
        $rejected = $this->report('Rejected');

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.incidents.index', ['status' => 'needs-verification']))
            ->assertOk()
            ->assertSee('Tidak ada laporan yang perlu diverifikasi.')
            ->assertDontSee($verified->code)
            ->assertDontSee($rejected->code);
    }

    /** FG-13 / TC-PBI13-04a–04c — Validasi risiko, snapshot, dan kondisi tanpa risiko aktif. */
    public function test_risk_must_be_active_and_match_the_options_shown_to_the_admin(): void
    {
        $incident = $this->report('Under Verification');
        $active = RiskLevel::active()->firstOrFail();
        $inactive = RiskLevel::create(['name' => 'Arsip risiko', 'sort_order' => 999, 'is_active' => false]);
        $this->actingAs(User::factory()->admin()->create());

        $detail = $this->get(route('admin.incidents.show', $incident))->assertOk()->assertDontSee($inactive->name);
        $snapshot = $detail->viewData('riskSnapshot');

        foreach ([
            ['risk_snapshot' => $snapshot],
            ['risk_level_id' => 9999, 'risk_snapshot' => $snapshot],
            ['risk_level_id' => $inactive->id, 'risk_snapshot' => $snapshot],
            ['risk_level_id' => $active->id],
            ['risk_level_id' => $active->id, 'risk_snapshot' => 'snapshot-tidak-valid'],
        ] as $payload) {
            $this->postJson(route('admin.incidents.update-status', $incident), ['to_status' => 'Verified', ...$payload])
                ->assertUnprocessable()->assertJsonValidationErrors('risk_level_id');
        }

        $originalName = $active->name;
        $active->update(['name' => 'Nama risiko terbaru']);
        $this->postJson(route('admin.incidents.update-status', $incident), [
            'to_status' => 'Verified', 'risk_level_id' => $active->id, 'risk_snapshot' => $snapshot,
        ])->assertUnprocessable()->assertJsonValidationErrors('risk_level_id');

        $active->update(['name' => $originalName]);
        $this->postJson(route('admin.incidents.update-status', $incident), [
            'to_status' => 'Verified',
            'risk_level_id' => $active->id,
            'risk_snapshot' => $snapshot,
        ])->assertUnprocessable()->assertJsonValidationErrors('risk_level_id');

        RiskLevel::query()->update(['is_active' => false]);
        $this->get(route('admin.incidents.show', $incident))
            ->assertSee('Belum ada tingkat risiko aktif')->assertSee('Tolak Laporan Ini');
        $this->assertSame('Under Verification', $incident->fresh()->caseStatus->name);
        $this->assertNull($incident->fresh()->risk_level_id);
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** FG-13 / TC-PBI13-02, TC-PBI13-03, TC-PBI13-06a, TC-PBI13-06b — Transisi, riwayat, dan konflik. */
    public function test_first_decision_wins_and_only_the_selected_incident_changes(): void
    {
        $this->freezeSecond();
        $reporter = User::factory()->citizen()->create();
        $incident = $this->report('Reported', $reporter);
        $other = Incident::factory()->create([
            'reporter_id' => $reporter->id,
            'forest_area_id' => $incident->forest_area_id,
        ]);
        $otherBefore = $other->fresh()->getAttributes();
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $risk = RiskLevel::active()->firstOrFail();
        $statusRoute = route('admin.incidents.update-status', $incident);
        $note = 'Lokasi sesuai bukti.';

        $this->actingAs($admin)->postJson($statusRoute, ['to_status' => 'Verified', 'risk_level_id' => $risk->id])
            ->assertConflict();
        $this->postJson($statusRoute, ['to_status' => 'Rejected', 'reject_reason' => 'Lokasi tidak sesuai.'])
            ->assertConflict();
        $this->assertSame('Reported', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);

        $this->post($statusRoute, ['to_status' => 'Under Verification'])->assertSessionHasNoErrors();
        $start = $incident->statusHistories()->sole();
        $this->assertSame('Reported', $start->fromStatus->name);
        $this->assertSame('Under Verification', $start->toStatus->name);
        $this->assertSame($admin->id, $start->changed_by);
        $this->assertSame(now()->toDateTimeString(), $start->changed_at->toDateTimeString());
        $this->assertDatabaseCount('notifications', 0);
        $this->get(route('admin.incidents.index', ['status' => 'needs-verification']))
            ->assertOk()->assertSee($incident->code);

        $detail = $this->get(route('admin.incidents.show', $incident));
        $this->postJson($statusRoute, [
            'to_status' => 'Verified',
            'risk_level_id' => $risk->id,
            'risk_snapshot' => $detail->viewData('riskSnapshot'),
            'note' => str_repeat('a', 1001),
        ])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->post($statusRoute, [
            'to_status' => 'Verified',
            'risk_level_id' => $risk->id,
            'risk_snapshot' => $detail->viewData('riskSnapshot'),
            'note' => $note,
        ])->assertSessionHasNoErrors();

        $this->actingAs($otherAdmin)->post($statusRoute, [
            'to_status' => 'Rejected', 'reject_reason' => 'Koordinat yang dikirim tidak sesuai.',
        ])->assertRedirect(route('admin.incidents.show', $incident))->assertSessionHasErrors('to_status');
        $this->postJson($statusRoute, ['to_status' => 'Verified', 'risk_level_id' => $risk->id])->assertConflict();

        $incident->refresh();
        $this->assertSame('Verified', $incident->caseStatus->name);
        $this->assertSame($risk->id, $incident->risk_level_id);
        $this->assertNull($incident->reject_reason);
        $this->assertSame($otherBefore, $other->fresh()->getAttributes());
        $this->assertDatabaseCount('status_histories', 2);
        $decision = $incident->statusHistories()->where('from_status_id', $start->to_status_id)->sole();
        $this->assertSame($admin->id, $decision->changed_by);
        $this->assertSame($note, $decision->note);
        $notification = AppNotification::sole();
        $this->assertSame($reporter->id, $notification->user_id);
        $this->assertSame([
            'event' => 'incident.verification_decided',
            'message' => "Laporan {$incident->code} telah diverifikasi.",
            'incident_id' => $incident->id,
            'code' => $incident->code,
            'status' => 'Verified',
        ], $notification->data);
    }

    /** FG-13 / TC-PBI13-05b, TC-PBI13-05c — Validasi server dan tampilan markup sebagai teks. */
    public function test_rejection_reason_is_required_trimmed_and_visible_to_the_reporter_as_text(): void
    {
        $citizen = User::factory()->citizen()->create();
        $incident = $this->report('Under Verification', $citizen);
        $statusRoute = route('admin.incidents.update-status', $incident);
        $this->actingAs(User::factory()->admin()->create());

        foreach (['', '   ', str_repeat('x', 9), str_repeat('x', 1001)] as $reason) {
            $this->postJson($statusRoute, ['to_status' => 'Rejected', 'reject_reason' => $reason])
                ->assertUnprocessable()->assertJsonValidationErrors('reject_reason');
        }
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('Under Verification', $incident->fresh()->caseStatus->name);

        $reason = '<b>Bukti tidak sesuai.</b>';
        $this->post($statusRoute, ['to_status' => 'Rejected', 'reject_reason' => '  '.$reason.'  '])
            ->assertSessionHasNoErrors();
        $this->assertSame('Rejected', $incident->fresh()->caseStatus->name);
        $this->assertSame($reason, $incident->fresh()->reject_reason);
        $this->assertSame($reason, $incident->statusHistories()->sole()->note);
        $this->assertSame('Rejected', $citizen->appNotifications()->sole()->data['status']);

        $detail = route('citizen.incidents.show', $incident);
        $this->actingAs($citizen)->get($detail)->assertOk()->assertSee($reason)->assertDontSee($reason, false);
        $this->actingAs(User::factory()->ranger()->create())->get($detail)->assertForbidden();
    }

    /** FG-13 / TC-PBI13-05a, TC-PBI13-05c — Batas valid setelah trim untuk Citizen dan Ranger. */
    #[TestWith(['citizen', 10, 1])]
    #[TestWith(['ranger', 1000, 0])]
    public function test_reporters_can_read_rejection_reasons_at_the_length_boundaries(
        string $role,
        int $length,
        int $expectedNotificationCount,
    ): void {
        $reporter = User::factory()->{$role}()->create();
        $incident = $this->report('Under Verification', $reporter);
        $reason = str_repeat('a', $length);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.incidents.update-status', $incident), [
                'to_status' => 'Rejected',
                'reject_reason' => '  '.$reason.'  ',
            ])->assertRedirect(route('admin.incidents.show', $incident))->assertSessionHasNoErrors();

        $this->assertSame('Rejected', $incident->fresh()->caseStatus->name);
        $this->assertSame($reason, $incident->fresh()->reject_reason);
        $this->assertSame($reason, $incident->statusHistories()->sole()->note);
        $this->assertDatabaseCount('notifications', $expectedNotificationCount);
        $this->get(route('admin.incidents.index', ['status' => 'needs-verification']))
            ->assertOk()->assertDontSee($incident->code);
        $this->actingAs($reporter)->get(route($role.'.incidents.show', $incident))
            ->assertOk()->assertSee('Ditolak')->assertSee($reason);
    }

    /** FG-13 / TC-PBI13-07a — Notifikasi Citizen ikut tersimpan saat transaksi luar berhasil. */
    public function test_committing_the_outer_transaction_persists_the_citizen_notification_once(): void
    {
        $incident = $this->report('Under Verification');
        $admin = User::factory()->admin()->create();
        $risk = RiskLevel::active()->firstOrFail();

        DB::transaction(function () use ($admin, $incident, $risk): void {
            app(TransitionIncidentStatus::class)->handle($admin, $incident, 'Verified', ['risk_level_id' => $risk->id]);

            $this->assertDatabaseCount('notifications', 1);
        });

        $notification = AppNotification::sole();
        $this->assertSame($incident->reporter_id, $notification->user_id);
        $this->assertSame(WorkflowNotification::class, $notification->type);
        $this->assertSame('incident.verification_decided', $notification->data['event']);
        $this->assertSame($incident->id, $notification->data['incident_id']);
        $this->assertSame($incident->code, $notification->data['code']);
        $this->assertSame('Verified', $notification->data['status']);
    }

    /** FG-13 / TC-PBI13-07b — Kegagalan riwayat dan rollback transaksi luar. */
    public function test_history_failure_and_outer_rollback_do_not_leave_decisions_or_notifications(): void
    {
        $admin = User::factory()->admin()->create();
        $incident = $this->report('Under Verification');
        $action = app(TransitionIncidentStatus::class);
        $risk = RiskLevel::active()->firstOrFail();

        DB::beginTransaction();
        try {
            $action->handle($admin, $incident, 'Verified', ['risk_level_id' => $risk->id]);
            $this->assertSame('Verified', $incident->fresh()->caseStatus->name);
            $this->assertDatabaseCount('status_histories', 1);
            $this->assertDatabaseCount('notifications', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('notifications', 0);

        Event::listen('eloquent.creating: '.StatusHistory::class, function (): never {
            throw new RuntimeException('Riwayat gagal disimpan.');
        });

        try {
            $action->handle($admin, $incident, 'Rejected', ['reject_reason' => 'Bukti belum cukup jelas.']);
            $this->fail('Kegagalan riwayat seharusnya diteruskan.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Riwayat gagal disimpan.', $exception->getMessage());
        }

        $incident->refresh();
        $this->assertSame('Under Verification', $incident->caseStatus->name);
        $this->assertNull($incident->risk_level_id);
        $this->assertNull($incident->reject_reason);
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** FG-13 / TC-PBI13-07c — Perilaku saat ini saat gagal mencatat notifikasi di dalam transaksi. */
    public function test_notification_write_failure_is_reported_and_rolls_back_the_decision(): void
    {
        $incident = $this->report('Under Verification');
        $statusRoute = route('admin.incidents.update-status', $incident);
        $error = new RuntimeException('Notifikasi hasil gagal disimpan.');
        Exceptions::fake();
        Event::listen('eloquent.creating: '.AppNotification::class, function () use ($error): never {
            throw $error;
        });

        $this->actingAs(User::factory()->admin()->create())->post($statusRoute, [
            'to_status' => 'Rejected',
            'reject_reason' => 'Lokasi tidak sesuai.',
        ])->assertInternalServerError();

        Exceptions::assertReported(fn (RuntimeException $reported): bool => $reported === $error);
        $this->assertSame('Under Verification', $incident->fresh()->caseStatus->name);
        $this->assertNull($incident->fresh()->reject_reason);
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** FG-13 / TC-PBI13-08a — Guest, akun nonaktif, dan peran non-Admin ditolak. */
    public function test_admin_decisions_require_an_active_admin_session(): void
    {
        $incident = $this->report('Reported');
        $route = route('admin.incidents.update-status', $incident);
        $payload = ['to_status' => 'Under Verification'];

        $this->post($route, $payload)->assertRedirect(route('login'));
        $this->postJson($route, $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->post($route, $payload)->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        foreach ([User::factory()->ranger()->create(), User::factory()->citizen()->create()] as $user) {
            $this->actingAs($user)->postJson($route, $payload)->assertForbidden();
        }
        $this->assertSame('Reported', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseCount('status_histories', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** FG-13 / TC-PBI13-08b — Alasan laporan Rejected terlindungi dari pelapor lain. */
    public function test_other_reporters_cannot_read_rejected_incidents(): void
    {
        $reason = 'Alasan penolakan laporan privat.';
        $citizenReport = $this->report('Rejected');
        $rangerReport = $this->report('Rejected', User::factory()->ranger()->create());
        $citizenReport->update(['reject_reason' => $reason]);
        $rangerReport->update(['reject_reason' => $reason]);

        $this->actingAs(User::factory()->citizen()->create())
            ->get(route('citizen.incidents.show', $citizenReport))->assertForbidden()->assertDontSee($reason);
        $this->actingAs(User::factory()->ranger()->create())
            ->get(route('ranger.incidents.show', $rangerReport))->assertNotFound()->assertDontSee($reason);
    }

    /** FG-13 / TC-PBI13-06c — Dua Admin bersaing memutuskan kasus pada PostgreSQL. */
    public function test_parallel_admin_decisions_on_postgresql_produce_one_history_and_notification(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Pengujian konkurensi memerlukan PostgreSQL.');
        }

        $incidentId = $this->report('Under Verification')->id;
        $adminId = User::factory()->admin()->create()->id;
        $otherAdminId = User::factory()->admin()->create()->id;
        $riskId = RiskLevel::active()->firstOrFail()->id;

        $decide = static function (int $actorId, string $status, array $data) use ($incidentId): string {
            try {
                app(TransitionIncidentStatus::class)->handle(
                    User::findOrFail($actorId),
                    Incident::findOrFail($incidentId),
                    $status,
                    $data,
                );
            } catch (InvalidStatusTransitionException) {
                return 'conflict';
            }

            return $status;
        };

        $outcomes = Concurrency::driver('process')->run([
            static fn () => $decide($adminId, 'Verified', ['risk_level_id' => $riskId]),
            static fn () => $decide($otherAdminId, 'Rejected', ['reject_reason' => 'Bukti belum cukup jelas.']),
        ]);

        $incident = Incident::findOrFail($incidentId);
        $history = $incident->statusHistories()->sole();
        $status = $incident->caseStatus->name;
        $this->assertEqualsCanonicalizing(['conflict', $status], $outcomes);
        $this->assertSame($incident->case_status_id, $history->to_status_id);
        $this->assertSame($status === 'Verified' ? $adminId : $otherAdminId, $history->changed_by);
        $this->assertSame($status, AppNotification::sole()->data['status']);
    }

    private function report(string $status, ?User $reporter = null): Incident
    {
        return Incident::factory()->create([
            'reporter_id' => $reporter?->id ?? User::factory()->citizen(),
            'case_status_id' => CaseStatus::where('name', $status)->sole()->id,
        ]);
    }
}

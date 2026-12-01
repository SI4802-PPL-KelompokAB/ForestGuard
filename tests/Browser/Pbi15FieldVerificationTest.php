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
use App\Models\StatusHistory;
use App\Models\User;
use App\Notifications\FieldInvestigationUpdated;
use App\Notifications\FieldVerificationStarted;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Dusk\Browser;
use RuntimeException;
use Tests\DuskTestCase;

class Pbi15FieldVerificationTest extends DuskTestCase
{
    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r9sAAAAASUVORK5CYII=';

    private ?string $temporaryDirectory = null;

    /** @var list<string> */
    private array $temporaryFiles = [];

    private string $photoPath;

    private string $pdfPath;

    private string $largePngPath;

    /** @var list<int> */
    private array $createdIncidentIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureSeededDatabase();

        $this->temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dusk-pbi15-'.Str::uuid();
        if (! mkdir($this->temporaryDirectory, 0700)) {
            throw new RuntimeException('Tidak dapat membuat direktori fixture sementara.');
        }

        $fixture = base_path('tests/Browser/fixtures/test-photo.jpg');
        if (! copy($fixture, $this->temporaryDirectory.DIRECTORY_SEPARATOR.'bukti.jpg')) {
            throw new RuntimeException('Tidak dapat menyalin fixture foto PBI-15.');
        }
        $this->photoPath = $this->temporaryDirectory.DIRECTORY_SEPARATOR.'bukti.jpg';
        $this->temporaryFiles[] = $this->photoPath;
        $this->pdfPath = $this->writeTemporaryFile(
            'bukti.pdf',
            "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n",
        );
        $this->largePngPath = $this->createLargePngFixture();
    }

    protected function tearDown(): void
    {
        try {
            $updateIds = InvestigationUpdate::query()
                ->whereIn('incident_id', $this->createdIncidentIds)
                ->pluck('id');
            $evidences = Evidence::query()
                ->whereIn('incident_id', $this->createdIncidentIds)
                ->orWhereIn('update_id', $updateIds)
                ->get();

            if ($evidences->isNotEmpty()) {
                Storage::disk(config('filesystems.evidence_disk', 's3'))
                    ->delete($evidences->pluck('file_path')->all());
                Evidence::query()->whereKey($evidences->modelKeys())->delete();
            }

            InvestigationUpdate::query()
                ->whereIn('incident_id', $this->createdIncidentIds)
                ->delete();
            StatusHistory::query()
                ->whereIn('incident_id', $this->createdIncidentIds)
                ->delete();
            IncidentAssignment::query()
                ->whereIn('incident_id', $this->createdIncidentIds)
                ->delete();

            $notificationIds = AppNotification::query()
                ->whereIn('type', [
                    FieldInvestigationUpdated::class,
                    FieldVerificationStarted::class,
                ])
                ->get()
                ->filter(fn (AppNotification $notification): bool => in_array(
                    (int) ($notification->data['incident_id'] ?? 0),
                    $this->createdIncidentIds,
                    true,
                ))
                ->modelKeys();
            AppNotification::query()->whereKey($notificationIds)->delete();

            Incident::query()->whereKey($this->createdIncidentIds)->delete();
            $this->deleteTemporaryFiles();
        } finally {
            parent::tearDown();
        }
    }

    public function test_tc_15_01_ranger_lists_only_assigned_cases(): void
    {
        $assignedOne = $this->makeIncidentWithStatus('Assigned');
        $assignedTwo = $this->makeIncidentWithStatus('Investigation/Response');
        $unassigned = $this->makeIncidentWithStatus('Verified');
        $this->assignRanger($assignedOne);
        $this->assignRanger($assignedTwo);

        $this->browse(function (Browser $browser) use ($assignedOne, $assignedTwo, $unassigned): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.index')
                ->waitForText($assignedOne->code)
                ->assertSee($assignedTwo->code)
                ->assertDontSee($unassigned->code);
        });
    }

    public function test_tc_15_02_detail_shows_case_evidence_and_map_without_reporter_identity(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);
        $reporter = User::whereKey($incident->reporter_id)->firstOrFail();
        Evidence::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'incident_id' => $incident->id,
            'observation_id' => null,
            'update_id' => null,
            'uploaded_by' => $reporter->id,
            'file_path' => 'evidences/DUSK-PBI15/report.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100,
            'latitude' => $incident->latitude,
            'longitude' => $incident->longitude,
            'captured_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($incident, $reporter): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitForText('DUSK-PBI15 deskripsi kasus uji.')
                ->assertSee('Warga (identitas dirahasiakan)')
                ->assertDontSee($reporter->name)
                ->assertPresent('#ranger-case-map')
                ->assertPresent('img[alt="Bukti Foto"]');
        });
    }

    public function test_tc_15_03_starting_field_verification_records_status_history_and_notifications(): void
    {
        $incident = $this->makeIncidentWithStatus('Assigned');
        $this->assignRanger($incident);
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitForText('Mulai verifikasi lapangan')
                ->press('Mulai verifikasi lapangan')
                ->waitForText('Verifikasi lapangan dimulai.');
        });

        $this->assertSame('Investigation/Response', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseHas('status_histories', [
            'incident_id' => $incident->id,
            'from_status_id' => CaseStatus::where('name', 'Assigned')->value('id'),
            'to_status_id' => CaseStatus::where('name', 'Investigation/Response')->value('id'),
            'changed_by' => $ranger->id,
            'note' => 'Verifikasi lapangan dimulai.',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => User::where('email', 'admin@forestguard.test')->value('id'),
            'type' => FieldVerificationStarted::class,
            'data->incident_id' => $incident->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $incident->reporter_id,
            'type' => FieldVerificationStarted::class,
            'data->incident_id' => $incident->id,
        ]);
    }

    public function test_tc_15_04_other_ranger_cannot_view_or_start_assigned_case(): void
    {
        $incident = $this->makeIncidentWithStatus('Assigned');
        $this->assignRanger($incident);
        $otherRanger = User::where('email', 'ranger2@forestguard.test')->firstOrFail();

        $this->browse(function (Browser $browser) use ($incident, $otherRanger): void {
            $this->loginAsUser($browser, $otherRanger)
                ->visitRoute('ranger.cases.index')
                ->assertDontSee($incident->code);

            $browser->visitRoute('ranger.cases.show', $incident)->assertSee('403');
            $browser->visitRoute('ranger.cases.index');
            $this->postDirectly($browser, route('ranger.cases.start-verification', $incident));
            $browser->waitForText('403')->assertSee('403');
        });

        $this->assertSame('Assigned', $incident->fresh()->caseStatus->name);
    }

    public function test_tc_15_05_start_verification_is_rejected_for_non_assigned_status(): void
    {
        $incident = $this->makeIncidentWithStatus('Verified');
        $this->assignRanger($incident);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->assertMissing('form[action="'.route('ranger.cases.start-verification', $incident).'"]');

            $this->postDirectly($browser, route('ranger.cases.start-verification', $incident));
            $browser->waitForText('Verifikasi lapangan hanya dapat dimulai dari status Assigned.')
                ->assertSee('Verifikasi lapangan hanya dapat dimulai dari status Assigned.');
        });

        $this->assertSame('Verified', $incident->fresh()->caseStatus->name);
    }

    public function test_tc_15_06_ranger_can_submit_investigation_note(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);
        $note = 'DUSK-PBI15 Temuan lapangan telah dicatat.';

        $this->browse(function (Browser $browser) use ($incident, $note): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitForText('Tindakan')
                ->type('note', $note)
                ->press('Kirim pembaruan')
                ->waitForText('Pembaruan hasil investigasi berhasil dikirim.')
                ->assertSee($note);
        });

        $this->assertDatabaseHas('investigation_updates', [
            'incident_id' => $incident->id,
            'ranger_id' => User::where('email', 'ranger1@forestguard.test')->value('id'),
            'note' => $note,
        ]);
    }

    public function test_tc_15_07_ranger_can_upload_private_jpg_evidence_to_update(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitFor('#photo')
                ->type('note', 'DUSK-PBI15 Foto bukti tambahan terlampir.')
                ->attach('#photo', $this->photoPath)
                ->press('Kirim pembaruan')
                ->waitForText('Pembaruan hasil investigasi berhasil dikirim.');
        });

        $update = InvestigationUpdate::query()
            ->where('incident_id', $incident->id)
            ->firstOrFail();
        $evidence = $update->evidences()->sole();

        $this->assertSame($update->id, $evidence->update_id);
        $diskName = config('filesystems.evidence_disk', 's3');
        $diskConfig = config("filesystems.disks.{$diskName}", []);
        if (($diskConfig['driver'] ?? null) === 'local') {
            $this->assertSame(
                strtolower(storage_path('app/private')),
                strtolower($diskConfig['root']),
            );
        } else {
            $this->assertSame('private', Storage::disk($diskName)->getVisibility($evidence->file_path));
        }

        $this->browse(function (Browser $browser) use ($incident, $update): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.incidents.show', $incident)
                ->waitForText($update->note)
                ->assertPresent('img[alt="Bukti pembaruan investigasi"]');
        });
    }

    public function test_tc_15_08_pdf_and_oversized_png_are_rejected_without_saving_update(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitFor('#photo')
                ->type('note', 'DUSK-PBI15 PDF harus ditolak.')
                ->attach('#photo', $this->pdfPath)
                ->press('Kirim pembaruan')
                ->waitForText('Foto bukti tambahan harus berformat JPG, JPEG, atau PNG.');

            $browser->visitRoute('ranger.cases.show', $incident)
                ->waitFor('#photo')
                ->type('note', 'DUSK-PBI15 Foto besar harus ditolak.')
                ->attach('#photo', $this->largePngPath)
                ->press('Kirim pembaruan')
                ->waitForText('Ukuran foto bukti tambahan maksimal 5 MB.');
        });

        $this->assertSame(0, InvestigationUpdate::query()->where('incident_id', $incident->id)->count());
        $this->assertSame('Investigation/Response', $incident->fresh()->caseStatus->name);
    }

    public function test_tc_15_09_next_status_transition_records_history_and_notifies_admin(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $note = 'DUSK-PBI15 Kasus dialihkan ke Monitoring.';

        $this->browse(function (Browser $browser) use ($incident, $note): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitFor('#handling_status_id')
                ->select('handling_status_id', (string) CaseStatus::where('name', 'Monitoring')->value('id'))
                ->type('note', $note)
                ->press('Kirim pembaruan')
                ->waitForText('Pembaruan hasil investigasi berhasil dikirim.')
                ->assertSee('Monitoring');
        });

        $this->assertSame('Monitoring', $incident->fresh()->caseStatus->name);
        $this->assertDatabaseHas('status_histories', [
            'incident_id' => $incident->id,
            'to_status_id' => CaseStatus::where('name', 'Monitoring')->value('id'),
            'changed_by' => $ranger->id,
            'note' => $note,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => User::where('email', 'admin@forestguard.test')->value('id'),
            'type' => FieldInvestigationUpdated::class,
            'data->incident_id' => $incident->id,
        ]);
    }

    public function test_tc_15_10_jump_and_backward_status_transitions_are_rejected(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);
        $currentStatus = $incident->caseStatus;

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->assertMissing('#handling_status_id option[value="'.CaseStatus::where('name', 'Resolved')->value('id').'"]');

            $this->postDirectly($browser, route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'DUSK-PBI15 Status melompat.',
                'handling_status_id' => (string) CaseStatus::where('name', 'Resolved')->value('id'),
            ]);
            $browser->waitForText('Status penanganan harus sesuai urutan dan tidak boleh menyelesaikan atau menolak kasus.');

            $browser->visitRoute('ranger.cases.show', $incident);
            $this->postDirectly($browser, route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'DUSK-PBI15 Status mundur.',
                'handling_status_id' => (string) CaseStatus::where('name', 'Under Verification')->value('id'),
            ]);
            $browser->waitForText('Status penanganan harus sesuai urutan dan tidak boleh menyelesaikan atau menolak kasus.');
        });

        $this->assertSame($currentStatus->id, $incident->fresh()->case_status_id);
        $this->assertSame(0, InvestigationUpdate::query()->where('incident_id', $incident->id)->count());
    }

    public function test_tc_15_11_empty_investigation_note_is_rejected(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitFor('textarea[name="note"]')
                ->press('Kirim pembaruan')
                ->waitForText('Hasil investigasi wajib diisi.')
                ->assertSee('Hasil investigasi wajib diisi.');
        });

        $this->assertSame(0, InvestigationUpdate::query()->where('incident_id', $incident->id)->count());
    }

    public function test_tc_15_12_admin_and_citizen_cannot_view_or_mutate_ranger_cases(): void
    {
        $incident = $this->makeIncidentWithStatus('Assigned');
        $this->assignRanger($incident);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsAdmin()
                ->visitRoute('admin.dashboard')
                ->visitRoute('ranger.cases.show', $incident)
                ->assertSee('403');

            $browser->loginAsAdmin()->visitRoute('admin.dashboard');
            $this->postDirectly($browser, route('ranger.cases.start-verification', $incident));
            $browser->waitForText('403')->assertSee('403');

            $browser->loginAsAdmin()->visitRoute('admin.dashboard');
            $this->postDirectly($browser, route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'DUSK-PBI15 Admin tidak berwenang.',
                'handling_status_id' => (string) $incident->case_status_id,
            ]);
            $browser->waitForText('403')->assertSee('403');

            $browser->loginAsCitizen()
                ->visitRoute('citizen.home')
                ->visitRoute('ranger.cases.show', $incident)
                ->assertSee('403');

            $browser->loginAsCitizen()->visitRoute('citizen.home');
            $this->postDirectly($browser, route('ranger.cases.start-verification', $incident));
            $browser->waitForText('403')->assertSee('403');

            $browser->loginAsCitizen()->visitRoute('citizen.home');
            $this->postDirectly($browser, route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'DUSK-PBI15 Citizen tidak berwenang.',
                'handling_status_id' => (string) $incident->case_status_id,
            ]);
            $browser->waitForText('403')->assertSee('403');
        });

        $this->assertSame('Assigned', $incident->fresh()->caseStatus->name);
    }

    public function test_tc_15_13_guest_is_redirected_to_login_for_case_and_mutation_endpoints(): void
    {
        $incident = $this->makeIncidentWithStatus('Assigned');
        $this->assignRanger($incident);

        $this->browse(function (Browser $browser) use ($incident): void {
            $browser->loginAsRanger()
                ->logout()
                ->driver->manage()->deleteAllCookies();

            $browser->visitRoute('ranger.cases.show', $incident)
                ->assertPathIs('/login');

            $this->postDirectly($browser, route('ranger.cases.start-verification', $incident));
            $browser->waitForRoute('login')->assertPathIs('/login');

            $this->postDirectly($browser, route('ranger.cases.investigation-update', $incident), [
                'client_uuid' => (string) Str::uuid(),
                'note' => 'DUSK-PBI15 Guest tidak berwenang.',
                'handling_status_id' => (string) $incident->case_status_id,
            ]);
            $browser->waitForRoute('login')->assertPathIs('/login');
        });

        $this->assertSame('Assigned', $incident->fresh()->caseStatus->name);
    }

    public function test_tc_15_15_status_history_is_displayed_newest_first_with_actor_and_note(): void
    {
        $incident = $this->makeIncidentWithStatus('Investigation/Response');
        $this->assignRanger($incident);
        $ranger = User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $assigned = CaseStatus::where('name', 'Assigned')->firstOrFail();
        $investigating = CaseStatus::where('name', 'Investigation/Response')->firstOrFail();
        $olderNote = 'DUSK-PBI15 Riwayat penugasan lama.';
        $newerNote = 'DUSK-PBI15 Riwayat verifikasi terbaru.';

        StatusHistory::query()->create([
            'incident_id' => $incident->id,
            'from_status_id' => CaseStatus::where('name', 'Verified')->value('id'),
            'to_status_id' => $assigned->id,
            'changed_by' => User::where('email', 'admin@forestguard.test')->value('id'),
            'note' => $olderNote,
            'changed_at' => now()->subHour(),
        ]);
        StatusHistory::query()->create([
            'incident_id' => $incident->id,
            'from_status_id' => $assigned->id,
            'to_status_id' => $investigating->id,
            'changed_by' => $ranger->id,
            'note' => $newerNote,
            'changed_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($incident, $olderNote, $newerNote, $ranger): void {
            $browser->loginAsRanger()
                ->visitRoute('ranger.cases.show', $incident)
                ->waitForText($newerNote)
                ->assertSee($olderNote)
                ->assertSee($ranger->name);

            $pageSource = $browser->driver->getPageSource();
            $newerPosition = strpos($pageSource, $newerNote);
            $olderPosition = strpos($pageSource, $olderNote);
            $this->assertNotFalse($newerPosition);
            $this->assertNotFalse($olderPosition);
            $this->assertLessThan($olderPosition, $newerPosition);
        });
    }

    private function makeIncidentWithStatus(string $statusName): Incident
    {
        $citizen = User::where('email', 'citizen1@forestguard.test')->firstOrFail();
        $incident = Incident::factory()->create([
            'code' => 'FG-DUSK-PBI15-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)),
            'reporter_id' => $citizen->id,
            'incident_type_id' => IncidentType::firstOrFail()->id,
            'forest_area_id' => ForestArea::firstOrFail()->id,
            'case_status_id' => CaseStatus::where('name', $statusName)->value('id'),
            'description' => 'DUSK-PBI15 deskripsi kasus uji.',
        ]);

        $this->createdIncidentIds[] = $incident->id;

        return $incident;
    }

    private function assignRanger(Incident $incident, ?User $ranger = null): void
    {
        $ranger ??= User::where('email', 'ranger1@forestguard.test')->firstOrFail();
        $admin = User::where('email', 'admin@forestguard.test')->firstOrFail();

        IncidentAssignment::query()->firstOrCreate(
            ['incident_id' => $incident->id, 'ranger_id' => $ranger->id],
            ['assigned_by' => $admin->id, 'assigned_at' => now()],
        );
    }

    private function loginAsUser(Browser $browser, User $user): Browser
    {
        $browser->logout();
        $browser->driver->manage()->deleteAllCookies();

        return $browser->visit('/login')
            ->waitFor('input#email')
            ->type('email', $user->email)
            ->type('password', UserSeeder::DEV_PASSWORD)
            ->press('Masuk');
    }

    /**
     * Submit a real browser POST for authorization and server-side validation checks.
     *
     * @param  array<string, string>  $fields
     */
    private function postDirectly(Browser $browser, string $url, array $fields = []): void
    {
        $encodedUrl = json_encode($url, JSON_THROW_ON_ERROR);
        $encodedFields = json_encode($fields, JSON_THROW_ON_ERROR);
        $browser->script(<<<JS
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = {$encodedUrl};
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            if (token) {
                const csrf = document.createElement('input');
                csrf.type = 'hidden';
                csrf.name = '_token';
                csrf.value = token;
                form.appendChild(csrf);
            }
            const fields = {$encodedFields};
            Object.entries(fields).forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
        JS);
    }

    private function createLargePngFixture(): string
    {
        $png = base64_decode(self::PNG_BASE64, true);
        if (! is_string($png)) {
            throw new RuntimeException('Fixture PNG tidak dapat didekode.');
        }

        $iendOffset = strrpos($png, "\x00\x00\x00\x00IEND");
        if ($iendOffset === false) {
            throw new RuntimeException('Fixture PNG dasar tidak memiliki chunk IEND.');
        }

        $targetBytes = 6 * 1024 * 1024;
        $keyword = "Comment\0";
        $textLength = $targetBytes - strlen($png) - 12 - strlen($keyword);
        $chunkData = $keyword.str_repeat('A', $textLength);
        $chunkContents = 'tEXt'.$chunkData;
        $textChunk = pack('N', strlen($chunkData))
            .$chunkContents
            .pack('H*', hash('crc32b', $chunkContents));
        $largePng = substr($png, 0, $iendOffset).$textChunk.substr($png, $iendOffset);

        if (strlen($largePng) !== $targetBytes) {
            throw new RuntimeException('Ukuran fixture PNG tidak sesuai.');
        }

        return $this->writeTemporaryFile('foto-besar.png', $largePng);
    }

    private function writeTemporaryFile(string $filename, string $contents): string
    {
        if ($this->temporaryDirectory === null) {
            throw new RuntimeException('Direktori fixture sementara belum dibuat.');
        }

        $path = $this->temporaryDirectory.DIRECTORY_SEPARATOR.$filename;
        $this->temporaryFiles[] = $path;
        $writtenBytes = file_put_contents($path, $contents);

        if ($writtenBytes !== strlen($contents)) {
            throw new RuntimeException("Tidak dapat menulis fixture {$filename}.");
        }

        return $path;
    }

    private function deleteTemporaryFiles(): void
    {
        $failedPaths = [];
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path) && ! unlink($path)) {
                $failedPaths[] = $path;
            }
        }

        if (
            $this->temporaryDirectory !== null
            && is_dir($this->temporaryDirectory)
            && ! rmdir($this->temporaryDirectory)
        ) {
            $failedPaths[] = $this->temporaryDirectory;
        }

        if ($failedPaths !== []) {
            throw new RuntimeException('Tidak dapat menghapus fixture sementara: '.implode(', ', $failedPaths));
        }
    }
}

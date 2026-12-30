<?php

namespace Tests\Browser;

use App\Models\CaseStatus;
use App\Models\Incident;
use App\Models\RiskLevel;
use App\Models\User;
use Closure;
use Database\Seeders\CaseStatusSeeder;
use Database\Seeders\ForestAreaSeeder;
use Database\Seeders\IncidentTypeSeeder;
use Database\Seeders\RiskLevelSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class Pbi13IncidentVerificationTest extends DuskTestCase
{
    use DatabaseTruncation;
    use PreservesIncidentTestData;

    private const REVIEW_PBI = 'PBI-13';

    private const REVIEW_TABLES = ['risk_levels', 'status_histories', 'notifications'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleSeeder::class, CaseStatusSeeder::class, IncidentTypeSeeder::class,
            RiskLevelSeeder::class, ForestAreaSeeder::class, UserSeeder::class,
        ]);
    }

    /**
     * FG-13 / TC-PBI13-02, TC-PBI13-03, TC-PBI13-09 — Mulai dan verifikasi laporan
     * dengan keyboard. Risiko, catatan, dan keputusan tetap terlihat setelah muat ulang.
     */
    #[DataProvider('viewportWidths')]
    public function test_admin_verifies_a_report_from_the_queue_and_the_result_persists(int $width): void
    {
        $incident = $this->incidentWithStatus('Reported');
        $risk = RiskLevel::active()->orderBy('sort_order')->orderBy('id')->firstOrFail();
        $note = 'Lokasi sesuai bukti.';

        $this->browseVerificationForm($incident, $width, function (Browser $browser) use ($incident, $risk, $note): void {
            $browser->keys('#risk_level_id', '{ARROW_DOWN}', '{TAB}')
                ->assertSelected('risk_level_id', (string) $risk->id)
                ->keys('#note', $note, '{TAB}')
                ->keys('form:has(#risk_level_id) button[type="submit"]', '{ENTER}')
                ->waitForText('Status: Verified')
                ->assertSee('Status kasus berhasil diperbarui.')
                ->assertSee('Risiko: '.$risk->name)
                ->assertMissing('@suspected-status')
                ->refresh()
                ->waitForText('Status: Verified')
                ->assertSee('Lini Masa Riwayat Kasus')
                ->assertSee($note)
                ->visitRoute('admin.incidents.index', ['status' => 'needs-verification'])
                ->assertDontSee($incident->code);
        });
    }

    /**
     * FG-13 / TC-PBI13-05a, TC-PBI13-09 — Tolak laporan dari antrean memakai keyboard.
     * Status Rejected tersimpan, laporan keluar dari antrean, dan Citizen dapat membaca alasannya.
     */
    #[DataProvider('viewportWidths')]
    public function test_admin_rejects_a_report_and_citizen_can_read_the_persisted_reason(int $width): void
    {
        $incident = $this->incidentWithStatus('Reported');
        $reason = 'Foto tidak menunjukkan kejadian yang dilaporkan.';

        $this->browseVerificationForm($incident, $width, function (Browser $browser) use ($incident, $reason): void {
            $browser->keys('form:has(#reject_reason) button[type="submit"]', '{ENTER}')
                ->assertFocused('#reject_reason')
                ->keys('#reject_reason', '  '.$reason.'  ', '{TAB}')
                ->keys('form:has(#reject_reason) button[type="submit"]', '{ENTER}')
                ->waitForText('Status: Rejected')
                ->assertSee('Status kasus berhasil diperbarui.')
                ->assertSee('Ditolak')
                ->assertMissing('@suspected-status')
                ->refresh()
                ->waitForText($reason)
                ->visitRoute('admin.incidents.index', ['status' => 'needs-verification'])
                ->assertDontSee($incident->code);

            $this->loginAsCitizen($browser)
                ->visitRoute('citizen.incidents.show', $incident)
                ->waitForText($reason)
                ->assertSee('Ditolak');
        });
    }

    /**
     * FG-13 / TC-PBI13-04a — Kirim verifikasi tanpa memilih tingkat risiko.
     * Browser menahan pengiriman dan status tetap Under Verification.
     */
    public function test_verification_requires_a_risk_level_before_the_browser_submits(): void
    {
        $incident = $this->incidentWithStatus('Under Verification');

        $this->browse(function (Browser $browser) use ($incident): void {
            $this->openDecisionForm($browser, $incident)
                ->press('Verifikasi Laporan')
                ->assertFocused('#risk_level_id')
                ->assertScript('document.querySelector("#risk_level_id").validity.valueMissing')
                ->refresh()
                ->waitForText('Status: Under Verification');
        });
    }

    /**
     * FG-13 / TC-PBI13-05b, TC-PBI13-05c — Uji alasan penolakan kosong dan batas panjang.
     * Browser menolak 0 dan 9 karakter, menerima 10 karakter, dan membatasi input pada 1000.
     */
    public function test_rejection_reason_is_required_and_accepts_10_to_1000_characters(): void
    {
        $incident = $this->incidentWithStatus('Under Verification');

        $this->browse(function (Browser $browser) use ($incident): void {
            $this->openDecisionForm($browser, $incident)
                ->press('Tolak Laporan Ini')
                ->assertFocused('#reject_reason')
                ->assertScript('document.querySelector("#reject_reason").validity.valueMissing')
                ->type('reject_reason', '123456789')
                ->press('Tolak Laporan Ini')
                ->assertScript('document.querySelector("#reject_reason").validity.tooShort')
                ->type('reject_reason', '1234567890')
                ->assertScript('document.querySelector("#reject_reason").validity.valid')
                ->type('reject_reason', str_repeat('a', 1001))
                ->assertInputValue('reject_reason', str_repeat('a', 1000))
                ->assertScript('document.querySelector("#reject_reason").validity.valid')
                ->assertSee('Status: Under Verification');
        });
    }

    /**
     * FG-13 / TC-PBI13-05b — Kirim alasan berisi spasi saja, lalu perbaiki.
     * Pesan wajib isi tampil di bawah field dan alasan yang diperbaiki menghasilkan status Rejected.
     */
    public function test_whitespace_only_reason_displays_an_error_and_allows_correction(): void
    {
        $incident = $this->incidentWithStatus('Under Verification');
        $validReason = 'Foto tidak cocok dengan lokasi.';
        $error = 'Alasan penolakan laporan wajib diisi.';

        $this->browse(function (Browser $browser) use ($incident, $validReason, $error): void {
            $this->openDecisionForm($browser, $incident)
                ->type('reject_reason', str_repeat(' ', 12))
                ->press('Tolak Laporan Ini')
                ->waitForText($error)
                ->assertSeeIn('#reject_reason + p', $error)
                ->assertSee('Status: Under Verification')
                ->type('reject_reason', $validReason)
                ->press('Tolak Laporan Ini')
                ->waitForText('Status: Rejected')
                ->assertSee($validReason);
        });
    }

    /**
     * FG-13 / TC-PBI13-04b — Kirim form setelah master risiko yang dipilih berubah.
     * Pesan kesalahan tampil di bawah pilihan risiko dan pilihan terbaru dapat disimpan.
     */
    public function test_verification_displays_a_field_error_when_the_selected_risk_changes(): void
    {
        $incident = $this->incidentWithStatus('Under Verification');
        $risk = RiskLevel::active()->firstOrFail();
        $newRiskName = 'Risiko diperbarui';
        $error = 'Pilihan risiko sudah berubah. Pilih kembali tingkat risiko dari daftar terbaru.';

        $this->browse(function (Browser $browser) use ($incident, $risk, $newRiskName, $error): void {
            $this->openDecisionForm($browser, $incident)
                ->select('risk_level_id', (string) $risk->id);

            $risk->update(['name' => $newRiskName]);

            $browser->press('Verifikasi Laporan')
                ->waitForText($error)
                ->assertSeeIn('#risk_level_id + p', $error)
                ->assertSee('Status: Under Verification')
                ->select('risk_level_id', (string) $risk->id)
                ->press('Verifikasi Laporan')
                ->waitForText('Status: Verified')
                ->assertSee('Risiko: '.$newRiskName);
        });
    }

    /**
     * FG-13 / TC-PBI13-04c — Buka form saat semua tingkat risiko nonaktif.
     * Pemilihan risiko dan tombol verifikasi dinonaktifkan, sementara penolakan tersedia.
     */
    public function test_verification_is_disabled_when_there_are_no_active_risk_levels(): void
    {
        $incident = $this->incidentWithStatus('Under Verification');
        RiskLevel::query()->update(['is_active' => false]);

        $this->browse(function (Browser $browser) use ($incident): void {
            $this->openDecisionForm($browser, $incident)
                ->assertSee('Belum ada tingkat risiko aktif.')
                ->assertDisabled('#risk_level_id')
                ->assertDisabled('form:has(#risk_level_id) button[type="submit"]')
                ->assertEnabled('form:has(#reject_reason) button[type="submit"]');
        });
    }

    /** @return array<string, array{int}> */
    public static function viewportWidths(): array
    {
        return ['ponsel' => [360], 'desktop' => [1280]];
    }

    private function incidentWithStatus(string $status): Incident
    {
        return Incident::factory()->create([
            'reporter_id' => User::where('email', 'citizen1@forestguard.test')->sole()->id,
            'case_status_id' => CaseStatus::where('name', $status)->sole()->id,
        ]);
    }

    private function openDecisionForm(Browser $browser, Incident $incident): Browser
    {
        return $this->loginAsAdmin($browser)
            ->visitRoute('admin.incidents.show', $incident)
            ->waitForText('Status: Under Verification');
    }

    /** @param Closure(Browser): void $verify */
    private function browseVerificationForm(Incident $incident, int $width, Closure $verify): void
    {
        $detailLink = 'a[href="'.route('admin.incidents.show', $incident).'"]';

        $this->browse(function (Browser $browser) use ($incident, $width, $verify, $detailLink): void {
            $this->loginAsAdmin($browser)
                ->clickLink('Kasus')
                ->waitForRoute('admin.incidents.index')
                ->clickLink('Perlu verifikasi')
                ->waitForText($incident->code);

            $devTools = new ChromeDevToolsDriver($browser->driver);
            $devTools->execute('Emulation.setDeviceMetricsOverride', [
                'width' => $width,
                'height' => 900,
                'deviceScaleFactor' => 1,
                'mobile' => false,
            ]);

            try {
                $browser->assertScript('window.innerWidth', $width)
                    ->keys($detailLink, '{ENTER}')
                    ->waitForText('Status: Reported')
                    ->assertSeeIn('@suspected-status', 'Dugaan')
                    ->keys('form:has(input[value="Under Verification"]) button[type="submit"]', '{ENTER}')
                    ->waitForText('Status: Under Verification')
                    ->assertSeeIn('@suspected-status', 'Dugaan');

                $verify($browser);
            } finally {
                $devTools->execute('Emulation.clearDeviceMetricsOverride');
            }
        });
    }
}

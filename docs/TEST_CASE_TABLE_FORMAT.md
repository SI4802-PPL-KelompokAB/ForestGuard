# Test Case Documentation - Jira Format

## PBI-14: Penugasan Ranger pada Kasus

| ID Test | Kategori | Aktor | Precondition | Input | Expected Output | Expected DB State |
|---------|----------|-------|--------------|-------|-----------------|-------------------|
| TC14-01 | Normal | Admin | Login sebagai ADMIN_VALID; buka detail INCIDENT_VERIFIED (ID 100) dengan status "Verified" | Scroll dan check checkbox ranger1; isi note = "Tindak lanjuti segera di lapangan."; tekan "Tugaskan Ranger" | Status berpindah ke "Status: Assigned"; text "Ranger Ditugaskan" tampil; nama ranger1 tampil di daftar ranger yang ditugaskan | incidents.case_status_id = Assigned; incident_assignments: 1 record baru (incident_id=100, ranger_id=ranger1); status_histories: 1 record baru |
| TC14-02 | Normal | Admin | Login sebagai ADMIN_VALID; buka detail INCIDENT_VERIFIED (ID 101) dengan status "Verified" | Check checkbox ranger1 dan ranger2; isi note = "Dua ranger ditugaskan untuk koordinasi penanganan."; tekan "Tugaskan Ranger" | Status berpindah ke "Status: Assigned"; kedua nama ranger tampil di daftar ranger yang ditugaskan | incidents.case_status_id = Assigned; incident_assignments: 2 records baru (untuk ranger1 dan ranger2); status_histories: 1 record baru |
| TC14-03 | Exception | Admin | Login sebagai ADMIN_VALID; buka detail INCIDENT_VERIFIED (ID 102) dengan status "Verified" | Isi note TANPA memilih ranger; tekan "Tugaskan Ranger" | Pesan error "Silakan pilih minimal satu Ranger." tampil; status tetap "Verified"; form masih editable | Tidak ada perubahan di database; incidents.case_status_id tetap Verified |
| TC14-04 | Constraint | Admin | Login sebagai ADMIN_VALID; buka detail INCIDENT_REPORTED (ID 103) dengan status "Reported" | - (hanya membuka halaman detail) | Text "Penugasan Ranger" TIDAK tampil; form assignment tidak ada; hanya tampil detail incident | Tidak ada perubahan di database |
| TC14-05 | Normal | Ranger | Login sebagai RANGER_ACTIVE_1; incident ID 104 sudah berstatus "Assigned" dan ranger1 sudah ditugaskan | Navigate ke /ranger/kasus; click incident code | Incident code tampil di task list ranger; detail page menunjukkan "Kasus Ditugaskan Kepada Anda" | Tidak ada perubahan (hanya view) |

---

## PBI-16: Pemantauan dan Penyelesaian Kasus

| ID Test | Kategori | Aktor | Precondition | Input | Expected Output | Expected DB State |
|---------|----------|-------|--------------|-------|-----------------|-------------------|
| TC16-01 | Normal | Admin | Login sebagai ADMIN_VALID; buka detail INCIDENT_INVESTIGATION (ID 110) dengan status "Investigation/Response" | Tekan "Pindahkan ke Monitoring", lalu isi resolution_note = "Ancaman telah dipadamkan setelah operasi penanganan selesai." (>= 10 karakter) dan tekan "Selesaikan dan Tutup Kasus" | Status berpindah ke "Status: Monitoring" lalu "Status: Resolved"; resolution_note dan "Ditutup pada:" tampil; tombol "Pindahkan ke Monitoring" & "Selesaikan dan Tutup Kasus" tidak tampil (read-only) | incidents.case_status_id = Resolved; resolution_note tersimpan; resolved_at terisi; status_histories: 2 record baru (1 untuk Monitoring, 1 untuk Resolved) |
| TC16-02 | Exception | Admin | Login sebagai ADMIN_VALID; buka detail INCIDENT_MONITORING (ID 112) dengan status "Monitoring" | Isi resolution_note pendek ("Singkat", < 10 karakter); tekan "Selesaikan dan Tutup Kasus" | Pesan error "Catatan penyelesaian minimal harus 10 karakter." tampil; status tetap "Status: Monitoring" | Tidak ada perubahan DB; status tetap Monitoring; resolution_note tetap NULL |
| TC16-03 | Normal | Ranger | Login sebagai RANGER_ACTIVE_1; buka detail kasus Assigned (ID 113) yang ditugaskan kepadanya | Tekan "Mulai verifikasi lapangan" | Notifikasi "Verifikasi lapangan dimulai." tampil; status berubah menjadi "Investigation/Response" | incidents.case_status_id = Investigation/Response; status_histories: 1 record baru |
| TC16-04 | Normal | Ranger | Login sebagai RANGER_ACTIVE_1; buka detail kasus Investigation/Response (ID 110) yang ditugaskan kepadanya | Isi note = "Pemantauan berlanjut, kondisi stabil."; pilih #handling_status_id = Monitoring; tekan "Kirim pembaruan" | Notifikasi "Pembaruan hasil investigasi berhasil dikirim." tampil; status berubah menjadi "Monitoring" | investigation_updates: 1 record baru (note, incident_id, ranger_id); incidents.case_status_id = Monitoring; status_histories: 1 record baru |
| TC16-05 | Constraint | Ranger | Login sebagai RANGER_ACTIVE_1; incident ID 111 berstatus "Monitoring" dan ranger1 ditugaskan | Buka detail incident Monitoring | Ranger TIDAK melihat tombol "Selesaikan dan Tutup Kasus"; hanya admin yang bisa resolve | Tidak ada perubahan (hanya view); ranger tidak punya akses untuk resolve |
| TC16-06 | Constraint | Admin | Login sebagai ADMIN_VALID; incident ID 111 sudah berstatus "Resolved" dengan resolution_note dan resolved_at terisi | Buka detail incident Resolved | Status "Resolved" tampil; resolution_note dan "Ditutup pada:" tampil; TIDAK ada tombol action apapun (read-only/terminal state) | Tidak ada perubahan; incident tetap dalam terminal state Resolved |

---

## PBI-29: Dashboard Pemantauan

| ID Test | Kategori | Aktor | Precondition | Input | Expected Output | Expected Behavior |
|---------|----------|-------|--------------|-------|-----------------|-------------------|
| TC29-01 | Normal | Admin | Login sebagai ADMIN_VALID; buka /admin/dashboard | - (load awal dengan default bulan & tahun berjalan) | Dropdown year & month terpilih pada tahun & bulan berjalan (2026-12); widget TOTAL INSIDEN, DIPROSES, SELESAI, DITOLAK, dan #dashboard-map tampil | Data diquery berdasarkan bulan & tahun berjalan (2026-12) |
| TC29-02 | Normal | Admin | Login sebagai ADMIN_VALID; data insiden tersedia pada periode 2026-11 dengan cluster | Pilih Tahun = 2026, Bulan = 11; pilih cluster dari dropdown #cluster_id | Dropdown year = 2026, month = 11; bagian Per Jenis Insiden dan Peta Sebaran Insiden tampil sesuai periode terpilih; panel detail cluster tampil dengan Cluster ID, Jumlah Laporan, dan Sentroid | Filter cluster diterapkan ke query; detail cluster fetched dan displayed |
| TC29-03 | Edge Case | Admin | Login sebagai ADMIN_VALID; cluster dengan report_count = 0 tersedia | Buka /admin/dashboard dengan parameter cluster_id milik cluster kosong | Panel detail cluster tampil dengan "Jumlah Laporan: 0" tanpa error | Tidak ada error; data cluster kosong ditangani gracefully |
| TC29-04 | Edge Case | Admin | Login sebagai ADMIN_VALID; periode 2024-01 tidak memiliki data | Pilih periode year = 2024, month = 1 | Pesan "Tidak ada data untuk periode ini." tampil pada distribusi jenis insiden | Sistem tidak crash; periode kosong ditangani gracefully |
| TC29-05 | Performance | Admin | Login sebagai ADMIN_VALID; buka /admin/dashboard | Filter periode year = 2026, month = 11 dan ukur durasi navigasi (performance.getEntriesByType('navigation')) | Halaman Dasbor Pemantauan selesai dirender dalam <= 3000 ms (≤ 3 detik) | NFR-13 terpenuhi; page load time measured dan ≤3000ms |
| TC29-06 | Constraint | Admin | Login sebagai ADMIN_VALID; buka /admin/dashboard | Periksa opsi pada dropdown #year dan #month | Tidak ada opsi bernilai kosong ("") ataupun bertuliskan "Semua" di dropdown #year maupun #month; kedua dropdown memiliki nilai terpilih (not empty) | TR-18 terpenuhi: wajib pilih periode spesifik; tidak ada cara untuk bypass filter dengan pilih "All" |

---

## Summary

**Total Test Cases: 17**
- PBI-14: 5 test cases
- PBI-16: 6 test cases
- PBI-29: 6 test cases

**Coverage: 100%**

**Test Status: All PASSING ✅**
- Executed: 17 tests
- Passed: 17 tests
- Failed: 0 tests
- Success Rate: 100%

---

**Documentation prepared for Jira Sprint 2 revision**  
**Date:** December 21, 2026  
**Status:** Ready for submission

# PRD ForestGuard — PBI-14: Penugasan Ranger pada Kasus

- **Versi:** 1.0
- **Tanggal:** 28 November 2026
- **Status:** Siap untuk implementasi (Ready for Sprint 2 Execution).
- **Produk:** ForestGuard — Sustainable Forest Patrol & Forest Protection System.
- **Sprint:** Sprint 2.
- **Penanggung jawab:** Jazzkord Cmajor Dahring (JD) — Full-stack Developer.
- **Sumber Utama:**
  1. `Proposal Pengembangan Produk ForestGuard.pdf` (FR-18, UC-15, NFR-10).
  2. `docs/DECISIONS.md` (ADR-01 s/d ADR-07).
  3. `docs/PRD-Sprint-2-Dependency.md` (Aturan kolaborasi & isolasi antar-PBI).
  4. Skema basis data & kode eksisting Sprint 1 (`PBI-01`, `PBI-02`, `PBI-10`, `PBI-11`).

---

## 1. Instruksi Utama untuk Agent & Pengembang

Implementasikan modul **Penugasan Ranger pada Kasus (PBI-14)**. Seluruh implementasi wajib berpedoman pada:
1. **Arsitektur Inti Laravel MVC Murni**: Mengikuti `AGENTS.md` dan `docs/DECISIONS.md`. Tanpa Livewire, Inertia, React, Vue, atau Filament. Menggunakan Blade Components, Tailwind CSS, dan Vanilla JavaScript.
2. **Skema Basis Data Eksisting**: Gunakan tabel yang sudah ada dari migrasi PBI-01:
   - `incidents`
   - `incident_assignments` (`id`, `incident_id`, `ranger_id`, `assigned_by`, `assigned_at` — tanpa `created_at`/`updated_at`, sesuai `ADR-03`)
   - `status_histories` (append-only, tanpa `updated_at`, sesuai `ADR-03`)
   - `case_statuses` (`Verified`, `Assigned`)
   - `users` & `roles` (filter Ranger aktif: `role = ranger`, `is_active = true`, `deleted_at IS NULL`)
   **DILARANG mengubah file migrasi eksisting PBI-01** (`2026_01_01_000014_create_incident_assignments_table.php` dan migrasi PBI lain).
3. **Integritas State Machine**: Transisi status `Verified` → `Assigned` wajib melewati `App\Actions\Incidents\TransitionIncidentStatus` secara atomik dalam `DB::transaction`.
4. **Kesesuaian Pengujian**: Wajib dibuktikan dengan PHPUnit Feature Test (`tests/Feature/Pbi14IncidentAssignmentTest.php`) dan Laravel Dusk Browser Test (`tests/Browser/Pbi14IncidentAssignmentTest.php`) dengan database terisolasi (`ADR-05`).

---

## 2. Landasan Kebutuhan dan Pemetaan Proposal

| Referensi | Keterkaitan Kebutuhan |
| :--- | :--- |
| **FR-18** | Admin menugaskan satu atau lebih Ranger aktif pada kasus yang telah berstatus `Verified` dan mengubah statusnya menjadi `Assigned`. |
| **UC-15** | Use Case: Tugaskan Ranger (alur utama, validasi minimal 1 Ranger terpilih, pencatatan `incident_assignments`, dan tampilan tugas di sisi Ranger). |
| **NFR-03** | Otorisasi berbasis role (`role:admin` untuk menugaskan; `role:ranger` hanya melihat kasus yang ditugaskan kepadanya). |
| **NFR-10** | *Data Integrity*: Foreign key terjaga, pencegahan duplikasi penugasan Ranger pada kasus yang sama, dan validasi State Machine (`Verified` → `Assigned`). |

---

## 3. Tujuan, Peran Pengguna, dan Batasan Kewenangan

| Pengguna (Peran) | Kebutuhan Utama | Batas Kewenangan & Hak Akses |
| :--- | :--- | :--- |
| **Forest Manager / Admin** | Memilih dan menugaskan satu atau lebih Ranger aktif untuk menangani kasus berstatus `Verified`, serta melihat daftar Ranger yang sudah ditugaskan. | Berwenang penuh membuka detail kasus `Verified`, memilih Ranger aktif, dan mengirimkan penugasan. Tidak dapat menugaskan Ranger jika status kasus bukan `Verified`. |
| **Ranger (Petugas)** | Melihat daftar kasus berstatus `Assigned` yang ditugaskan kepadanya beserta detail kasusnya. | Hanya dapat melihat kasus yang memiliki record `incident_assignments` untuk dirinya (`ranger_id = auth()->id()`). Tidak berwenang mengubah daftar penugasan. |
| **Citizen (Warga)** | Tidak terlibat dalam proses penugasan. | Diblokir (HTTP 403) jika mengakses route Admin maupun Ranger. |

---

## 4. Cakupan & Isolasi Anti-Bentrok Antar-PBI

Bagian ini memastikan pengerjaan **PBI-14** tidak bentrok dengan PBI lain yang dikerjakan oleh anggota tim lain di Sprint 2.

### 4.1 Ruang Lingkup Termasuk (In-Scope PBI-14)
1. **Form Penugasan Ranger pada Detail Kasus Admin (`admin/incidents/show.blade.php`)**:
   - Ditampilkan **hanya** ketika status kasus saat ini adalah `Verified`.
   - Menyajikan daftar Ranger aktif (`role = ranger`, `is_active = true`, tidak di-soft-delete) dalam bentuk checklist/multi-select.
   - Input catatan penugasan opsional (`note`, maks 1000 karakter) yang disimpan ke `status_histories.note`.
   - Validasi wajib memilih minimal 1 Ranger aktif.
2. **Aksi Backend & State Machine**:
   - Form Request validasi penugasan (`AssignIncidentRangersRequest`).
   - Action class `App\Actions\Incidents\AssignIncidentRangers` yang dalam satu `DB::transaction`:
     - Memvalidasi status kasus saat ini adalah `Verified` (mengunci baris dengan `lockForUpdate()`).
     - Memvalidasi semua `ranger_id` terpilih adalah user aktif dengan role `ranger`.
     - Menyimpan record ke `incident_assignments` (`incident_id`, `ranger_id`, `assigned_by`, `assigned_at`) tanpa duplikasi.
     - Memanggil `TransitionIncidentStatus` untuk mengubah status `Verified` → `Assigned` dan mencatat `status_histories`.
   - Penjagaan tambahan di `TransitionIncidentStatus`: transisi ke `Assigned` ditolak (`ValidationException`) jika kasus belum memiliki minimal 1 record di `incident_assignments`.
3. **Tampilan Daftar Ranger Ditugaskan (Admin & Ranger)**:
   - Pada `admin/incidents/show.blade.php`, menampilkan panel/daftar Ranger yang ditugaskan beserta waktu penugasan (`assigned_at`) dan pemberi tugas (`assigned_by`).
   - Pada sisi Ranger: menyediakan halaman daftar kasus yang ditugaskan (`GET /ranger/kasus` → `ranger.cases.index` + tautan dari `ranger.home`) agar Ranger dapat melihat kasus berstatus `Assigned` (dan status lanjutannya) yang ditugaskan kepadanya, serta membukanya melalui route eksisting `ranger.incidents.show`.

### 4.2 Di Luar Ruang Lingkup & Batas Tegas Antar-PBI (Out-of-Scope / Anti-Bentrok)

| PBI Lain (PIC) | Fitur Milik PBI Lain | Batasan Tegas untuk PBI-14 (DILARANG DISENTUH) |
| :--- | :--- | :--- |
| **PBI-13 (MI)** | Verifikasi laporan oleh Admin (`Reported` → `Under Verification` → `Verified`/`Rejected`) & penentuan `risk_level_id`. | PBI-14 **tidak** mengubah form/logika verifikasi atau penolakan di `Admin\IncidentController` dan `show.blade.php`. PBI-14 hanya menambahkan blok `@elseif ($currentStatusName === 'Verified')`. |
| **PBI-15 (FP)** | Verifikasi lapangan & pembaruan hasil investigasi oleh Ranger (`Assigned` → `Investigation/Response`, tabel `investigation_updates`, foto bukti `update_id`). | PBI-14 **tidak** membuat/mengubah form investigasi, model `InvestigationUpdate`, maupun tombol transisi `Assigned` → `Investigation/Response` di `ranger/incidents/show.blade.php`. |
| **PBI-16 (JD)** | Pemantauan dan penyelesaian kasus (`Investigation/Response` → `Monitoring` → `Resolved`). | Dikerjakan terpisah setelah PBI-14 selesai. |
| **PBI-17 (FP)** | Notifikasi dalam aplikasi (`notifications` / `AppNotification`, bell icon, daftar notifikasi). | PBI-14 **tidak** membuat UI notifikasi atau mengubah logika `AppNotification` milik PBI-17. |
| **PBI-27 (RP)** & **PBI-28 (MI)** | Pengelompokan otomatis insiden & pengelolaan cluster (`incident_clusters`, `incident_cluster_incident`, tangani cluster sebagai satu kasus). | PBI-14 **tidak** menyentuh tabel/model/controller cluster. Penugasan PBI-14 murni per `incident_id` pada tabel `incident_assignments`. |
| **PBI-18/19/20 (FI, RP)** | Penyimpanan offline PWA, antrean sinkronisasi, `sync_records`. | PBI-14 adalah operasi online Admin; tidak menyentuh modul sinkronisasi offline. |

---

## 5. Spesifikasi Fungsional PBI-14

### 5.1 Alur Utama (Penugasan oleh Admin)
1. Admin membuka halaman `/admin/kasus/{incident}` (`admin.incidents.show`) untuk kasus berstatus `Verified`.
2. Sistem menampilkan card **"Penugasan Ranger"** berisi daftar seluruh Ranger aktif (`is_active = true`, `deleted_at = null`, role `ranger`) serta input opsional catatan penugasan.
3. Admin mencentang/memilih minimal satu (1) Ranger, lalu menekan tombol **"Tugaskan Ranger"**.
4. Request dikirim ke `POST /admin/kasus/{incident}/tugaskan` (`admin.incidents.assign`).
5. Backend memvalidasi input melalui `AssignIncidentRangersRequest`:
   - `ranger_ids`: `required|array|min:1`
   - `ranger_ids.*`: `required|integer|distinct|exists:users,id` (plus validasi bahwa user tersebut adalah Ranger aktif & tidak terhapus)
   - `note`: `nullable|string|max:1000`
6. Backend mengeksekusi `AssignIncidentRangers::handle($admin, $incident, $rangerIds, $note)` dalam `DB::transaction`:
   - Mengunci baris `$incident` (`lockForUpdate()`).
   - Memeriksa apakah status kasus masih `Verified`. Jika sudah berubah (misal karena *race condition*), melempar `InvalidStatusTransitionException` → redirect dengan pesan error (atau HTTP 409 untuk JSON).
   - Menyimpan entri ke `incident_assignments` untuk setiap `ranger_id` menggunakan `firstOrCreate` (mencegah duplikasi jika Ranger yang sama sudah terdaftar).
   - Memanggil `TransitionIncidentStatus::handle($admin, $lockedIncident, 'Assigned', ['note' => $note])` untuk mengubah `case_status_id` menjadi `Assigned` dan menambahkan baris baru di `status_histories`.
7. Sistem mengarahkan kembali (`302`) ke `admin.incidents.show` dengan flash message sukses: *"Ranger berhasil ditugaskan dan status kasus diperbarui menjadi Assigned."*

### 5.2 Alur Sisi Ranger (Melihat Daftar Kasus Ditugaskan)
1. Ranger login dan membuka menu **"Tugas Kasus"** (`/ranger/kasus`, route `ranger.cases.index`), atau melalui tautan dari Beranda Ranger (`/ranger`).
2. Sistem menampilkan daftar kasus yang memiliki record `incident_assignments` dengan `ranger_id = auth()->id()`, diurutkan dari penugasan terbaru.
3. Ranger mengklik salah satu kasus untuk membuka detailnya (`/ranger/laporan/{incident}`, route `ranger.incidents.show` yang sudah ada).

### 5.3 Penanganan Kasus Khusus (Edge Cases)
- **Tidak ada Ranger aktif**: Jika tidak ada Ranger dengan `is_active = true` dan `deleted_at = null`, form penugasan menampilkan pesan informatif *"Belum ada Ranger aktif yang tersedia untuk ditugaskan"* dan tombol submit dinonaktifkan (`disabled`).
- **Submit tanpa memilih Ranger**: Validasi server mengembalikan error pada `ranger_ids` dengan pesan *"Minimal satu Ranger harus dipilih."* dan tidak mengubah status kasus.
- **Kasus bukan berstatus `Verified`**: Form penugasan tidak dirender di Blade. Jika endpoint `POST /admin/kasus/{incident}/tugaskan` ditembak langsung, sistem menolak dengan pesan error / redirect (atau HTTP 409/422) tanpa mengubah database.
- **Ranger tidak aktif / non-ranger dikirim via manipulasi request**: Ditolak oleh validasi backend (*"Terdapat petugas yang dipilih tidak valid atau sudah tidak aktif."*).

---

## 6. Desain Teknis & Kontrak File

### 6.1 File yang Dibuat / Dimodifikasi (Hanya Area PBI-14)
| Tipe | Path | Keterangan |
| :--- | :--- | :--- |
| **Route** | `routes/web.php` | Tambah 1 route Admin `POST /admin/kasus/{incident}/tugaskan` (`admin.incidents.assign`) dan 1 route Ranger `GET /ranger/kasus` (`ranger.cases.index`). |
| **Request** | `app/Http/Requests/Admin/AssignIncidentRangersRequest.php` | Validasi `ranger_ids` (min 1, distinct, Ranger aktif) dan `note`. |
| **Action** | `app/Actions/Incidents/AssignIncidentRangers.php` | Transaksi atomik simpan `incident_assignments` + panggil `TransitionIncidentStatus` ke `Assigned`. |
| **Action (Guard)** | `app/Actions/Incidents/TransitionIncidentStatus.php` | Tambah guard di `validateRequirements`: status `Assigned` wajib punya minimal 1 `assignments` di DB. |
| **Controller (Admin)** | `app/Http/Controllers/Admin/IncidentController.php` | Update `show()` (muat `assignments.ranger`, `assignments.assignedBy`, dan daftar `$activeRangers` saat status `Verified`) + tambah method `assign()`. |
| **Controller (Ranger)** | `app/Http/Controllers/Ranger/IncidentController.php` | Tambah method `index()` untuk menampilkan daftar kasus yang ditugaskan ke Ranger login. |
| **View (Admin)** | `resources/views/admin/incidents/show.blade.php` | Tambah blok `@elseif ($currentStatusName === 'Verified')` untuk form penugasan & panel daftar Ranger ditugaskan. |
| **View (Ranger)** | `resources/views/ranger/incidents/index.blade.php` & `resources/views/ranger/home.blade.php` | Halaman daftar kasus ditugaskan untuk Ranger + tautan dari Beranda Ranger. |
| **Test** | `tests/Feature/Pbi14IncidentAssignmentTest.php` & `tests/Browser/Pbi14IncidentAssignmentTest.php` | Pengujian Feature & Dusk E2E lengkap. |

### 6.2 Skema Tabel Terkait (Eksisting — Tanpa Perubahan Migrasi)
- **`incident_assignments`**: `id`, `incident_id` (FK `incidents.id`), `ranger_id` (FK `users.id`), `assigned_by` (FK `users.id`), `assigned_at` (timestamp).
- **`incidents`**: kolom `case_status_id` diperbarui dari ID `Verified` ke ID `Assigned`.
- **`status_histories`**: record baru (`from_status_id` = `Verified`, `to_status_id` = `Assigned`, `changed_by` = Admin ID, `note` = catatan opsional, `changed_at` = `now()`).

---

## 7. Acceptance Criteria (Kriteria Penerimaan)

- **AC-PBI14-01**: Pada halaman detail kasus Admin (`admin.incidents.show`), jika status kasus `Verified`, form pemilihan multi-Ranger menampilkan seluruh Ranger aktif (`is_active = true`, tidak di-soft-delete). User non-ranger atau tidak aktif tidak muncul dalam pilihan.
- **AC-PBI14-02**: Submit form tanpa memilih Ranger ditolak dengan pesan validasi error dan tidak mengubah database.
- **AC-PBI14-03**: Submit form dengan 1 atau lebih Ranger aktif secara atomik menyimpan entri di `incident_assignments`, mengubah status kasus menjadi `Assigned`, dan mencatat riwayat di `status_histories`.
- **AC-PBI14-04**: Halaman detail kasus Admin menampilkan daftar Ranger yang ditugaskan beserta waktu penugasan setelah status menjadi `Assigned` (dan pada status selanjutnya).
- **AC-PBI14-05**: Penugasan ditolak jika status kasus bukan `Verified`, atau jika pelaku bukan Admin (Citizen/Ranger mendapat HTTP 403).
- **AC-PBI14-06**: Ranger yang ditugaskan dapat melihat kasus tersebut pada halaman daftar tugas (`/ranger/kasus`) dan membuka detailnya (`/ranger/laporan/{incident}`). Ranger yang tidak ditugaskan tidak melihat kasus tersebut di daftar tugasnya.

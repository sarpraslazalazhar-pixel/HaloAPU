# Modul 11 — Jadwal & Monitoring Kebersihan OB

> **Kode Modul:** `MOD-11`  
> **Cakupan Peran:** `akses-checklist-kebersihan` atau legacy `ob` (Mobile Checklist + hak tiket GA sesuai `units`/`sub_units`), `ob_report` / `akses-kelola-kebersihan` (Koordinator OB/GA Web & Mobile), `Admin` non-OB (Scan QR Read-Only), `superadmin` / `Super Admin` / `super_admin`  
> **Terakhir Diperbarui:** 2026-12-22  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini mengelola penjadwalan dan monitoring kebersihan ruangan/sub-area berbasis **QR Code UUID** untuk petugas Office Boy (OB). Seluruh endpoint API berada pada jalur `/api/admin/cleaning/*` dan eksklusif untuk akun `Admin` (guest dan `User` biasa ditolak HTTP `403`).

---

## 2. Daftar Fitur & Perilaku

### 2.1 Master Area Hierarkis, Atur Tugas Inline & Cetak QR (`CleaningAreaController`, `Areas/Index.tsx`, `RoomTasksDialog.tsx`)
- Menampilkan struktur **Gedung (`floor_or_building`) → Lantai/Zona (`parent_id = null`) → Ruangan/Sub-Area** dalam kartu terkelompok (bukan tabel datar), termasuk ringkasan tugas & jam jadwal langsung pada setiap baris ruangan serta pencarian yang mencakup nama gedung, lantai, ruangan, kode, maupun tugas (otomatis mempertahankan node induk).
- Alur tambah dibuat kontekstual: **Tambah Gedung / Lantai** (dengan `<datalist>` gedung yang sudah ada) dan **Tambah Ruangan** langsung di dalam Lantai (prefill `parent_id` & `floor_or_building`, mendukung **Simpan & Tambah Lagi**, serta backend mewarisi `floor_or_building` dari induk bila dikosongkan).
- Modal **Atur Tugas & Jadwal** (`RoomTasksDialog.tsx`) dapat dibuka langsung dari setiap ruangan/lantai untuk menambah tugas inline (`POST /admin/cleaning/tasks/quick`, JSON case-insensitive idempoten), memilih cepat dari daftar saran, mengurutkan checklist, dan menyimpan jadwal (`daily`/`weekly`/`monthly`, jam mulai/batas waktu, durasi maks., petugas OB) tanpa meninggalkan halaman.
- Validasi anti-siklus menolak `parent_id` yang mengarah ke dirinya sendiri atau sub-area turunannya (`CleaningArea::descendantIds()`).
- Setiap area otomatis memperoleh `qr_token` UUID v4 unik saat dibuat; token dapat diperbarui melalui `POST /admin/cleaning/areas/{area}/regenerate-qr`.
- Halaman cetak stiker A4 (`GET /admin/cleaning/areas/print-qr`) mendukung filter lantai/gedung atau ID terpilih serta pilihan grid 2/3/4 kolom menggunakan SVG `qrcode.react` (tanpa ekstensi PHP tambahan).

### 2.2 Master Tugas & Jadwal Fleksibel (`CleaningScheduleController`)
- CRUD Master Tugas (`cleaning_tasks`) dengan penanda `default_photo_required` (hanya saran UI; tidak memblokir pengiriman 0 foto).
- CRUD Jadwal (`cleaning_schedules` + pivot terurut `cleaning_schedule_tasks`) mendukung frekuensi `daily`, `weekly` (`days_of_week` ISO `1..7`), dan `monthly` (`days_of_month` `1..31`), `start_time`, `deadline_time`, `max_duration_minutes` opsional, `assigned_admin_id` opsional, serta toggle aktif/nonaktif.
- Jadwal dengan `deadline_time <= start_time` diperlakukan sebagai shift lintas tengah malam (`CleaningSchedule::windowFor()`).

### 2.3 API Operasional & Foto Bukti Privat (`Api\CleaningController`, `CleaningScheduleService`)
- `POST /api/admin/cleaning/scan`: menerima `{ qr_token: uuid, schedule_id? }`. Admin dengan `canChecklistCleaning()` (direct/role permission `akses-checklist-kebersihan` atau legacy role `ob`) mendapat `mode: 'checklist'` sekaligus memulai/melanjutkan `cleaning_logs` dengan `scanned_at`; admin lainnya (`ob_report`, `Admin` non-OB, dan `superadmin` tanpa permission eksplisit) mendapat `mode: 'readonly'` berisi keterangan ruangan dan log kebersihan terakhir.
- `POST /api/admin/cleaning/submit` (khusus `canChecklistCleaning()`): menerima multipart `items`, `client_submission_id` (idempotency replay), `scanned_at`, `completed_at`, `is_offline_submission`, `notes`, `photos[]`, dan `photo_task_ids[]`.
  - Maksimal foto = jumlah tugas aktif pada jadwal (`0` foto tetap diizinkan).
  - Format foto dibatasi `image/webp` dan `image/avif`; disimpan di disk privat `storage/app/private/cleaning/YYYY/MM/{uuid}.{ext}`.
  - Konversi server opsional ke AVIF (`CLEANING_CONVERT_TO_AVIF=true`) otomatis fallback ke WebP bila GD/AVIF tidak tersedia.
  - Status dihitung otomatis (`completed_on_time` / `completed_late` + `late_reason`).
- `GET /api/admin/cleaning/my-today` (khusus `canChecklistCleaning()`): daftar jadwal aktif hari ini dan ringkasan KPI OB.
- `GET /api/admin/cleaning/monitor` (`canManageCleaning()`): rekap log dan KPI berdasarkan tanggal/status/area/OB/pencarian.
- `GET /api/admin/cleaning/attachments/{id}`: streaming inline private dengan `X-Content-Type-Options: nosniff` (diizinkan untuk `canManageCleaning()` atau pemilik log).

### 2.4 Web Monitoring Harian (Peta Status Zona), Tiket Aktif OB & Export Excel (`CleaningMonitorController`, `Monitor/Index.tsx`, `LaporanKebersihanObExport`)
- Halaman `/admin/cleaning/monitor` menampilkan **dua tampilan**:
  1. **Peta Harian (default)**: banner monitoring dengan auto-refresh ringan tiap 30 detik (saat tab aktif), 4 kartu KPI (*SLA Kepatuhan*, *Zona Selesai*, *Proses & Kendala*, *Tiket Aktif OB*), grid 2 kolom **Peta Status Zona Gedung** yang memuat seluruh jadwal aktif tanggal terpilih (termasuk yang masih `pending` / *Belum*) lengkap legenda filter interaktif, progres tugas `X/Y`, dan jumlah foto, serta panel kanan **Tiket Terkait OB** berisi tiket aktif yang dilaporkan petugas `Admin::cleaningWorkers()` (`url` hanya aktif bila viewer berhak membuka tiket). Klik kartu membuka modal detail log (termasuk foto bukti + `ZoomableImageViewer`) atau modal jadwal & checklist bila belum discan.
  2. **Tabel Log & Export**: tabel log lengkap rentang tanggal `date_from`–`date_to` dan timestamp hingga detik, serta pratinjau foto privat via route web `/admin/cleaning/attachments/{attachment}`.
- Filter mendukung tanggal, gedung/lantai (`floor`), ruangan, petugas OB, status (termasuk `pending` di Peta Harian), dan kata kunci.
- Export Excel `/admin/cleaning/monitor/export` mengunduh `.xlsx` A4 Landscape 15 kolom dengan pewarnaan status, freeze pane, dan autofilter.

### 2.4.1 Kompresi Foto Bukti Mobile (`CleaningPhotoService`)
- Aplikasi Flutter (`lib/core/services/cleaning_photo_service.dart`) mengambil foto khusus kamera dan menjalankan kompresi WebP bertahap (`compressToTargetSize`) menuju target **`<= 100 KB`** (dimulai `1024px` q`68` hingga `640px` q`30`, EXIF dihapus), dan menyimpan hasil terkecil bila semua langkah masih sedikit di atas batas.

### 2.5 Otomatisasi Scheduler (`routes/console.php` in-process)
- `cleaning:mark-missed {--date=} {--dry-run}` — tiap 15 menit (`withoutOverlapping(10)`).
- `cleaning:prune-photos {--days=90} {--dry-run}` — harian `02:30` (`withoutOverlapping(15)`); menghapus file & baris lampiran kedaluwarsa tanpa menghapus log teks/timestamp.

---

## 3. Matriks Hak Akses & Keamanan

| Guard / Peran | `/api/admin/cleaning/*` | `scan` | `submit` / `my-today` | `monitor` | `attachments/{id}` | Web `/admin/cleaning/*` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| Guest / `User` | `403` | `403` | `403` | `403` | `403` | Redirect `/login` |
| `Admin` dengan `akses-checklist-kebersihan` atau role `ob` | Ya | `checklist` | Ya | `403` | Milik sendiri | `403` (kecuali juga memiliki `akses-kelola-kebersihan`) |
| `Admin` role `ob_report` / `akses-kelola-kebersihan` | Ya | `readonly` | `403` | Ya | Semua | Ya |
| `Admin` non-OB | Ya | `readonly` | `403` | `403` | `403` | `403` |
| `superadmin` / `Super Admin` / `super_admin` | Ya | `readonly`* | `403`* | Ya | Semua | Ya |

> **Paritas Tiket GA:** Tidak ada pembatasan khusus terhadap `akses-checklist-kebersihan` maupun role `ob` pada modul tiketing/booking/peminjaman alat (`Ticket::incomingFor`, `Ticket::accessibleBy`, `EquipmentLoanService::canManageLoanTicket`). Untuk akun OB yang juga menyetujui & memproses tiket GA, berikan peran **`operator`** (atau `Koordinator`) + Tim **`GA`** (beserta layanan/`sub_units` GA) lalu centang **Izinkan Scan & Checklist Kebersihan (OB)** di Manajemen Operator.
> `*` Super Admin tetap `readonly` pada scan & ditolak pada `submit` kecuali diberi permission eksplisit `akses-checklist-kebersihan` (`Admin::canChecklistCleaning()` melewati wildcard `Gate::before`).

- Middleware `EnsureAdminCleaningAccess` (`cleaning.admin`) dipasang sebelum validasi Sanctum untuk menjamin guest dan `User` selalu menerima `403 Forbidden`.
- Role `ob`, `ob_report`, serta permission `akses-kelola-kebersihan` dan `akses-checklist-kebersihan` dibuat lewat migrasi idempoten `2026_12_22_000002_seed_cleaning_roles_and_permissions.php` dan `2026_12_22_000003_add_cleaning_checklist_permission.php` (aman dijalankan di cPanel tanpa `db:seed`).

---

## 4. Model, Konfigurasi & Berkas Utama

- **Config**: `config/cleaning.php` (`CLEANING_STORAGE_DISK`, `CLEANING_PHOTO_MAX_KB`, `CLEANING_PHOTO_RETENTION_DAYS`, `CLEANING_CONVERT_TO_AVIF`, `CLEANING_AVIF_QUALITY`).
- **Migrasi**: `2026_12_22_000001_create_cleaning_tables.php`, `2026_12_22_000002_seed_cleaning_roles_and_permissions.php`, `2026_12_22_000003_add_cleaning_checklist_permission.php`.
- **Model**: `CleaningArea`, `CleaningTask`, `CleaningSchedule`, `CleaningScheduleTask`, `CleaningLog`, `CleaningLogItem`, `CleaningLogAttachment`.
- **Service & Export**: `app/Services/CleaningScheduleService.php`, `app/Exports/LaporanKebersihanObExport.php`.
- **Controller & Middleware**: `EnsureAdminCleaningAccess`, `Api\CleaningController`, `Admin\CleaningAreaController`, `Admin\CleaningScheduleController`, `Admin\CleaningMonitorController`.
- **Web UI**: `resources/js/Pages/Admin/Cleaning/{Areas/Index,Areas/RoomTasksDialog,Areas/PrintQr,Schedules/Index,Monitor/Index}.tsx`, `AdminLayout.tsx`, `Admin/Dashboard/Index.tsx`.
- **Commands**: `MarkMissedCleaningSchedulesCommand`, `PruneCleaningPhotosCommand`.

---

## 5. Pengujian Terkait

- `tests/Feature/CleaningFoundationTest.php`
- `tests/Feature/CleaningApiAccessTest.php`
- `tests/Feature/CleaningWebAndExportTest.php`
- `tests/Feature/ConsoleScheduleTest.php`

---

## 6. Riwayat Perubahan & Perbaikan

| Tanggal | Tipe | Ringkasan Perubahan & Perbaikan | Referensi |
| :--- | :--- | :--- | :--- |
| 2026-12-29 | `Refactor` | Jadikan alur penyelesaian tugas OB cukup **checklist tanpa unggah foto** di UI: hapus kartu kamera/unggah foto di `CleaningChecklistScreen`, sembunyikan teks `0 foto` di `CleaningMonitorScreen`, serta rapikan kolom/switch `Saran Foto Bukti` dan teks kuota foto di `RoomTasksDialog`, `Schedules/Index`, dan detail log `Monitor/Index` (foto historis & kompatibilitas API tetap terjaga bila ada data lama). | `cleaning_checklist_screen.dart`, `cleaning_monitor_screen.dart`, `cleaning_widgets_test.dart`, `RoomTasksDialog.tsx`, `Schedules/Index.tsx`, `Monitor/Index.tsx` |
| 2026-12-29 | `Feat` | Kelompokkan kartu pada **Peta Status Zona Gedung** (`/admin/cleaning/monitor`) terpisah per gedung (`floor_or_building`, termasuk grup `Lokasi Belum Dikelompokkan` bila kosong) lengkap ringkasan `X/Y selesai` dan badge `perlu perhatian` di tiap header gedung. | `Monitor/Index.tsx` |
| 2026-12-29 | `Fix` | Ganti `<datalist>` pada field **Nama Gedung / Tempat** (`#area-building` & `#edit-building`) di modal Tambah/Edit Lokasi menjadi dropdown `<select>` bersih (beserta opsi `+ Tambah gedung baru...`) yang beralih ke input teks manual dengan tombol `Pilih dari daftar`. | `Areas/Index.tsx` |
| 2026-12-29 | `Fix` | Optimasi tata letak halaman Monitoring & Area untuk Windows Scale 150% (`1280px` viewport): pindahkan breakpoint grid utama & bar filter dari `xl:` ke `lg:`, rampingkan kontrol bar filter (`h-8 text-xs min-w-0 flex-1`, `lg:flex-nowrap`) agar muat 1 baris, dan tambahkan `whitespace-nowrap` pada tombol header. | `Monitor/Index.tsx`, `Areas/Index.tsx` |
| 2026-12-29 | `Fix` | Ratakan 3 tombol header halaman Area (`Semua Jadwal`, `Cetak Semua QR`, `Tambah Lokasi`) agar sejajar satu baris di sebelah kanan pada desktop (`lg:flex-nowrap shrink-0`) dan ubah label tombol `Tambah Gedung / Lantai` menjadi `Tambah Lokasi`. | `Areas/Index.tsx` |
| 2026-12-29 | `Feat` | Redesign `/admin/cleaning/monitor` dengan tampilan default **Peta Harian** (KPI SLA/Zona Selesai/Proses & Kendala/Tiket Aktif OB, grid status zona per ruangan termasuk status `Belum`, legenda filter interaktif, panel tiket aktif laporan OB, auto-refresh 30 detik, toggle ke Tabel Log & Export Excel), serta kompresi foto bukti mobile WebP bertahap target `<= 100 KB` (`CleaningPhotoService::compressToTargetSize` + unit test). | `CleaningScheduleService.php`, `CleaningMonitorController.php`, `Monitor/Index.tsx`, `CleaningWebAndExportTest.php`, `cleaning_photo_service.dart` |
| 2026-12-22 | `Fix` | Perjelas panduan penugasan peran `operator` + Tim `GA` untuk akun OB di Manajemen Operator, rapikan spasi `generateRandomPassword()`, tambah test paritas persetujuan & pemrosesan tiket GA untuk operator berizin `akses-checklist-kebersihan`, dan perbaiki input urutan (`#area-sort`/`#task-sort`) agar tidak terjebak angka `0`. | `ManajemenOperator/Index.tsx`, `CleaningApiAccessTest.php`, `Areas/Index.tsx`, `Schedules/Index.tsx` |
| 2026-12-22 | `Fix` | Perbaiki gagal simpan jadwal harian dari modal **Atur Tugas** (`days_of_week`/`days_of_month` kosong ditolak rule `array\|min:1` — diubah ke `null` + `exclude_unless` & tampilkan banner error validasi). Tambah permission `akses-checklist-kebersihan` via migrasi idempoten agar admin GA/operator biasa bisa melakukan scan & checklist tanpa dipisah ke role khusus OB (`Admin::canChecklistCleaning()`, `scopeCleaningWorkers()`, checkbox di Manajemen Operator & Manajemen Peran, hapus banner pengalihan OB di Dasbor Web). | `2026_12_22_000003_*`, `Admin.php`, `RoomTasksDialog.tsx`, `AdminManagementController.php` |
| 2026-12-22 | `Feat` | Redesign `/admin/cleaning/areas` menjadi hierarki **Gedung → Lantai/Zona → Ruangan**, tambah modal **Atur Tugas & Jadwal** inline (`RoomTasksDialog.tsx`) + endpoint `POST /admin/cleaning/tasks/quick`, pewarisan otomatis `floor_or_building` dari induk, fitur **Simpan & Tambah Lagi**, dan tautan dua arah dengan `/admin/cleaning/schedules`. | `CleaningAreaController`, `CleaningScheduleController`, `Areas/Index.tsx`, `RoomTasksDialog.tsx` |
| 2026-12-22 | `Feat` | Rilis penuh modul Jadwal & Monitoring Kebersihan OB (migrasi, RBAC `ob`/`ob_report`, REST API, storage privat WebP/AVIF, cron in-process, Web Inertia Area/QR/Jadwal/Monitoring + Export Excel, dan pembatasan tugas aktif pada submit). | `Cleaning*`, `LaporanKebersihanObExport`, `routes/web.php` |

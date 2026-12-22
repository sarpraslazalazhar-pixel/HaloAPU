# Modul 11 — Jadwal & Monitoring Kebersihan OB

> **Kode Modul:** `MOD-11`  
> **Cakupan Peran:** `ob` (Mobile Checklist), `ob_report` (Koordinator OB/GA Web & Mobile), `Admin` non-OB (Scan QR Read-Only), `superadmin` / `Super Admin` / `super_admin`  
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
- `POST /api/admin/cleaning/scan`: menerima `{ qr_token: uuid, schedule_id? }`. Role `ob` mendapat `mode: 'checklist'` sekaligus memulai/melanjutkan `cleaning_logs` dengan `scanned_at`; role `ob_report`, `Admin` non-OB, dan `superadmin` mendapat `mode: 'readonly'` berisi keterangan ruangan dan log kebersihan terakhir.
- `POST /api/admin/cleaning/submit` (khusus `hasRole('ob')`): menerima multipart `items`, `client_submission_id` (idempotency replay), `scanned_at`, `completed_at`, `is_offline_submission`, `notes`, `photos[]`, dan `photo_task_ids[]`.
  - Maksimal foto = jumlah tugas aktif pada jadwal (`0` foto tetap diizinkan).
  - Format foto dibatasi `image/webp` dan `image/avif`; disimpan di disk privat `storage/app/private/cleaning/YYYY/MM/{uuid}.{ext}`.
  - Konversi server opsional ke AVIF (`CLEANING_CONVERT_TO_AVIF=true`) otomatis fallback ke WebP bila GD/AVIF tidak tersedia.
  - Status dihitung otomatis (`completed_on_time` / `completed_late` + `late_reason`).
- `GET /api/admin/cleaning/my-today` (khusus `ob`): daftar jadwal aktif hari ini dan ringkasan KPI OB.
- `GET /api/admin/cleaning/monitor` (`ob_report` / `superadmin`): rekap log dan KPI berdasarkan tanggal/status/area/OB/pencarian.
- `GET /api/admin/cleaning/attachments/{id}`: streaming inline private dengan `X-Content-Type-Options: nosniff` (diizinkan untuk `ob_report`, `superadmin`, atau `ob` pemilik log).

### 2.4 Web Monitoring & Export Excel (`CleaningMonitorController`, `LaporanKebersihanObExport`)
- Halaman `/admin/cleaning/monitor` menampilkan KPI harian, filter tanggal/ruangan/OB/status/kata kunci, tabel log lengkap timestamp hingga detik, modal detail checklist, serta pratinjau foto privat dengan `ZoomableImageViewer` via route web `/admin/cleaning/attachments/{attachment}`.
- Export Excel `/admin/cleaning/monitor/export` mengunduh `.xlsx` A4 Landscape 15 kolom dengan pewarnaan status, freeze pane, dan autofilter.

### 2.5 Otomatisasi Scheduler (`routes/console.php` in-process)
- `cleaning:mark-missed {--date=} {--dry-run}` — tiap 15 menit (`withoutOverlapping(10)`).
- `cleaning:prune-photos {--days=90} {--dry-run}` — harian `02:30` (`withoutOverlapping(15)`); menghapus file & baris lampiran kedaluwarsa tanpa menghapus log teks/timestamp.

---

## 3. Matriks Hak Akses & Keamanan

| Guard / Peran | `/api/admin/cleaning/*` | `scan` | `submit` / `my-today` | `monitor` | `attachments/{id}` | Web `/admin/cleaning/*` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| Guest / `User` | `403` | `403` | `403` | `403` | `403` | Redirect `/login` |
| `Admin` role `ob` | Ya | `checklist` | Ya | `403` | Milik sendiri | `403` (banner info di Dasbor) |
| `Admin` role `ob_report` | Ya | `readonly` | `403` | Ya | Semua | Ya |
| `Admin` non-OB | Ya | `readonly` | `403` | `403` | `403` | `403` |
| `superadmin` / `Super Admin` / `super_admin` | Ya | `readonly` | `403` | Ya | Semua | Ya |

- Middleware `EnsureAdminCleaningAccess` (`cleaning.admin`) dipasang sebelum validasi Sanctum untuk menjamin guest dan `User` selalu menerima `403 Forbidden`.
- Role `ob`, `ob_report`, dan permission `akses-kelola-kebersihan` dibuat lewat migrasi idempoten `2026_12_22_000002_seed_cleaning_roles_and_permissions.php` (aman dijalankan di cPanel tanpa `db:seed`).

---

## 4. Model, Konfigurasi & Berkas Utama

- **Config**: `config/cleaning.php` (`CLEANING_STORAGE_DISK`, `CLEANING_PHOTO_MAX_KB`, `CLEANING_PHOTO_RETENTION_DAYS`, `CLEANING_CONVERT_TO_AVIF`, `CLEANING_AVIF_QUALITY`).
- **Migrasi**: `2026_12_22_000001_create_cleaning_tables.php`, `2026_12_22_000002_seed_cleaning_roles_and_permissions.php`.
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
| 2026-12-22 | `Feat` | Redesign `/admin/cleaning/areas` menjadi hierarki **Gedung → Lantai/Zona → Ruangan**, tambah modal **Atur Tugas & Jadwal** inline (`RoomTasksDialog.tsx`) + endpoint `POST /admin/cleaning/tasks/quick`, pewarisan otomatis `floor_or_building` dari induk, fitur **Simpan & Tambah Lagi**, dan tautan dua arah dengan `/admin/cleaning/schedules`. | `CleaningAreaController`, `CleaningScheduleController`, `Areas/Index.tsx`, `RoomTasksDialog.tsx` |
| 2026-12-22 | `Feat` | Rilis penuh modul Jadwal & Monitoring Kebersihan OB (migrasi, RBAC `ob`/`ob_report`, REST API, storage privat WebP/AVIF, cron in-process, Web Inertia Area/QR/Jadwal/Monitoring + Export Excel, dan pembatasan tugas aktif pada submit). | `Cleaning*`, `LaporanKebersihanObExport`, `routes/web.php` |

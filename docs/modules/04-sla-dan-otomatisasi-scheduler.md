# Modul 04 — SLA, Pengingat & Otomatisasi Scheduler

> **Kode Modul:** `MOD-04`  
> **Cakupan Peran:** Admin, Super Admin (Konfigurasi & Eksekusi Manual); Sistem (Cron/Scheduler & Notifikasi Otomatis)  
> **Terakhir Diperbarui:** 2026-12-18  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini memastikan kedisiplinan waktu layanan melalui perhitungan tenggat *Service Level Agreement* (**SLA**) berbasis jam kerja operasional, mekanisme jeda (*pause/resume*), penyesuaian tenggat dari jadwal/tanggal formulir, peringatan dini (50% SLA & eskalasi pelanggaran 100% SLA), konfigurasi pengingat multi-channel, serta penjadwalan otomatis di latar belakang (*Laravel Scheduler*).

---

## 2. Daftar Fitur & Perilaku

### 2.1 Konfigurasi SLA (`SlaConfigController` & `SlaConfig`)
- **CRUD Tabel Konfigurasi (`/admin/sla-config`)**:
  - Mendukung aturan **Global** (`sub_unit_id = null`) maupun **Spesifik Layanan** (`sub_unit_id`).
  - Kombinasi kunci unik: `sub_unit_id` + `priority` (`Rendah`, `Sedang`, `Tinggi`, `Urgen`) + `jenis` (`respon`, `penyelesaian`), dengan nilai `threshold_minutes` (menit; UI memformat input dalam Jam + Menit).
  - Mencegah duplikasi kombinasi saat tambah maupun edit (`ValidationException` jika kombinasi sudah ada).
  - `SlaConfig::getThreshold()` menormalisasi nilai prioritas melalui `SlaConfig::normalizePriority()` (memetakan alias Inggris/legacy seperti `normal`/`medium` → `Sedang`, `low` → `Rendah`, `high` → `Tinggi`, `urgent` → `Urgen`, serta `null`/kosong → `Sedang`), mencari aturan spesifik `sub_unit_id`, lalu fallback ke aturan Global, dan terakhir ke konstanta `SlaConfig::DEFAULT_THRESHOLDS` per `jenis` (`respon` maupun `penyelesaian`, mis. `Sedang` penyelesaian `480` menit). Static cache `$thresholdCache` dibersihkan otomatis saat `SlaConfig` disimpan atau dihapus (`saved`/`deleted`).
- **Nilai Default Seeder (`SlaConfigSeeder`)**:
  - Respon: Rendah `120` mnt, Sedang `60` mnt, Tinggi `30` mnt, Urgen `15` mnt.
  - Penyelesaian: Rendah `1440` mnt, Sedang `480` mnt, Tinggi `240` mnt, Urgen `120` mnt.

### 2.2 Mesin Perhitungan & Pelacakan SLA (`SlaCalculator` & `TicketSlaSchedule`)
- **Berbasis Jam Kerja Operasional**:
  - Membaca konfigurasi JSON `SystemConfig` kunci `jam_kerja` (default Senin–Jumat `08:00`–`16:00`, Sabtu & Minggu tutup; pasangan jam tidak valid atau `start >= end` dianggap tutup).
  - `addWorkingMinutes()` dan `getWorkingMinutesBetween()` hanya menghitung menit di dalam jam kerja aktif.
- **Pelacakan per Tiket (`ticket_sla_tracking`)**:
  - Menyimpan `sla_response_deadline`, `sla_resolution_deadline`, `responded_at`, `resolved_at`, `paused_at`, `total_paused_minutes`, serta flag `is_response_half_warned`, `is_resolution_half_warned`, `is_response_breached`, dan `is_resolution_breached`.
  - Jika tiket dibuat saat berstatus awal `pending` (mis. di luar jam kerja), deadline awal dibiarkan `null` dan `paused_at` diisi; ketika diaktifkan ke `open`/`on_proses`, deadline dihitung mulai dari waktu aktivasi.
- **Jeda & Lanjut (*Pause / Resume*)**:
  - Saat tiket masuk status `pending` (pending manual, masuk antrean petugas, atau dijeda otomatis saat jam kerja berakhir), `pauseSla()` mencatat `paused_at`.
  - Saat tiket dilanjutkan (`resumeSla()`), selisih menit kerja selama jeda ditambahkan ke `total_paused_minutes` dan menggeser deadline respon/penyelesaian (atau memperpanjang deadline jadwal terstruktur bila tidak memakai `preserveScheduledResolution`).
- **Jadwal Terstruktur & Perpanjangan Tanggal Form (`TicketSlaSchedule` & `ApplyFormDeadlineCommand`)**:
  - **Window Jadwal Aset / Tanggal Awal–Akhir**: Untuk layanan termonitor (atau layanan dengan field `Tanggal Awal`/`Tanggal Mulai` dan `Tanggal Akhir`/`Tanggal Selesai`), `TicketSlaSchedule::window()` menetapkan `sla_resolution_starts_at` dan `sla_resolution_base_deadline` sehingga tenggat penyelesaian mengikuti waktu akhir jadwal yang diajukan dan penghitungan half-warning/breach dimulai setelah `sla_resolution_starts_at` tercapai.
  - **Perpanjangan Tanggal Form (`extends_resolution_sla`)**: Jika formulir memiliki field tanggal bertanda `extends_resolution_sla`, `TicketSlaSchedule::extensionDeadline()` mengonversinya menjadi pukul `23:59:59` pada tanggal tersebut (`sla_resolution_form_deadline`). Deadline penyelesaian efektif (`sla_resolution_deadline`) menjadi nilai **terlama** antara policy SLA (`sla_resolution_policy_deadline`) dan tanggal form.
  - Command `php artisan sla:apply-form-deadline {--dry-run}` melakukan sinkronisasi massal metadata & deadline untuk tiket aktif yang sudah terbit, dengan paritas penuh antara mode `--dry-run` dan mode live serta laporan jumlah tiket yang berubah/dilewati (`tanpa_sla_tracking`, `sudah_resolved`, `tanggal_tidak_valid`, `tanpa_sub_unit`, `tanggal_form_kosong`, `sudah_sesuai`).

### 2.3 Peringatan 50% SLA, Eskalasi Breach & Konfigurasi Pengingat
- **Pemantauan SLA (`sla:check` / `CheckSlaCommand`)**:
  - Berjalan setiap menit pada tiket aktif yang tidak sedang di-pause (`paused_at IS NULL`).
  - Memicu `SlaHalfWarningNotification` + pesan bot pengingat (`ChatReminderService::sendTicketReminder`) ketika waktu respon/penyelesaian mencapai 50% (sebelum breach).
  - Memicu `SlaEscalationNotification` + pesan bot pengingat ketika waktu melewati 100% batas SLA.
  - Target penerima: admin unit terkait + operator tertugas (`assignedAdmin`) + Super Admin (fallback ke seluruh Admin jika kosong).
- **Konfigurasi Reminder (`/admin/reminder-config`, `ReminderConfigController`)**:
  - Mengelola 7 jenis pengingat (`ReminderConfigSeeder` & `ReminderConfig/Index.tsx`):
    1. `booking` (default `1` hari sebelum, channel `in_app`, `email`)
    2. `sla` (otomatis 100% breach)
    3. `sla_half` (otomatis 50% SLA)
    4. `pending_lama` (default `3` hari pending)
    5. `csat` (default `2` hari setelah selesai)
    6. `ai_briefing_daily` (otomatis hari kerja `08:05`, channel `in_app`)
    7. `ai_briefing_weekly` (otomatis Senin `08:15`, channel `in_app`)
  - Setiap baris dapat diaktifkan/nonaktifkan (`aktif`), diatur `lead_time_value`, dan dipilih kanal aktifnya (`in_app`, `email`, `whatsapp`).

### 2.4 Jadwal Otomatis (`routes/console.php`) & Eksekusi Manual (`SchedulerController`)
- **Jadwal Terdaftar di `routes/console.php`**:
  - `tickets:work-hours` — tiap menit (`withoutOverlapping(5)`): menjeda tiket aktif saat jam kerja tutup & mengaktifkan/mempromosikan antrean saat jam kerja buka.
  - `sla:check` — tiap menit: mengecek half-warning & breach SLA.
  - `booking:schedule-check` — tiap menit: memperbarui status booking aset.
  - `pulse:check --once` — tiap menit: merekam snapshot metrik Laravel Pulse.
  - `reminder:booking` — harian `07:00`: pengingat peminjaman ruang/kendaraan.
  - `ai:briefing --period=daily` — hari kerja `08:05` (`withoutOverlapping(10)`): briefing operasional AI harian.
  - `ai:briefing --period=weekly` — Senin `08:15` (`withoutOverlapping(10)`): briefing operasional AI mingguan.
  - `reminder:pending` — harian `08:30`: pengingat tiket berstatus `pending` lama (anti-spam maks 1x/hari per tiket) + pesan ke chat tiket.
  - `reminder:csat` — harian `09:00`: pengingat rating CSAT ke user untuk tiket selesai yang belum dirating (anti-spam maks 3x per tiket, jeda minimal 2 hari).
  - `tickets:auto-solve` — tiap jam: command stub warisan (fitur revisi sekarang berbasis status `solve` tanpa batas waktu otomatis).
  - `publications:sync-external` — tiap jam (`withoutOverlapping(15)`): sinkronisasi publikasi eksternal (lihat [Modul 07](07-csat-laporan-dan-publikasi-eksternal.md)).
- **Command Tambahan (On-Demand / CLI)**:
  - `reminder:open` (`OpenTicketReminderCommand`): mengirim `OpenTicketReminderNotification` + pesan chat bot untuk tiket `open`/`diajukan`/`baru` yang melebihi ambang hari `open_lama` (default 1 hari).
  - `sla:repair-legacy-priority {--dry-run} {--ticket=*}` (`RepairLegacySlaCommand`): menormalisasi prioritas legacy/non-kanonik (`normal`, `low`, `medium`, `high`, `urgent`, variasi kapitalisasi) ke `Rendah`/`Sedang`/`Tinggi`/`Urgen` dan menghitung ulang deadline serta mengevaluasi ulang flag breach/half-warning SLA secara idempoten (mencakup tiket aktif maupun yang sudah berstatus selesai `solve`/`selesai`; hanya memperpanjang deadline yang sempat lebih pendek sehingga tidak pernah memangkas tenggat existing atau menimbulkan breach respon retroaktif saat ambang `respon` < `60` menit; opsi `--ticket=*` memaksa hitung ulang ID tiket tertentu meski prioritasnya sudah diubah menjadi kanonik).
  - `simulate:sla-and-reminders` (`SimulateSlaAndRemindersCommand`): menjalankan simulasi end-to-end SLA 50%, SLA breach, booking, pending, open, dan CSAT di dalam transaksi DB yang otomatis di-rollback.
- **Panel Eksekusi Manual (`SchedulerController`) & Eksekusi Cron *In-Process***:
  - Endpoint POST di bawah `/admin/scheduler/*` (`sla-check`, `booking-reminder`, `pending-reminder`, `csat-reminder`, `ai-briefing`, dan `run-all`) tersedia bagi admin berizin `akses-konfigurasi` (tab UI `Scheduler` pada `/admin/konfigurasi` telah digantikan oleh tab **Update Web** sejak 2026-12-18; seluruh cron di `routes/console.php` dan endpoint backend `SchedulerController` tetap aktif).
  - Seluruh 11 tugas di `routes/console.php` dijalankan *in-process* melalui `Schedule::call(fn () => Artisan::call(...))->name(...)` sehingga `php artisan schedule:run` tidak bergantung pada `proc_open` (`Symfony\Component\Process`) di shared hosting cPanel, sementara `Recorders\Servers` pada `config/pulse.php` otomatis nonaktif bila `shell_exec` tidak tersedia (`PULSE_SERVERS_ENABLED`).

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- Seluruh pengaturan SLA, Reminder, dan pemicu manual Scheduler dilindungi `middleware('permission:akses-konfigurasi')`.
- Saat tiket dipindahkan prioritasnya (`updatePriority` / `TicketFormEditor`), `updatePriorityDeadlines()` menghitung ulang deadline berdasar `created_at + threshold + total_paused_minutes` untuk fase yang belum selesai dan tidak memiliki `sla_resolution_base_deadline`.
- Fitur penundaan notifikasi (*snooze* / `reminder:snooze-check`) sudah dihapus dari aplikasi; notifikasi ditangani dengan mark-read dan hapus per item.

---

## 4. Arsitektur Teknis & Pemetaan Kode

### 4.1 Rute Web
| Method | URI | Route Name | Controller@Method | Middleware |
| :--- | :--- | :--- | :--- | :--- |
| `RESOURCE` | `/admin/sla-config` | `admin.sla-config.*` (index, store, update, destroy) | `Admin\SlaConfigController` | `auth:admin`, `permission:akses-konfigurasi` |
| `GET`/`PUT` | `/admin/reminder-config` | `admin.reminder-config.index`, `.update` | `Admin\ReminderConfigController` | `auth:admin`, `permission:akses-konfigurasi` |
| `POST` | `/admin/scheduler/{sla-check, booking-reminder, pending-reminder, csat-reminder, ai-briefing, run-all}` | `admin.scheduler.*` | `Admin\SchedulerController` | `auth:admin`, `permission:akses-konfigurasi` |

### 4.2 Komponen Backend & Frontend
- **Controllers**: `Admin\SlaConfigController.php`, `Admin\ReminderConfigController.php`, `Admin\SchedulerController.php`.
- **Services**: `app/Services/SlaCalculator.php`, `app/Services/TicketSlaSchedule.php`.
- **Models & Tabel**: `SlaConfig` (`sla_configs`), `TicketSlaTracking` (`ticket_sla_tracking`), `ReminderConfig` (`reminder_configs`).
- **Commands**: `CheckSlaCommand`, `ApplyFormDeadlineCommand`, `RepairLegacySlaCommand`, `SyncTicketWorkHoursCommand`, `AutoSolveTickets`, `OpenTicketReminderCommand`, `PendingTicketReminderCommand`, `CsatReminderCommand`, `SimulateSlaAndRemindersCommand`.
- **Notifications**: `SlaHalfWarningNotification`, `SlaEscalationNotification`, `OpenTicketReminderNotification`, `PendingTicketReminderNotification`, `CsatReminderNotification`.
- **Frontend Pages & Components**: `resources/js/Pages/Admin/SlaConfig/Index.tsx`, `resources/js/Pages/Admin/ReminderConfig/Index.tsx`, `resources/js/Components/SlaBadge.tsx`.

---

## 5. Konfigurasi, Environment & Pengujian

- **Cron Server**: Wajib menjalankan `* * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1` di server produksi / cPanel (lihat [Panduan Deploy cPanel](../deploy-cpanel.md)).
- **SystemConfig**: Kunci `jam_kerja` (JSON jadwal Senin–Minggu `["HH:MM", "HH:MM"]` atau `null`).
- **Test Terkait**:
  - `tests/Unit/SlaCalculatorTest.php`, `tests/Unit/SlaCalculatorStressTest.php`
  - `tests/Feature/SlaConfigDuplicateTest.php`
  - `tests/Feature/SlaFormDeadlineTest.php`
  - `tests/Feature/TicketSlaScheduleTest.php`
  - `tests/Feature/TicketWorkHoursTest.php`
  - `tests/Feature/MobileSlaPriorityTest.php`
  - `tests/Feature/RepairLegacySlaCommandTest.php`

---

## 6. Riwayat Perubahan & Perbaikan
<!--
PANDUAN PEMBARUAN (WAJIB UNTUK AGENT & DEVELOPER):
Setiap ada bugfix, peningkatan, atau perubahan fitur pada modul ini:
1. Perbarui bagian 2–5 di atas jika perilaku, rute, model, atau aturan berubah.
2. Tambahkan entri baru DI PALING ATAS tabel di bawah ini dengan format:
   | YYYY-MM-DD | `Fix`/`Feat`/`Refactor`/`Perf`/`Security`/`Docs` | Ringkasan perubahan & dampaknya | `<commit / file>` |
-->

| Tanggal | Tipe | Ringkasan Perubahan & Perbaikan | Referensi |
| :--- | :--- | :--- | :--- |
| 2026-12-18 | `Fix` | Mengubah seluruh 11 jadwal `routes/console.php` menjadi *in-process* (`Schedule::call(...)->name(...)` + `Artisan::call`) agar `artisan schedule:run` tidak gagal ketika `proc_open` dimatikan di cPanel, serta menjaga `Recorders\Servers` pada `config/pulse.php` agar aman tanpa `shell_exec`. | `routes/console.php`, `config/pulse.php`, `ConsoleScheduleTest.php` |
| 2026-12-18 | `Refactor` | Melepas tab UI `Scheduler` dari halaman `/admin/konfigurasi` (digantikan oleh fitur Pemberitahuan Update Web pada `MOD-10`) sambil mempertahankan seluruh cron job di `routes/console.php` dan endpoint `SchedulerController`. | `resources/js/Pages/Admin/Konfigurasi/Index.tsx` |
| 2026-12-16 | `Feat` | Tambah command idempoten `sla:repair-legacy-priority` (`RepairLegacySlaCommand` + `SlaCalculator::previewLegacyPriorityRepair()` / `repairLegacyPriorityTracking()`) beserta opsi `--dry-run` dan `--ticket=*` untuk menormalisasi prioritas legacy serta memperpanjang deadline yang sempat terpotong dan mengevaluasi ulang flag breach/half-warning SLA pada tiket historis (termasuk yang sudah selesai `solve`/`selesai`) tanpa memangkas tenggat existing atau menambah breach respon retroaktif saat threshold `respon` < `60` menit. | `RepairLegacySlaCommand.php`, `SlaCalculator.php`, `RepairLegacySlaCommandTest.php` |
| 2026-12-16 | `Fix` | Perbaiki bug SLA penyelesaian 60 menit (terutama pada tiket Mobile API berprioritas `'normal'` di layanan tanpa window jadwal seperti unit IT): normalisasi alias prioritas di `SlaConfig::getThreshold()`, ganti fallback akhir menjadi `SlaConfig::DEFAULT_THRESHOLDS` per jenis (`480` mnt untuk penyelesaian `Sedang`), bersihkan static `$thresholdCache` saat `saved`/`deleted`, serta normalkan tampilan prioritas di `SlaBadge`, `Detail.tsx`, `EditTicketFormDialog.tsx`, dan `Admin/Laporan/Tiket.tsx`. | `SlaConfig.php`, `Api/TicketController.php`, `MobileSlaPriorityTest.php` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul SLA, Pengingat & Otomatisasi Scheduler berdasarkan codebase aktual. | `docs/modules/04-sla-dan-otomatisasi-scheduler.md` |
| 2026-11-24 | `Fix` | Samakan output dan logika `sla:apply-form-deadline --dry-run` dengan eksekusi live serta laporkan rincian tiket yang dilewati/tidak berubah. | `09fa218` / `ApplyFormDeadlineCommand.php` |
| 2026-11-24 | `Feat` | Tambah jadwal `ai:briefing` (harian 08:05 weekdays & mingguan Senin 08:15) beserta config `ai_briefing_daily` & `ai_briefing_weekly`. | `ReminderConfigSeeder.php`, `routes/console.php` |
| 2026-11-23 | `Feat` | Perpanjang deadline SLA penyelesaian otomatis dari field tanggal form bertanda (`extends_resolution_sla`) via `SlaCalculator::applyFormDeadline()` dan command `sla:apply-form-deadline`. | `6f459fa` / `SlaCalculator.php`, `ApplyFormDeadlineCommand.php` |
| 2026-11-19 | `Feat` | Integrasikan penjadwalan jeda/lanjut jam kerja (`tickets:work-hours`, `SyncTicketWorkHoursCommand`) dan jendela resolusi SLA (`TicketSlaSchedule`). | `3444265` / `TicketSlaSchedule.php`, `SyncTicketWorkHoursCommand.php` |
| 2026-11-04 | `Feat` | Sinkronkan penuh tracking SLA API Mobile (deadlines, breach, pause/resume, priority recalculation) agar identik dengan aplikasi web. | `0801a27` / `Api/TicketController.php`, `SlaCalculator.php` |

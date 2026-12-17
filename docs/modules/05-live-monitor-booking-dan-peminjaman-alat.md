# Modul 05 — Live Monitor, Booking Ruangan/Kendaraan & Peminjaman Alat

> **Kode Modul:** `MOD-05`  
> **Cakupan Peran:** User (Pengaju), Operator, Koordinator, Admin, Admin GA/Sarpras, Super Admin  
> **Terakhir Diperbarui:** 2026-12-17  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini memantau ketersediaan aset operasional secara langsung (*Live Monitor*), mencegah bentrok jadwal pemesanan ruangan dan kendaraan, memproses konfirmasi pengguna serta penyelesaian lebih awal, dan mengelola siklus hidup lengkap peminjaman alat (mulai dari pengajuan, serah-terima kepada penerima, laporan pengembalian oleh pengaju, hingga verifikasi kembali oleh petugas).

---

## 2. Daftar Fitur & Perilaku

### 2.1 Live Monitor Aset (Ruangan & Kendaraan) dan Kalender
- **Portal Monitor Web & Mobile**:
  - User Web mengakses `/monitor` (`MonitorController::userIndex()`, render `User/Monitor/Index`).
  - Admin Web mengakses `/admin/monitor` (`MonitorController::adminIndex()`, render `Admin/Monitor/Index`).
  - API Mobile menggunakan `GET /api/monitor/assets` (`?tipe=`) dan `GET /api/monitor/calendar` (`?days=30`, rentang `1..365`) pada `MonitorApiController`.
- **Ekspansi Kalender & Jadwal Reservasi Multi-Hari (`BookingService::expandBookingsByDate()`)**:
  - Booking kendaraan/ruangan yang berlangsung lintas hari diekspansi ke seluruh tanggal aktif dalam jendela kalender (`hari ke-1` s/d `hari terakhir`, dengan batas `00:00:00` di hari berikutnya tidak memakan hari kosong baru) pada `/monitor`, `/admin/monitor` (`MonitorCalendar.tsx`), dan `GET /api/monitor/calendar` (tab **Jadwal Reservasi** Mobile).
  - Setiap entri kalender membawa metadata harian opsional (`is_multi_day`, `day_index`, `total_days`, `day_start_time`, `day_end_time`, `is_full_day`, `waktu_hari_ini`, `rentang_lengkap`) sambil menjaga kompatibilitas kontrak payload lama.
- **Sumber Aset Terpadu**: Menggabungkan master opsi aset pada field bertipe monitor di `form_fields` dengan histori `nama_aset` di `room_vehicle_bookings` agar aset aktif maupun historis tetap terpantau.
- **Status Real-Time Aset (`getAssetData()`)**:
  - `Sedang Dipakai`: ada booking aktif yang rentangnya mencakup waktu sekarang.
  - `Dipesan`: memiliki jadwal booking mendatang yang sudah disetujui/diproses (`on_proses`/`disetujui`).
  - `Menunggu Persetujuan`: jadwal menunggu persetujuan admin unit.
  - `Selesai Digunakan`: booking yang baru berakhir (dalam jendela 1 jam terakhir atau selesai lebih awal).
  - `Tersedia`: tidak ada booking aktif pada jam sekarang.
- **Pembaruan UI Otomatis**: Komponen `MonitorGrid.tsx` mem-poll props monitor tiap **10 detik** (`usePoll(10000)`) tanpa perlu refresh halaman.
- **Akses Tautan Tiket di Kartu Monitor**:
  - `ticketUrlResolver()` hanya membuka tautan ke tiket milik user sendiri pada portal User (tiket pengguna lain tidak diberi tautan); Admin/Operator/Super Admin tetap dibatasi oleh `accessibleBy()`.

### 2.2 Reservasi, Sinkronisasi Jadwal, Konfirmasi User & Selesai Lebih Awal (`BookingService`)
- **Resolusi Jadwal Multi-Hari & Pembuatan Booking Terpusat (`resolveBookingForCreation()`, `resolveEndDateFieldId()`)**:
  - Seluruh jalur pembuatan tiket (`TicketWizardController`, `Api\TicketController`, `AdminTicketCreator`) memakai `BookingService::resolveBookingForCreation()` sehingga validasi tanggal lampau, penanganan field tanggal selesai opsional kosong (`""`), deteksi bentrok slot (`hasConflict()` dengan `lockForUpdate`), dan resolusi tanggal selesai berjalan konsisten.
  - Bila `monitor_end_date_field_id` pada sub-unit termonitor belum dipetakan secara eksplisit, `BookingService::resolveEndDateFieldId()` otomatis mendeteksi field `tanggal` lain pada sub-unit yang berlabel akhir/selesai/kembali/sampai/pulang (selaras dengan `BookingScheduleValidator` di Mobile dan `TicketSlaSchedule::inputs()`).
- **Sinkronisasi Otomatis saat Edit Formulir (`syncFromTicketEdit()`)**:
  - Ketika admin mengubah formulir tiket pada layanan `is_monitored`, sistem menyelesaikan ulang `nama_aset`, `kategori`, serta `tanggal_mulai` & `tanggal_selesai`, memeriksa bentrok jadwal (`hasConflict()`), memperbarui baris `room_vehicle_bookings`, dan membersihkan cache pengingat booking (`forgetReminderCache()`).
  - Status booking nonaktif didefinisikan di `INACTIVE_BOOKING_STATUSES = ['reject', 'dibatalkan', 'selesai']`.
- **Konfirmasi Pemakaian / Pembatalan Info-Only (`recordUserConfirmation()`)**:
  - Pengaju (User maupun Admin pemohon) dapat mengirim konfirmasi pada jadwal booking aktif melalui UI `BookingConfirmationSection.tsx` (`POST /tiket/{ticket}/konfirmasi-booking`, `POST /admin/tiket/{ticket}/konfirmasi-booking`, atau `POST /api/tickets/{id}/confirm-booking`).
  - Pilihan status: `confirmed_use` (*Terkonfirmasi Dipakai*) atau `confirmed_cancel` (*Info Batal dari User*).
  - Konfirmasi ini bersifat **info-only**: mengisi kolom `user_confirmation_status`, `user_confirmation_note`, `user_confirmed_at`, dan `user_confirmed_by_name`, mencatat `TicketLog` (`booking_confirm_use` / `booking_confirm_cancel`), serta mengirim `BookingUserConfirmationNotification` ke admin penerima tanpa otomatis membatalkan booking/tiket.
- **Selesai Ruangan Lebih Awal (`finishEarly()`)**:
  - Berlaku khusus booking **ruangan** (`isRoomBooking()`), saat jadwal sedang berlangsung (`canFinishEarly()`).
  - Dapat dilakukan oleh pengaju maupun admin/operator berwenang (`POST .../selesaikan-booking` atau `POST /api/tickets/{id}/finish-booking`), mengubah `room_vehicle_bookings.status = 'selesai'`, mencatat log `booking_selesai_awal`, dan langsung membebaskan slot ruangan di Live Monitor.
- **Pembatalan Booking**: Tersedia melalui endpoint `PATCH /admin/tiket/{ticket}/cancel-booking` dan `PATCH /api/tickets/{id}/cancel-booking`.

### 2.3 Siklus Peminjaman Alat (`EquipmentLoanService` & `MonitorAlat.tsx`)
- **Deteksi Tiket Pinjam Alat**: Layanan dengan `sub_units.wajib_kembali = true` atau nama layanan mengandung `'peminjaman alat'` / `'alat'`.
- **6 Tahapan Status Peminjaman**:
  1. `Menunggu Persetujuan`
  2. `Menunggu Diserahkan`
  3. `Sedang Dipinjam`
  4. `Belum Dikembalikan`
  5. `Menunggu Konfirmasi Kembali`
  6. `Dikembalikan` (tetap ditampilkan di monitor selama **7 hari** terakhir via `getAlatData()`).
- **Tab Peminjaman & Fasilitas Multi-Peran**:
  - **User Web (`/tiket/riwayat?tab=peminjaman_fasilitas`)**: Memantau peminjaman alat milik user serta jadwal fasilitas ruangan/kendaraan miliknya dalam satu tab.
  - **Admin GA / Unit Alat vs Admin Non-GA (`/admin/tiket?tab=peminjaman_alat`)**:
    - Bagi Super Admin, Admin/Operator Unit Alat, atau manajer monitor (`isLoanOrMonitorManager()`), tab berlabel **`Peminjaman Alat`** menampilkan tiket pinjam alat di cakupan tugasnya untuk dikelola (`serahkan-alat`, `kembalikan-alat`).
    - Bagi admin unit biasa yang bukan pengelola (`usesPersonalFacilityTab()`), tab otomatis berubah label menjadi **`Pinjam & Fasilitas`** dan memfilter peminjaman alat serta booking yang ia pinjam/ajukan sendiri (`scopePersonalFacilityTicketsForAdmin()`), lengkap dengan hitungan badge urgensi (`computeFacilityTabStageCounts()` / `countActiveFacilityTabForAdmin()`).
- **Alur Serah-Terima & Pengembalian Alat**:
  1. **Serah-Terima (`markAsHandedOver()`)**: Setelah tiket berstatus selesai/disetujui, admin unit menyerahkan alat melalui `PATCH /admin/tiket/{ticket}/serahkan-alat` (API: `POST /api/tickets/{id}/serahkan-alat`) dengan memilih penerima dari `loanRecipientOptions()` (requester diposisikan paling atas, pencarian user lain, serta opsi default self-admin), kondisi alat (`baik`, `rusak`, `tidak_lengkap`), catatan, dan lampiran foto/berkas -> mencatat log `alat_diserahkan`.
  2. **Pengajuan Kembali oleh Pengaju (`reportReturnByRequester()`)**: Pengaju menekan lapor kembali (`POST .../lapor-kembali-alat`) -> mencatat log `pengajuan_kembali_alat` dan mengirim `EquipmentReturnReportedNotification` ke unit pengelola alat.
  3. **Verifikasi Pengembalian (`markAsReturned()`)**: Petugas memverifikasi alat diterima kembali (`POST /tiket/{ticket}/kembalikan-alat`, `PATCH /admin/tiket/{ticket}/kembalikan-alat`, atau `POST /api/tickets/{id}/kembalikan-alat`) -> mengisi `dikembalikan_at`, menyinkronkan status booking terkait menjadi `selesai`, dan mencatat log `alat_dikembalikan`.

### 2.4 Otomasi Pengingat & Penjadwalan Booking (Artisan)
- **`reminder:booking`** (`BookingReminderCommand`, jadwal harian `07:00`): Membaca `ReminderConfig::getConfig('booking')` (`lead_time_value` hari ke depan), mencegah spam via pengecekan `DatabaseNotification` hari ini, lalu mengirim `BookingReminderNotification`, `BrowserNotification`, dan pesan chat Bot Pengingat (`ChatReminderService::sendTicketReminder()`).
- **`booking:schedule-check`** (`BookingScheduleCheckCommand`, jadwal tiap menit):
  - Mengubah booking aktif menjadi `selesai` otomatis setelah melewati **1 jam** dari `tanggal_selesai`.
  - Mengirim notifikasi bertahap (`h_min_10` di H-10 menit, `started` saat mulai, `h_min_15_ending` di H-15 menit sebelum selesai lengkap dengan peringatan denda keterlambatan) ke User, Admin Unit, Browser, dan Chat Bot dengan dedup Cache 24 jam.
- **`booking:sync-from-tickets`** (`SyncBookingsFromTicketsCommand`): Command pemeliharaan manual untuk menyinkronkan ulang baris `room_vehicle_bookings` aktif terhadap `form_data` tiket terbaru (mendukung flag `--dry-run` dan `--ticket=<id>`).

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Anti-Bentrok Slot (`BookingService::hasConflict()`)**: Mengabaikan booking berstatus dalam `INACTIVE_BOOKING_STATUSES` (`reject`, `dibatalkan`, `selesai`) serta tiket berstatus `reject` / `dibatalkan`; selain itu bentrok jam pada aset yang sama ditolak saat pembuatan maupun penyuntingan form.
- **Hak Pengelolaan Pinjam Alat (`EquipmentLoanService::canManageLoanTicket()`)**: Memastikan hanya Admin GA/unit layanan peminjaman, operator tertugas, atau Super Admin yang dapat melakukan `serahkan-alat` dan verifikasi final `kembalikan-alat`, sementara user/admin peminjam hanya berhak melaporkan pengembalian (`lapor-kembali-alat`).
- **Visibilitas Detail Tiket di Monitor**: Pengaju biasa (`user`) hanya memperoleh tautan detail pada tiket miliknya sendiri; admin dan operator tunduk pada cakupan `Ticket::scopeAccessibleBy()`.

---

## 4. Arsitektur Teknis & Pemetaan Kode

- **Controller**:
  - `app/Http/Controllers/MonitorController.php` (`userIndex`, `adminIndex`, `getAssetData`, `getCalendarData`, `getAlatData`, `ticketUrlResolver`).
  - `app/Http/Controllers/Api/MonitorApiController.php` (`assets`, `calendar`).
  - Handler aksi booking/alat pada `TicketHistoryController`, `Admin\TicketController`, dan `Api\TicketController`.
- **Service & Model**:
  - `app/Services/BookingService.php`, `app/Services/EquipmentLoanService.php`.
  - `app/Models/RoomVehicleBooking.php` (kolom konfirmasi user: `user_confirmation_status`, `user_confirmation_note`, `user_confirmed_at`, `user_confirmed_by_name`).
  - `app/Models/Ticket.php` (relasi booking, kolom serah-terima/pengembalian alat).
- **Artisan Commands**:
  - `app/Console/Commands/BookingReminderCommand.php` (`reminder:booking`).
  - `app/Console/Commands/BookingScheduleCheckCommand.php` (`booking:schedule-check`).
  - `app/Console/Commands/SyncBookingsFromTicketsCommand.php` (`booking:sync-from-tickets`).
- **Notifications**: `BookingReminderNotification`, `BookingUserConfirmationNotification`, `EquipmentReturnReportedNotification`, `BrowserNotification`.
- **Frontend**: `resources/js/Pages/User/Monitor/Index.tsx`, `resources/js/Pages/Admin/Monitor/Index.tsx`, `MonitorGrid.tsx`, `MonitorAlat.tsx`, `BookingConfirmationSection.tsx`, `EquipmentLoanCard.tsx`.

---

## 5. Konfigurasi, Environment & Pengujian

- **Konfigurasi Sub-Unit**: Flag `sub_units.is_monitored`, `sub_units.monitor_kategori`, `sub_units.wajib_kembali`, serta penandaan field monitor aset dan tanggal/jam mulai-selesai pada `form_fields`.
- **Scheduler Terkait (`routes/console.php`)**: `booking:schedule-check` (`everyMinute`), `reminder:booking` (`dailyAt('07:00')`).
- **Test Terkait**:
  - `tests/Feature/MonitorTest.php`
  - `tests/Feature/MonitorAdversarialTest.php`
  - `tests/Feature/MonitorTicketAccessTest.php`
  - `tests/Feature/BookingUserConfirmationTest.php`
  - `tests/Feature/TicketBookingValidationTest.php`
  - `tests/Feature/TicketFormEditBookingSyncTest.php`
  - `tests/Feature/EquipmentLoanHandoverTest.php`
  - `tests/Feature/UserFacilityAndAdminLoanScopeTest.php`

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
| 2026-12-17 | `Fix` | Perbaiki jadwal reservasi kendaraan/ruangan berhari-hari: ekspansi booking per tanggal aktif di kalender Web & API Mobile (`BookingService::expandBookingsByDate`), satukan `resolveBookingForCreation()` & fallback `resolveEndDateFieldId()`, perbaiki mini-bar/bentrok multi-hari di Mobile (`AssetBookingScheduleWidget`, `MonitorScreen`), serta invalidasi cache monitor setelah kirim tiket. | `BookingService.php`, `MonitorController.php`, `MonitorApiController.php`, `MonitorCalendar.tsx` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul Live Monitor, Booking Ruangan/Kendaraan & Peminjaman Alat berdasarkan codebase aktual. | `docs/modules/05-live-monitor-booking-dan-peminjaman-alat.md` |
| 2026-12-11 | `Feat` | Tambah fitur konfirmasi pemakaian/pembatalan booking bersifat info-only dari sisi pengaju/admin pemohon. | `1f54161` / `BookingService.php`, `BookingUserConfirmationNotification.php` |
| 2026-12-08 | `Fix` | Sinkronkan otomatis data `room_vehicle_bookings` saat admin mengedit form tiket termonitor serta tambah command `booking:sync-from-tickets`. | `360138d` / `BookingService.php`, `SyncBookingsFromTicketsCommand.php` |
| 2026-12-03 | `Feat` | Izinkan admin tertugas menyelesaikan booking ruangan lebih awal via Live Monitor dan lengkapi tab `Pinjam & Fasilitas` admin non-GA. | `28c229c` / `BookingService.php`, `EquipmentLoanService.php` |
| 2026-11-30 | `Feat` | Tambah tab `Peminjaman & Fasilitas` di User, fitur selesai ruangan lebih awal, dan pemisahan scope GA vs non-GA. | `8285ddc` / `EquipmentLoanService.php`, `MonitorController.php` |
| 2026-11-27 | `Feat` | Tambah aksi `lapor-kembali-alat` oleh pengaju beserta notifikasi ke tim pengelola alat. | `be2f138` / `EquipmentLoanService.php`, `EquipmentReturnReportedNotification.php` |
| 2026-11-25 | `Feat` | Terapkan alur lengkap serah-terima alat (`serahkan-alat`) dengan pemilih penerima otomatis, kondisi barang, lampiran, dan paritas API mobile. | `c611dd6` / `EquipmentLoanService.php`, `TicketController.php` |
| 2026-10-30 | `Fix` | Sinkronkan status booking saat tiket diubah, tambah endpoint `cancel-booking`, dan selaraskan akses detail tiket Live Monitor. | `b479b00`, `80ac28e` / `BookingService.php`, `MonitorController.php` |

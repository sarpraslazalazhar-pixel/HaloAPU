# Changelog Aplikasi HaloAPU

<!--
PANDUAN PEMBARUAN (WAJIB UNTUK AGENT & DEVELOPER):
File ini mencatat perubahan besar lintas modul dan pencapaian rilis tingkat aplikasi.
Untuk perbaikan/fitur kecil pada satu modul saja, cukup catat di tabel bagian 6 pada file modul `docs/modules/XX-*.md` terkait.
Untuk rilis fitur besar atau perubahan lintas modul:
1. Perbarui `## 6. Riwayat Perubahan & Perbaikan` di masing-masing file modul yang terdampak.
2. Tambahkan entri ringkas di bagian paling atas changelog ini beserta tautan ke modul terkait.
-->

> Daftar riwayat rilis dan perubahan signifikan aplikasi HaloAPU. Untuk rincian teknis per modul beserta histori lengkap per perbaikan, lihat masing-masing file di [docs/modules/](README.md#daftar-modul-haloapu).

---

## [2026-12-22] Modul Jadwal & Monitoring Kebersihan OB (`MOD-11`, `MOD-01`)
- [Kebersihan OB (`MOD-11`)](modules/11-jadwal-dan-monitoring-kebersihan-ob.md) dan [Autentikasi & Peran (`MOD-01`)](modules/01-autentikasi-dan-akun.md): menambahkan migrasi 7 tabel kebersihan serta role idempoten `ob` / `ob_report` dan permission `akses-kelola-kebersihan`, REST API `/api/admin/cleaning/*` (guest/`User` wajib `403`, foto privat WebP/AVIF opsional fallback WebP), halaman Web Inertia (Master Area & cetak stiker QR `qrcode.react`, Master Tugas & Jadwal fleksibel, Monitoring harian + `ZoomableImageViewer` + Export Excel `LaporanKebersihanObExport`), penjadwalan in-process `cleaning:mark-missed` & `cleaning:prune-photos`, serta metadata `roles`/`permissions`/`isOb`/`isObReport` pada API login dan shared Inertia props.

## [2026-12-18] Pemberitahuan Update Web HaloAPU & Tombol Penjelasan Fitur Navbar
- [Konfigurasi Sistem & Update Web (`MOD-10`)](modules/10-konfigurasi-sistem-rilis-dan-integrasi.md) dan [Scheduler (`MOD-04`)](modules/04-sla-dan-otomatisasi-scheduler.md): mengganti tab UI `Scheduler` di `/admin/konfigurasi` menjadi tab **Update Web** (`WebUpdateTab.tsx`) sambil mempertahankan cron dan `SchedulerController` di backend, menyediakan pengelolaan pengumuman update khusus portal web dengan target audiens terisolasi (`all`, `admins`, `users`), item fitur berkategori (`new`, `improved`, `fixed`), unggahan ilustrasi, pop-up otomatis 1x per akun (`web_update_reads`), serta tombol **Info Update & Fitur** (`WebUpdateButton.tsx`) di navbar tepat di sebelah tombol **HaloAPU AI** (Admin) dan **FAQ** (User).

## [2026-12-17] Bundling Skema Form `/api/services` & Validasi Field Wajib Mobile API
- [Form Builder (`MOD-03`)](modules/03-form-builder-dan-master-data.md) dan [Tiketing (`MOD-02`)](modules/02-tiketing-dan-siklus-hidup.md): membundel relasi `subUnits.formFields` terurut (`orderBy('urutan')`) ke dalam payload `GET /api/services` (`Api\ServiceController::index()`) agar aplikasi mobile otomatis meng-cache seluruh skema formulir offline sejak login/buka dasbor, serta menegakkan validasi field wajib & lampiran wajib bercabang (`isApiFieldVisible()`, `validateRequiredApiFields()`) pada `POST /api/tickets` sehingga pengajuan tanpa isi formulir wajib ditolak HTTP `422` (`ApiServiceAndRequiredFieldsTest.php`).

## [2026-12-17] Perbaikan Tampilan & Validasi Reservasi Kendaraan/Ruangan Berhari-Hari
- [Live Monitor & Booking (`MOD-05`)](modules/05-live-monitor-booking-dan-peminjaman-alat.md): mengekspansi booking lintas hari ke setiap tanggal aktif pada kalender Web (`/monitor`, `/admin/monitor`, `MonitorCalendar.tsx`) dan Mobile API (`GET /api/monitor/calendar`) melalui `BookingService::expandBookingsByDate()`, menyatukan validasi pembuatan booking pada Web Wizard, Admin/Bulk, dan Mobile API lewat `BookingService::resolveBookingForCreation()` dengan fallback `resolveEndDateFieldId()` serta pembaruan SLA `TicketSlaSchedule`, dan memperbarui tampilan jadwal reservasi, mini-bar slot harian, deteksi bentrok multi-hari, serta invalidasi cache monitor pada aplikasi Mobile Flutter.

## [2026-12-16] Perbaikan Fallback Pembacaan Lampiran Tiket & Chat Legacy
- [Tiketing (`MOD-02`)](modules/02-tiketing-dan-siklus-hidup.md), [Chat & Notifikasi (`MOD-06`)](modules/06-chat-dan-notifikasi.md), dan [Panduan Deploy cPanel](deploy-cpanel.md): menambahkan *read-only fallback* terotorisasi di `DocumentContentService` (`findAttachmentDiskAndPath()`, `downloadAttachment()`, serta pembaruan `resolveAttachmentPath()` dan `streamInlineOrDownload()`) yang memprioritaskan disk privat `attachments` lalu fallback ke disk `public` khusus prefix lampiran legacy (`ticket-attachments/`, `chat_attachments/`, `chat-attachments/`), dan menerapkannya pada endpoint unduhan/view/pratinjau tiket, chat Web/Mobile API, HaloAPU AI, dan SPARC agar lampiran lama tetap terbaca sebelum maupun sesudah `php artisan attachments:privatize` sambil mempertahankan blokir URL publik `/storage/`.

## [2026-12-16] Perbaikan Normalisasi Prioritas & Fallback Threshold SLA
- [SLA & Scheduler (`MOD-04`)](modules/04-sla-dan-otomatisasi-scheduler.md) dan [Tiketing (`MOD-02`)](modules/02-tiketing-dan-siklus-hidup.md): menormalisasi alias prioritas Inggris/legacy (`low`/`normal`/`medium`/`high`/`urgent` maupun variasi kapitalisasi) menjadi `Rendah`/`Sedang`/`Tinggi`/`Urgen` di `SlaConfig::getThreshold()`, Mobile API (`POST /api/tickets`, `PATCH /api/tickets/{id}/priority`), `TicketFormEditor`, serta UI React (`SlaBadge`, `Detail.tsx`, `EditTicketFormDialog.tsx`, `Admin/Laporan/Tiket.tsx`), mengganti fallback akhir `SlaConfig::getThreshold()` agar sesuai `jenis` (`480` menit untuk penyelesaian `Sedang` alih-alih `60` menit), menginvalidasi cache `SlaConfig` otomatis saat model disimpan/dihapus, serta menyediakan command idempoten `php artisan sla:repair-legacy-priority` (`--dry-run`, `--ticket=*`) untuk memperbaiki deadline dan flag breach palsu pada tiket historis (termasuk tiket selesai).

## [2026-12-16] Font Al-Qur'an LPMQ Isep Misbah & Pewarnaan Hukum Tajwid
- [Fitur Ibadah (`MOD-09`)](modules/09-ibadah-dan-dasbor-publik.md): mengganti font teks Arab Al-Qur'an Web & Mobile (User dan Admin) menjadi `LPMQ Isep Misbah` offline-first, menambahkan pewarnaan otomatis 8 hukum tajwid sisi klien tanpa tambahan beban penyimpanan, tombol toggle `Warna Tajwid`, panel panduan warna, serta persistensi preferensi bacaan.

## [2026-12-15] Penguatan Sesi, Akun, dan Lampiran
- [Autentikasi](modules/01-autentikasi-dan-akun.md): sesi lama dibatalkan saat sandi diubah, token mobile terbatas 30 hari, pemulihan Admin/Pengaju terpisah, serta izin dan pencabutan perangkat ditegakkan.
- [Lampiran tiket](modules/02-tiketing-dan-siklus-hidup.md) dan [chat](modules/06-chat-dan-notifikasi.md): lampiran internal hanya bisa diakses oleh akun yang berhak.

## [2026-12-13] Penataan Dokumentasi Modular & Kepatuhan Agent
- Mengkonsolidasikan folder historis `Doc/` ke `docs/archive/` serta memperbarui `docs/deploy-cpanel.md` sesuai 11 cron aktif di `routes/console.php`.
- Menyusun dokumentasi lengkap 10 modul (`MOD-01` s.d. `MOD-10`) di `docs/modules/` lengkap dengan seksi standar `## 6. Riwayat Perubahan & Perbaikan`.
- Menambahkan [Arsitektur Sistem](architecture.md), [Indeks Dokumentasi](README.md), serta panduan aturan wajib bagi coding agent di [AGENTS.md](../AGENTS.md) dan [CLAUDE.md](../CLAUDE.md).

## [2026-12-11] Fitur Ibadah, Rapor Kinerja Individu, Konfirmasi Booking & Upload cPanel (`1f54161`, `df9dc75`, `1094f7a`)
- **Ibadah (`MOD-09`)**: Penambahan halaman Jadwal Shalat, Dzikir Pagi & Petang Ust. Yazid Jawas, dan Al-Qur'an Digital untuk User (`/ibadah/*`) dan Admin (`/admin/ibadah/*`) dengan penyimpanan lokal `localStorage`. Lihat [Catatan Rilis Ibadah](releases/RELEASE-NOTES-IBADAH.md).
- **Live Monitor & Booking (`MOD-05`, `MOD-02`)**: Konfirmasi pemakaian/pembatalan booking info-only (`BookingUserConfirmationNotification`) dan perbaikan CSP pada fitur coretan editor gambar.
- **Laporan & Publikasi (`MOD-07`)**: Detail kinerja individu operator, rapor PDF individu dengan grafik SVG offline, serta integrasi API KPI publikasi eksternal (`alazharpeduli.or.id` & multi-platform).
- **Upload & Lampiran (`MOD-02`)**: Dukungan format `.webp`, pesan error lampiran jelas untuk batas `upload_max_filesize`/`post_max_size`, dan panduan `.user.ini` cPanel.

## [2026-12-08] Sinkronisasi Booking Edit Form & Penyempurnaan SPARC (`360138d`, `5aed627`)
- **Booking & Monitor (`MOD-05`, `MOD-02`)**: Sinkronisasi otomatis `room_vehicle_bookings` saat admin menyunting formulir tiket termonitor (`BookingService::syncFromTicketEdit`) serta command `booking:sync-from-tickets`.
- **Integrasi SPARC (`MOD-10`)**: Dukungan `deliverable_url`, endpoint `/api/integrations/sparc/humas-accounts`, dan pengingat tautan publikasi.

## [2026-12-03] Penguatan Live Monitor & Konfigurasi AI (`28c229c`, `0dfccae`)
- **Monitor & Pinjam Alat (`MOD-05`)**: Dukungan penyelesaian booking ruangan lebih awal oleh admin tertugas serta pemisahan tab `Pinjam & Fasilitas` admin non-GA vs `Peminjaman Alat`.
- **HaloAPU AI (`MOD-08`)**: Konfigurasi `GEMINI_MODEL` murni dibaca dari `.env` tanpa fallback hardcoded; pembaruan penampil gambar/lampiran.

## [2026-11-30] Tab Peminjaman Fasilitas & Pagination Manajemen Operator (`8285ddc`, `02c00e1`)
- **Peminjaman (`MOD-05`)**: Penambahan tab `Peminjaman & Fasilitas` untuk user dan scope pinjam alat admin.
- **Akun (`MOD-01`)**: Pagination 15 item/halaman pada Manajemen Operator serta preservasi query filter.

## [2026-11-25 s.d. 2026-11-27] HaloAPU AI Workspace, Serah-Terima Alat & Rilis Audience (`be2f138`, `c611dd6`, `f0f9183`)
- **HaloAPU AI (`MOD-08`)**: Rilis penuh workspace AI admin dengan 10 tool read-only ter-scope unit, reader lampiran tiket (`ReadTicketAttachmentTool`), fallback analitik lokal, ekspor PDF, dan briefing harian/mingguan.
- **Tiket & Alat (`MOD-02`, `MOD-05`)**: Alur serah-terima alat (`serahkan-alat`) dengan pemilih penerima & lampiran, lapor pengembalian (`lapor-kembali-alat`), filter antrean operator, edit komentar ter-sync, serta pembaruan tiket realtime.
- **Rilis Mobile (`MOD-10`)**: Segmentasi target audience (`all`/`users`/`admins`) pada `AppRelease`.

## [2026-11-18 s.d. 2026-11-23] FCM HTTP v1, Notifikasi Tanpa Snooze, Remember Me & Web Chat Realtime (`f64492d`, `6593de3`, `9dafb32`, `3207ce5`, `1b9cd56`, `3444265`)
- **Notifikasi & Chat (`MOD-06`)**: Panel upload Service Account JSON FCM HTTP v1, penghapusan alur snooze menjadi tandai dibaca/hapus per item, aktivasi Echo WebSocket web chat, pratinjau PDF inline di chat, dan perbaikan tautan notifikasi tanpa realtime.
- **Autentikasi & Mobile (`MOD-01`, `MOD-10`)**: Konsistensi Remember Me lintas `useIdleTimer`, proteksi logout mobile agar tidak menghapus token perangkat aktif, fitur *In-App Update*, serta aktivasi status akun (`is_active` + `session_version`).

## [2026-11-06] Integrasi SPARC v3 & Web Artisan Runner (`99e5f88`)
- **Integrasi & Hosting (`MOD-10`)**: Peluncuran API & webhook HMAC SPARC v3 untuk unit Humas serta `public/run.php` untuk setup migrasi di shared hosting cPanel tanpa SSH.

## [2026-10-12 s.d. 2026-10-30] Jembatan Chat Tiket, Role Koordinator & Paritas Monitor (`03feb40`, `cf1afaa`, `80ac28e`, `b479b00`)
- **Chat & Tiket (`MOD-06`, `MOD-02`)**: Sinkronisasi dua arah lini masa tiket dengan ruang chat inbox via `ticket_log_id`.
- **RBAC (`MOD-01`)**: Penambahan peran `Koordinator` beserta permission `akses-assign-operator`.
- **Booking (`MOD-05`)**: Sinkronisasi status booking saat tiket diubah serta endpoint `cancel-booking`.

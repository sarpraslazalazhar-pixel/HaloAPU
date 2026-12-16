# Modul 10 — Konfigurasi Sistem, Rilis Aplikasi Mobile, Integrasi SPARC & Pemeliharaan Hosting

> **Kode Modul:** `MOD-10`  
> **Cakupan Peran:** Admin Konfigurasi (`akses-konfigurasi`), Super Admin, Klien Mobile & Webhook CI/CD, Sistem SPARC v3  
> **Terakhir Diperbarui:** 2026-12-13  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini mengelola seluruh pengaturan global HaloAPU di `/admin/konfigurasi`, manajemen rilis & pembaruan aplikasi mobile (*In-App Update*), integrasi dua arah server-ke-server dengan sistem **SPARC v3** (unit Humas), pemantauan sistem melalui Laravel Pulse, serta utilitas fallback aset dan migrasi untuk lingkungan shared hosting / cPanel.

---

## 2. Daftar Fitur & Perilaku

### 2.1 Konfigurasi Sistem & Branding (`SystemConfigController` & `SystemConfig`)
- **Penyimpanan Konfigurasi Ter-Cache (`SystemConfig`)**:
  - Model key-value (`key` string primary key, `timestamps = false`) yang di-cache selamanya di key `system_configs_all` dan otomatis di-flush lewat hook `saved`/`deleted`.
- **Panel Konfigurasi (`/admin/konfigurasi`, render `Admin/Konfigurasi/Index`)**: Dilindungi permission `akses-konfigurasi`. Mengelola:
  - **Identitas & Aset Branding**: `nama_sistem`, unggah `logo_path` (`uploadLogo`), `banner_path` (`uploadBanner`), `favicon_path` (`uploadFavicon`), dan audio notifikasi `notification_sound_path` (`uploadSound`, disajikan secara publik lewat `GET /system/notification-sound`).
  - **Email Admin & Zona Waktu & Jam Kerja**: `email_admin` (default `sarpras@alazharpeduli.or.id`), `app_timezone` (default `Asia/Jakarta`), dan matriks `jam_kerja` per hari (`senin`–`minggu`, dipakai juga oleh SLA Calculator).
  - **Gateway WhatsApp**: `wa_notification_enabled`, `wa_gateway_url`, `wa_api_key`, `wa_number_key`, `nomor_wa_utama`, `nomor_wa_fallback`, beserta tombol uji kirim `POST /admin/konfigurasi/test-wa`.
  - **Firebase Cloud Messaging (FCM HTTP v1)**: `fcm_enabled`, unggah validasi JSON Service Account (`uploadFirebaseCredentials` menyimpan ke disk lokal `firebase/service-account.json` dan mengisi `fcm_service_account_path`, `fcm_project_id`, `fcm_client_email`, `fcm_uploaded_at`), hapus kredensial (`deleteFirebaseCredentials`), serta uji push (`POST /admin/konfigurasi/test-fcm`, throttled `5,5`).
  - **Lock Device Global**: toggle `device_lock_enabled`.
  - **Pengaturan Integrasi SPARC**: `sparc_integration_enabled`, `sparc_base_url`, `sparc_api_token`, `sparc_webhook_secret`, `sparc_default_admin_id`, `sparc_filter_rules`, dilengkapi generator kredensial (`generateSparcCredentials`) dan uji koneksi (`testSparcConnection`).
- **Optimasi & Clear Cache Web (`/admin/system/optimize`, `/admin/system/clear`)**: Menjalankan `config:cache`/`route:cache`/`view:cache` atau `*:clear` langsung dari web bagi admin berizin `akses-konfigurasi`.

### 2.2 Manajemen Rilis & Update Aplikasi Mobile (`AppReleaseController`, `AppVersionController`, `AppRelease`)
- **CRUD & Aktivasi Rilis Web (`/admin/app-releases/*`)**:
  - Mengelola rilis untuk platform `android` / `ios` dan channel `production` / `staging`.
  - **Smart Active Track (`AppRelease::activate()`)**:
    - Mendukung `target_audience`: `all`, `users`, atau `admins`.
    - Mengaktifkan rilis spesifik (`admins` atau `users`) hanya menonaktifkan rilis sejenis di audience yang sama; mengaktifkan rilis `all` menonaktifkan seluruh rilis sibling pada `(platform, channel)` tersebut.
  - Validasi `download_url`: wajib HTTPS, tanpa kredensial URL, dan host harus termasuk dalam `allowedDownloadHosts()` (`github.com`, `*.githubusercontent.com`, host `app.url`, atau `APP_RELEASE_ALLOWED_HOSTS`). Untuk `android`, hash `sha256` (64 karakter hex) bersifat **wajib**.
  - **Broadcast Notifikasi Update (`POST /admin/app-releases/{appRelease}/notify`, throttle `5,5`)**: Mengirim `AppUpdateAvailableNotification` (database + broadcast + FCM) sesuai target audience dan mencatat `last_notified_at`, `last_notified_count`, `last_notified_target`.
- **Endpoint Publik Mobile Check (`GET /api/app-version`, throttle `60,1`)**:
  - Mengidentifikasi `audience` secara aman melalui Bearer token Sanctum opsional (`admins`, `users` aktif, atau `guest`) tanpa pernah mengembalikan HTTP `401`.
  - Mengambil rilis aktif yang di-cache 300 detik pada key `app_release_active:{platform}:{channel}:{audience}`.
- **Webhook CI/CD (`POST /api/internal/app-releases`, throttle `20,1`)**:
  - Memvalidasi header `X-Release-Token` dengan `hash_equals` terhadap `APP_RELEASE_WEBHOOK_SECRET` (`.env`) untuk mendaftarkan rilis otomatis dari GitHub Actions / CI.

### 2.3 Integrasi Server-to-Server SPARC v3 (`SparcIntegrationController` & `SparcIntegrationService`)
- **Autentikasi Webhook & API (`VerifySparcIntegrationToken` / alias middleware `sparc.token`)**:
  - Menerima token melalui `Authorization: Bearer ...`, `X-SPARC-Token`, `X-Sparc-Token`, atau query `api_token` dan mencocokkannya dengan `SystemConfig::getValue('sparc_api_token')`.
- **Kriteria Filter Humas (`SparcIntegrationService::matchesSparcFilter()`)**:
  - Hanya tiket dari unit `Humas` yang cocok dengan aturan kustom `sparc_filter_rules` atau konvensi bawaan:
    - Layanan `Editing & Produksi Video` dengan field *Jenis Video* = `Reels` -> `'video_reels'`.
    - Layanan `Pengajuan Desain Grafis` dengan field *Jenis Produksi Desain* IN `['Feed Instagram / Meme', 'Meme Al-Kisah']` -> `'desain_feed'`.
- **Endpoint API SPARC (`/api/integrations/sparc/*`)**:
  - `GET ping` — handshake & versi aplikasi.
  - `GET humas-accounts` — daftar akun `Admin` aktif yang tergabung pada unit `Humas`.
  - `GET tickets` & `GET tickets/{id}` — sinkronisasi delta (`?updated_since=`, `status`, `search`) dengan serialisasi lengkap tiket, form, SLA, log, dan lampiran.
  - `POST tickets/{id}/status` — pembaruan status dari SPARC (`skip_sparc_loop` mencegah loop webhook balik).
  - `POST tickets/{id}/reply` — sinkronisasi balasan komentar dari SPARC ke `TicketLog` & room chat (`TicketChatBridgeService`).
  - `POST tickets/{id}/publish-reminder` — memicu `SparcPublishLinkReminderNotification` ke tim Humas bila konten selesai belum menyertakan tautan hasil.
  - `POST tickets/{id}/deliverable` — menyimpan `deliverable_url` hasil publikasi ke tiket, mencatat `TicketLog` aksi `deliverable`, dan meneruskan ke chat.
  - `GET attachments/{attachment}` — streaming lampiran tiket untuk ditarik oleh SPARC.
- **Webhook Keluar Asinkron (`dispatchWebhook()`)**:
  - Dipicu via `dispatch(...)->afterResponse()` ke `{sparc_base_url}/api/webhooks/haloapu` dengan header `X-HaloAPU-Event`, `X-HaloAPU-Timestamp`, dan signature `X-HaloAPU-Signature: sha256=<HMAC-SHA256>`.

### 2.4 Pemantauan Laravel Pulse & Utilitas Shared Hosting (cPanel)
- **Laravel Pulse (`/pulse` & `/admin/pulse`)**:
  - Gate `viewPulse` di `AppServiceProvider` & guard rute `/pulse` mengizinkan lingkungan `local`/`development` atau `Admin` dengan peran `superadmin` / `Super Admin` di production.
- **Fallback Storage & Build Assets untuk Shared Hosting / Windows (`routes/web.php`)**:
  - `GET /storage/{path}`: melayani file di `storage/app/public` secara aman (`realpath` + prefix traversal check) bila symlink `public/storage` tidak tersedia.
  - `GET /build/{path}`: melayani aset hasil build Vite (`public/build/*`) beserta header `Content-Type` dan `Cache-Control: immutable` bila document root shared hosting berbeda.
- **Web Artisan Runner (`public/run.php`)**:
  - Utilitas darurat eksekusi command Artisan tanpa akses SSH di cPanel, diproteksi sesi & PIN keamanan, memblokir command destruktif (`db:seed`, `db:wipe`, `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `migrate:rollback`, `schema:dump`, `tinker`), dilengkapi tombol hapus diri (`self_delete`) setelah setup selesai.

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Konfigurasi, Rilis & Cache Web**: Wajib `auth:admin` dengan permission `akses-konfigurasi`.
- **Rilis Mobile**: Host URL unduhan wajib berada pada daftar `allowedDownloadHosts()`; Android mewajibkan checksum `sha256` 64 karakter hex.
- **SPARC API**: Dilindungi middleware `sparc.token` menggunakan token di `SystemConfig` dan signature webhook HMAC-SHA256 menggunakan `sparc_webhook_secret`.
- **Keamanan `run.php`**: File `public/run.php` hanya untuk deployment awal tanpa SSH dan disarankan dihapus melalui fitur `self_delete` begitu migrasi produksi rampung.

---

## 4. Arsitektur Teknis & Pemetaan Kode

- **Controller & Middleware**:
  - `app/Http/Controllers/Admin/SystemConfigController.php`
  - `app/Http/Controllers/Admin/AppReleaseController.php`
  - `app/Http/Controllers/Api/AppVersionController.php`
  - `app/Http/Controllers/Api/SparcIntegrationController.php`
  - `app/Http/Middleware/VerifySparcIntegrationToken.php` (`sparc.token`)
- **Service & Models & Notifications**:
  - `app/Services/SparcIntegrationService.php`
  - `app/Models/SystemConfig.php`, `app/Models/AppRelease.php`
  - `app/Notifications/AppUpdateAvailableNotification.php`, `app/Notifications/SparcPublishLinkReminderNotification.php`, `app/Notifications/TestPushNotification.php`
- **Utilitas & Route Lainnya**: `public/run.php`, fallback `/storage/{path}`, `/build/{path}`, `/pulse` pada `routes/web.php`, dan `AppServiceProvider::defineGates()`.
- **Frontend**: `resources/js/Pages/Admin/Konfigurasi/Index.tsx` (beserta subkomponen rilis & integrasi SPARC).

---

## 5. Konfigurasi, Environment & Pengujian

- **Environment Variables**: `APP_RELEASE_WEBHOOK_SECRET`, `APP_RELEASE_ALLOWED_HOSTS`, `ARTISAN_RUNNER_PIN`, `PULSE_*` (konfigurasi Laravel Pulse di `.env`).
- **Docs Terkait**: [Panduan Deploy cPanel](../deploy-cpanel.md).
- **Test Terkait**:
  - `tests/Feature/AppReleaseTest.php`
  - `tests/Feature/SparcIntegrationTest.php`
  - `tests/Feature/SparcIntegrationSyncTest.php`
  - `tests/Unit/SystemConfigTest.php`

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
| 2026-12-13 | `Docs` | Dokumentasi awal modul Konfigurasi Sistem, Rilis Mobile, Integrasi SPARC & Pemeliharaan Hosting berdasarkan codebase aktual. | `docs/modules/10-konfigurasi-sistem-rilis-dan-integrasi.md` |
| 2026-12-08 | `Feat` | Tambah dukungan `deliverable_url`, endpoint `/api/integrations/sparc/humas-accounts`, dan pengingat link publikasi SPARC. | `5aed627` / `SparcIntegrationController.php` |
| 2026-11-27 | `Feat` | Tambah segmentasi `target_audience` (`all`/`users`/`admins`) dengan Smart Active Track pada rilis aplikasi mobile. | `be2f138` / `AppRelease.php`, `AppVersionController.php` |
| 2026-11-22 | `Feat` | Tambah sistem *in-app update* (`/admin/app-releases/*`, `/api/app-version`, webhook CI) serta kirim notifikasi update ke DB/Broadcast/FCM. | `3207ce5`, `92b3d37` / `AppReleaseController.php` |
| 2026-11-06 | `Feat` | Integrasi REST API & webhook SPARC v3 unit Humas dan Web Artisan Runner `public/run.php`. | `99e5f88` / `SparcIntegrationController.php`, `public/run.php` |
| 2026-11-03 | `Fix` | Tambah fallback route `/build/{path}` untuk aset Vite pada lingkungan shared hosting. | `5ccb8eb` / `routes/web.php` |

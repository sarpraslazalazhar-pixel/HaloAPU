# Modul 01 — Autentikasi, Profil, Peran & Manajemen Akun

> **Kode Modul:** `MOD-01`  
> **Cakupan Peran:** User (Pengaju), Operator, Koordinator, Admin, Super Admin, Publik (Tamu/Login)  
> **Terakhir Diperbarui:** 2026-12-15
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini mengelola seluruh siklus autentikasi, manajemen sesi, keamanan akses perangkat (*Lock Device*), pengaturan profil pribadi, serta tata kelola akun dan hak akses berbasis peran (*Role-Based Access Control* / RBAC) pada aplikasi HaloAPU — baik di portal Web (`web` & `admin` session guard) maupun API Mobile (`sanctum` token).

---

## 2. Daftar Fitur & Perilaku

### 2.1 Autentikasi Web Multi-Guard & Login Terpadu
- **Pengalihan Halaman Login Terpadu**: Akses ke `/` (`HomeController`), `/admin`, maupun `/admin/login` (jika belum masuk) diarahkan ke halaman login terpadu `/login` (`Auth/UserLogin.tsx`).
- **Dual-Lookup & Pemilihan Peran**: `UserLoginController::login()` memeriksa kecocokan username atau email di tabel `users` dan `admins`. Jika kredensial cocok di **kedua** tabel dan parameter `role` belum dikirim, backend mengembalikan flash `role_selection_required = true` beserta `available_roles` (`user`: *Pengaju*, `admin`: *Admin / Operator*) agar pengguna memilih peran sebelum sesi dibuat.
- **Isolasi Sesi Cross-Guard**: Saat masuk sebagai Admin, sesi guard `web` (jika ada) di-logout terlebih dahulu; begitu pula sebaliknya saat masuk sebagai User, agar sesi pada tab/peramban tetap bersih. Endpoint khusus `POST /admin/login` (`AdminLoginController::login`) tetap tersedia bagi klien yang menembak langsung guard `admin`.
- **Remember Me & Idle Timer**:
  - `AppServiceProvider` mendengarkan event `Login` dan `Logout` untuk mencatat status remember ke session (`auth.remember.web` / `auth.remember.admin`) dan menghapus cookie recaller bila `remember` tidak dicentang.
  - `UserLayout.tsx` dan `AdminLayout.tsx` menjalankan hook `useIdleTimer` (default timeout 30 menit, cek tiap 15 detik), **hanya aktif ketika `auth.remembered.<guard>` bernilai `false`**. Jika pengguna mencentang *Remember Me*, timer idle otomatis dinonaktifkan.
  - `sessionRecovery.ts` menangani pemulihan HTTP 419 (reload aman anti-loop dengan jeda 5 detik), `bfcache` browser mobile (`registerBfcacheReload()`), serta alert sesi kedaluwarsa di `sessionStorage`.
- Ganti atau reset kata sandi membatalkan sesi web dan cookie *remember me* lama untuk akun terkait, tanpa mengubah sesi guard lain.
- **Rate Limiting Login**:
  - Web (`throttle:login`): maks **5 percobaan/menit** per kombinasi `username|ip`, dan **30 percobaan/menit** per IP.
  - API Mobile (`throttle:api-login`): maks **6 percobaan/menit** per kombinasi `email|ip`, dan **30 percobaan/menit** per IP (mengembalikan HTTP `429` dengan `error_code: RATE_LIMITED`).

### 2.2 Lupa Password, Reset Password & Registrasi Info-Only
- **Registrasi Non-Mandiri (`/register`)**: Halaman `Auth/Register.tsx` (`RegisterController`) berfungsi sebagai halaman informasi bahwa pendaftaran mandiri dinonaktifkan dan akun dibuatkan oleh Administrator/HR/IT.
- **Lupa & Reset Password (`/lupa-password`, `/reset-password/{token}`)**:
  - `ForgotPasswordController` mendukung pencarian email di kedua broker (`users` dan `admins`) dan mengirim tautan reset memakai `CustomResetPasswordNotification` berbahasa Indonesia.
  - Endpoint API Mobile `POST /api/forgot-password` (`AuthController::forgotPassword`) menerima input **email maupun username** (dengan fallback pencarian ke tabel `admins` bila tidak ditemukan di `users`), dibatasi `throttle:5,1`, dan mengembalikan email bertopeng (*masked email*).
  - Pengaju dan Admin memiliki tabel token pemulihan terpisah. Tautan reset berlaku hanya untuk jenis akun yang tercantum, termasuk saat alamat email kedua akun sama.
  - Admin juga dapat mengirimkan tautan reset password langsung dari Manajemen Operator (`admin.manajemen-operator.send-reset-link`) dan Manajemen User (`admin.manajemen-user.send-reset-link`).

### 2.3 Status Akun Pengaju (`is_active` & `session_version`)
- **Nonaktifkan Tanpa Menghapus Riwayat**: Akun pengaju (`users`) tidak dihapus secara permanen dari portal manajemen agar seluruh riwayat tiket, chat, dan lampiran tetap utuh. Sebagai gantinya digunakan kolom `is_active` (boolean) dan `session_version` (integer) melalui `UserAccountStatusService::setActive()`.
- **Efek Penonaktifan**:
  - Menaikkan `session_version`, menghapus `remember_token` dan `fcm_token`, serta menghapus seluruh token Sanctum (`$user->tokens()->delete()`).
  - Akun nonaktif ditolak saat login web maupun API (`403`, `error_code: ACCOUNT_INACTIVE`).
  - `EnsureUserAccountActive` (berjalan di grup middleware `web` dan rute `api` Sanctum) langsung memutus sesi/token yang masih aktif apabila `is_active` diubah menjadi `false` atau `user_session_version` tidak lagi cocok — sambil tetap membiarkan sesi `admin` di browser yang sama tetap berjalan jika sedang mengakses `/admin/*`.
- **Deaktivasi Mandiri (Mobile API)**: `POST /api/user/deactivate` mengizinkan akun pengaju menonaktifkan akunnya sendiri hingga diaktifkan kembali oleh Admin.

### 2.4 Lock Device ("1 Akun 1 HP" / Batas Perangkat Mobile)
- Dikelola melalui tabel `account_devices` (relasi polimorfik `authenticatable` ke `User` dan `Admin`) serta konfigurasi `SystemConfig`:
  - `device_lock_enabled` (default `true`): aktif/nonaktif global.
  - `device_lock_target` (`all` | `user` | `admin`, default `all`): sasaran kebijakan.
  - `device_lock_max_devices` (`1..5`, default `1`): batas jumlah perangkat terdaftar per akun.
  - `device_lock_auto_unlock_days` (`0..365`, default `0`): jika `> 0`, perangkat yang tidak login melebihi jumlah hari tersebut otomatis dihapus saat login berikutnya.
- Jika Lock Device berlaku, `POST /api/login` mewajibkan `device_id` (`422 DEVICE_REQUIRED`). Jika perangkat baru melebihi kuota, API mengembalikan `403 DEVICE_MISMATCH`.
- Halaman Admin **Peraturan Lock Device** (`/admin/device-lock-config`, `DeviceLockConfigController`) menyediakan statistik perangkat terkunci, filter berdasarkan tipe/status, edit kebijakan, **Reset Perangkat per Akun** (`resetAccountDevices`), **Cabut 1 Perangkat** (`revokeDevice`), dan **Reset Semua Perangkat** (`resetAllDevices`). Reset kunci perangkat juga tersedia langsung pada Manajemen User, Manajemen Operator, serta endpoint Mobile Admin API.
- Cabut perangkat membatalkan token perangkat tersebut. Reset akun membatalkan semua token mobile akun; reset global membatalkan semua sesi mobile.

### 2.5 Profil Pribadi & Preferensi Notifikasi
- **Web (`ProfileModal.tsx`)**: User (`PUT /profil`, `POST /profil/avatar`) dan Admin (`PUT /admin/profil`, `POST /admin/profil/avatar`) dapat memperbarui nama, username, email, nomor WhatsApp (`no_wa`), password (min. 8 karakter + konfirmasi), crop & unggah avatar (`png`/`jpg`/`jpeg` maks 5 MB ke `storage/app/public/avatars/`), serta preferensi notifikasi (`notify_browser`, `notify_inapp`, `notify_sound`).
- **Mobile API**: `GET /api/user`, `PUT /api/user`, `POST /api/user/avatar`, `POST /api/user/change-password`, `POST /api/fcm-token` (dan alias `/api/users/fcm-token`), serta `POST /api/contact-admin` (mengirim email & notifikasi database ke seluruh Admin).
- Ganti kata sandi membatalkan semua token mobile akun, termasuk token yang dipakai untuk mengganti kata sandi. Pengguna masuk kembali dengan sandi baru.

### 2.6 Manajemen User, Manajemen Operator, & Manajemen Peran (RBAC)
- **Manajemen User (`/admin/manajemen-user`)**: CRUD tambah & ubah akun `User` (termasuk struktur `divisi_id`, `org_unit_id`, `jabatan_id`, serta toggle `is_active`), filter pencarian/divisi/unit organisasi, pagination 15/halaman, reset perangkat, dan kirim link reset password.
- **Manajemen Operator (`/admin/manajemen-operator`)**: CRUD akun `Admin` dengan pagination 15/halaman (`AdminManagementPaginationTest`), filter pencarian & role, penugasan **Kanal Layanan** (`units` via tabel pivot `admin_unit`) dan **Jenis Layanan** (`sub_units` via tabel pivot `admin_sub_unit`), reset perangkat, dan kirim link reset password. Hanya akun ber-role `superadmin` / `Super Admin` yang boleh membuat, mengubah, atau menghapus akun ber-role `superadmin`. Cache izin `admin_perms_{id}` otomatis dibersihkan saat model `Admin` disimpan/dihapus.
- **Manajemen Peran (`/admin/manajemen-peran`)**: Pengelolaan `Role` dan `Permission` pada guard `admin` (`spatie/laravel-permission`). Role `Super Admin` / `superadmin` dikunci agar tidak dapat diubah atau dihapus.

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

### 3.1 Daftar Peran & Izin (`PermissionSeeder` & `AppServiceProvider`)
| Peran / Gate | Keterangan & Hak Akses |
| :--- | :--- |
| `superadmin` / `Super Admin` | Bypass semua izin melalui `Gate::before` di `AppServiceProvider`; akses eksklusif ke `/pulse` di produksi & pengelolaan akun Super Admin. |
| `Admin` | Secara default memiliki seluruh 6 izin dasar: `akses-layanan`, `akses-struktur`, `akses-konfigurasi`, `akses-laporan`, `akses-manajemen-akun`, `akses-assign-operator`. |
| `Koordinator` | Secara default memiliki `akses-assign-operator` dan memenuhi `Admin::isCoordinator()` sehingga otomatis lulus Gate `assess-ticket-workload` (penilaian beban kerja tiket). |
| `Operator` | Menangani tiket pada unit/sub-unit yang ditugaskan atau ditugaskan langsung; tidak memiliki akses Master Data maupun Konfigurasi Sistem. |

| Nama Permission / Gate | Menu / Fitur yang Dilindungi |
| :--- | :--- |
| `akses-layanan` | Master Data Layanan (`/admin/master/unit`, `/admin/master/sub-unit`) |
| `akses-struktur` | Master Data Struktur (`/admin/master/divisi`, `unit-organisasi`, `jabatan`) |
| `akses-konfigurasi` | Konfigurasi Sistem, Peraturan Form, SLA Config, Reminder Config, Lock Device, App Releases, Manual Scheduler |
| `akses-laporan` | Laporan CSAT, Laporan Tiket (termasuk export), Laporan Kinerja Operator, Publikasi Eksternal |
| `akses-manajemen-akun` | Manajemen Operator, Manajemen User, Manajemen Peran, serta daftar, reset perangkat, dan toggle status pengaju via API Mobile |
| `akses-assign-operator` | Hak menugaskan operator pada tiket & akses penilaian beban kerja (`isCoordinator()`) |
| `assess-ticket-workload` *(Gate)* | Melihat daftar & menyimpan penilaian beban kerja tiket selesai (`LaporanTiketController`) |

### 3.2 Aturan Kunci Validasi
- Kata sandi baru untuk pembuatan akun, ganti sandi, atau reset wajib minimal 8 karakter dan terkonfirmasi.
- Avatar dibatasi `image|mimes:png,jpg,jpeg|max:5120` (5 MB); avatar lama dihapus sebelum file baru disimpan.
- `AdminManagementController::destroy()` mencegah admin menghapus akunnya sendiri.
- Pada `Api\AuthController::logout()`, `fcm_token` hanya dikosongkan jika tidak ada token Sanctum lain yang tersisa untuk akun tersebut (mencegah sesi lama yang logout terlambat menghapus token FCM dari sesi login baru).

---

## 4. Arsitektur Teknis & Pemetaan Kode

### 4.1 Rute Web & API Utama
| Method | URI | Route Name | Controller@Method | Middleware |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/` | — | `HomeController::__invoke` | `web` |
| `GET`/`POST` | `/login` | `login` | `Auth\UserLoginController@showLoginForm`, `@login` | `guest` (`throttle:login` pd POST) |
| `GET` | `/register` | `register` | `Auth\RegisterController@showForm` | `guest` |
| `GET`/`POST` | `/lupa-password` | `password.request`, `password.email` | `Auth\ForgotPasswordController@showForm`, `@sendResetLink` | `guest` (`throttle:5,1` pd POST) |
| `GET`/`POST` | `/reset-password/{token}`, `/reset-password` | `password.reset`, `password.update` | `Auth\ForgotPasswordController@showResetForm`, `@resetPassword` | `guest` (`throttle:5,1` pd POST) |
| `POST` | `/logout` | `logout` | `Auth\UserLoginController@logout` | `auth` |
| `PUT`/`POST` | `/profil`, `/profil/avatar` | `profil.update`, `profil.upload-avatar` | `User\ProfileController@update`, `@uploadAvatar` | `auth` |
| `GET`/`POST` | `/admin/login` | `admin.login` | `Auth\AdminLoginController@showLoginForm`, `@login` | `guest:admin` (`throttle:login` pd POST) |
| `POST` | `/admin/logout` | `admin.logout` | `Auth\AdminLoginController@logout` | `auth:admin` |
| `PUT`/`POST` | `/admin/profil`, `/admin/profil/avatar` | `admin.profil.update`, `admin.profil.upload-avatar` | `Admin\ProfileController@update`, `@uploadAvatar` | `auth:admin` |
| `RESOURCE` | `/admin/manajemen-operator` | `admin.manajemen-operator.*` | `Admin\AdminManagementController` | `auth:admin`, `permission:akses-manajemen-akun` |
| `POST` | `/admin/manajemen-operator/{id}/reset-device`, `send-reset-link` | `admin.manajemen-operator.reset-device`, `.send-reset-link` | `Admin\AdminManagementController` | `auth:admin`, `permission:akses-manajemen-akun` |
| `RESOURCE` | `/admin/manajemen-user` | `admin.manajemen-user.*` | `Admin\UserManagementController` | `auth:admin`, `permission:akses-manajemen-akun` |
| `POST` | `/admin/manajemen-user/{user}/reset-device`, `send-reset-link` | `admin.manajemen-user.reset-device`, `.send-reset-link` | `Admin\UserManagementController` | `auth:admin`, `permission:akses-manajemen-akun` |
| `RESOURCE` | `/admin/manajemen-peran` | `admin.manajemen-peran.*` | `Admin\RoleManagementController` | `auth:admin`, `permission:akses-manajemen-akun` |
| `GET`/`PUT`/`POST` | `/admin/device-lock-config/*` | `admin.device-lock-config.*` | `Admin\DeviceLockConfigController` | `auth:admin`, `permission:akses-konfigurasi` |
| `POST` | `/api/login`, `/api/forgot-password`, `/api/contact-admin` | — | `Api\AuthController@login`, `@forgotPassword`, `@contactAdmin` | `api` (`throttle:api-login` / `5,1` / `10,1`) |
| `GET`/`PUT`/`POST` | `/api/user`, `/api/user/avatar`, `/api/user/change-password`, `/api/user/deactivate`, `/api/fcm-token`, `/api/logout` | — | `Api\AuthController` | `auth:sanctum`, `EnsureUserAccountActive:api` |
| `GET`/`POST`/`PATCH` | `/api/admin/users`, `/api/admin/users/{user}/status`, `/api/admin/users/{id}/reset-device`, `/api/admin/admins/{id}/reset-device` | — | `Api\AuthController` | `auth:sanctum`, `EnsureUserAccountActive:api`, `akses-manajemen-akun` |
| `GET`/`POST` | `/api/admin/settings/device-lock` | — | `Api\AuthController` | `auth:sanctum`, `EnsureUserAccountActive:api`, `akses-konfigurasi` |

### 4.2 Komponen Backend & Frontend
- **Controllers**: `app/Http/Controllers/HomeController.php`, `Auth/{UserLoginController,AdminLoginController,ForgotPasswordController,RegisterController}.php`, `User/ProfileController.php`, `Admin/{ProfileController,AdminManagementController,UserManagementController,RoleManagementController,DeviceLockConfigController}.php`, `Api/AuthController.php`.
- **Middleware**: `EnsureUserAccountActive.php`, `EnsureAdminAuthenticated.php`, `EnsureUserAuthenticated.php`, `HandleInertiaRequests.php`.
- **Services & Notifications**: `AccountPasswordService`, `AccountDeviceService`, `UserAccountStatusService`, `CustomResetPasswordNotification`.
- **Models & Tabel**: `User` (`users`), `Admin` (`admins`), `AccountDevice` (`account_devices`), Spatie `Role`/`Permission`, `password_reset_tokens`, `admin_password_reset_tokens`, `personal_access_tokens`.
- **Frontend Pages & Components**:
  - `resources/js/Pages/Auth/{UserLogin,AdminLogin,Register,ForgotPassword,ResetPassword}.tsx`
  - `resources/js/Pages/Admin/{ManajemenOperator,ManajemenUser,ManajemenPeran,DeviceLockConfig}/Index.tsx`
  - `resources/js/Components/ProfileModal.tsx`
  - `resources/js/Layouts/{UserLayout,AdminLayout}.tsx`
  - `resources/js/hooks/useIdleTimer.ts`, `resources/js/utils/sessionRecovery.ts`

---

## 5. Konfigurasi, Environment & Pengujian

- **Konfigurasi Guard & Broker**: `config/auth.php` (`guards.web`, `guards.admin`; `passwords.users`, `passwords.admins` dengan expiry 60 menit & throttle 60 detik).
- **Token mobile**: berlaku maksimal 30 hari sejak diterbitkan; tidak ada refresh otomatis. Token yang ditolak server mengharuskan login ulang.
- **Migrasi keamanan**: saat instalasi pembaruan, token mobile lama dan tautan reset lama dibatalkan. Pengguna mobile harus login ulang; tautan reset yang belum digunakan harus diminta kembali.
- **Konfigurasi Lock Device (`SystemConfig`)**: `device_lock_enabled`, `device_lock_target`, `device_lock_max_devices`, `device_lock_auto_unlock_days`.
- **Rate Limiter (`AppServiceProvider`)**: `login`, `api-login`.
- **Test Terkait**:
  - `tests/Feature/RememberMeTest.php`
  - `tests/Feature/DeviceUnlockTest.php`
  - `tests/Feature/UserAccountStatusTest.php`
  - `tests/Feature/AdminManagementPaginationTest.php`
  - `tests/Feature/MobileSessionAndLoginTest.php`
  - `tests/Feature/AccountSessionSecurityTest.php`
  - `tests/Feature/SecurityHardeningTest.php`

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
| 2026-12-22 | `Feat` | Tambah role `ob`, `ob_report`, dan permission `akses-kelola-kebersihan` via migrasi idempoten & `PermissionSeeder`, serta field `roles`/`permissions`/`isOb`/`isObReport` pada `Api\AuthController::formatAdminProfile` dan shared prop `auth.roles` di `HandleInertiaRequests`. | `2026_12_22_000002_*`, `AuthController.php`, `HandleInertiaRequests.php` |
| 2026-12-15 | `Security` | Ganti/reset sandi mencabut sesi lama; token mobile kedaluwarsa dan terkait perangkat bila Lock Device aktif; pemulihan dan izin admin dipisahkan. | `AccountPasswordService`, `Api/AuthController` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul Autentikasi, Profil, Peran & Manajemen Akun berdasarkan codebase aktual. | `docs/modules/01-autentikasi-dan-akun.md` |
| 2026-11-30 | `Feat` | Tambah pagination 15 item/halaman beserta preservasi query search & role pada Manajemen Operator. | `02c00e1` / `AdminManagementController.php` |
| 2026-11-23 | `Fix` | Hormati opsi Remember Me lintas `useIdleTimer` (`auth.remembered.*`) dan pemulihan sesi (`sessionRecovery.ts`). | `f64492d` / `AppServiceProvider.php`, `useIdleTimer.ts` |
| 2026-11-22 | `Feat` | Perbaiki sesi re-login mobile & proteksi agar logout sesi lama tidak menghapus `fcm_token` sesi aktif baru. | `3207ce5` / `Api/AuthController.php` |
| 2026-11-19 | `Feat` | Tambah `is_active` & `session_version` pada `users`, `UserAccountStatusService`, dan middleware `EnsureUserAccountActive`. | `3444265` / `UserAccountStatusService.php` |
| 2026-11-16 | `Fix` | Perbaiki buka kunci perangkat per akun & penggunaan nama route ber-prefix `admin.` di manajemen user/operator. | `ce284c7`, `de27c8e`, `252eee8` |
| 2026-11-06 | `Fix` | Dukung reset password admin via username/email dan fallback broker `admins` pada API `forgotPassword`. | `936679b` / `Api/AuthController.php` |
| 2026-10-12 | `Feat` | Tambah role `Koordinator` beserta permission `akses-assign-operator`. | `cf1afaa` / `PermissionSeeder.php` |

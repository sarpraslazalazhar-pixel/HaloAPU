# Arsitektur Sistem HaloAPU

> **Terakhir Diperbarui:** 2026-12-13  
> **Lingkup:** Portal Web User, Portal Web Admin/Operator, API Mobile (Flutter/Sanctum), Integrasi SPARC v3, dan Scheduler Otomasi

---

## 1. Stack Teknologi Aktual

Mengacu pada `composer.json` dan `package.json`:

| Lapisan | Teknologi & Versi | Peran Utama |
| :--- | :--- | :--- |
| **Runtime & Backend** | PHP `^8.3`, Laravel Framework `^13.8` | Core HTTP, ORM Eloquent, Scheduler, Queue/Cache Database, Notifikasi |
| **Bridge Web SPA** | Inertia Laravel `^3.1`, `@inertiajs/react ^3.6.1`, Tightenco Ziggy `^2.6` | Rendering React via server-driven routes tanpa REST boilerplate terpisah |
| **Frontend Web** | React `^19.2.7`, TypeScript `^7.0.2`, Tailwind CSS `^4.3.2`, Vite `8` | Antarmuka User & Admin, komponen Shadcn UI, ECharts, DnD Kit |
| **Realtime & Push** | Laravel Reverb `^1.0`, Laravel Echo, Pusher JS, WebPush `^11.0`, FCM HTTP v1 | Pembaruan langsung chat, timeline tiket, bell notifikasi, serta push Android/iOS/Browser |
| **Keamanan & RBAC** | Laravel Sanctum `^4.0`, Spatie Laravel Permission `^8.3` | Bearer token mobile, multi-guard session, role & permission dinamis |
| **Analitik, Ekspor & AI** | Barryvdh DomPDF `^3.1`, Maatwebsite Excel `^4.0`, Laravel Pulse `^1.8`, Gemini REST API | Laporan PDF/Excel, monitoring performa aplikasi, HaloAPU AI Workspace |
| **Kualitas & Uji** | PHPUnit `^12.5.12`, Oxlint `^1.64.0` | Pengujian Feature/Unit backend dan linting TypeScript/React (termasuk rule anti-slop) |

---

## 2. Arsitektur Multi-Guard & Keamanan (`config/auth.php`, `bootstrap/app.php`)

HaloAPU memisahkan sesi dan autentikasi ke dalam **empat jalur akses** terisolasi:

1. **Web Pengaju (`guard: web`, tabel `users`)**:
   - Mengakses `/dashboard`, `/tiket/*`, `/monitor`, `/chat/*`, `/csat/*`, `/ibadah/*`, `/notifications/*`, `/profil`.
   - Terlindung middleware global `EnsureUserAccountActive` (`session_version` + status `is_active`), `HandleInertiaRequests`, dan `SecurityHeaders`.
2. **Web Admin / Operator / Koordinator / Super Admin (`guard: admin`, tabel `admins`)**:
   - Mengakses `/admin/*` serta `/pulse` (Super Admin di non-local).
   - Login melalui halaman terpadu `/login` (`UserLoginController::login`) yang melakukan dual-lookup `users` dan `admins` serta memisahkan sesi cross-guard secara otomatis; atau endpoint langsung `POST /admin/login`.
   - Otorisasi menggunakan Spatie Permission (`role`, `permission`, `role_or_permission`) pada guard `admin`, ditambah `Gate::before` untuk `superadmin`/`Super Admin` dan Gate `assess-ticket-workload` di `AppServiceProvider`.
3. **API Mobile (`guard: sanctum`, tabel `personal_access_tokens`)**:
   - Melayani aplikasi mobile Flutter pada prefix `/api/*`.
   - Dilengkapi mekanisme *Lock Device* (`DeviceLockConfigController`), penyimpanan token FCM (`/api/fcm-token`), endpoint autentikasi WebSocket `/api/broadcasting/auth`, serta *In-App Update* via `/api/app-version`.
4. **Integrasi Server-to-Server SPARC v3 (`middleware: sparc.token`)**:
   - `VerifySparcIntegrationToken` memvalidasi Bearer / `X-SPARC-Token` terhadap `SystemConfig::getValue('sparc_api_token')` untuk endpoint `/api/integrations/sparc/*`.
   - Webhook keluar ditandatangani dengan HMAC-SHA256 (`X-HaloAPU-Signature: sha256=...`).

---

## 3. Arsitektur Realtime Dual-Mode (Reverb & cPanel Fallback)

Aplikasi dirancang agar tetap andal baik di VPS dengan daemon WebSocket maupun di shared hosting cPanel tanpa node/WebSocket daemon:

- **Mode Reverb Aktif (`BROADCAST_CONNECTION=reverb`)**:
  - Events (`ShouldBroadcastNow`) seperti `ChatMessageSent`, `ChatMessageEdited`, `TicketMessagePosted`, `TicketMessageEdited`, dan `ActiveAssignedTicketChanged` langsung disiarkan ke channel privat (`App.Models.User.{id}`, `App.Models.Admin.{id}`, `chat.conversation.{conversationId}`, `ticket.{ticketId}`, `chat.public_global`) dan presence channel `chat.presence` (`routes/channels.php`).
  - Frontend memakai `resources/js/lib/realtime.ts` (`subscribe()` dengan reference counting channel) agar komponen tidak saling memutus listener saat unmount.
- **Mode Fallback Shared Hosting (`BROADCAST_CONNECTION=null` atau `log`)**:
  - `FilterNotificationChannels` menghapus kanal `broadcast`, sementara `TicketChatBridgeService::shouldSkipBroadcast()` melewatkan pemanggilan Reverb agar tidak memicu koneksi gagal.
  - UI tetap diperbarui otomatis melalui polling aman (`NotificationBell.tsx` tiap **15 detik** saat tab aktif, `MonitorGrid.tsx` tiap **10 detik**, dan endpoint `logs/poll` pada detail tiket).

---

## 4. Peta Relasi Antar 10 Modul (`MOD-01` s.d. `MOD-10`)

```mermaid
flowchart LR
    MOD01["MOD-01 Auth, RBAC & Lock Device"] --> MOD02["MOD-02 Tiketing & Siklus Hidup"]
    MOD01 --> MOD09["MOD-09 Dasbor, TV & Ibadah"]
    MOD03["MOD-03 Form Builder & Master Data"] --> MOD02
    MOD02 --> MOD04["MOD-04 SLA & Scheduler"]
    MOD02 --> MOD05["MOD-05 Monitor, Booking & Alat"]
    MOD02 --> MOD06["MOD-06 Chat & Notifikasi"]
    MOD02 --> MOD07["MOD-07 CSAT, Laporan & Publikasi"]
    MOD04 --> MOD06
    MOD05 --> MOD06
    MOD02 --> MOD08["MOD-08 HaloAPU AI & Briefing"]
    MOD04 --> MOD08
    MOD07 --> MOD08
    MOD10["MOD-10 Config, Rilis & SPARC"] --> MOD01
    MOD10 --> MOD02
    MOD10 --> MOD06
```

| Kode | Nama Modul | Dokumen |
| :--- | :--- | :--- |
| `MOD-01` | Autentikasi, Profil, Peran & Manajemen Akun | [01-autentikasi-dan-akun.md](modules/01-autentikasi-dan-akun.md) |
| `MOD-02` | Tiketing & Siklus Hidup Tiket | [02-tiketing-dan-siklus-hidup.md](modules/02-tiketing-dan-siklus-hidup.md) |
| `MOD-03` | Form Builder & Master Data | [03-form-builder-dan-master-data.md](modules/03-form-builder-dan-master-data.md) |
| `MOD-04` | SLA, Pengingat & Otomatisasi Scheduler | [04-sla-dan-otomatisasi-scheduler.md](modules/04-sla-dan-otomatisasi-scheduler.md) |
| `MOD-05` | Live Monitor, Booking Ruangan/Kendaraan & Peminjaman Alat | [05-live-monitor-booking-dan-peminjaman-alat.md](modules/05-live-monitor-booking-dan-peminjaman-alat.md) |
| `MOD-06` | Chat Terintegrasi & Sistem Notifikasi Multi-Kanal | [06-chat-dan-notifikasi.md](modules/06-chat-dan-notifikasi.md) |
| `MOD-07` | CSAT, Laporan Analitik, Penilaian Beban Kerja & Publikasi Eksternal | [07-csat-laporan-dan-publikasi-eksternal.md](modules/07-csat-laporan-dan-publikasi-eksternal.md) |
| `MOD-08` | HaloAPU AI Workspace & Briefing Operasional Otomatis | [08-haloapu-ai.md](modules/08-haloapu-ai.md) |
| `MOD-09` | Dasbor Operasional, TV Dashboard, FAQ & Fitur Ibadah | [09-ibadah-dan-dasbor-publik.md](modules/09-ibadah-dan-dasbor-publik.md) |
| `MOD-10` | Konfigurasi Sistem, Rilis Aplikasi Mobile, Integrasi SPARC & Pemeliharaan Hosting | [10-konfigurasi-sistem-rilis-dan-integrasi.md](modules/10-konfigurasi-sistem-rilis-dan-integrasi.md) |

---

## 5. Daftar Jadwal Otomasi (`routes/console.php`)

Seluruh cron dijalankan melalui satu entri `* * * * * php artisan schedule:run` (lihat [Panduan Deploy cPanel](deploy-cpanel.md)):

| Command Artisan | Frekuensi / Jam | Modul Terkait |
| :--- | :--- | :--- |
| `tickets:work-hours` | Setiap menit (`withoutOverlapping(5)`) | `MOD-02`, `MOD-04` |
| `sla:check` | Setiap menit | `MOD-04` |
| `booking:schedule-check` | Setiap menit | `MOD-05` |
| `reminder:booking` | Harian pukul `07:00` | `MOD-04`, `MOD-05` |
| `reminder:pending` | Harian pukul `08:30` | `MOD-04` |
| `reminder:csat` | Harian pukul `09:00` | `MOD-04`, `MOD-07` |
| `tickets:auto-solve` | Setiap jam | `MOD-02`, `MOD-04` |
| `pulse:check --once` | Setiap menit | `MOD-10` |
| `ai:briefing --period=daily` | Hari kerja pukul `08:05` (`withoutOverlapping(10)`) | `MOD-04`, `MOD-08` |
| `ai:briefing --period=weekly` | Senin pukul `08:15` (`withoutOverlapping(10)`) | `MOD-04`, `MOD-08` |
| `publications:sync-external` | Setiap jam (`withoutOverlapping(15)`) | `MOD-07` |

---

## 6. Struktur Direktori Utama

- `app/Http/Controllers/` — Controller Web (`Admin/`, `User/`, `Auth/`, root) dan REST API (`Api/`)
- `app/Services/` — Domain services (`Ai/`, `ExternalPublications/`, `BookingService`, `EquipmentLoanService`, `TicketChatBridgeService`, `SlaCalculator`, `FcmService`, `OperatorPerformanceReportService`, `SparcIntegrationService`, dll.)
- `app/Models/` — Model Eloquent inti (`Ticket`, `User`, `Admin`, `Unit`, `SubUnit`, `FormField`, `Conversation`, `Message`, `RoomVehicleBooking`, `TicketSlaTracking`, `ExternalPublication`, `AiConversation`, `AppRelease`, `SystemConfig`, dll.)
- `app/Console/Commands/` — 14 kelas command Artisan (termasuk command terjadwal di `routes/console.php` serta utilitas pemeliharaan seperti `wa:test` dan `booking:sync-from-tickets`)
- `app/Notifications/` & `app/Events/` & `app/Channels/` — Lapisan notifikasi multi-kanal & event Reverb
- `resources/js/` — Halaman Inertia (`Pages/`), komponen UI (`Components/`), layout (`Layouts/`), utilitas (`lib/`, `hooks/`, `data/`)
- `routes/` — `web.php`, `api.php`, `channels.php`, `console.php`
- `tests/Feature/` & `tests/Unit/` — Suite pengujian PHPUnit
- `docs/` — Dokumentasi aplikasi terpusat (`README.md`, `architecture.md`, `CHANGELOG.md`, `deploy-cpanel.md`, `modules/`, `releases/`, `archive/`)

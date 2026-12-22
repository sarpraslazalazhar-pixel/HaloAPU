# AGENTS.md — Panduan Proyek & Dokumentasi HaloAPU

Berkas ini adalah acuan resmi bagi **AI Coding Agent** (Antigravity, Codex, Gemini CLI, dan agent lain) maupun developer yang bekerja di repositori **HaloAPU**.

---

## 1. Gambaran Cepat Aplikasi

- **Stack Inti**: PHP `^8.3`, Laravel `^13.8`, Inertia.js (`inertia-laravel ^3.1` + `@inertiajs/react ^3.6.1`), React `^19.2.7`, TypeScript `^7.0.2`, Tailwind CSS `^4.3.2`, Vite `8`.
- **Otorisasi Multi-Guard**:
  - `web` (`App\Models\User`): portal pengaju layanan (`/dashboard`, `/tiket/*`, `/monitor`, `/chat/*`, `/ibadah/*`).
  - `admin` (`App\Models\Admin`): portal petugas/koordinator/superadmin (`/admin/*`, RBAC `spatie/laravel-permission`).
  - `sanctum`: REST API Mobile (`/api/*`) termasuk Lock Device, push FCM, dan *In-App Update*.
  - `sparc.token`: API server-to-server SPARC v3 (`/api/integrations/sparc/*`).
- **Kendala Produksi Penting (Shared Hosting cPanel)**:
  - Aplikasi sering dijalankan pada mode tanpa WebSocket daemon (`BROADCAST_CONNECTION=null` atau `log`). Pastikan perubahan realtime selalu aman ketika broadcast dilewati (`FilterNotificationChannels`, `TicketChatBridgeService::shouldSkipBroadcast()`) dan tetap kompatibel dengan mekanisme polling fallback.
  - Perhatikan fallback aset `/storage/{path}` dan `/build/{path}` pada `routes/web.php` serta aturan batas unggahan `.user.ini` (`docs/deploy-cpanel.md`).

### Perintah Pengembangan & Verifikasi Standar
- Menjalankan test PHPUnit: `composer test` (atau `php artisan test --filter=<NamaTest>`)
- Build frontend produksi: `npm run build`
- Lint frontend (Oxlint): `npm run lint`

---

## 2. Peta Dokumentasi Pusat (`docs/`)

Seluruh dokumentasi aktif tersimpan di folder `docs/`:

- **Indeks & SOP Dokumentasi**: [`docs/README.md`](docs/README.md)
- **Arsitektur Sistem & Stack**: [`docs/architecture.md`](docs/architecture.md)
- **Changelog Lintas Modul**: [`docs/CHANGELOG.md`](docs/CHANGELOG.md)
- **Panduan Deploy cPanel**: [`docs/deploy-cpanel.md`](docs/deploy-cpanel.md)
- **Catatan Rilis Fitur Ibadah**: [`docs/releases/RELEASE-NOTES-IBADAH.md`](docs/releases/RELEASE-NOTES-IBADAH.md) *(jangan ubah kecuali diminta)*
- **Arsip PRD & Rencana Lama**: [`docs/archive/README.md`](docs/archive/README.md) *(historis, jangan ubah)*

### Peta 10 Modul Dokumentasi (`docs/modules/`)

| Kode | Modul | Berkas Dokumentasi |
| :--- | :--- | :--- |
| `MOD-01` | Autentikasi, Profil, Peran & Manajemen Akun | [`docs/modules/01-autentikasi-dan-akun.md`](docs/modules/01-autentikasi-dan-akun.md) |
| `MOD-02` | Tiketing & Siklus Hidup Tiket | [`docs/modules/02-tiketing-dan-siklus-hidup.md`](docs/modules/02-tiketing-dan-siklus-hidup.md) |
| `MOD-03` | Form Builder & Master Data | [`docs/modules/03-form-builder-dan-master-data.md`](docs/modules/03-form-builder-dan-master-data.md) |
| `MOD-04` | SLA, Pengingat & Otomatisasi Scheduler | [`docs/modules/04-sla-dan-otomatisasi-scheduler.md`](docs/modules/04-sla-dan-otomatisasi-scheduler.md) |
| `MOD-05` | Live Monitor, Booking Ruangan/Kendaraan & Peminjaman Alat | [`docs/modules/05-live-monitor-booking-dan-peminjaman-alat.md`](docs/modules/05-live-monitor-booking-dan-peminjaman-alat.md) |
| `MOD-06` | Chat Terintegrasi & Sistem Notifikasi Multi-Kanal | [`docs/modules/06-chat-dan-notifikasi.md`](docs/modules/06-chat-dan-notifikasi.md) |
| `MOD-07` | CSAT, Laporan Analitik, Penilaian Beban Kerja & Publikasi Eksternal | [`docs/modules/07-csat-laporan-dan-publikasi-eksternal.md`](docs/modules/07-csat-laporan-dan-publikasi-eksternal.md) |
| `MOD-08` | HaloAPU AI Workspace & Briefing Operasional Otomatis | [`docs/modules/08-haloapu-ai.md`](docs/modules/08-haloapu-ai.md) |
| `MOD-09` | Dasbor Operasional, TV Dashboard, FAQ & Fitur Ibadah | [`docs/modules/09-ibadah-dan-dasbor-publik.md`](docs/modules/09-ibadah-dan-dasbor-publik.md) |
| `MOD-10` | Konfigurasi Sistem, Rilis Aplikasi Mobile, Integrasi SPARC & Pemeliharaan Hosting | [`docs/modules/10-konfigurasi-sistem-rilis-dan-integrasi.md`](docs/modules/10-konfigurasi-sistem-rilis-dan-integrasi.md) |
| `MOD-11` | Jadwal & Monitoring Kebersihan OB | [`docs/modules/11-jadwal-dan-monitoring-kebersihan-ob.md`](docs/modules/11-jadwal-dan-monitoring-kebersihan-ob.md) |

---

## 3. Aturan Wajib Living Documentation (SOP Pembaruan Setiap Perbaikan)

Agent **WAJIB** menjaga agar dokumen modul tetap akurat setelah menyentuh codebase:

1. **Baca sebelum mengubah**: Sebelum memperbaiki bug atau menambah fitur pada modul mana pun, baca file `docs/modules/XX-*.md` yang relevan untuk memahami aturan validasi, scope query (seperti `Ticket::accessibleBy`, `Ticket::incomingFor`, `AiAccessScope`), dan kontrak API Web/Mobile.
2. **Perbarui spesifikasi bila kontrak berubah**: Jika perbaikan atau fitur baru mengubah perilaku UI/API, route, schema model, env variable, atau test, perbarui seksi `2` s.d. `5` pada file modul `docs/modules/XX-*.md` terkait (dan [`docs/architecture.md`](docs/architecture.md) / [`docs/deploy-cpanel.md`](docs/deploy-cpanel.md) jika berdampak arsitektural atau cron/deployment).
3. **Wajib tambah baris baru di Bagian 6**: Setiap kali menyelesaikan perbaikan bug (`Fix`), fitur baru (`Feat`), refactor (`Refactor`), optimasi (`Perf`), atau perbaikan keamanan (`Security`), **tambahkan 1 baris baru di PALING ATAS tabel `## 6. Riwayat Perubahan & Perbaikan`** pada file modul yang disentuh:
   ```markdown
   | YYYY-MM-DD | `Fix`/`Feat`/`Refactor`/`Perf`/`Security`/`Docs` | Ringkasan perubahan & dampaknya | `<commit / file>` |
   ```
   *(Jangan menghapus riwayat lama; selalu sisipkan entri terbaru di baris teratas setelah header tabel).*
4. **Perbarui Changelog untuk Rilis / Lintas Modul**: Bila pekerjaan melibatkan banyak modul atau merupakan milestone rilis fitur baru, tambahkan juga ringkasan di baris teratas [`docs/CHANGELOG.md`](docs/CHANGELOG.md).
5. **Integritas Aset Historis**: Jangan mengedit atau memindahkan berkas di `docs/archive/` maupun `docs/releases/` (beserta asset `.png` di dalamnya) kecuali diminta langsung oleh pengguna.

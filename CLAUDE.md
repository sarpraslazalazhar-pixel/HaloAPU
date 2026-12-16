# CLAUDE.md — Panduan Kerja Claude & Coding Agent HaloAPU

Panduan lengkap repositori HaloAPU didefinisikan pada [`AGENTS.md`](AGENTS.md) dan seluruh indeks dokumentasi berada di [`docs/README.md`](docs/README.md). Ikuti seluruh aturan di bawah ini sebagai instruksi wajib saat bekerja di repositori ini.

## Konteks Singkat & Perintah Inti

- **Aplikasi**: HaloAPU (Laravel `^13.8`, PHP `^8.3`, Inertia Laravel `^3.1`, React `^19.2.7`, TypeScript `^7.0.2`, Tailwind CSS `^4.3.2`, Vite `8`).
- **Arsitektur Sistem**: [`docs/architecture.md`](docs/architecture.md) (4 guard `web` / `admin` / `sanctum` / `sparc.token`, Reverb + fallback polling cPanel, 11 scheduler di `routes/console.php`).
- **Deploy cPanel**: [`docs/deploy-cpanel.md`](docs/deploy-cpanel.md) *(selalu jaga kompatibilitas shared hosting & fallback polling)*.
- **Verifikasi Kode**:
  - Backend tests: `composer test` (atau `php artisan test --filter=<NamaTest>`)
  - Build frontend: `npm run build`
  - Lint frontend: `npm run lint`

## Daftar Dokumentasi Fitur per Modul (`docs/modules/`)

- [`MOD-01` — Autentikasi, Profil, Peran & Manajemen Akun](docs/modules/01-autentikasi-dan-akun.md)
- [`MOD-02` — Tiketing & Siklus Hidup Tiket](docs/modules/02-tiketing-dan-siklus-hidup.md)
- [`MOD-03` — Form Builder & Master Data](docs/modules/03-form-builder-dan-master-data.md)
- [`MOD-04` — SLA, Pengingat & Otomatisasi Scheduler](docs/modules/04-sla-dan-otomatisasi-scheduler.md)
- [`MOD-05` — Live Monitor, Booking Ruangan/Kendaraan & Peminjaman Alat](docs/modules/05-live-monitor-booking-dan-peminjaman-alat.md)
- [`MOD-06` — Chat Terintegrasi & Sistem Notifikasi Multi-Kanal](docs/modules/06-chat-dan-notifikasi.md)
- [`MOD-07` — CSAT, Laporan Analitik, Penilaian Beban Kerja & Publikasi Eksternal](docs/modules/07-csat-laporan-dan-publikasi-eksternal.md)
- [`MOD-08` — HaloAPU AI Workspace & Briefing Operasional Otomatis](docs/modules/08-haloapu-ai.md)
- [`MOD-09` — Dasbor Operasional, TV Dashboard, FAQ & Fitur Ibadah](docs/modules/09-ibadah-dan-dasbor-publik.md)
- [`MOD-10` — Konfigurasi Sistem, Rilis Aplikasi Mobile, Integrasi SPARC & Pemeliharaan Hosting](docs/modules/10-konfigurasi-sistem-rilis-dan-integrasi.md)

## Aturan Wajib: Perbarui Dokumentasi Modul Saat Ada Perbaikan / Fitur Baru

1. **Sebelum mengedit kode**: Baca file [`docs/modules/XX-*.md`](docs/README.md#daftar-modul-haloapu) terkait dan [`AGENTS.md`](AGENTS.md).
2. **Setelah selesai melakukan perbaikan (`Fix`), fitur (`Feat`), atau refactor (`Refactor`/`Security`/`Perf`)**:
   - Mutakhirkan seksi `2`–`5` pada file modul terkait jika ada perubahan endpoint, aturan bisnis, model, env var, atau test.
   - **Tambahkan entri baru di PALING ATAS tabel `## 6. Riwayat Perubahan & Perbaikan`** pada file modul `docs/modules/XX-*.md` yang disentuh (format `Tanggal | Tipe | Ringkasan Perubahan & Perbaikan | Referensi`).
   - Tambahkan pula entri ringkas pada [`docs/CHANGELOG.md`](docs/CHANGELOG.md) jika perubahan bersifat lintas modul atau rilis besar.
3. **Jangan ubah arsip & catatan rilis lama**: Biarkan [`docs/archive/`](docs/archive/README.md) dan [`docs/releases/`](docs/releases/RELEASE-NOTES-IBADAH.md) tetap apa adanya kecuali diminta secara khusus.

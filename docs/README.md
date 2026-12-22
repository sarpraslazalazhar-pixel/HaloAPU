# Dokumentasi Aplikasi HaloAPU

Selamat datang di pusat dokumentasi **HaloAPU** (Al Azhar Peduli Unified Service Desk & Operational Platform). Seluruh dokumentasi di direktori `docs/` disusun agar sinkron 100% dengan kode sumber aktual aplikasi (*Living Documentation*).

---

## Peta Dokumen Utama

| Dokumen | Kegunaan |
| :--- | :--- |
| [Arsitektur Sistem](architecture.md) | Gambaran stack teknologi, multi-guard auth (`web`/`admin`/`sanctum`/`sparc.token`), mekanisme Reverb vs fallback polling cPanel, diagram relasi 10 modul, dan 11 scheduler cron. |
| [Changelog Lintas Modul](CHANGELOG.md) | Catatan kronologis rilis dan perubahan signifikan aplikasi di tingkat produk. |
| [Panduan Deploy cPanel](deploy-cpanel.md) | Langkah instalasi produksi di shared hosting cPanel, konfigurasi `.user.ini`, 11 scheduler cron, dan opsi Reverb vs polling. |
| [Catatan Rilis Fitur Ibadah](releases/RELEASE-NOTES-IBADAH.md) | Detail rilis fitur Jadwal Shalat, Dzikir Pagi Petang, dan Al-Qur'an Digital beserta tangkapan layar Web & Mobile. |
| [Arsip Historis (`archive/`)](archive/README.md) | PRD lama dan rencana fase historis (hanya referensi sejarah, **bukan** acuan spesifikasi aktif). |
| [Panduan Agent Root (`AGENTS.md`)](../AGENTS.md) | Instruksi wajib untuk coding agent (Codex, Antigravity, Gemini CLI, dll.) agar membaca dan memperbarui dokumentasi modul setiap ada perubahan kode. |
| [Panduan Claude Code (`CLAUDE.md`)](../CLAUDE.md) | Instruksi pendamping untuk Claude Code yang terhubung dengan `AGENTS.md` dan `docs/modules/`. |

---

## Daftar Modul HaloAPU

| Kode | Modul | Cakupan Utama | Berkas |
| :--- | :--- | :--- | :--- |
| `MOD-01` | Autentikasi, Profil, Peran & Manajemen Akun | Login terpadu, multi-guard `web`/`admin`/`sanctum`, Remember Me + idle timer, Lock Device, Profil, RBAC Spatie, Manajemen User/Operator/Peran | [01-autentikasi-dan-akun.md](modules/01-autentikasi-dan-akun.md) |
| `MOD-02` | Tiketing & Siklus Hidup Tiket | Wizard & bulk create (Web/Mobile), lifecycle status, antrean kerja operator & FIFO, penilaian awal, edit form, lampiran/preview Office & gambar, log & polling | [02-tiketing-dan-siklus-hidup.md](modules/02-tiketing-dan-siklus-hidup.md) |
| `MOD-03` | Form Builder & Master Data | Form builder dinamis (drag & drop, tanggal min/max, opsi aset monitor) & master struktur organisasi / unit / layanan | [03-form-builder-dan-master-data.md](modules/03-form-builder-dan-master-data.md) |
| `MOD-04` | SLA, Pengingat & Otomatisasi Scheduler | Perhitungan jam kerja SLA, warning/eskalasi, reminder open/pending/CSAT/booking, auto-solve, panel pemicu scheduler manual | [04-sla-dan-otomatisasi-scheduler.md](modules/04-sla-dan-otomatisasi-scheduler.md) |
| `MOD-05` | Live Monitor, Booking Ruangan/Kendaraan & Peminjaman Alat | Pantauan real-time aset (poll 10 detik), anti-bentrok booking, konfirmasi pemakaian info-only, selesai lebih awal, alur serah-terima & lapor kembali alat | [05-live-monitor-booking-dan-peminjaman-alat.md](modules/05-live-monitor-booking-dan-peminjaman-alat.md) |
| `MOD-06` | Chat Terintegrasi & Sistem Notifikasi Multi-Kanal | Inbox per-tiket/per-pemohon, jembatan dua arah `TicketLog` ↔ `Message`, bot pengingat, bell notifikasi, Reverb Echo, WebPush VAPID, FCM HTTP v1, WhatsApp | [06-chat-dan-notifikasi.md](modules/06-chat-dan-notifikasi.md) |
| `MOD-07` | CSAT, Laporan Analitik, Penilaian Beban Kerja & Publikasi Eksternal | Rating CSAT Web/Mobile, antrean penilaian beban kerja, laporan tiket & kinerja individu operator (Excel/PDF + grafik SVG), scraper & KPI `alazharpeduli.or.id` | [07-csat-laporan-dan-publikasi-eksternal.md](modules/07-csat-laporan-dan-publikasi-eksternal.md) |
| `MOD-08` | HaloAPU AI Workspace & Briefing Operasional Otomatis | Chat analitik admin berbasis Gemini REST API + 10 tool read-only ter-scope `AiAccessScope`, fallback lokal deterministik, ekspor PDF, daily/weekly briefing | [08-haloapu-ai.md](modules/08-haloapu-ai.md) |
| `MOD-09` | Dasbor Operasional, TV Dashboard, FAQ & Fitur Ibadah | Dasbor User/Admin/Mobile API, halaman FAQ, TV Dashboard ber-token publik, Jadwal Shalat (`myquran.com`), Dzikir, dan Al-Qur'an Digital (`equran.id`) | [09-ibadah-dan-dasbor-publik.md](modules/09-ibadah-dan-dasbor-publik.md) |
| `MOD-10` | Konfigurasi Sistem, Rilis Aplikasi Mobile, Integrasi SPARC & Pemeliharaan Hosting | Pengaturan global & branding, In-App Update & audience track, API/webhook HMAC SPARC v3 Humas, Laravel Pulse, fallback `/storage` & `/build`, `public/run.php` | [10-konfigurasi-sistem-rilis-dan-integrasi.md](modules/10-konfigurasi-sistem-rilis-dan-integrasi.md) |
| `MOD-11` | Jadwal & Monitoring Kebersihan OB | Master area hierarkis & cetak stiker QR UUID, master tugas & jadwal fleksibel, API `/api/admin/cleaning/*`, foto WebP/AVIF privat, monitoring web/mobile & export Excel, cron `cleaning:mark-missed` & `cleaning:prune-photos` | [11-jadwal-dan-monitoring-kebersihan-ob.md](modules/11-jadwal-dan-monitoring-kebersihan-ob.md) |

---

## SOP Living Documentation (Wajib Saat Ada Perubahan atau Perbaikan)

Setiap file di [docs/modules/](modules/01-autentikasi-dan-akun.md) memiliki bagian standar `## 6. Riwayat Perubahan & Perbaikan`. Apabila pengembang maupun coding agent memperbaiki bug, menyempurnakan fitur, atau menambah fungsionalitas:

1. **Baca Spesifikasi Terlebih Dahulu**: Buka berkas modul `docs/modules/XX-*.md` yang berkaitan sebelum mengubah kode agar aturan validasi, scope akses, dan batasan shared hosting tidak terlanggar.
2. **Perbarui Spesifikasi Jika Berubah**: Jika perilaku fitur, endpoint/route, model/kolom, env var, atau test berubah, mutakhirkan seksi `2` sampai `5` di file modul terkait.
3. **Tambahkan Entri Riwayat Baru**: Tambahkan **1 baris baru di paling atas** tabel `## 6. Riwayat Perubahan & Perbaikan` pada file modul terkait menggunakan format:
   ```markdown
   | YYYY-MM-DD | `Fix`/`Feat`/`Refactor`/`Perf`/`Security`/`Docs` | Ringkasan perubahan & dampaknya | `<commit / file>` |
   ```
4. **Catat Rilis Lintas Modul**: Jika perubahan memengaruhi lebih dari satu modul atau merupakan rilis baru, tambahkan pula entri di bagian teratas [CHANGELOG.md](CHANGELOG.md).
5. **Lindungi Arsip & Rilis Historis**: Jangan mengubah file di [docs/archive/](archive/README.md) atau [docs/releases/](releases/RELEASE-NOTES-IBADAH.md) (termasuk gambar PNG di dalamnya) kecuali diminta eksplisit.

---

## Perintah Pengembangan & Pengujian Lokal

```bash
# Menjalankan stack development lengkap (serve, queue, pail logs, reverb, vite)
composer run dev

# Menjalankan seluruh suite pengujian backend (PHPUnit)
composer test

# Build aset frontend produksi dan pemeriksaan lint TypeScript/React
npm run build
npm run lint
```

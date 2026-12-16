# Modul 08 — HaloAPU AI Workspace & Briefing Operasional Otomatis

> **Kode Modul:** `MOD-08`  
> **Cakupan Peran:** Operator, Koordinator, Admin, Super Admin (`auth:admin`)  
> **Terakhir Diperbarui:** 2026-12-13  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini menyediakan asisten analitik internal berbasis AI (**HaloAPU AI Workspace**) di `/admin/ai` serta mesin ringkasan operasional terjadwal (*Daily & Weekly Operational Briefing*). Sistem memanfaatkan Gemini REST API (*function-calling* read-only atas data langsung HaloAPU) yang terisolasi ketat oleh cakupan unit masing-masing admin (`AiAccessScope`), dan secara otomatis beralih ke `LocalFallbackAnalyzer` deterministik apabila API Key belum terpasang atau terjadi gangguan jaringan/kuota.

---

## 2. Daftar Fitur & Perilaku

### 2.1 HaloAPU AI Workspace (`/admin/ai`)
- **Manajemen Sesi Percakapan**:
  - Menampilkan daftar hingga 30 sesi terbaru (`AiConversation`), metrik cepat header (`getQuickMetrics`: total tiket, tiket open, tiket diproses, rata-rata CSAT, SLA breach aktif), serta informasi cakupan unit (`scopeInfo`).
  - Mendukung pembuatan sesi baru (`POST /admin/ai/sessions`), pembacaan histori sesi (`GET /admin/ai/sessions/{conversation}`), ubah judul (`PATCH`), hapus sesi (`DELETE`), dan redirect rute lama `/ai-bot-haloapu` & `/admin/ai-bot-haloapu` ke `/admin/ai`.
- **Chat Analitik Berbasis Tool (`HaloApuAiService::sendMessage()`)**:
  - Mengirim prompt (`max:3000`) beserta `period_filter` opsional (`today`, `7d`, `30d`, `this_month`, `last_month`, `this_year`, `all`).
  - Histori percakapan selalu dimuat ulang langsung dari DB (**8 pesan terakhir**) — riwayat dari sisi klien tidak pernah dipercaya langsung.
  - Menggunakan **10 Tool Read-Only (`AiToolRegistry`)** melalui mekanisme *function calling* hingga **4 putaran (`$maxRounds = 4`)** sambil menjaga `thoughtSignature` & `id` model:
    1. `GetTicketSummaryTool` — ringkasan volume dan status tiket.
    2. `ListAtRiskSlaTicketsTool` — daftar tiket berisiko tinggi atau sudah melanggar SLA.
    3. `GetSlaComplianceTool` — tingkat kepatuhan respon & penyelesaian SLA.
    4. `GetOperatorPerformanceTool` — metrik beban & kinerja operator (terintegrasi dengan `OperatorPerformanceReportService`).
    5. `GetCsatAnalysisTool` — skor CSAT rata-rata, distribusi rating, dan ulasan terendah.
    6. `SearchTicketsTool` — pencarian tiket terfilter dalam scope akses.
    7. `GetTicketDetailTool` — rincian satu tiket beserta riwayat lognya.
    8. `ReadTicketAttachmentTool` (`read_ticket_attachment`) — mengekstrak dan membaca isi teks dokumen lampiran tiket (`.docx`, `.xlsx`, `.xls`, `.csv`, `.txt`) via `DocumentContentService`.
    9. `GetBookingScheduleTool` — jadwal pemesanan ruangan/kendaraan.
    10. `ComparePeriodsTool` — perbandingan tren antar periode (`this_week_vs_last_week`, `this_month_vs_last_month`, dll.).
  - Mendukung output visual chart JSON (`ai_messages.charts`) di antarmuka `Admin/AiBot/Index.tsx`.
- **Fallback Analitik Lokal (`LocalFallbackAnalyzer`)**:
  - Jika `GEMINI_API_KEY` / `GEMINI_MODEL` kosong atau request HTTP Gemini gagal, backend otomatis mengeksekusi penganalisis berbasis aturan menggunakan 10 tool yang sama (`model_name = 'local-fallback'`, `is_fallback = true`).
  - Memblokir pertanyaan di luar konteks operasional HaloAPU (`isOutOfContext`).
- **Ekspor Laporan PDF (`GET /admin/ai/sessions/{conversation}/export-pdf`)**:
  - Mengonversi pesan Markdown menjadi HTML via `AiMarkdownRenderer` dan merender PDF A4 offline (`exports.ai-report-pdf`, `isRemoteEnabled => false`), baik seluruh sesi maupun satu pesan tertentu (`?message_id=`).

### 2.2 Briefing Operasional Harian & Mingguan (`AiBriefingService`)
- **Penerima Briefing (`resolveRecipients()`)**: Superadmin, Koordinator, dan Admin.
- **Briefing Otomatis Terjadwal (`ai:briefing`)**:
  - Harian (`--period=daily`, jadwal hari kerja pukul `08:05` `withoutOverlapping(10)` di `routes/console.php`, membaca konfigurasi `ReminderConfig::getConfig('ai_briefing_daily')`).
  - Mingguan (`--period=weekly`, jadwal Senin pukul `08:15` `withoutOverlapping(10)` di `routes/console.php`, membaca konfigurasi `ReminderConfig::getConfig('ai_briefing_weekly')`).
  - Mendukung opsi `--force` dan `--admin-id=` untuk pengujian/eksekusi selektif.
- **Snapshot & Notifikasi**: Membangun snapshot metrik kemarin/7 hari lalu per cakupan unit admin (tiket baru, selesai, aktif open/progress/pending, pending > 2 hari, SLA berisiko & breach, CSAT, layanan teratas), menyimpannya ke `ai_briefings`, dan mengirim `AiOperationalBriefingNotification`.
- **Generate On-Demand & Tandai Dibaca**:
  - `POST /admin/ai/briefings/generate` (throttled `ai-chat`) membuat/memperbarui briefing dengan `force: true`.
  - `GET /admin/ai/briefings/{briefing}` mengembalikan detail briefing dan otomatis mengisi `read_at`.

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Pembatasan Multi-Unit (`AiAccessScope`)**:
  - Super Admin memiliki akses lintas seluruh unit (`allowedUnitIds() === null`).
  - Admin/Operator/Koordinator lain dibatasi ketat oleh `Ticket::accessibleBy($admin)` (dan relasi `units()` / `subUnits()`). Permintaan filter `unit_id` di luar unit milik admin ditolak (`denied = true`) dengan catatan penolakan.
- **Kepemilikan Sesi & Briefing**: `showSession`, `renameSession`, `deleteSession`, `chat`, `exportPdf`, dan `showBriefing` wajib memverifikasi `(int) $conversation->admin_id === (int) $admin->id` (HTTP `403` jika milik admin lain).
- **Keamanan API Key & Endpoint**:
  - `GeminiClient` hanya membaca konfigurasi dari `config('services.gemini.key')` & `config('services.gemini.model')` (`.env`), mengirimkan key melalui header `x-goog-api-key` (bukan query URL), serta menyensor (`[REDACTED]`) bila key muncul pada pesan error/log.
  - Endpoint chat dan briefing generate dilindungi rate limiter `ai-chat` (**15 request/menit** per `admin:{id}|ip`).
  - Endpoint publik lama `POST /ai-bot-haloapu/chat` telah dihapus; seluruh endpoint AI mewajibkan guard `auth:admin`.

---

## 4. Arsitektur Teknis & Pemetaan Kode

- **Controller**:
  - `app/Http/Controllers/Admin/AiBotController.php` (`index`, `showSession`, `createSession`, `renameSession`, `deleteSession`, `chat`, `exportPdf`, `showBriefing`).
  - `app/Http/Controllers/Admin/AiBriefingController.php` (`generate`).
- **Services**:
  - `app/Services/Ai/HaloApuAiService.php`, `app/Services/Ai/GeminiClient.php`, `app/Services/Ai/AiAccessScope.php`, `app/Services/Ai/AiBriefingService.php`, `app/Services/Ai/AiMarkdownRenderer.php`, `app/Services/Ai/LocalFallbackAnalyzer.php`.
  - `app/Services/Ai/Tools/AiToolInterface.php`, `AiToolRegistry.php`, `AiToolResult.php`, `PeriodResolver.php`, beserta 10 implementasi `*Tool.php`.
- **Models & Notification**:
  - `app/Models/AiConversation.php` (`admin_id`, `title`, `scope_filters`, `last_message_at`).
  - `app/Models/AiMessage.php` (`ai_conversation_id`, `role`, `content`, `is_fallback`, `model_name`, `tools_used`, `charts`, `meta`).
  - `app/Models/AiBriefing.php` (`admin_id`, `period_type`, `briefing_date`, `scope_label`, `title`, `summary_markdown`, `metrics_snapshot`, `is_fallback`, `read_at`).
  - `app/Notifications/AiOperationalBriefingNotification.php`.
- **Artisan Command**: `app/Console/Commands/SendAiBriefingCommand.php` (`ai:briefing`).
- **Frontend**: `resources/js/Pages/Admin/AiBot/Index.tsx` dan view PDF `resources/views/exports/ai-report-pdf.blade.php`.

---

## 5. Konfigurasi, Environment & Pengujian

- **Environment Variables**: `GEMINI_API_KEY`, `GEMINI_MODEL` (contoh di `.env.example`: `gemini-3.8-flash`).
- **Konfigurasi Reminder Database**: `ai_briefing_daily`, `ai_briefing_weekly` di `reminder_configs` (lihat [Modul 04](04-sla-dan-otomatisasi-scheduler.md)).
- **Rate Limiter (`AppServiceProvider`)**: `ai-chat` (15/menit).
- **Test Terkait**:
  - `tests/Feature/Ai/HaloApuAiWorkspaceTest.php`
  - `tests/Feature/Ai/AiBriefingTest.php`
  - `tests/Unit/Ai/GeminiClientTest.php`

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
| 2026-12-13 | `Docs` | Dokumentasi awal modul HaloAPU AI Workspace & Briefing Operasional berdasarkan codebase aktual. | `docs/modules/08-haloapu-ai.md` |
| 2026-12-02 | `Feat` | Ambil konfigurasi `GEMINI_MODEL` murni dari `.env` tanpa fallback hardcoded di kode. | `0dfccae` / `GeminiClient.php`, `config/services.php` |
| 2026-11-27 | `Feat` | Tambah tool `ReadTicketAttachmentTool` (`read_ticket_attachment`) untuk membaca teks lampiran Office/CSV/TXT dalam tiket. | `be2f138` / `ReadTicketAttachmentTool.php` |
| 2026-11-25 | `Feat` | Peluncuran HaloAPU AI Workspace multi-sesi, 10 tools read-only ter-scope `AiAccessScope`, fallback lokal, ekspor PDF, dan briefing harian/mingguan. | `f0f9183` / `AiBotController.php`, `HaloApuAiService.php` |

# Modul 07 — CSAT, Laporan Analitik, Penilaian Beban Kerja & Publikasi Eksternal

> **Kode Modul:** `MOD-07`  
> **Cakupan Peran:** User (Pengaju), Koordinator, Admin, Super Admin  
> **Terakhir Diperbarui:** 2026-12-13  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini mengelola survei kepuasan layanan (*Customer Satisfaction* / CSAT) pasca-penyelesaian tiket, laporan rekapitulasi & ekspor tiket (Web, Excel multi-sheet, dan PDF), penilaian beban kerja (*workload assessment*) oleh Koordinator/Super Admin, laporan kinerja individu operator lengkap dengan radar beban & benchmark tim, serta integrasi KPI publikasi eksternal (scraping `alazharpeduli.or.id` maupun input multi-platform).

---

## 2. Daftar Fitur & Perilaku

### 2.1 CSAT (Kepuasan Pelanggan) Web & Mobile
- **Pengisian Rating User Web (`POST /csat/{ticket}`, `CsatController::store()`)**:
  - Berlaku untuk tiket milik user dengan status `solve` atau `selesai`.
  - Menerima `rating` (integer `1..5`) dan `komentar` opsional (`max:1000`).
  - Menyimpan/memperbarui baris `csats`, mengubah status tiket menjadi `'Selesai'` (jika masih `solve`), serta mengirim `TicketRatedAdminNotification` ke admin unit layanan dan Super Admin.
- **Pengisian Rating Admin Pemohon (`POST /admin/tiket/{ticket}/csat`, `Admin\TicketController::storeCsat()`)**: Memungkinkan admin yang mengajukan tiket lintas unit untuk menilai pelayanan unit penerima melalui web admin.
- **Riwayat CSAT User (`/csat/riwayat`)**: Daftar rating yang pernah diberikan user (paginasi 10 item, view `User/Csat/Riwayat`).
- **Rekap CSAT Admin (`/admin/csat`, `Admin\CsatController::index()`)**:
  - Dilindungi permission `akses-laporan`.
  - Filter berdasarkan `unit_id`, `sub_unit_id`, `bulan` (`YYYY-MM`), `rating_min`, dan `rating_max` (paginasi 15 item, view `Admin/Csat/Index`).
  - Menghitung statistik agregat (`avgRating`, `totalRating`, `ratingDistribution` bintang 1–5, dan `csatPerUnit`).
- **API Mobile CSAT (`Api\CsatApiController`)**:
  - `POST /api/tickets/{id}/rate`: Mendukung User pemilik tiket (`isOwnedByUser`) maupun Admin pemohon (`submittedBy`).
  - `GET /api/ratings`: Daftar rating yang mendukung parameter `?scope=incoming|submitted|saya_ajukan|mine` untuk Admin (scope `incoming` memakai `Ticket::accessibleBy`).
  - `GET /api/ratings/pending`: Daftar tiket berstatus `solve`/`selesai` yang belum memiliki CSAT (mencakup tiket milik user serta `matchedAdminIdsForUser`).

### 2.2 Laporan Tiket & Antrean Penilaian Beban Kerja (`LaporanTiketController`)
- **Laporan Tiket (`/admin/laporan/tiket`)**:
  - Dapat diakses oleh pemilik permission `akses-laporan` **atau** `assess-ticket-workload`.
  - Pemilik `akses-laporan` melihat seluruh tiket; koordinator/penilai tanpa `akses-laporan` dibatasi otomatis ke `Ticket::forCoordinatedServices($admin)`.
  - Filter terpusat: `year`, `month`, `date_from`, `date_to`, `unit_id`, `sub_unit_id`, `status`, `divisi_id`, `search`.
  - Menyediakan statistik `statusCounts`, kepatuhan SLA (`responseCompliance`, `resolutionCompliance`, `totalBreach`, `slaPieChartData`), tren bulanan (`monthlyTrend`), distribusi per unit (`ticketsByUnit`), dan distribusi per layanan (`ticketsByLayanan`), ditampilkan dengan ECharts di `Admin/Laporan/Tiket.tsx`.
- **Antrean Penilaian Beban Kerja (*Workload Assessment*)**:
  - Tab/mode `?workload=unassessed` dan endpoint jumlah `GET /admin/laporan/tiket/belum-dinilai/jumlah` (`workloadCount`, header `Cache-Control: private, no-store`) khusus pemegang izin `assess-ticket-workload`.
  - Penyimpanan penilaian (`PUT /admin/laporan/tiket/{ticket}/penilaian-beban`): hanya untuk tiket pada `Ticket::WORKLOAD_FINISHED_STATUSES`, memakai `lockForUpdate()`, memvalidasi `score` (`1..5`), `effort_hours` (opsional desimal `0.01..9999.99`), dan `note` (`max:1000`), tersimpan pada model `TicketWorkloadAssessment`.
- **Ekspor Excel & PDF Laporan Tiket**:
  - **Excel (`/admin/laporan/tiket/export`)**: Memakai `LaporanTiketExport` (dan `LaporanTiketWorkbook` / `LaporanTiketRingkasanSheet`) menghasilkan `laporan-tiket-Ymd-His.xlsx` dengan pewarnaan status, prioritas, dan SLA.
  - **PDF (`/admin/laporan/tiket/export-pdf`)**: Memakai view `exports.laporan-tiket-pdf` dengan opsi `isRemoteEnabled => false`; membatasi maksimal **1.000 tiket** agar memori DomPDF (`256M`) aman (mengembalikan HTTP `422` jika melebihi batas dan menyarankan Excel).

### 2.3 Laporan Kinerja Individu Operator (`LaporanOperatorController` & `OperatorPerformanceReportService`)
- **Dashboard Kinerja Tim (`/admin/laporan/kinerja-operator`)**:
  - Menghitung metrik tiap operator/admin berdasar `attributedTicketsQuery()`, SLA `ticket_sla_tracking`, rating CSAT, skor beban koordinator, dan total output publikasi eksternal.
  - Mengevaluasi status kinerja otomatis (`evaluateOperatorStatus()`) terhadap benchmark tim:
    - `idle` (*Belum Ada Aktivitas*)
    - `overloaded` (*Beban Tinggi (Keberatan)* — mis. `active >= 5`, `liveQueue >= 3`, `active >= 1.5x rata-rata tim`, skor beban `>= 4.0`, atau SLA `< 80%` saat beban tinggi)
    - `needs_attention` (*Perlu Perhatian* — mis. SLA `< 80%`, CSAT `< 3.8`, breach `>= 3`, atau ditolak `> selesai`)
    - `star` (*Performa Unggul (Mantap)* — volume kuat dengan SLA `>= 90%` & CSAT `>= 4.5`)
    - `balanced` (*Stabil / Terkendali*)
  - Merender `Admin/Laporan/KinerjaOperator.tsx` beserta data `workloadChartData` & `performanceChartData`.
- **Detail Rapor Individu & Ulasan**:
  - `GET /admin/laporan/kinerja-operator/{admin}` (`Admin/Laporan/KinerjaOperatorDetail.tsx`): menampilkan tren aktivitas, breakdown layanan, dan publikasi per platform.
  - `GET /admin/laporan/kinerja-operator/{admin}/ulasan`: endpoint JSON ulasan CSAT untuk operator tersebut.
- **Ekspor Excel & Rapor PDF Individu**:
  - `GET /admin/laporan/kinerja-operator/export`: Excel via `LaporanKinerjaOperatorExport`.
  - `GET /admin/laporan/kinerja-operator/export-pdf`: PDF landscape A4 rekap seluruh operator (`exports.laporan-kinerja-operator-pdf`).
  - `GET /admin/laporan/kinerja-operator/{admin}/export-pdf`: Rapor individu portrait A4 (`exports.laporan-kinerja-individu-detail-pdf`) dilengkapi **3 grafik SVG offline** yang dibangun oleh `PdfChartSvgBuilder` (`buildActivityTrendSvg`, `buildTopServicesSvg`, `buildBenchmarkComparisonSvg`) dan avatar/logo berformat base64 data URI.

### 2.4 KPI Publikasi Eksternal (`ExternalPublicationApiController` & Scraper `alazharpeduli.or.id`)
- **Scraping Portal Al Azhar Peduli (`AlAzharPeduliScraperService`)**:
  - Mengambil listing HTML server-rendered dari `https://alazharpeduli.or.id` pada channel `berita` (`/publikasi/artikel-berita/category/berita`), `artikel` (`/publikasi/artikel-berita/category/artikel`), dan `all` (`/publikasi/artikel-berita/all`) memakai parameter `?page_publikasi=` dan parser `DOMDocument`/`DOMXPath`.
- **Pencocokan Penulis Otomatis (`ExternalAuthorMatcherService`)**:
  - Urutan prioritas atribusi penulis ke akun `Admin`: (1) alias eksplisit di `external_author_aliases` (`MATCH_ALIAS`), (2) pencocokan nama unik (`MATCH_AUTO_NAME`), (3) pencocokan username unik (`MATCH_AUTO_USERNAME`).
- **Sinkronisasi Terjadwal & Manual**:
  - Artisan Command `publications:sync-external` (`SyncExternalPublicationsCommand`, jadwal setiap jam dengan `withoutOverlapping(15)`, mendukung opsi `--channel=`, `--max-pages=`, `--full`, `--since=YYYY-MM-DD`, dan `--rematch`).
  - API Web & Mobile (`/admin/api/publikasi-eksternal/*` dan `/api/external-publications/*`): mendukung `index`, `kpi`, `live` (pratinjau scraping langsung), `sync` (batas `max_pages <= 50`), input aktivitas multi-platform manual (`storeItem` & `destroyItem` untuk sumber `alazharpeduli`, `instagram`, `youtube`, `tiktok`, `facebook`, `linkedin`, `website_lain`, `manual`, dll.), dan pengelolaan alias penulis (`aliasesIndex`, `storeAlias`, `destroyAlias`).

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Hak Akses Laporan & Penilaian**:
  - Route `admin.laporan.tiket`, `admin.laporan.tiket.export*`, `admin.csat.index`, `admin.laporan.operator*`, dan `admin.api.external-publications.*` dilindungi permission `akses-laporan` (kecuali `admin.laporan.tiket` yang mengizinkan `akses-laporan|assess-ticket-workload` untuk koordinator).
  - Endpoint penilaian beban (`workloadCount` & `saveWorkloadAssessment`) wajib permission `assess-ticket-workload` (dan Gate `assess-ticket-workload` di `AppServiceProvider`).
  - `ExternalPublicationApiController::ensureAuthorized()` memverifikasi pengguna terautentikasi adalah `Admin` dengan permission `akses-laporan`.
- **Otorisasi CSAT**: Pengaju hanya boleh memberi rating pada tiket miliknya (`user_id` atau `submittedBy`) yang berstatus `solve`/`selesai`.

---

## 4. Arsitektur Teknis & Pemetaan Kode

- **Controller**:
  - `app/Http/Controllers/CsatController.php`, `app/Http/Controllers/Admin/CsatController.php`, `app/Http/Controllers/Api/CsatApiController.php`.
  - `app/Http/Controllers/Admin/LaporanTiketController.php`, `app/Http/Controllers/Admin/LaporanOperatorController.php`, `app/Http/Controllers/Admin/ExternalPublicationApiController.php`.
- **Services & Exports**:
  - `app/Services/OperatorPerformanceReportService.php`, `app/Services/PdfChartSvgBuilder.php`.
  - `app/Services/ExternalPublications/{AlAzharPeduliScraperService,ExternalAuthorMatcherService,ExternalPublicationSyncService}.php`.
  - `app/Exports/{LaporanTiketExport,LaporanTiketRingkasanSheet,LaporanTiketWorkbook,LaporanKinerjaOperatorExport}.php`.
- **Models & Command**:
  - `app/Models/{Csat,TicketWorkloadAssessment,ExternalPublication,ExternalAuthorAlias}.php`.
  - `app/Notifications/TicketRatedAdminNotification.php`.
  - `app/Console/Commands/SyncExternalPublicationsCommand.php`.
- **Frontend**: `resources/js/Pages/User/Csat/Riwayat.tsx`, `resources/js/Pages/Admin/Csat/Index.tsx`, `resources/js/Pages/Admin/Laporan/{Tiket,KinerjaOperator,KinerjaOperatorDetail}.tsx`.

---

## 5. Konfigurasi, Environment & Pengujian

- **Konfigurasi Scraping**: `config('services.alazharpeduli.base_url')` (default `https://alazharpeduli.or.id`).
- **Scheduler (`routes/console.php`)**: `publications:sync-external` (`hourly()->withoutOverlapping(15)`).
- **Limit DomPDF**: Memori dinaikkan ke `256M`, timeout `300s`, `isRemoteEnabled => false`, dan batas laporan tiket PDF `<= 1000` baris.
- **Test Terkait**:
  - `tests/Feature/CsatTest.php`
  - `tests/Feature/AdminTicketCsatTest.php`
  - `tests/Feature/LaporanOperatorTest.php`
  - `tests/Feature/TicketWorkloadAssessmentTest.php`
  - `tests/Feature/ExternalPublicationApiTest.php`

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
| 2026-12-13 | `Docs` | Dokumentasi awal modul CSAT, Laporan Analitik, Penilaian Beban Kerja & Publikasi Eksternal berdasarkan codebase aktual. | `docs/modules/07-csat-laporan-dan-publikasi-eksternal.md` |
| 2026-12-11 | `Feat` | Tambah halaman detail kinerja individu operator, rapor PDF ber-grafik SVG offline, serta integrasi API KPI publikasi eksternal. | `1094f7a` / `LaporanOperatorController.php`, `PdfChartSvgBuilder.php` |
| 2026-11-23 | `Feat` | Perbaiki laporan kinerja individu dan tambah pengisian rating CSAT langsung dari portal admin web. | `0983b25` / `OperatorPerformanceReportService.php`, `TicketController.php` |
| 2026-11-13 | `Fix` | Dukung pengisian CSAT untuk tiket pengajuan admin melalui API mobile. | `67da418` / `CsatApiController.php` |
| 2026-11-05 | `Fix` | Dukung pembacaan CSAT admin lewat `accessibleBy` serta cegah munculnya tiket pending rating palsu. | `451cb8a` / `CsatApiController.php` |

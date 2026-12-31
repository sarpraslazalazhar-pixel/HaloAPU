# Modul 09 — Dasbor Operasional, TV Dashboard, FAQ & Fitur Ibadah

> **Kode Modul:** `MOD-09`  
> **Cakupan Peran:** User (Pengaju), Operator, Koordinator, Admin, Super Admin, Layar Publik (TV Token)  
> **Terakhir Diperbarui:** 2026-12-17  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini menyediakan pusat ringkasan visual dan utilitas harian bagi pengguna maupun tim internal: Dasbor User (`/dashboard`), Dasbor Admin (`/admin/dashboard`) dengan grafik metrik & kepatuhan SLA, Dasbor API Mobile (`/api/dashboard`), Halaman Bantuan/FAQ (`/faq`), Layar Monitoring TV Publik (`/tv`), serta modul Ibadah (Jadwal Shalat, Dzikir Pagi & Petang Ust. Yazid bin Abdul Qadir Jawas, dan Al-Qur'an Digital) untuk User dan Admin.

---

## 2. Daftar Fitur & Perilaku

### 2.1 Dasbor User (`/dashboard`) & Halaman FAQ (`/faq`)
- **Dasbor User (`User\DashboardController::index()`, render `User/Dashboard`)**:
  - Menampilkan 4 kartu ringkasan status tiket milik user (`aktif`, `diproses`, `selesai`, `ditolak`) yang dihitung **per tahun** (query opsional `?year=`, default tahun berjalan; prop `year` ditampilkan sebagai label "Ringkasan tiket tahun ..."), 5 pengajuan tiket terbaru (`recentTickets`), tombol *Quick Actions* (`/tiket/buat`, `/tiket/buat-banyak`, `/tiket/riwayat`, `/csat/riwayat`, `/monitor`), sapaan berbasis waktu, serta widget `IbadahHubCard`.
- **Halaman FAQ (`GET /faq`, render `User/Faq`)**:
  - Menyajikan daftar tanya-jawab statis berkategori (*Semua*, *Akun & Umum*, *Pengajuan Tiket*, *SLA & Jam Kerja*, *Peminjaman Aset*, *Penilaian CSAT*) dengan fitur pencarian di sisi klien.

### 2.2 Dasbor Admin (`/admin/dashboard`)
- **Agregasi & Visualisasi (`Admin\DashboardController::index()`, render `Admin/Dashboard/Index`)**:
  - Filter `year` selalu aktif (default tahun berjalan; opsi *Semua Tahun* dihapus sehingga ringkasan tiket tidak lagi mengakumulasi semua tahun), sedangkan `month` tetap opsional (*Semua Bulan* dalam tahun terpilih). Nilai `year` di luar rentang `2000..tahun berjalan+1` dikembalikan ke tahun berjalan. Cakupan data otomatis mengikuti `Ticket::incomingFor($admin)` (Super Admin melihat seluruh unit).
  - Menampilkan ringkasan `totalTickets`, `statusCounts` (`open`, `on_proses`, `pending`, `solve`, `reject`), *Top 5 Pengaju Tiket* (`topUsers`, `topUsersAll`), tiket perlu tindak lanjut (`followUpTickets` status `open`/`pending` maks 10), tiket ditugaskan ke admin ini (`assignedToMeTickets`), tren CSAT (`csatTrend`), grafik ECharts bulanan/tahunan/harian per unit (`monthlyChartData`, `yearlyChartData`, `dailyChartData`, `subUnitChartData`), serta blok metrik SLA (`responseCompliance`, `resolutionCompliance`, `activeBreach`, `activeWarning`, `slaPieChartData`, `slaBarChartData`, `slaTrendData`), dilengkapi widget `IbadahHubCard`.

### 2.3 Dasbor API Mobile (`Api\DashboardApiController::index()`)
- Endpoint `GET /api/dashboard` (guard `auth:sanctum`):
  - Mengembalikan `year` dan ringkasan `stats` (`menunggu`, `diproses`, `selesai`, `ditolak`, `aktif`) yang dihitung **per tahun** (query opsional `?year=`, default tahun berjalan), 5 `recentTickets` terbaru (dengan mapping status Flutter dan data CSAT), serta daftar `assignedToMe` khusus bila aktor adalah `Admin`.

### 2.4 Layar TV Dashboard Publik (`/tv`)
- **Token-Protected Public Display (`TvDashboardController::index()`, render `Tv/Index`)**:
  - Mewajibkan query `?token=` yang dicocokkan dengan `hash_equals()` terhadap `SystemConfig::getValue('tv_dashboard_token', env('TV_DASHBOARD_TOKEN', ''))` (mengembalikan HTTP `403` jika kosong atau tidak valid).
  - Menampilkan statistik tiket hari ini (`total_hari_ini`, `menunggu`, `diproses`, `selesai` di-cache 15 detik key `tv_dashboard_stats_{date}`), daftar 15 tiket terbaru (`recentTickets`), hingga 10 jadwal booking aktif/mendatang (`upcomingBookings`), serta grafik harian 7 hari terakhir per unit (di-cache 60 detik key `tv_dashboard_daily_chart`), beserta `notificationSound` dan `logoPath`.

### 2.5 Fitur Ibadah Harian (Jadwal Shalat, Dzikir Pagi Petang, Al-Qur'an)
- **Dual Portal User (`/ibadah/*`) & Admin (`/admin/ibadah/*`)**:
  - Jadwal Shalat: `/ibadah/shalat` & `/admin/ibadah/shalat` (`User/Ibadah/Shalat.tsx`, `Admin/Ibadah/Shalat.tsx`).
  - Dzikir Pagi & Petang Ust. Yazid bin Abdul Qadir Jawas: `/ibadah/dzikir` & `/admin/ibadah/dzikir` (`User/Ibadah/Dzikir.tsx`, `Admin/Ibadah/Dzikir.tsx`).
  - Al-Qur'an & Detail Surah (`1..114`): `/ibadah/quran`, `/ibadah/quran/{nomor}`, `/admin/ibadah/quran`, `/admin/ibadah/quran/{nomor}` (`IbadahController`, validasi `nomor` `1..114` atau abort 404).
- **Integrasi Client-Side & Penyimpanan Lokal (`ibadahApi.ts`, `ibadahLocation.ts`, `ibadahStorage.ts`)**:
  - Mengambil jadwal shalat & daftar kota Indonesia dari `https://api.myquran.com/v2/sholat` (dilengkapi `FALLBACK_POPULAR_CITIES` kota/kabupaten utama Indonesia bila offline) serta data Al-Qur'an dari `https://equran.id/api/v2`, divalidasi dengan `zod`.
  - **Deteksi Lokasi GPS Otomatis (`PrayerScheduleView.tsx`, `ibadahLocation.ts`, `detectPrayerCityByBrowserGps`)**:
    - Menyediakan tombol **Lokasi GPS** di top bar Jadwal Shalat maupun **Gunakan Lokasi Saat Ini (GPS)** pada modal Pilih Kota (berlaku untuk User & Admin).
    - Membaca koordinat via `navigator.geolocation`, melakukan reverse geocoding ke BigDataCloud (`api.bigdatacloud.net`, fallback OpenStreetMap Nominatim), lalu mencocokkan wilayah Indonesia (termasuk pembedaan `Kota` vs `Kab.` dan pemetaan wilayah DKI Jakarta ke `KOTA JAKARTA`) ke daftar kota resmi Kemenag RI.
    - Middleware `SecurityHeaders` mengatur `Permissions-Policy: camera=(), microphone=(), geolocation=(self)` agar browser mengizinkan akses lokasi hanya untuk origin sendiri.
  - Konten dzikir menggunakan data lokal terstruktur `resources/js/data/dzikirYazidJawas.ts` (`DzikirView.tsx`) dengan daftar Pagi (21 bacaan) & Petang (20 bacaan) terpisah, nama doa/surat pada header navigasi cepat (*auto-scroll*), badge kategori, judul adaptif khusus waktu Pagi/Petang, serta pemilihan periode otomatis berdasarkan jadwal shalat lokal (`resolveDzikirPeriodForSchedule`: **Dzikir Pagi** mulai Subuh hingga sebelum Ashar, **Dzikir Petang** mulai Ashar hingga sebelum Subuh).
  - Seluruh preferensi kota (`haloapu.ibadah.selectedCity`), cache jadwal shalat (maks `MAX_CACHED_MONTHS = 2`), penghitung tasbih/dzikir harian (`dzikirCountsPrefix`), daftar/detail surah (maks `MAX_CACHED_SURAHS = 15`), penanda terakhir baca (`quranLastRead`), bookmark (`quranBookmarks`), dan preferensi tampilan Al-Qur'an (`haloapu.ibadah.quran.displaySettings`: ukuran huruf, tampilkan Latin, terjemahan, serta toggle warna tajwid) disimpan murni di `localStorage` tanpa menambah beban tabel database server.
  - **Tipografi LPMQ Isep Misbah & Pewarnaan Hukum Tajwid**:
    - Teks Arab Al-Qur'an pada daftar surah, header surah, bookmark, dan layar baca menggunakan font lokal `LPMQ Isep Misbah` (`resources/fonts/LPMQIsepMisbah.ttf`, class `.font-quran`) yang sesuai dengan Rasm Kemenag RI `equran.id/api/v2`.
    - Pewarnaan 8 hukum tajwid (*Ghunnah*, *Ikhfa Haqiqi*, *Idgham Bighunnah* beserta pengecualian *Izhar Wajib* satu kata, *Idgham Bilaghunnah*, *Iqlab*, *Hukum Mim Sukun*, *Qalqalah*, dan *Mad Panjang*) dihitung deterministik di sisi klien (`quranTajwid.ts`) per klaster huruf+harakat agar sambungan kaligrafi tetap utuh, nol overhead penyimpanan cache, dilengkapi toggle **`Warna Tajwid`** dan panel **Panduan Warna Hukum Tajwid** (sementara aksi *Salin Ayat* tetap menyalin teks Unicode bersih).
  - Rincian rilis dan tangkapan layar terdokumentasi di [Catatan Rilis Fitur Ibadah](../releases/RELEASE-NOTES-IBADAH.md).

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Dashboard**: User (`auth`) hanya melihat tiket miliknya (`user_id`); Admin (`auth:admin`) disaring berdasarkan `Ticket::incomingFor($admin)` atau `accessibleBy($admin)`.
- **TV Dashboard**: Akses tanpa sesi login, tetapi wajib lolos perbandingan *constant-time* `hash_equals` antara query `?token=` dan konfigurasi `tv_dashboard_token`.
- **Ibadah**: Tersedia untuk seluruh pengguna terautentikasi di portal masing-masing (`auth` untuk `/ibadah/*`, `auth:admin` untuk `/admin/ibadah/*`); `nomor` surah Al-Qur'an wajib integer rentang `1..114`.

---

## 4. Arsitektur Teknis & Pemetaan Kode

- **Controller**:
  - `app/Http/Controllers/User/DashboardController.php` (`index`)
  - `app/Http/Controllers/Admin/DashboardController.php` (`index`)
  - `app/Http/Controllers/Api/DashboardApiController.php` (`index`)
  - `app/Http/Controllers/TvDashboardController.php` (`index`)
  - `app/Http/Controllers/IbadahController.php` (`userShalat`, `userDzikir`, `userQuran`, `userQuranSurah`, `adminShalat`, `adminDzikir`, `adminQuran`, `adminQuranSurah`)
- **Frontend & Library Client**:
  - `resources/js/Pages/User/Dashboard.tsx`, `resources/js/Pages/User/Faq.tsx`
  - `resources/js/Pages/Admin/Dashboard/Index.tsx`
  - `resources/js/Pages/Tv/Index.tsx`
  - `resources/js/Pages/User/Ibadah/{Shalat,Dzikir,Quran,QuranSurah}.tsx` & `resources/js/Pages/Admin/Ibadah/{Shalat,Dzikir,Quran,QuranSurah}.tsx`
  - `resources/js/lib/ibadahApi.ts`, `resources/js/lib/ibadahLocation.ts`, `resources/js/lib/ibadahPeriod.ts`, `resources/js/lib/ibadahStorage.ts`, `resources/js/lib/quranTajwid.ts`, `resources/js/data/dzikirYazidJawas.ts`, `resources/fonts/LPMQIsepMisbah.ttf`, serta komponen `IbadahHubCard` dan `Components/Ibadah/TajwidText.tsx`.
  - `app/Http/Middleware/SecurityHeaders.php` (`Permissions-Policy` `geolocation=(self)`).

---

## 5. Konfigurasi, Environment & Pengujian

- **Environment & Konfigurasi**: `TV_DASHBOARD_TOKEN` (`.env`) / `tv_dashboard_token` (`SystemConfig`).
- **CSP & Permissions (`SecurityHeaders`)**: Pastikan koneksi client ke `api.myquran.com`, `equran.id`, `api.bigdatacloud.net`, dan `nominatim.openstreetmap.org` tetap diizinkan oleh `connect-src 'self' ws: wss: https:`, serta `Permissions-Policy` mengizinkan `geolocation=(self)`.
- **Test Terkait**:
  - `tests/Feature/DashboardYearlyStatsTest.php`
  - `tests/Feature/IbadahRoutesTest.php`
  - `tests/Unit/Frontend/quranTajwid.test.mts` (`node --test`)
  - `tests/Unit/Frontend/dzikirYazidJawas.test.mts` (`node --test`)
  - `tests/Unit/Frontend/ibadahLocation.test.mts` (`node --test`)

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
| 2026-12-31 | `Feat` | Ringkasan total tiket dasbor kini per tahun (default tahun berjalan) di Dasbor User, Dasbor Admin (opsi *Semua Tahun* dihapus), dan `GET /api/dashboard` untuk mobile (query `?year=`, respons menyertakan `year`). | `User/Admin/Api DashboardController`, `User/Dashboard.tsx`, `Admin/Dashboard/Index.tsx`, `DashboardYearlyStatsTest.php` |
| 2026-12-17 | `Feat` | Penambahan deteksi lokasi GPS otomatis pada Jadwal Shalat (Web & Mobile, User & Admin) dengan pencocokan kota/kabupaten Kemenag RI dan pembaruan `Permissions-Policy` `geolocation=(self)`. | `ibadahLocation.ts`, `ibadahApi.ts`, `PrayerScheduleView.tsx`, `SecurityHeaders.php`, `ibadahLocation.test.mts` |
| 2026-12-16 | `Feat` | Penyesuaian otomatis tab Dzikir Pagi (Subuh s.d. sebelum Ashar) dan Dzikir Petang (Ashar s.d. sebelum Subuh) mengikuti jadwal shalat lokal pada dashboard dan halaman dzikir Web & Mobile. | `ibadahPeriod.ts`, `ibadahStorage.ts`, `DzikirView.tsx`, `IbadahHubCard.tsx` |
| 2026-12-16 | `Feat` | Pembaruan header navigasi cepat Dzikir Pagi & Petang dengan nama doa/surat (*auto-scroll*), badge kategori, serta pemisahan judul khusus Pagi dan Petang di Web & Mobile (User & Admin). | `dzikirYazidJawas.ts`, `DzikirView.tsx`, `dzikirYazidJawas.test.mts` |
| 2026-12-16 | `Feat` | Penggantian font Arab Al-Qur'an ke `LPMQ Isep Misbah` (Mushaf Standar Kemenag RI), penambahan pewarnaan otomatis 8 hukum tajwid beserta toggle & panduan legenda warna, dan persistensi tampilan bacaan pada Web & Mobile (User & Admin). | `resources/fonts/LPMQIsepMisbah.ttf`, `quranTajwid.ts`, `TajwidText.tsx`, `QuranSurahView.tsx`, `QuranListView.tsx` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul Dasbor Operasional, TV Dashboard, FAQ & Fitur Ibadah berdasarkan codebase aktual. | `docs/modules/09-ibadah-dan-dasbor-publik.md` |
| 2026-12-11 | `Feat` | Rilis fitur Ibadah (Jadwal Shalat, Dzikir Pagi Petang Ust. Yazid Jawas, Al-Qur'an Digital) untuk portal User dan Admin beserta penyimpanan lokal. | `df9dc75`, `79673cd` / `IbadahController.php`, `docs/releases/RELEASE-NOTES-IBADAH.md` |

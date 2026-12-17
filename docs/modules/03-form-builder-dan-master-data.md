# Modul 03 — Form Builder & Master Data

> **Kode Modul:** `MOD-03`  
> **Cakupan Peran:** Admin, Super Admin (Kelola Master Data & Form); User & Mobile API (Konsumsi Formulir)  
> **Terakhir Diperbarui:** 2026-12-17  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini mengelola seluruh struktur referensi organisasi, katalog layanan, dan mesin pembuat formulir dinamis (*Form Builder* / **Peraturan Form**) yang menjadi tulang punggung fleksibilitas HaloAPU. Tanpa perlu mengubah kode, Admin dapat menambah/menonaktifkan layanan serta merakit skema formulir kustom per layanan — lengkap dengan percabangan bersyarat (*conditional fields*), batas tanggal pengajuan, dan penanda perpanjangan SLA.

---

## 2. Daftar Fitur & Perilaku

### 2.1 Master Data Layanan (`akses-layanan`)
- **Unit / Kanal Layanan (`/admin/master/unit`, `UnitController`)**:
  - Mengelola unit layanan utama (mis. IT, GA, Humas) dengan atribut `nama_unit`, `icon`, `deskripsi`, dan status `aktif` (NULL-safe melalui `scopeAktif()`).
  - Unit tidak dapat dihapus selama masih memiliki Sub Unit (`subUnits()->count() > 0`).
- **Sub Unit / Jenis Layanan (`/admin/master/sub-unit`, `SubUnitController`)**:
  - Mengelola jenis layanan di bawah Unit tertentu (`unit_id`, `nama_layanan`, `icon`, `deskripsi`, `aktif`).
  - Pengaturan perilaku layanan khusus per Sub Unit:
    - `is_revision_enabled`: Mengaktifkan alur **Terima Hasil** & **Ajukan Revisi** setelah tiket diselesaikan.
    - `wajib_kembali`: Menandai layanan peminjaman peralatan yang wajib menjalani siklus serah-terima & pengembalian alat.
    - `is_monitored`, `monitor_kategori`, `monitor_asset_field_id`, `monitor_date_field_id`, `monitor_end_date_field_id`, `monitor_start_field_id`, `monitor_end_field_id`: Menghubungkan field formulir layanan ini ke kalender & grid **Live Monitor Aset** serta jadwal SLA terstruktur.
  - Sub Unit tidak dapat dihapus selama masih memiliki Form Field (`formFields()->count() > 0`).

### 2.2 Master Data Struktur Organisasi (`akses-struktur`)
- **Divisi (`/admin/master/divisi`, `DivisiController`)**: Mengelola `org_divisi` (`nama_divisi`); dilindungi dari penghapusan jika masih memiliki Unit Organisasi.
- **Unit Organisasi (`/admin/master/unit-organisasi`, `UnitOrganisasiController`)**: Mengelola `org_unit` (`nama_unit_organisasi`, relasi ke `divisi_id`) dengan filter berdasarkan divisi.
- **Jabatan (`/admin/master/jabatan`, `JabatanController`)**: Mengelola `org_jabatan` (`nama_jabatan`, `urutan`) beserta endpoint `POST /admin/master/jabatan/reorder` untuk pengurutan prioritas tampilan jabatan.

### 2.3 Form Builder Dinamis / Peraturan Form (`akses-konfigurasi`)
- **Indeks & Builder (`/admin/peraturan-form`, `/admin/peraturan-form/{subUnit}/builder`, `FormFieldController`)**:
  - Menampilkan seluruh Unit & Sub Unit aktif beserta jumlah field yang sudah dikonfigurasi.
  - Di halaman Builder, Admin dapat menambah, menyunting, menghapus (cascade otomatis terhadap child field via FK), dan mengurutkan ulang field secara *drag-and-drop* (`@dnd-kit`, `POST /admin/peraturan-form/{subUnit}/reorder`), serta meninjau hasil langsung dengan `FormPreview`.
- **14 Tipe Field yang Didukung (`FormField::TIPE_FIELDS`)**:
  - Input teks & angka: `teks_pendek`, `teks_panjang`, `angka`, `nominal_rp`.
  - Waktu & tanggal: `tanggal`, `waktu`, `datetime`.
  - Pilihan (`TIPE_DENGAN_OPSI`): `dropdown`, `radio`, `multi_pilih`, plus `checkbox`.
  - Lampiran: `upload_gambar`, `upload_file` (dilengkapi `ImageEditorModal` berbasis `react-sketch-canvas` untuk anotasi/coretan gambar sebelum unggah).
  - Konten statis: `info_peraturan` (blok informasi tanpa input).
- **Percabangan Bersyarat (*Conditional Fields*)**:
  - Setiap field dapat dikaitkan ke `parent_field_id` dan `trigger_value`. Baik frontend (`DynamicField::isDynamicFieldVisible()`) maupun backend (`FormFieldDateValidator::isFieldVisible()`, `BulkStoreTicketRequest`, `TicketSlaSchedule`) membandingkan nilai parent setelah normalisasi huruf kecil & spasi/titik dua di akhir; field yang tersembunyi dilewati dari validasi wajib maupun tanggal.
- **Aturan Tanggal Pengajuan (`FormFieldDateValidator` & `dateFieldBounds.ts`)**:
  - Field bertipe `tanggal` mendukung 3 mode rentang waktu (`DateFieldRangeMode`):
    1. **Mulai hari ini - bebas bulan (`future_only` — Default)**: `allow_past_dates = false`, `restrict_to_submission_month = false`. Tanggal sebelum hari ini (atau sebelum tanggal pengajuan saat admin mengedit tiket lama) dikunci.
    2. **Maksimal akhir bulan pengajuan (`submission_month`)**: `allow_past_dates = false`, `restrict_to_submission_month = true`. Pengajuan dibatasi hingga hari terakhir bulan saat tiket diajukan.
    3. **Bebas semua tanggal (`unrestricted`)**: `allow_past_dates = true` (otomatis menonaktifkan `restrict_to_submission_month`). Mengizinkan pemilihan tanggal lampau maupun mendatang.
  - Mendukung input format ketat `Y-m-d`, `d/m/Y`, dan `d-m-Y` yang dinormalisasi menjadi `Y-m-d` di server (`Asia/Jakarta`). Saat admin mengedit formulir tiket lama (`isEdit = true`), `FieldRenderer.tsx` menjaga nilai tanggal bawaan lama agar tetap bisa disimpan tanpa error jika nilai tersebut tidak disentuh.
- **Penanda Perpanjangan SLA (`extends_resolution_sla`)**:
  - Hanya berlaku pada field bertipe `tanggal`, dan dibatasi **maksimal 1 field per Sub Unit** (dijamin oleh validasi aplikasi + indeks unique DB `form_fields_subunit_extends_sla_unique`). Jika field bertipe lain diubah atau flag diaktifkan ganda, sistem melempar `ValidationException`.

### 2.4 API Dropdown & Katalog Layanan Mobile
- **Web Dependent Dropdown (`/api/org-units/{divisiId}`, `/api/sub-units/{unitId}`, `/api/form-fields/{subUnitId}`)**: `DropdownController` menyajikan data berjenjang dengan header `Cache-Control: no-cache, no-store, must-revalidate` agar perubahan master data langsung terlihat tanpa cache basi.
- **Mobile Services API (`GET /api/services`, `GET /api/services/{subUnitId}/fields`)**: `Api\ServiceController::index()` kini memuat relasi `subUnits.formFields` terurut (`orderBy('urutan')`) langsung di dalam respons `GET /api/services` agar aplikasi Flutter otomatis menyemaikan seluruh skema formulir offline begitu katalog ditarik saat login/dasbor (endpoint `GET /api/services/{subUnitId}/fields` tetap tersedia untuk fallback/refresh satuan).

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Pemisahan Izin**:
  - Kelola Unit & Sub Unit dilindungi `permission:akses-layanan`.
  - Kelola Divisi, Unit Organisasi, dan Jabatan dilindungi `permission:akses-struktur`.
  - Kelola Peraturan Form / Form Builder dilindungi `permission:akses-konfigurasi`.
- **Invalidasi Cache Otomatis**: Model `Unit`, `SubUnit`, `FormField`, `OrgDivisi`, `OrgUnit`, dan `OrgJabatan` memiliki `booted()` hook (`saved`/`deleted`) untuk membersihkan cache (`master_units_active`, `sub_units_{id}`, `admin_subunits_with_unit`, `form_fields_{sub_unit_id}`, `master_divisi_select`, `master_unit_org_select`, `org_units_{divisi_id}`, `master_jabatan_select`).
- **Keamanan Integritas Referensi**: Unit tidak dapat dihapus jika memiliki Sub Unit; Sub Unit tidak dapat dihapus jika memiliki Form Field; Divisi tidak dapat dihapus jika memiliki Unit Organisasi.

---

## 4. Arsitektur Teknis & Pemetaan Kode

### 4.1 Rute Web & API
| Method | URI | Route Name | Controller@Method | Middleware |
| :--- | :--- | :--- | :--- | :--- |
| `RESOURCE` | `/admin/master/unit` | `admin.master.unit.*` | `Admin\UnitController` | `auth:admin`, `permission:akses-layanan` |
| `RESOURCE` | `/admin/master/sub-unit` | `admin.master.sub-unit.*` | `Admin\SubUnitController` | `auth:admin`, `permission:akses-layanan` |
| `RESOURCE` | `/admin/master/divisi` | `admin.master.divisi.*` | `Admin\DivisiController` | `auth:admin`, `permission:akses-struktur` |
| `RESOURCE` | `/admin/master/unit-organisasi` | `admin.master.unit-organisasi.*` | `Admin\UnitOrganisasiController` | `auth:admin`, `permission:akses-struktur` |
| `RESOURCE`/`POST` | `/admin/master/jabatan`, `/admin/master/jabatan/reorder` | `admin.master.jabatan.*`, `.reorder` | `Admin\JabatanController` | `auth:admin`, `permission:akses-struktur` |
| `GET`/`POST`/`PUT`/`DELETE` | `/admin/peraturan-form/*` (`index`, `{subUnit}/builder`, `{subUnit}/fields`, `fields/{formField}`, `{subUnit}/reorder`) | `admin.peraturan-form.*` | `Admin\FormFieldController` | `auth:admin`, `permission:akses-konfigurasi` |
| `GET` | `/api/org-units/{divisiId}`, `/api/sub-units/{unitId}`, `/api/form-fields/{subUnitId}` | `api.org-units`, `api.sub-units`, `api.form-fields` | `Api\DropdownController` | `web` (public dropdown API) |
| `GET` | `/api/services`, `/api/services/{subUnitId}/fields` | — | `Api\ServiceController@index`, `@fields` | `auth:sanctum`, `EnsureUserAccountActive:api` |

### 4.2 Komponen Backend & Frontend
- **Controllers**: `Admin\{UnitController,SubUnitController,DivisiController,UnitOrganisasiController,JabatanController,FormFieldController}.php`, `Api\{DropdownController,ServiceController}.php`.
- **Services**: `app/Services/FormFieldDateValidator.php`.
- **Models & Tabel**: `Unit` (`units`), `SubUnit` (`sub_units`), `FormField` (`form_fields`), `OrgDivisi` (`org_divisi`), `OrgUnit` (`org_unit`), `OrgJabatan` (`org_jabatan`).
- **Frontend Pages & Components**:
  - `resources/js/Pages/Admin/MasterData/{Unit,SubUnit,Divisi,UnitOrganisasi,Jabatan}/Index.tsx`
  - `resources/js/Pages/Admin/PeraturanForm/{Index,Builder}.tsx`
  - `resources/js/Components/FormBuilder/{FieldCard,FieldConfigDialog,FieldRenderer,FormPreview,ImageEditorModal}.tsx`
  - `resources/js/Components/DynamicForm/{ConditionalField,DynamicField}.tsx`
  - `resources/js/hooks/useDependentDropdown.ts`, `resources/js/lib/dateFieldBounds.ts`

---

## 5. Konfigurasi, Environment & Pengujian

- **Zona Waktu Validasi Tanggal**: Menggunakan `config('app.timezone', 'Asia/Jakarta')` di backend dan `APP_TIMEZONE = 'Asia/Jakarta'` di `dateFieldBounds.ts`.
- **Test Terkait**:
  - `tests/Feature/ApiServiceAndRequiredFieldsTest.php`
  - `tests/Feature/FormFieldDateRestrictionTest.php`
  - `tests/Feature/SlaFormDeadlineTest.php`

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
| 2026-12-17 | `Fix` | Bundel relasi `subUnits.formFields` terurut (`orderBy('urutan')`) ke dalam payload `GET /api/services` (`Api\ServiceController::index()`) agar aplikasi mobile menyimpan seluruh skema formulir offline tanpa menunggu halaman Buat Tiket dibuka. | `Api/ServiceController.php`, `ApiServiceAndRequiredFieldsTest.php` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul Form Builder & Master Data berdasarkan codebase aktual. | `docs/modules/03-form-builder-dan-master-data.md` |
| 2026-12-11 | `Fix` | Perbaiki simpan coretan gambar pada `ImageEditorModal` agar kompatibel dengan kebijakan CSP (konversi base64 data URL langsung ke `Blob` tanpa `fetch(dataUrl)`). | `1f54161` / `ImageEditorModal.tsx` |
| 2026-12-09 | `Feat` | Jadikan mode *"Mulai hari ini - bebas bulan"* sebagai default field tanggal (`restrict_to_submission_month = false`) serta tambah opsi *"Bebas semua tanggal (termasuk lampau)"* (`allow_past_dates`). | `33522ad`, `589cf35` / `FormFieldController.php`, `FormFieldDateValidator.php` |
| 2026-12-02 | `Feat` | Tambah opsi pembatasan tanggal ke bulan pengajuan (`restrict_to_submission_month`) pada Form Builder dan wizard/API. | `f4fc541` / `FormFieldDateValidator.php`, `dateFieldBounds.ts` |
| 2026-11-23 | `Feat` | Tambah flag unik `extends_resolution_sla` pada field `tanggal` di Form Builder untuk perpanjangan SLA penyelesaian. | `6f459fa` / `FormFieldController.php` |
| 2026-10-09 | `Fix` | Buat scope `aktif` pada `Unit` dan `SubUnit` NULL-safe serta hapus cache query statis pada Master Data agar perubahan langsung tampil realtime. | `4fb1dcf`, `c827a72` / `Unit.php`, `SubUnit.php` |

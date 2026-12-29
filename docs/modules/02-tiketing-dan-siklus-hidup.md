# Modul 02 — Tiketing & Siklus Hidup Tiket

> **Kode Modul:** `MOD-02`  
> **Cakupan Peran:** User (Pengaju), Operator, Koordinator, Admin, Super Admin  
> **Terakhir Diperbarui:** 2026-12-23  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini merupakan inti operasional HaloAPU yang menangani pengajuan permintaan layanan internal (satuan maupun massal), distribusi dan antrean pengerjaan petugas, pengelolaan siklus hidup status tiket, penyesuaian jam kerja operasional, diskusi/komentar tiket, penyuntingan formulir dengan riwayat audit, persetujuan dan revisi hasil pekerjaan, serta penanganan lampiran dokumen/gambar.

---

## 2. Daftar Fitur & Perilaku

### 2.1 Identitas, Sumber & Pengajuan Tiket (Satuan & Massal)
- **ID Tiket Acak 9 Digit**: Setiap tiket memperoleh ID acak 9 digit (`100000000`–`999999999`) pada `Ticket::boot()` dengan tampilan terformat `XXX-XXX-XXX` (`formatted_id`).
- **Pelacakan Sumber (`source`)**: Menyimpan asal pembuatan tiket (`web` atau `mobile`).
- **Ticket Wizard User (`/tiket/buat`)**: Pengaju memilih **Kanal Layanan (`Unit`) → Jenis Layanan (`SubUnit`) → Form Dinamis (`form_data`) → Lampiran per field & umum (drag-and-drop `FileDropzone`) → Review & Submit**. Data organisasi pengaju (`divisi_id`, `org_unit_id`, `jabatan_id`) otomatis diambil dari profil akun yang sedang masuk.
  - Angka `0` diterima sebagai jawaban field wajib; string kosong/hanya spasi, `null`, checkbox tidak dicentang, dan pilihan kosong tetap ditolak di browser maupun server.
  - Format lampiran diperiksa saat file dipilih (field gambar hanya JPG/JPEG/PNG/WEBP; HEIC mendapat petunjuk khusus).
  - Jika daftar field gagal dimuat, tombol **Lanjut** dikunci dan tersedia **Coba Lagi**. Kegagalan jaringan atau respons HTTP error saat mengirim menampilkan pesan yang mengarahkan pengguna memeriksa Riwayat Tiket sebelum mengirim ulang.
- **Pengajuan Tiket oleh Admin (`/admin/tiket/buat`)**: Admin, Koordinator, dan Operator dapat mengajukan tiket atas nama dirinya sendiri (`created_by_admin_id` terisi; pada Mobile API juga mencoba mencocokkan akun `User` terkait jika ada).
- **Idempotency Guard & Validasi Field Wajib Mobile API (`POST /api/tickets`)**: Mendukung header opsional `X-Idempotency-Key` (`8–80` karakter `[A-Za-z0-9._:-]`) berbasis `Cache::lock` dan cache `api_ticket_idemp` 24 jam (terisolasi per aktor `user:<id>` / `admin:<id>`). Pengiriman ulang antrean offline akibat timeout setelah tiket tersimpan akan mengembalikan tiket yang sama (`200`) tanpa membuat duplikat, sementara kegagalan validasi (`422`) tidak mengunci percobaan ulang. Controller juga memvalidasi field & lampiran berflag `wajib` yang terlihat pada cabang aktif (`isApiFieldVisible()`, `validateRequiredApiFields()`; mengabaikan `info_peraturan` dan tetap mengizinkan nilai `'0'`) sehingga payload kosong/parsial ditolak dengan HTTP `422` (`form_data.<id>` / `attachments.<id>`).
- **Pengajuan Banyak Tiket (`BulkCreate`)**:
  - Tersedia bagi **User** (`/tiket/buat-banyak`, `User\BulkTicketController`) maupun **Admin/Super Admin** (`/admin/tickets/bulk-create`, `Admin\BulkTicketController`).
  - Dibatasi maksimal **5 tiket (`BulkStoreTicketRequest::MAX_TICKETS = 5`)** per pengiriman, diproses atomik dalam satu transaksi database via `AdminTicketCreator` (jika 1 baris gagal validasi atau simpan file gagal, seluruh transaksi & file di-rollback bersih).
  - Admin dapat langsung menetapkan `priority` per baris; untuk User, `priority` diisi `null` saat pengajuan.

### 2.2 Manajemen Tiket Admin & Scope Visibilitas
- **Tab Daftar Tiket Admin (`/admin/tiket`)**:
  - `masuk`: Menampilkan tiket aktif (`open`, `on_proses`, `pending`, `need_revision`) yang dapat diakses admin sesuai `Ticket::scopeAccessibleBy()`.
  - `saya_ajukan`: Menampilkan tiket yang diajukan sendiri oleh admin (`scopeSubmittedBy()`), termasuk pencocokan akun User dengan `username`/`email` yang sama (`matchedUserIdsForAdmin()`).
  - `peminjaman_alat`: Tab khusus peminjaman alat & fasilitas (dijelaskan rinci pada [Modul 05](05-live-monitor-booking-dan-peminjaman-alat.md)).
- **Filter & Penanda Penugasan (`AdminTicketFilterTest`)**: Filter berdasarkan Kanal (`unit_id`), Jenis (`sub_unit_id`), Status, Rentang Tanggal, Divisi, Unit Organisasi, Pencarian ID/Nama/Layanan, serta filter penugasan (`assignment`: `me`, `unassigned`, atau ID admin tertentu) beserta penghitung `assignedToMeCount` dan beban kerja tiap petugas (`operatorLoads`).
- **Triage & Penugasan Operator**:
  - Pengaturan **Prioritas** (`Rendah`, `Sedang`, `Tinggi`, `Urgen`) memicu kalkulasi ulang tenggat SLA (`SlaCalculator::updatePriorityDeadlines()`) dan penyesuaian urutan antrean. Endpoint Mobile API (`POST /api/tickets`, `PATCH /api/tickets/{id}/priority`) dan `TicketFormEditor` memvalidasi serta menormalisasi alias Inggris/legacy (`low`/`normal`/`medium`/`high`/`urgent`) ke label kanonik (`Rendah`/`Sedang`/`Tinggi`/`Urgen`) dengan default `'Sedang'`.
  - Penugasan operator (`assignOperator`) dibatasi bagi `superadmin`/`Super Admin` atau `Koordinator` (`isCoordinator()`). Operator yang dipilih wajib terdaftar pada `units` terkait tiket tersebut (`operator->units()`).
  - Pada Detail Tiket Admin (`Detail.tsx`), jika tiket masih berstatus `open` (Baru) dan petugas menugaskan/mengganti operator tanpa memilih perubahan status baru, muncul pop-up konfirmasi **"Langsung jadi Proses?"** (`Ya` / `Tidak`). Memilih `Ya` menjalankan penugasan operator lalu mengubah status ke `on_proses` (bila operator sedang sibuk saat jam kerja, tiket tetap masuk antrean tanpa error), memilih `Tidak` hanya menugaskan operator dan membiarkan status tetap `open`, sedangkan menutup pop-up membatalkan penyimpanan. Keputusan tersebut beserta operator sebelumnya (bila penugasan ulang) dan hasil akhirnya (langsung diproses, masuk antrean, atau tetap `Baru`) tercatat otomatis di jejak audit `ticket_logs` (`assign_operator` dan `on_proses`).
- **Live Auto-Update Daftar Tiket, Kembali Auto-Refresh & Pembaca Data Pengajuan**:
  - Halaman daftar tiket Admin (`/admin/tiket`) dan Riwayat Tiket User (`/tiket/riwayat`) diperbarui otomatis tanpa refresh manual melalui `useTicketListRealtime.ts` yang menggabungkan broadcast instan `TicketListUpdated` (channel privat `admin.tickets` dan `App.Models.User.{id}`) dengan fallback *signature polling* ringan (`GET /admin/tiket/poll`, `GET /tiket/riwayat/poll`) setiap 5 detik saat tab aktif (aman untuk shared hosting cPanel tanpa Reverb). Ketika signature berubah, hook melakukan Inertia partial reload (`only`, `async: true`, `showProgress: false`, dengan prop statis dievaluasi lazy) serta menyorot baris tiket baru masuk dan menampilkan banner halaman 1 bila pengguna sedang berada di halaman paginasi > 1.
  - Tombol **Kembali** pada Detail Tiket Admin dan User menggunakan `navigateBackFromTicketDetail()` (`ticketReturnNavigation.ts`) yang melacak URL asal (beserta tab & filter aktif) melalui `router.on('navigate')` dan menavigasi dengan `router.visit(url, { fresh: true, preserveState: false })` menggantikan `window.history.back()`, sehingga tiket baru langsung tampak setelah kembali; hook `useTicketListRealtime` juga otomatis menyinkronkan ulang pada `popstate`/`pageshow` bila pengguna memakai tombol *Back* browser.
  - Kartu dan setiap baris **Data Pengajuan** (Admin & User Detail Tiket) dapat diklik — selain tombol cepat **Baca Data Pengajuan** / **Baca Pengajuan** di header detail tiket — untuk membuka modal pembaca lebar `SubmissionDataReaderDialog.tsx` yang dilengkapi kontrol ukuran teks (`A-`/`A+` persisten di `localStorage`), pencarian & filter *Hanya yang terisi*, tombol salin per field/semua, serta pratinjau lampiran `AttachmentViewer` terintegrasi.

### 2.3 Antrean Kerja Petugas & Jam Kerja Operasional (`TicketWorkQueue`)
- **Aturan 1 Tiket Aktif per Petugas**: Setiap petugas hanya dapat memegang **1 slot tiket aktif** (`status` di `open`, `on_proses`, `need_revision`, atau tiket `pending` yang dijeda jam kerja dan tidak sedang mengantre).
- **Antrean Otomatis & Manual**:
  - Jika petugas yang ditugaskan sudah memegang slot aktif atau sedang di luar jam kerja, tiket baru yang ditugaskan otomatis masuk antrean (`status = pending`, `assignment_queued_at` terisi, `assignment_resume_status` menyimpan status target).
  - Petugas/Koordinator dapat memasukkan tiket `pending` manual ke antrean dengan 1 klik (`enqueuePending`), menggeser urutan antrean (`moveInQueue` `up`/`down` di kelas urgensi yang sama — tiket `Urgen` selalu mendahului non-Urgen, sisanya FIFO), atau **Tukar ke Tiket Aktif** (`activateFromQueue` / `swapWithActive`) yang menjeda tiket aktif saat ini ke posisi terdepan antrean.
- **Kartu Mengambang Tiket Aktif (`ActiveAssignedTicket`)**: Ditampilkan pada `AdminLayout` dengan pembaruan real-time via Reverb (`ActiveAssignedTicketChanged` pada channel `App.Models.Admin.{id}`) atau fallback polling tiap **20 detik** & saat tab kembali aktif.
- **Jeda & Lanjut Jam Kerja**:
  - Tiket yang dibuat di luar jam kerja otomatis berstatus awal `pending` dengan `assignment_resume_status = open`.
  - Scheduler (`tickets:work-hours`) menjeda tiket aktif saat jam kerja tutup (`work_hours_resume_status` menyimpan status sebelumnya dan SLA dijeda di `work_hours_sla_paused_at`) serta melanjutkan otomatis ketika jam kerja buka kembali (`syncOpenWorkHours`).
  - Petugas yang ditugaskan tetap dapat memilih **Lanjutkan Tiket** (`resumeWork` / `resumeAfterHours`) di luar jam kerja (lembur), yang mencatat log `work_hours_overtime_resumed` dan mengirim notifikasi ke pemohon.

### 2.4 Diskusi, Edit Komentar, Edit Formulir & Revisi
- **Diskusi & Edit Komentar**:
  - Pemohon dan admin berwenang dapat membalas pada tiket aktif (teks dan/atau hingga 3 lampiran; mendukung balasan khusus lampiran tanpa teks dengan label `[Lampiran Tiket]`).
  - Balasan disinkronkan dua arah ke modul Chat melalui `TicketChatBridgeService` dan disiarkan real-time lewat `TicketMessagePosted` (atau diambil melalui endpoint polling `/tiket/{ticket}/logs/poll` dan `/admin/tiket/{ticket}/logs/poll`).
  - Pemilik komentar (`aksi = balasan`) dapat mengedit isi komentarnya (`updateReply`) selama tiket belum berstatus tutup (`solve`, `selesai`, `reject`, `dibatalkan`), menyiarkan event `TicketMessageEdited`.
- **Edit Formulir Tiket oleh Admin (`TicketFormEditor`)**:
  - Admin dapat mengedit nilai `form_data` dan `priority` pada tiket berstatus `open`, `on_proses`, `pending`, atau `need_revision` dengan alasan wajib (`edit_reason`, min. 5 karakter).
  - Perubahan tersimpan lengkap pada tabel `ticket_edit_histories` (`changes`: `label`, `old`, `new`), tercatat di `ticket_logs` (`edit_form`), menyinkronkan ulang jadwal SLA (`TicketSlaSchedule`) serta jadwal aset booking (`BookingService::syncFromTicketEdit()`), dan mengirim `TicketFormEditedNotification` ke pemohon & admin terkait.
- **Persetujuan Hasil, Revisi & Auto-Solve**:
  - Saat layanan mengaktifkan `sub_units.is_revision_enabled` dan tiket berstatus `solve`, pemohon dapat menekan **Terima Hasil** (`acceptResult`, mengubah `is_result_accepted = true`, aksi log `accepted`) atau **Ajukan Revisi** (`requestRevision`, maks default `max_revisions = 5`, menaikkan `revision_count`, mengembalikan status ke `need_revision` atau antrean petugas, serta mengirim `RevisionRequestedNotification`).
  - Jika pemohon tidak merespons hingga melewati `auto_solve_hours` (default `48` jam), command `tickets:auto-solve` akan menandai hasil diterima secara otomatis (lihat [Modul 04](04-sla-dan-otomatisasi-scheduler.md)).
- **Deliverable URL**: Mendukung kolom `deliverable_url` pada tiket (termasuk pembaruan oleh integrasi SPARC dan catatan log `| Hasil: <url>`).

### 2.5 Manajemen Lampiran, Preview Dokumen & Viewer Gambar
- **Batas & Format Upload**: Maksimal **3 MB per file** (di Bulk Ticket Request maks **2 MB** per lampiran baris), maksimal **3 file** per field/balasan, format diizinkan: `jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, ppt, pptx, csv, rtf, odt, ods, odp, zip` (validasi terpusat di `UploadValidation::attachmentRules()` dengan pengecekan MIME konten per ekstensi agar kontainer OOXML `.docx`/`.xlsx`/`.pptx` dan OLE2 `.doc`/`.xls`/`.ppt` tetap diterima aman sambil menolak skrip/eksekusi tersamar). `UploadValidation` menghasilkan pesan error Bahasa Indonesia yang eksplisit jika `upload_max_filesize` PHP server lebih kecil dari 3 MB.
- **Preview & Viewer (`AttachmentViewer.tsx`, `ZoomableImageViewer.tsx`, `DocumentContentService`)**:
  - Gambar (`jpg`, `jpeg`, `png`, `gif`, `webp`) dibuka dengan zoom 50%–800% (hingga hard cap 1200%), drag-pan, dan pinch-to-zoom.
  - PDF ditampilkan inline (`X-Frame-Options: SAMEORIGIN`, `nosniff`).
  - Dokumen Word `.docx` dirender di browser menggunakan `mammoth`.
  - Spreadsheet (`.xlsx`, `.xls`, `.csv`) diurai aman di server oleh `DocumentContentService::previewSpreadsheetResponse()` (batas anti-ZIP-bomb: maks 300 entri, 24 MB dekompresi, 10 sheet, 300 baris/sheet, 30 kolom/sheet) dan dikirim sebagai JSON preview.
  - Berkas lainnya dipaksa unduh (`Content-Disposition: attachment`).
- Lampiran tiket baru disimpan pada disk privat (`storage/app/private/attachments`) dan setiap rute web, API mobile, pratinjau dokumen, maupun HaloAPU AI memeriksa izin akses tiket terlebih dahulu sebelum menyajikan berkas. Untuk lampiran lama yang masih berada di disk `public` (`ticket-attachments/`, `chat_attachments/`, `chat-attachments/`) sebelum menjalankan `php artisan attachments:privatize`, `DocumentContentService` (`findAttachmentDiskAndPath()`, `resolveAttachmentPath()`, `streamInlineOrDownload()`, `downloadAttachment()`) otomatis melakukan *read-only fallback* terotorisasi ke disk `public` (disk `attachments` tetap diprioritaskan), sementara akses URL publik `/storage/` tetap diblokir.

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

### 3.1 Mesin Status Tiket (`TicketStatusService::VALID_TRANSITIONS`)
| Status Saat Ini | Transisi Diizinkan oleh Admin (`TicketStatusService`) | Aksi Khusus Lain |
| :--- | :--- | :--- |
| `open` | `on_proses`, `pending`, `reject` | Pembatalan oleh pembuat → `dibatalkan`; penolakan oleh superadmin → `reject` |
| `on_proses` | `solve`, `pending`, `reject` | `solve` mengatur `is_result_accepted = false` & memicu permintaan penilaian beban kerja |
| `pending` | `on_proses` | Dapat di-enqueue (`enqueuePending`), di-swap (`swapWithActive`), atau dilanjutkan di luar jam kerja (`resumeWork`) |
| `need_revision` | `solve`, `pending`, `reject` | Berasal dari permintaan revisi pemohon atas tiket `solve` |
| `solve` / `selesai` | — | Pemohon dapat `acceptResult`, `requestRevision` (bila fitur revisi aktif & di bawah batas), atau mengisi CSAT |
| `reject` / `dibatalkan` | — | Terminal; komentar/balasan dan pembatalan ulang ditolak |

### 3.2 Aturan Pembatalan vs Penolakan (`cancel` vs `cancelBooking`)
- **Pembuat Tiket (User atau Admin pembuat)**: Mengubah status menjadi `dibatalkan` selama tiket belum berstatus terminal (`selesai`/`solve`/`dibatalkan`/`reject`) dan masa peminjaman belum berakhir. User biasa hanya dapat membatalkan saat status masih `open` (atau `pending` karena jeda jam kerja sebelum ditangani) atau booking belum dimulai.
- **Non-Pembuat (Super Admin)**: Mengubah status menjadi `reject` (hanya saat tiket masih `isOpenForCancellation()`, kecuali aksi `cancelBooking` selama masa peminjaman belum berakhir).
- Perubahan status pada form edit admin atau pembatalan tiket selalu menyinkronkan status pada tabel `room_vehicle_bookings` agar aset langsung bebas di Live Monitor.
- Saat admin mengubah status melalui portal web (`Admin\TicketController::updateStatus`), lampiran tambahan dilarang dikirim lewat endpoint status (`general_attachments: prohibited`) dan diarahkan ke fitur balasan/chat tiket; pada Mobile API (`Api\TicketController::changeStatus`) lampiran masih diterima untuk kompatibilitas klien.

### 3.3 Hak Akses Data Tiket (`Ticket` Model Scopes)
- **User (`scopeOwnedByUser` / `isOwnedByUser`)**: Tiket dengan `user_id` miliknya, atau `created_by_admin_id` dari akun Admin yang memiliki `username`/`email` sama, atau sebagai `penerima_alat_user_id` pada detail peminjaman alat.
- **Admin/Operator/Koordinator (`scopeAccessibleBy` / `isAccessibleBy`)**:
  - `superadmin` / `Super Admin`: akses seluruh tiket.
  - Admin/Koordinator/Operator lain: tiket yang diajukan sendiri (`created_by_admin_id` / `matchedUserIdsForAdmin`), tiket yang ditugaskan kepadanya (`assigned_admin_id`), atau tiket milik unit (`admin_unit`) / sub-unit (`admin_sub_unit`) tempatnya terdaftar.
- **Pengecualian Tautan Download/View Lampiran Admin**: Role `Admin`/`admin` diizinkan mengunduh/melihat lampiran tiket (selaras akses monitoring), sementara Operator/Koordinator dibatasi oleh `isAccessibleBy($admin)`.

---

## 4. Arsitektur Teknis & Pemetaan Kode

### 4.1 Rute Web & API Utama
| Method | URI | Route Name | Controller@Method | Middleware |
| :--- | :--- | :--- | :--- | :--- |
| `GET`/`POST` | `/tiket/buat`, `/tiket` | `tiket.create`, `tiket.store` | `User\TicketWizardController@create`, `@store` | `auth` |
| `GET`/`POST` | `/tiket/buat-banyak` | `tiket.bulk.create`, `tiket.bulk.store` | `User\BulkTicketController@create`, `@store` | `auth` |
| `GET` | `/tiket/riwayat`, `/tiket/riwayat/poll`, `/tiket/{ticket}`, `/tiket/{ticket}/logs/poll` | `tiket.riwayat`, `tiket.riwayat.poll`, `tiket.show`, `tiket.logs.poll` | `User\TicketHistoryController@index`, `@poll`, `@show`, `@pollLogs` | `auth` |
| `POST`/`PATCH` | `/tiket/{ticket}/reply`, `/balas/{log}`, `/accept-result`, `/request-revision`, `/batal` | `tiket.reply`, `.reply.update`, `.accept-result`, `.request-revision`, `.batal` | `User\TicketHistoryController` | `auth` |
| `GET` | `/tiket/download/{attachment}`, `/view/{attachment}`, `/lampiran/{attachment}/preview` | `tiket.download`, `.view`, `.preview` | `User\TicketHistoryController` | `auth` |
| `GET`/`POST` | `/admin/tiket`, `/admin/tiket/poll`, `/admin/tiket/buat`, `/admin/tiket/aktif` | `admin.tiket.index`, `.poll`, `.create`, `.store`, `.aktif` | `Admin\TicketController` | `auth:admin` |
| `GET`/`POST`/`PATCH` | `/admin/tiket/{ticket}/*` (`logs/poll`, `reply`, `balas/{log}`, `assign`, `status`, `enqueue`, `kerjakan-sekarang`, `resume-work`, `priority`, `antrean`, `form`, `cancel-booking`, `batal`) | `admin.tiket.*` | `Admin\TicketController` | `auth:admin` |
| `GET`/`POST` | `/admin/tickets/bulk-create`, `/admin/tickets/bulk-store` | `admin.tickets.bulk.create`, `.store` | `Admin\BulkTicketController@create`, `@store` | `auth:admin,web`, `role:Admin\|superadmin\|Super Admin,admin` |
| `GET`/`POST`/`PATCH` | `/api/tickets`, `/api/tickets/{id}`, `/api/tickets/{id}/reply`, `reply/{logId}`, `assign`, `cancel`, `cancel-booking`, `accept`, `revision`, `status`, `enqueue`, `activate-from-queue`, `resume-work`, `priority`, `form` | — | `Api\TicketController` | `auth:sanctum`, `EnsureUserAccountActive:api` |

### 4.2 Komponen Backend & Frontend
- **Controllers**: `User\{TicketWizardController,TicketHistoryController,BulkTicketController}.php`, `Admin\{TicketController,BulkTicketController}.php`, `Api/TicketController.php`.
- **Requests & Support**: `app/Http/Requests/BulkStoreTicketRequest.php`, `app/Support/UploadValidation.php`.
- **Services**: `AdminTicketCreator`, `TicketStatusService`, `TicketWorkQueue`, `TicketFormEditor`, `DocumentContentService`, `TicketChatBridgeService`.
- **Models & Tabel**: `Ticket` (`tickets`), `TicketLog` (`ticket_logs`), `TicketAttachment` (`ticket_attachments`), `TicketEditHistory` (`ticket_edit_histories`).
- **Events & Notifications**: `ActiveAssignedTicketChanged`, `TicketListUpdated`, `TicketMessagePosted`, `TicketMessageEdited`; `TicketCreatedUserNotification`, `TicketCreatedAdminNotification`, `TicketAssignedOperatorNotification`, `TicketStatusUpdatedNotification`, `TicketStatusUpdatedOperatorNotification`, `TicketCommentPushNotification`, `RevisionRequestedNotification`, `TicketFormEditedNotification`, `TicketWorkHoursNotification`, `TicketWorkloadReviewRequestedNotification`.
- **Frontend Pages & Components**:
  - `resources/js/Pages/User/Tiket/{Wizard,BulkCreate,Riwayat,Detail}.tsx`
  - `resources/js/Pages/Admin/Tiketing/{Index,Create,BulkCreate,Detail}.tsx`
  - `resources/js/Components/{ActiveAssignedTicket,AttachmentViewer,EditTicketFormDialog,FileDropzone,StatusBadge,Stepper,SubmissionDataReaderDialog,TicketAttachmentList,TicketEditHistory,TicketTimeline,TicketWorkHoursNotice,ZoomableImageViewer}.tsx`
  - `resources/js/Components/Tickets/BulkTicketBoard.tsx`
  - `resources/js/hooks/{useTicketRealtime,useTicketListRealtime}.ts`, `resources/js/lib/{localAttachment,ticketReturnNavigation}.ts` (`localAttachment.tsx`)

---

## 5. Konfigurasi, Environment & Pengujian

- **Konfigurasi Sistem (`SystemConfig`)**: `max_revisions` (default `5`), `auto_solve_hours` (default `48`), serta jam kerja operasional (lihat [Modul 04](04-sla-dan-otomatisasi-scheduler.md)).
- **Batas Upload PHP (`.user.ini`, `public/.user.ini`, `public/.htaccess`)**: Diset `upload_max_filesize = 10M`, `post_max_size = 20M`, `max_file_uploads = 20` agar batas aplikasi 3 MB/file tidak ditolak lebih dulu oleh default PHP cPanel (`2M`), plus handler `PostTooLargeException` di `bootstrap/app.php`.
- **Test Terkait**:
  - `tests/Feature/{TicketWorkQueueTest,TicketQueueSwapTest,TicketWorkHoursTest}.php`
  - `tests/Feature/{AdminTicketFilterTest,AdminSelfTicketCancelTest,AdminStatusNoteOptionalTest,TicketCancelVsRejectTest}.php`
  - `tests/Feature/{BulkTicketTest,TicketCommentEditTest,TicketReplyAttachmentOnlyTest,AttachmentUploadLimitTest,ApiTicketIdempotencyTest,ApiServiceAndRequiredFieldsTest,DocumentReaderAndPreviewTest,LegacyAttachmentFallbackTest,UserTicketWizardSubmitTest}.php`
  - `tests/Feature/{TicketAssignedBroadcastPayloadTest,TicketAssignedNotificationTest,TicketListRealtimePollTest,TicketRealtimePollAndChannelTest,TicketSourceTest,MobileSlaPriorityTest}.php`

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
| 2026-12-23 | `Feat` | Tambahkan jejak audit server-side untuk penugasan operator dan konfirmasi pop-up "Langsung jadi Proses?" (Ya/Tidak): `TicketWorkQueue::assign()` mencatat operator sebelumnya (saat penugasan ulang/lepas), keputusan `auto_process_decision` (khusus tiket `open`), serta hasil akhirnya (tetap Baru, masuk antrean karena sibuk, atau di luar jam kerja) pada log `assign_operator`; `TicketStatusService::applyTransition()` menandai log `on_proses` saat dipicu dari konfirmasi (`from_assign_prompt`) tanpa mengotori pesan notifikasi ke pengaju; `TicketChatBox.tsx` menampilkan ringkasan pilihan tersebut pada pill sistem. | `TicketWorkQueue.php`, `TicketStatusService.php`, `Admin/TicketController.php`, `Detail.tsx`, `TicketChatBox.tsx`, `TicketWorkQueueTest.php` |
| 2026-12-23 | `Feat` | Tambahkan pop-up konfirmasi "Langsung jadi Proses?" (Ya/Tidak) pada Detail Tiket Admin saat menugaskan/mengganti operator pada tiket berstatus `open` (Baru) tanpa memilih status baru. Memilih Ya menugaskan operator lalu mengubah status ke `on_proses` (atau masuk antrean bila operator sedang sibuk saat jam kerja), Tidak hanya menugaskan operator, dan menutup dialog membatalkan simpan. | `resources/js/Pages/Admin/Tiketing/Detail.tsx` |
| 2026-12-23 | `Fix` | Perbaiki pengajuan tiket user yang gagal pada kondisi tertentu: angka `0` di field wajib tidak lagi ditolak server, format lampiran (termasuk HEIC) dicek saat dipilih, serta kegagalan memuat form, koneksi putus, dan error server kini menampilkan pesan jelas. Respons form layanan lama yang terlambat tidak lagi menimpa form aktif. | `TicketWizardController.php`, `Wizard.tsx`, `localAttachment.tsx`, `UserTicketWizardSubmitTest.php` |
| 2026-12-18 | `Feat` | Tambahkan live auto-update daftar tiket (`TicketListUpdated` + endpoint poll ringan `/admin/tiket/poll` & `/tiket/riwayat/poll` + `useTicketListRealtime.ts` dengan partial reload Inertia), navigasi tombol Kembali auto-refresh (`ticketReturnNavigation.ts` dengan `fresh: true`), serta modal pembaca Data Pengajuan yang dapat diklik (`SubmissionDataReaderDialog.tsx`) pada Detail Tiket Admin & User. | `TicketListUpdated.php`, `Admin/TicketController.php`, `User/TicketHistoryController.php`, `useTicketListRealtime.ts`, `ticketReturnNavigation.ts`, `SubmissionDataReaderDialog.tsx`, `TicketListRealtimePollTest.php` |
| 2026-12-17 | `Fix` | Tambahkan validasi field wajib dinamis & lampiran wajib bercabang (`isApiFieldVisible()`, `validateRequiredApiFields()`) pada `POST /api/tickets` sehingga pengajuan API/antrean offline tanpa isi form wajib ditolak HTTP `422`. | `Api/TicketController.php`, `ApiServiceAndRequiredFieldsTest.php` |
| 2026-12-16 | `Fix` | Tambah *read-only fallback* terotorisasi di `DocumentContentService` (memeriksa disk privat `attachments` dahulu lalu fallback ke disk `public` khusus prefix `ticket-attachments/` & `chat_attachments/`/`chat-attachments/`) dan terapkan pada seluruh endpoint unduhan/view/pratinjau tiket, Mobile API, HaloAPU AI, serta SPARC agar lampiran lama langsung terbaca kembali sebelum maupun sesudah `attachments:privatize` tanpa membuka URL publik `/storage/`. | `DocumentContentService.php`, `Admin/TicketController.php`, `User/TicketHistoryController.php`, `SparcIntegrationController.php`, `LegacyAttachmentFallbackTest.php` |
| 2026-12-16 | `Fix` | Normalisasi `priority` pada Mobile API (`POST /api/tickets`, `PATCH /api/tickets/{id}/priority`) dan `TicketFormEditor` (memetakan `'normal'`/`'medium'`/`'low'`/`'high'`/`'urgent'` ke `Rendah`/`Sedang`/`Tinggi`/`Urgen`, default `'Sedang'`) agar perhitungan SLA maupun edit form tidak jatuh ke fallback 60 menit atau gagal validasi prioritas. | `Api/TicketController.php`, `TicketFormEditor.php`, `MobileSlaPriorityTest.php` |
| 2026-12-16 | `Feat` | Tambah guard idempotensi opsional `X-Idempotency-Key` berbasis `Cache::lock` & cache 24 jam pada `POST /api/tickets` agar pengiriman ulang antrean offline mobile setelah timeout tidak menghasilkan tiket duplikat. | `Api/TicketController.php`, `ApiTicketIdempotencyTest.php` |
| 2026-12-16 | `Feat` | Perluas format lampiran dokumen (`ppt`, `pptx`, `rtf`, `odt`, `ods`, `odp`, `zip`) beserta validasi MIME konten aman (`UploadValidation::attachmentRules()`) di Web/Mobile API dan perbaiki `file_picker` Android (`FileType.any`) agar seluruh dokumen non-gambar dapat dipilih & diunggah. | `UploadValidation.php`, `Api/TicketController.php`, `attachment_service.dart` |
| 2026-12-15 | `Security` | Lampiran tiket dipindah ke disk privat dengan izin per tiket. | `Api/TicketController`, `attachments:privatize` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul Tiketing & Siklus Hidup Tiket berdasarkan codebase aktual. | `docs/modules/02-tiketing-dan-siklus-hidup.md` |
| 2026-12-11 | `Fix` | Naikkan batas upload PHP cPanel (`.user.ini`), tampilkan pesan error upload yang jelas (`UploadValidation`), dan dukung format `webp`. | `1094f7a` / `UploadValidation.php`, `.user.ini` |
| 2026-12-08 | `Feat` | Dukung `deliverable_url` pada tiket & catatan log penyelesaian untuk integrasi SPARC. | `5aed627` / `TicketStatusService.php` |
| 2026-12-02 | `Feat` | Perbarui `AttachmentViewer` / `ZoomableImageViewer` (zoom, pan, preview dokumen & spreadsheet). | `0dfccae` / `AttachmentViewer.tsx`, `DocumentContentService.php` |
| 2026-11-30 | `Feat` | Tambah komponen drag-and-drop upload lampiran (`FileDropzone`). | `02c00e1` / `FileDropzone.tsx` |
| 2026-11-25 | `Feat` | Tambah filter & penanda penugasan operator serta fitur edit komentar balasan tiket (`updateReply`). | `f0f9183` / `Admin/TicketController.php`, `TicketHistoryController.php` |
| 2026-11-24 | `Feat` | Izinkan petugas melanjutkan tiket yang dijeda jam kerja di luar jam kerja (`resumeWork`) dan aktifkan pengajuan banyak tiket (maks 5) bagi User. | `5fc592d`, `7a4145a`, `40a360d` |
| 2026-11-23 | `Feat` | Tambah tombol masuk antrean 1-klik (`enqueuePending`), swap tiket aktif vs antrean (`activateFromQueue`), auto-resume jam kerja, dan batal tiket pengajuan admin sendiri. | `4e9e45a`, `f7e8a36`, `4a2e455` |
| 2026-11-19 | `Feat` | Implementasi `TicketWorkQueue` (1 slot aktif per operator, posisi antrean, jeda jam kerja, dan FAB `ActiveAssignedTicket`). | `3444265` / `TicketWorkQueue.php` |
| 2026-11-18 | `Feat` | Tambah kolom `source` (`web`/`mobile`) dan preview PDF/spreadsheet inline beserta perbaikan channel realtime tiket. | `d66852d`, `3c5b5e7` |
| 2026-11-17 | `Feat` | Tambah fitur edit formulir tiket oleh admin (`TicketFormEditor`, tabel `ticket_edit_histories`, & notifikasi). | `e8bed68` / `TicketFormEditor.php` |
| 2026-11-13 | `Fix` | Bedakan pembatalan oleh pembuat (`dibatalkan`) vs penolakan oleh admin non-pembuat (`reject`). | `720e667` / `Admin/TicketController.php`, `Api/TicketController.php` |

# Modul 06 — Chat Terintegrasi & Sistem Notifikasi Multi-Kanal

> **Kode Modul:** `MOD-06`  
> **Cakupan Peran:** User (Pengaju), Operator, Koordinator, Admin, Super Admin  
> **Terakhir Diperbarui:** 2026-12-18  
> **Status:** Aktif

---

## 1. Ringkasan & Tujuan

Modul ini menyatukan komunikasi pesan (*live chat*) antara Pengaju dan Tim Layanan dengan sistem notifikasi lintas kanal (*In-App Database*, *WebSocket Reverb*, *Browser Push / WebPush VAPID*, *FCM HTTP v1 / Legacy*, dan *WhatsApp Gateway*). Pesan chat tiket dan balasan lini masa tiket (*ticket timeline*) disinkronkan dua arah melalui jembatan data tunggal agar percakapan di Web User, Web Admin, dan API Mobile selalu konsisten, sekaligus tetap berfungsi dengan fallback polling pada shared hosting tanpa server WebSocket.

---

## 2. Daftar Fitur & Perilaku

### 2.1 Live Chat Multi-Platform & Jembatan Dua Arah dengan Tiket
- **Portal User Web (`/chat`)**: Menampilkan ruang chat **per tiket** yang dimiliki pengaju (mendukung parameter `?ticket=N` atau `?active=N`). Pengaju hanya dapat mengakses room tiket miliknya.
- **Inbox Admin Web (`/admin/chat`)**: Menampilkan daftar percakapan yang dikelompokkan **per pemohon** (*grouped by requester*, baik User maupun Admin pemohon tiket) sehingga satu pemohon dapat berpindah antar room tiketnya di dalam panel yang sama (mendukung filter `?ticket_id=`, `?user_id=`, `?search=`, dan `?unread_only=`). Secara internal penyimpanan juga mendukung ruang `admin_direct`, `user_support`, `public_global`, dan `admin_bot_reminder`.
- **Inbox API Mobile (`/api/conversations*`, `/api/tickets/{ticket}/chat`)**: Menyajikan ruang gabungan untuk klien Flutter (room per tiket dan `user_admin_direct`).
- **Sinkronisasi Dua Arah (`TicketChatBridgeService`)**:
  - Kunci identitas sinkronisasi adalah kolom `messages.ticket_log_id` (`1 TicketLog balasan` = `1 Message`), sehingga balasan dengan teks identik, lampiran saja (`[Lampiran Tiket]`), maupun proses backfill tidak pernah terduplikasi.
  - Saat ada balasan baru di detail tiket (`TicketController` / `TicketHistoryController`), `syncTicketReplyToChat()` otomatis mencerminkannya ke room chat tiket beserta salinan lampiran log.
  - Sebaliknya, saat pesan dikirim di room chat bertipe `ticket`, `syncChatMessageToTicket()` otomatis membuat entri `TicketLog` balasan pada tiket terkait.
  - **Edit Pesan Sinkron**: Mengedit pesan chat (`PUT .../messages/{message}`) atau komentar tiket juga memancarkan event edit dan menyinkronkan isi catatan pada pasangan `TicketLog`/`Message`-nya.
  - **Hapus Pesan Web**: Web User (`DELETE /chat/messages/{message}`) dan Web Admin (`DELETE /admin/chat/messages/{message}`) menyediakan penghapusan pesan lunak (*soft delete*). (Endpoint mobile `Api\ChatController` saat ini tidak menyediakan aksi hapus pesan.)
- **Lampiran Chat & Pratinjau Aman**:
  - Ukuran unggahan maks **3 MB** per lampiran chat dengan format `jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,csv,rtf,odt,ods,odp,zip` melalui `UploadValidation::attachmentRules()`.
  - Tersedia endpoint terpisah untuk mengunduh (`downloadAttachment`), menampilkan inline (`viewAttachment`), dan pratinjau metadata/konten PDF/gambar (`previewAttachment`).
  - Lampiran baru disimpan privat pada disk `attachments` dan setiap unduhan, tampilan inline, maupun pratinjau memeriksa akses ke percakapan. Untuk lampiran chat lama yang masih berada di disk `public` (`chat_attachments/`, `chat-attachments/`, `ticket-attachments/`) sebelum menjalankan `php artisan attachments:privatize`, `DocumentContentService` menyediakan *read-only fallback* terotorisasi setelah verifikasi izin percakapan tanpa membuka akses URL publik `/storage/`.
- **Status Baca, Indikator Mengetik & Presence**:
  - Pencatatan status terbaca per aktor pada `message_reads` (`markAsRead`), status mengetik via event `UserTypingStatus`, serta channel presence `chat.presence` untuk mengetahui operator/pengguna yang sedang daring.
- **Ruang Bot Pengingat (`ChatReminderService`)**:
  - Mengirim pesan sistem otomatis dari Bot Pengingat (`conversation` tipe `admin_bot_reminder`, `sender_type = Admin::class`, `sender_id = 0`) yang menempelkan kartu tiket terkait ke Operator tertugas, seluruh Admin Unit, dan Super Admin (atau admin aktif fallback), lalu mem-broadcast `ChatMessageSent`.

### 2.2 Notifikasi In-App (`NotificationBell` & Halaman Notifikasi)
- **Endpoint Terpadu Web (`/notifications/*` dan `/admin/notifications/*`)**: Keduanya ditangani oleh `Admin\NotificationController` menggunakan `getNotifiableUser()` (`auth('admin') ?? auth('web')`).
- **Aksi Notifikasi Web**:
  - Ambil jumlah belum dibaca (`unreadCount`, di-cache key `unread_notif_{userType}_{userId}` selama 300 detik dan otomatis dihapus oleh listener event `NotificationSent` pada `AppServiceProvider` atau saat dibaca/dihapus).
  - Daftar paginasi dengan filter `status` (`unread`/`read`) dan `type`, tandai satu dibaca (`markAsRead`), tandai selesai (`markAsDone` menambah `done_at`), tandai semua dibaca (`markAllAsRead`), dan hapus item (`destroy`). *(Catatan: fitur snooze notifikasi telah dihapus/digantikan oleh mark-read dan hapus per item).*
- **Komponen UI `NotificationBell.tsx`**:
  - Melakukan polling `unread-count` setiap **15 detik** saat tab peramban aktif (tidak tersembunyi), saat `visibilitychange`, atau saat event window `notifications:updated` dipicu.
  - Memutar suara notifikasi (bisa di-mute lokal melalui tombol suara; kustom suara dikonfigurasi di `/system/notification-sound`) dan memicu Browser Notification API dengan `tag: notif-${latest.id}` agar tidak dobel bila diterima bersamaan lewat Echo.
- **API Notifikasi Mobile (`/api/notifications*`)**:
  - `NotificationApiController` memetakan tipe notifikasi backend ke enum yang dipahami klien Flutter (`ticket`, `reply`, `solved`, `revision`, `rejected`, `csat`, `sla`, `edited`, `app_update`), lengkap dengan metadata rilis ketika bertipe `app_update`.

### 2.3 Pengiriman Push Multi-Kanal (Reverb, WebPush, FCM, WhatsApp)
- **Realtime Laravel Reverb (WebSocket)**:
  - Menggunakan event `ShouldBroadcastNow` agar perubahan chat, edit komentar, tiket aktif, dan notifikasi langsung terkirim saat commit.
  - Pada shared hosting cPanel (`BROADCAST_CONNECTION=null` atau `log`), trait `FilterNotificationChannels` otomatis membuang kanal `broadcast`, sedangkan `TicketChatBridgeService::shouldSkipBroadcast()` melewati dispatch broadcast WebSocket agar tidak memicu error koneksi.
- **Web Push Browser (VAPID)**:
  - Endpoint `/push/subscribe` dan `/push/unsubscribe` menyimpan subscription VAPID pengguna/admin untuk pengiriman `WebPushChannel`.
- **Firebase Cloud Messaging (`FcmService` & `FcmChannel`)**:
  - Mendukung prioritas kredensial berjenjang:
    1. `http_v1_panel`: file Service Account JSON yang diunggah di Konfigurasi Sistem (`SystemConfig` key `fcm_service_account_path`).
    2. `http_v1_env`: path file pada env `FIREBASE_CREDENTIALS`.
    3. `legacy_key`: fallback ke `FCM_SERVER_KEY`.
  - Mode HTTP v1 menandatangani JWT RS256 menggunakan OpenSSL dan menukar `access_token` OAuth2 ke Google (disimpan di cache `fcm_v1_access_token:{sha1}` selama 3000 detik), mengirim ke endpoint `https://fcm.googleapis.com/v1/projects/{project_id}/messages:send` dengan `channel_id: high_importance_channel`, `priority: HIGH`, dan `tag: notification_id`.
- **WhatsApp Gateway (`WhatsAppChannel`)**:
  - Mengikuti toggle `SystemConfig` `wa_notification_enabled`.
  - Menormalisasi nomor tujuan (hapus non-digit, ubah awalan `0` menjadi `62`).
  - Mendukung **Mode Watzap.id** (jika `wa_number_key` terisi; endpoint default `https://api.watzap.id/v1/send_message`) dan **Mode Custom Gateway** (jika `wa_number_key` kosong; memakai header `x-api-key` + `Authorization: Bearer` dengan payload `{to, message}`).

---

## 3. Alur Bisnis, Aturan Validasi & Hak Akses

- **Otorisasi Ruang Percakapan (`ConversationPolicy` & `routes/channels.php`)**:
  - Room bertipe `ticket`: hanya dapat dilihat/dikirimi pesan oleh pemilik tiket (`$ticket->isOwnedByUser($user)`) atau admin yang berwenang atas tiket tersebut (`$ticket->isAccessibleBy($admin)`). Channel private `chat.conversation.{conversationId}` dan `ticket.{ticketId}` mendukung guard `['web', 'admin', 'sanctum']` serta fallback sesi dual-guard browser (`auth('admin')` + `auth('web')`).
  - Room `public_global`: terbuka untuk semua pengguna terautentikasi.
  - Room `user_support` & `user_admin_direct`: user hanya boleh mengakses miliknya (`conversation->user_id === user->id`); admin dapat melihat `user_support` maupun `user_admin_direct` miliknya (`admin_one_id === admin->id`).
  - Room `admin_direct`: hanya antara `admin_one_id` dan `admin_two_id`.
- **Aturan Edit Pesan (`TicketChatBridgeService::editChatMessage()`)**:
  - Pesan pada room tiket berstatus tertutup (`CLOSED_TICKET_STATUSES`: `solve`, `selesai`, `reject`, `dibatalkan`) tidak dapat diedit lagi.
  - Pesan direct message tidak dapat diedit setelah dibaca oleh penerima.
- **Filter Preferensi Penerima (`FilterNotificationChannels`)**:
  - Menghormati flag `notify_inapp` (menghapus kanal `database` jika `false`/`0`) dan `notify_browser` (menghapus `WebPushChannel::class` jika `false`/`0`).
- **Invalidasi Cache Otomatis**:
  - Listener `NotificationSent` di `AppServiceProvider` menghapus cache `unread_notif_*`.
  - Model `Message` (`created`, `deleted`) dan `MessageRead` (`created`) menghapus cache `unread_chat_user_{id}` / `unread_chat_admin_{id}`.

---

## 4. Arsitektur Teknis & Pemetaan Kode

### Controller & Endpoint Utama
- **Chat Web User**: `app/Http/Controllers/ChatController.php` (`GET /chat`, `GET /chat/tickets`, `GET /chat/tickets/{ticket}/messages`, `GET /chat/conversations/{conversation}`, `POST /chat/conversations/{conversation}/messages`, `PUT /chat/messages/{message}`, `DELETE /chat/messages/{message}`, `POST /chat/conversations/{conversation}/read`, `POST /chat/conversations/{conversation}/typing`, `GET /chat/{download,view}/{attachment}`, `GET /chat/attachments/{attachment}/preview`).
- **Chat Web Admin**: `app/Http/Controllers/Admin/ChatController.php` (prefix `/admin/chat/*`, metode paralel + `ticketsList()`).
- **Chat & Broadcast API Mobile**: `app/Http/Controllers/Api/ChatController.php` (`GET /api/conversations`, `GET /api/conversations/{conversation}`, `POST /api/conversations/{conversation}/messages`, `PUT /api/chat/messages/{message}`, `POST /api/conversations/{conversation}/read`, `GET /api/tickets/{ticket}/chat`, `GET /api/chat/attachments/{attachment}`) dan Laravel `Illuminate\Broadcasting\BroadcastController` (`POST /api/broadcasting/auth`).
- **Notifikasi & Push**:
  - `app/Http/Controllers/Admin/NotificationController.php` (`/notifications/*` dan `/admin/notifications/*`).
  - `app/Http/Controllers/Api/NotificationApiController.php` (`/api/notifications*`).
  - `app/Http/Controllers/WebPushController.php` (`/push/subscribe`, `/push/unsubscribe`).

### Services, Channels, Policy & Command
- `app/Services/ChatInboxService.php` — pengelola room, backfill log tiket, pengelompokan inbox admin per pemohon, dan hitung pesan belum dibaca.
- `app/Services/TicketChatBridgeService.php` — sinkronisasi dua arah `TicketLog` ↔ `Message`, edit komentar/pesan, payload polling tiket, dan dispatch event pasca-commit (`afterCommit`).
- `app/Services/ChatReminderService.php` — pengirim pesan otomatis `admin_bot_reminder`.
- `app/Services/FcmService.php` — implementasi FCM HTTP v1 (OAuth2 RS256 JWT) & legacy key fallback + status diagnostik.
- `app/Channels/FcmChannel.php`, `app/Channels/WhatsAppChannel.php`, `app/Traits/FilterNotificationChannels.php`.
- `app/Policies/ConversationPolicy.php`.
- `app/Console/Commands/TestWhatsAppCommand.php` — `php artisan wa:test {phone=6283146564122}`.

### Model Database
- `app/Models/Conversation.php` (kolom: `type`, `user_id`, `ticket_id`, `admin_one_id`, `admin_two_id`, `last_message_at`).
- `app/Models/Message.php` (memakai `SoftDeletes`; kolom: `conversation_id`, `sender_type`, `sender_id`, `ticket_id`, `ticket_log_id`, `reply_to_message_id`, `body`, `is_edited`, `edited_at`).
- `app/Models/ChatAttachment.php` (`message_id`, `file_name`, `file_path`, `file_type`, `file_size`).
- `app/Models/MessageRead.php` (`message_id`, `user_type`, `user_id`, `read_at`).

### Broadcast Events, Channels & Daftar Kelas Notification
- **Broadcast Events (`app/Events/*.php`)**:
  - Chat & Timeline: `ChatMessageSent`, `ChatMessageEdited`, `ChatMessageDeleted`, `ChatMessageRead`, `UserTypingStatus`, `MessageSent`, `TicketMessagePosted`, `TicketMessageEdited`.
  - Daftar Tiket & Sidebar Operator: `TicketListUpdated`, `ActiveAssignedTicketChanged`.
- **Kanal Reverb (`routes/channels.php`)**: `App.Models.User.{id}`, `App.Models.Admin.{id}`, `admin.tickets`, `chat.public_global`, `chat.conversation.{conversationId}`, `ticket.{ticketId}`, `chat.presence`.
- **Kelas Notifikasi (`app/Notifications/*.php`)**:
  - Siklus Tiket: `TicketCreatedUserNotification`, `TicketCreatedAdminNotification`, `TicketAssignedOperatorNotification`, `TicketStatusUpdatedNotification`, `TicketStatusUpdatedOperatorNotification`, `RevisionRequestedNotification`, `TicketFormEditedNotification`, `TicketCommentPushNotification`, `TicketWorkHoursNotification`, `TicketWorkloadReviewRequestedNotification`.
  - Booking & Peminjaman Alat: `BookingReminderNotification`, `BookingUserConfirmationNotification`, `EquipmentReturnReportedNotification`.
  - SLA, CSAT, Chat, AI, Rilis & Akun: `SlaHalfWarningNotification`, `SlaEscalationNotification`, `OpenTicketReminderNotification`, `PendingTicketReminderNotification`, `CsatReminderNotification`, `TicketRatedAdminNotification`, `DirectChatMessageNotification`, `AiOperationalBriefingNotification`, `AppUpdateAvailableNotification`, `SparcPublishLinkReminderNotification`, `BrowserNotification`, `CustomResetPasswordNotification`, `TestPushNotification`.

### Frontend Utama
- `resources/js/Pages/Chat/Index.tsx` & `resources/js/Pages/Admin/Chat/Index.tsx`.
- `resources/js/Components/NotificationBell.tsx`.
- `resources/js/lib/realtime.ts` (fungsi `subscribe()` dengan reference counting channel Echo agar consumer independen tidak saling memutus langganan).

---

## 5. Konfigurasi, Environment & Pengujian

- **Environment Variables**: `BROADCAST_CONNECTION` (`reverb` atau `null`/`log` pada shared hosting), `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, `FCM_SERVER_KEY`, `FIREBASE_PROJECT_ID`, `FIREBASE_CREDENTIALS`.
- **SystemConfig Terkait**: `wa_notification_enabled`, `wa_gateway_url`, `wa_api_key`, `wa_number_key`, `fcm_enabled`, `fcm_service_account_path`, `fcm_project_id`, `fcm_client_email`, `fcm_uploaded_at`, `notification_sound_path`.
- **Test Terkait**:
  - `tests/Feature/ChatTest.php`
  - `tests/Feature/ApiChatSyncTest.php`
  - `tests/Feature/TicketChatBridgeTest.php`
  - `tests/Feature/TicketRoomMergeTest.php`
  - `tests/Feature/TicketCommentEditTest.php`
  - `tests/Feature/TicketRealtimePollAndChannelTest.php`
  - `tests/Feature/NotificationActionsTest.php`
  - `tests/Feature/BrowserNotificationTest.php`
  - `tests/Feature/MobileBackgroundNotificationTest.php`
  - `tests/Unit/UnreadChatCountTest.php`
  - `tests/Feature/LegacyAttachmentFallbackTest.php`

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
| 2026-12-18 | `Feat` | Tambahkan broadcast event ringan `TicketListUpdated` (`ShouldBroadcastNow`) dan kanal privat `admin.tickets` (mendukung fallback cPanel via `shouldSkipBroadcast()`) untuk pembaruan daftar tiket otomatis secara real-time di Admin & User. | `TicketListUpdated.php`, `Ticket.php`, `RoomVehicleBooking.php`, `routes/channels.php`, `TicketListRealtimePollTest.php` |
| 2026-12-16 | `Fix` | Terapkan *read-only fallback* terotorisasi lewat `DocumentContentService::downloadAttachment()` pada endpoint unduhan lampiran chat Web User, Web Admin, dan Mobile API (`GET /api/chat/attachments/{attachment}`, `/api/attachments/serve`) agar berkas chat legacy di disk `public` tetap terbaca sebelum `attachments:privatize` dijalankan. | `ChatController.php`, `Admin/ChatController.php`, `Api/ChatController.php`, `DocumentContentService.php`, `LegacyAttachmentFallbackTest.php` |
| 2026-12-16 | `Feat` | Samakan aturan upload lampiran chat dengan `UploadValidation::attachmentRules()` (`ppt`, `pptx`, `rtf`, `odt`, `ods`, `odp`, `zip`, dll.) untuk Web & Mobile API serta pastikan `mimeType` lampiran chat tersaji akurat di detail tiket API. | `Api/ChatController.php`, `ChatController.php`, `UploadValidation.php` |
| 2026-12-15 | `Security` | Pratinjau dan unduhan lampiran chat hanya melalui rute yang memeriksa akses percakapan. | `ChatController`, `ChatWindow.tsx` |
| 2026-12-13 | `Docs` | Dokumentasi awal modul Chat Terintegrasi & Sistem Notifikasi Multi-Kanal berdasarkan codebase aktual. | `docs/modules/06-chat-dan-notifikasi.md` |
| 2026-11-23 | `Fix` | Perbaiki URL detail tiket dari notifikasi dan pastikan notifikasi tersimpan ke browser meskipun mode realtime nonaktif. | `cb35401` / `NotificationController.php` |
| 2026-11-23 | `Refactor` | Hapus alur snooze notifikasi dan gantikan dengan aksi tandai dibaca (*mark-read*) serta hapus per item. | `9dafb32` / `NotificationController.php`, `NotificationBell.tsx` |
| 2026-11-22 | `Feat` | Tambah dukungan FCM HTTP v1 lewat Service Account JSON di panel admin dan lengkapi notifikasi push chat/tiket. | `6593de3` / `FcmService.php`, `FcmChannel.php` |
| 2026-11-19 | `Feat` | Tambah pratinjau PDF lampiran chat secara inline dan perbaiki konsistensi identitas room chat. | `399da6c` / `ChatController.php`, `ChatInboxService.php` |
| 2026-11-18 | `Fix` | Aktifkan Laravel Echo realtime di web chat dan dukung akses lintas perangkat secara langsung. | `1b9cd56` / `realtime.ts`, `Chat/Index.tsx` |
| 2026-10-15 | `Feat` | Terapkan sinkronisasi dua arah antara balasan tiket dan chat inbox Web/Mobile melalui `ticket_log_id`. | `03feb40` / `TicketChatBridgeService.php` |

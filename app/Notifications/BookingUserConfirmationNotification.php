<?php

namespace App\Notifications;

use App\Channels\FcmChannel;
use App\Channels\WhatsAppChannel;
use App\Models\RoomVehicleBooking;
use App\Models\Ticket;
use App\Services\BookingService;
use App\Traits\FilterNotificationChannels;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class BookingUserConfirmationNotification extends Notification implements ShouldBroadcast
{
    use Queueable, FilterNotificationChannels;

    public Ticket $ticket;

    public RoomVehicleBooking $booking;

    public string $confirmationType;

    public string $actorName;

    public ?string $catatan;

    public function __construct(
        Ticket $ticket,
        RoomVehicleBooking $booking,
        string $confirmationType,
        string $actorName,
        ?string $catatan = null
    ) {
        $this->ticket = $ticket;
        $this->booking = $booking;
        $this->confirmationType = $confirmationType;
        $this->actorName = $actorName;
        $this->catatan = $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', 'broadcast', WebPushChannel::class];

        if (! empty($notifiable->fcm_token)) {
            $channels[] = FcmChannel::class;
        }

        if (! empty($notifiable->no_wa)) {
            $channels[] = WhatsAppChannel::class;
        }

        return $this->filterChannels($channels, $notifiable);
    }

    private function assetCategoryLabel(): string
    {
        $raw = strtolower((string) $this->booking->tipe);

        return str_contains($raw, 'kendaraan') || str_contains($raw, 'mobil')
            ? 'Kendaraan'
            : 'Ruangan';
    }

    private function formattedSchedule(): string
    {
        $start = Carbon::parse($this->booking->tanggal_mulai);
        $end = Carbon::parse($this->booking->tanggal_selesai);

        return $start->isSameDay($end)
            ? $start->format('d M Y, H:i').' - '.$end->format('H:i')
            : $start->format('d M Y, H:i').' - '.$end->format('d M Y, H:i');
    }

    private function buildTitle(): string
    {
        $jenis = $this->assetCategoryLabel();
        $code = $this->ticket->formatted_id ?? (string) $this->ticket->id;

        if ($this->confirmationType === BookingService::USER_CONFIRM_CANCEL) {
            return "Info Pembatalan {$jenis} (#TKT-{$code})";
        }

        return "Konfirmasi Pemakaian {$jenis} (#TKT-{$code})";
    }

    private function buildMessage(): string
    {
        $jenis = $this->assetCategoryLabel();
        $aset = $this->booking->nama_aset;
        $jadwal = $this->formattedSchedule();
        $noteText = $this->catatan !== null
            ? ' Catatan: "'.Str::limit($this->catatan, 120).'".'
            : '';

        if ($this->confirmationType === BookingService::USER_CONFIRM_CANCEL) {
            return "{$this->actorName} menginformasikan pembatalan pemakaian {$jenis} {$aset} (jadwal {$jadwal}).{$noteText} Silakan tinjau untuk pembebasan jadwal.";
        }

        return "{$this->actorName} mengonfirmasi pemakaian {$jenis} {$aset} (jadwal {$jadwal}).{$noteText}";
    }

    private function buildUrl(): string
    {
        return url('/admin/tiket/'.$this->ticket->id);
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $url = $this->buildUrl();

        return [
            'type' => 'booking_user_confirmation',
            'confirmation_type' => $this->confirmationType,
            'ticket_id' => $this->ticket->id,
            'booking_id' => $this->booking->id,
            'title' => $this->buildTitle(),
            'message' => $this->buildMessage(),
            'url' => $url,
            'aksi_url' => $url,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        $url = $this->buildUrl();

        return new BroadcastMessage([
            'type' => 'booking_user_confirmation',
            'confirmation_type' => $this->confirmationType,
            'ticket_id' => $this->ticket->id,
            'booking_id' => $this->booking->id,
            'title' => $this->buildTitle(),
            'message' => $this->buildMessage(),
            'url' => $url,
            'aksi_url' => $url,
        ]);
    }

    public function toWebPush(object $notifiable, mixed $notification): WebPushMessage
    {
        $url = $this->buildUrl();

        return (new WebPushMessage)
            ->title($this->buildTitle())
            ->icon('/images/logo.png')
            ->body($this->buildMessage())
            ->action('Lihat Tiket', $url)
            ->data(['url' => $url]);
    }

    /**
     * @return array<string, string>
     */
    public function toFcm(object $notifiable): array
    {
        $url = $this->buildUrl();

        return [
            'type' => 'booking_user_confirmation',
            'confirmation_type' => $this->confirmationType,
            'ticket_id' => (string) $this->ticket->id,
            'title' => $this->buildTitle(),
            'body' => $this->buildMessage(),
            'url' => $url,
            'aksi_url' => $url,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toWhatsApp(object $notifiable): array
    {
        $namaAdmin = $notifiable->name ?? ($notifiable->username ?? 'Admin');
        $jenis = $this->assetCategoryLabel();
        $jadwal = $this->formattedSchedule();
        $url = $this->buildUrl();
        $code = $this->ticket->formatted_id ?? (string) $this->ticket->id;

        if ($this->confirmationType === BookingService::USER_CONFIRM_CANCEL) {
            $header = "⚠️ *INFO PEMBATALAN PEMAKAIAN {$jenis}*";
            $actionLine = "Silakan tinjau tiket di sistem apabila jadwal perlu dibebaskan di Live Monitor.";
        } else {
            $header = "✅ *KONFIRMASI PEMAKAIAN {$jenis}*";
            $actionLine = "Peminjaman telah dikonfirmasi jadi digunakan oleh pemohon.";
        }

        $message = "Halo *{$namaAdmin}* 👋\n\n";
        $message .= "{$header}\n\n";
        $message .= "🎫 *Tiket:* #TKT-{$code}\n";
        $message .= "👤 *Pemohon:* {$this->actorName}\n";
        $message .= "📌 *Aset:* {$this->booking->nama_aset} ({$this->booking->tipe})\n";
        $message .= "🕒 *Jadwal:* {$jadwal}\n";

        if ($this->catatan !== null) {
            $labelCatatan = $this->confirmationType === BookingService::USER_CONFIRM_CANCEL ? 'Alasan' : 'Catatan';
            $message .= "📝 *{$labelCatatan}:* _{$this->catatan}_\n";
        }

        $message .= "\n{$actionLine}\n{$url}";

        return [
            'receiver' => $notifiable->no_wa,
            'message' => $message,
        ];
    }
}

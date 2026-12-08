<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Traits\FilterNotificationChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app/database reminder sent from SPARC to Humas admins when a content ticket
 * still needs its final publication deliverable URL recorded.
 */
class SparcPublishLinkReminderNotification extends Notification
{
    use FilterNotificationChannels;
    use Queueable;

    public function __construct(
        public Ticket $ticket,
        public ?string $customMessage = null,
        public ?string $contentId = null,
        public ?string $contentTitle = null,
        public ?string $sparcUrl = null,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return $this->filterChannels(['database'], $notifiable);
    }

    /**
     * Get the database representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $ticketCode = $this->ticket->formatted_id;
        $displayTitle = $this->contentTitle ?: ($this->ticket->judul ?: "Tiket #{$ticketCode}");
        $title = 'Pengingat Link Publikasi SPARC';
        $message = $this->customMessage
            ?: "Mohon lengkapi link publikasi untuk konten \"{$displayTitle}\" (Tiket #{$ticketCode}).";
        $actionUrl = $this->sparcUrl ?: url("/admin/tiket/{$this->ticket->id}");

        return [
            'type' => 'sparc_publish_link_reminder',
            'ticket_id' => $this->ticket->id,
            'formatted_ticket_id' => $ticketCode,
            'content_id' => $this->contentId,
            'content_title' => $this->contentTitle,
            'sparc_url' => $this->sparcUrl,
            'title' => $title,
            'message' => $message,
            'judul' => $title,
            'pesan' => $message,
            'icon' => 'link',
            'url' => $actionUrl,
            'aksi_url' => "/admin/tiket/{$this->ticket->id}",
        ];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}

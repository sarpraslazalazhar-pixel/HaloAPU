<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Lightweight signal notifying ticket list viewers that a ticket was created
 * or updated, without exposing ticket data over the socket payload.
 */
class TicketListUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $reason;

    /**
     * @param  array<int, int>  $userIds
     */
    public function __construct(string $reason = 'updated', private readonly array $userIds = [])
    {
        $this->reason = $reason;
    }

    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('admin.tickets')];

        foreach ($this->userIds as $userId) {
            if ($userId > 0) {
                $channels[] = new PrivateChannel('App.Models.User.'.$userId);
            }
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'TicketListUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'reason' => $this->reason,
        ];
    }
}

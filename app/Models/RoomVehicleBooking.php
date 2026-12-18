<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomVehicleBooking extends Model
{
    protected $fillable = [
        'ticket_id',
        'tipe',
        'nama_aset',
        'tanggal_mulai',
        'tanggal_selesai',
        'status',
        'user_confirmation_status',
        'user_confirmation_note',
        'user_confirmed_at',
        'user_confirmed_by_name',
    ];

    protected $casts = [
        'tanggal_mulai' => 'datetime',
        'tanggal_selesai' => 'datetime',
        'user_confirmed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updated(function (self $booking): void {
            if ($booking->wasChanged(['status', 'tanggal_mulai', 'tanggal_selesai', 'nama_aset', 'user_confirmation_status'])) {
                $booking->ticket?->broadcastListUpdated('updated');
            }
        });
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}

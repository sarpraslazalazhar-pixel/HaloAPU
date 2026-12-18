<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebUpdateRead extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'web_update_id',
        'reader_type',
        'reader_id',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'web_update_id' => 'integer',
            'reader_id' => 'integer',
            'read_at' => 'datetime',
        ];
    }

    public function webUpdate(): BelongsTo
    {
        return $this->belongsTo(WebUpdate::class, 'web_update_id');
    }
}

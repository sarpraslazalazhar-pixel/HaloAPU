<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalAuthorAlias extends Model
{
    protected $fillable = [
        'source',
        'author_name',
        'normalized_author_name',
        'admin_id',
    ];

    protected function casts(): array
    {
        return [
            'admin_id' => 'integer',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}

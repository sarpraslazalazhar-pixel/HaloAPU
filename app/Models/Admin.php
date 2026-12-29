<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

use NotificationChannels\WebPush\HasPushSubscriptions;
use Laravel\Sanctum\HasApiTokens;

class Admin extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, HasPushSubscriptions;

    protected $guard_name = 'admin';

    protected $fillable = [
        'username',
        'email',
        'password',
        'name',
        'no_wa',
        'avatar_path',
        'avatar',
        'device_id',
        'device_name',
        'notify_browser',
        'notify_inapp',
        'notify_sound',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'session_version',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'session_version' => 'integer',
            'notify_browser' => 'boolean',
            'notify_inapp' => 'boolean',
            'notify_sound' => 'boolean',
        ];
    }
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\CustomResetPasswordNotification($token));
    }


    protected static function booted()
    {
        static::saved(fn ($admin) => \Illuminate\Support\Facades\Cache::forget("admin_perms_{$admin->id}"));
        static::deleted(fn ($admin) => \Illuminate\Support\Facades\Cache::forget("admin_perms_{$admin->id}"));
    }

    public function getNameAttribute(): string
    {
        return !empty($this->attributes['name']) ? $this->attributes['name'] : $this->username;
    }

    public function isCoordinator(): bool
    {
        return $this->hasRole(['Koordinator', 'koordinator', 'Pengatur Tim', 'pengatur tim'])
            || $this->checkPermissionTo('akses-assign-operator');
    }

    /**
     * Mengecek hak akses scan & checklist kebersihan OB secara eksplisit
     * (tidak ikut ter-bypass oleh Gate::before milik Super Admin).
     */
    public function canChecklistCleaning(): bool
    {
        if ($this->hasRole('ob')) {
            return true;
        }

        if ($this->hasDirectPermission('akses-checklist-kebersihan')) {
            return true;
        }

        return $this->getPermissionsViaRoles()->contains('name', 'akses-checklist-kebersihan');
    }

    /**
     * Mengecek hak akses manajemen & monitoring kebersihan OB.
     */
    public function canManageCleaning(): bool
    {
        if ($this->hasRole(['ob_report', 'superadmin', 'Super Admin', 'super_admin'])) {
            return true;
        }

        if ($this->hasDirectPermission('akses-kelola-kebersihan')) {
            return true;
        }

        return $this->getPermissionsViaRoles()->contains('name', 'akses-kelola-kebersihan');
    }

    /** Scope seluruh admin yang diizinkan melakukan scan & checklist kebersihan OB. */
    public function scopeCleaningWorkers($query)
    {
        return $query->where(function ($q) {
            $q->whereHas('roles', fn ($r) => $r
                ->where('guard_name', 'admin')
                ->where(fn ($rr) => $rr
                    ->where('name', 'ob')
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', 'akses-checklist-kebersihan'))
                )
            )->orWhereHas('permissions', fn ($p) => $p
                ->where('guard_name', 'admin')
                ->where('name', 'akses-checklist-kebersihan')
            );
        });
    }

    public function units()
    {
        return $this->belongsToMany(Unit::class, 'admin_unit', 'admin_id', 'unit_id');
    }

    public function subUnits()
    {
        return $this->belongsToMany(SubUnit::class, 'admin_sub_unit', 'admin_id', 'sub_unit_id');
    }

    public function messages()
    {
        return $this->morphMany(Message::class, 'sender');
    }

    public function devices()
    {
        return $this->morphMany(AccountDevice::class, 'authenticatable');
    }
}


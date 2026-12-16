<?php

namespace App\Services;

use App\Models\AccountDevice;
use App\Models\Admin;
use App\Models\User;
use App\Models\SystemConfig;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class AccountDeviceService
{
    public static function lockApplies(User|Admin $account): bool
    {
        if (! SystemConfig::getValue('device_lock_enabled', true)) {
            return false;
        }

        return in_array(SystemConfig::getValue('device_lock_target', 'all'), [
            'all',
            $account instanceof Admin ? 'admin' : 'user',
        ], true);
    }

    public static function reset(User|Admin $account): void
    {
        DB::transaction(function () use ($account) {
            $locked = $account->newQuery()->lockForUpdate()->findOrFail($account->getKey());
            $locked->forceFill(['device_id' => null, 'device_name' => null, 'fcm_token' => null])->save();
            $locked->devices()->delete();
            $locked->tokens()->where('name', 'mobile-app-token')->delete();
            $account->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public static function resetAll(): void
    {
        DB::transaction(function () {
            foreach ([User::class, Admin::class] as $model) {
                $model::query()->whereNotNull('device_id')->orWhereNotNull('fcm_token')->update([
                    'device_id' => null,
                    'device_name' => null,
                    'fcm_token' => null,
                ]);
            }
            AccountDevice::query()->delete();
            PersonalAccessToken::query()->where('name', 'mobile-app-token')->delete();
        });
    }
}

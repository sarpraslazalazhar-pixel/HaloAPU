<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AccountPasswordService
{
    public static function brokerFor(User|Admin $account): string
    {
        return $account instanceof Admin ? 'admins' : 'users';
    }

    public static function change(
        User|Admin $account,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] ?string $currentPassword = null,
    ): void {
        DB::transaction(function () use ($account, $password, $currentPassword) {
            $locked = $account->newQuery()->lockForUpdate()->findOrFail($account->getKey());

            if ($currentPassword !== null && ! Hash::check($currentPassword, $locked->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password lama tidak sesuai']);
            }

            $locked->forceFill([
                'password' => Hash::make($password),
                'remember_token' => null,
                'fcm_token' => null,
                'session_version' => (int) $locked->session_version + 1,
            ])->save();
            $locked->tokens()->delete();
            Password::broker(self::brokerFor($locked))->deleteToken($locked);
            $account->setRawAttributes($locked->getAttributes(), true);
        });
    }
}

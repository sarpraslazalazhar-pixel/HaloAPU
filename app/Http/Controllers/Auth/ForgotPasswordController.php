<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\User;
use App\Services\AccountPasswordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ForgotPasswordController extends Controller
{
    public function showForm()
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $email = $request->only('email');
        $hasUser = User::where('email', $request->email)->exists();
        $hasAdmin = Admin::where('email', $request->email)->exists();

        if (!$hasUser && !$hasAdmin) {
            return back()->withErrors(['email' => __('passwords.user')]);
        }

        $sent = false;
        $lastStatus = null;

        if ($hasUser) {
            $status = Password::broker('users')->sendResetLink($email);
            if ($status === Password::RESET_LINK_SENT) {
                $sent = true;
            }
            $lastStatus = $status;
        }

        if ($hasAdmin) {
            $status = Password::broker('admins')->sendResetLink($email);
            if ($status === Password::RESET_LINK_SENT) {
                $sent = true;
            }
            $lastStatus = $status;
        }

        return $sent
            ? back()->with('status', 'Link reset password telah dikirim ke email kamu.')
            : back()->withErrors(['email' => __($lastStatus)]);
    }

    public function showResetForm(Request $request, $token)
    {
        if (! in_array($request->query('broker'), ['users', 'admins'], true)) {
            return redirect()->route('password.request')->withErrors([
                'email' => 'Tautan reset tidak berlaku. Silakan minta tautan baru.',
            ]);
        }

        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->email,
            'broker' => $request->query('broker'),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'broker' => ['required', Rule::in(['users', 'admins'])],
            'password' => 'required|string|min:8|confirmed',
        ]);

        $broker = $validated['broker'];
        $model = $broker === 'admins' ? Admin::class : User::class;
        $credentials = $request->only('email', 'password', 'password_confirmation', 'token');
        $status = DB::transaction(function () use ($model, $broker, $credentials) {
            if (! $model::query()->where('email', $credentials['email'])->lockForUpdate()->first()) {
                return Password::INVALID_USER;
            }

            return Password::broker($broker)->reset(
                $credentials,
                fn (User|Admin $account, string $password) => AccountPasswordService::change($account, $password),
            );
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', 'Password berhasil direset. Silakan masuk dengan password baru.')
            : back()->withErrors(['email' => __($status)]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AccountDeviceService;
use App\Services\AccountPasswordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AdminManagementController extends Controller
{
    public function index(Request $request)
    {
        $query = Admin::with(['roles', 'permissions', 'subUnits', 'units'])->withCount('devices');

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }

        if ($role = $request->get('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        $admins = $query->latest()->latest('id')->paginate(15)->withQueryString();
        $roles = \Spatie\Permission\Models\Role::where('guard_name', 'admin')->select('id', 'name')->get();
        $subUnits = \App\Models\SubUnit::with('unit:id,nama_unit')->select('id', 'unit_id', 'nama_layanan')->get();
        $units = \App\Models\Unit::aktif()->select('id', 'nama_unit')->orderBy('nama_unit')->get();

        return Inertia::render('Admin/ManajemenOperator/Index', [
            'admins' => $admins,
            'roles' => $roles,
            'subUnits' => $subUnits,
            'units' => $units,
            'filters' => $request->only(['search', 'role']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required|string|max:50|unique:admins,username',
            'email' => 'required|email|max:100|unique:admins,email',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|string|exists:roles,name',
            'name' => 'required|string|max:100',
            'no_wa' => 'nullable|string|max:20',
            'sub_units' => 'nullable|array',
            'sub_units.*' => 'exists:sub_units,id',
            'units' => 'nullable|array',
            'units.*' => 'exists:units,id',
            'can_cleaning_checklist' => 'nullable|boolean',
        ]);

        $currentAdmin = auth('admin')->user();
        if (in_array(strtolower($validated['role']), ['superadmin', 'super admin']) && !$currentAdmin->hasRole(['superadmin', 'Super Admin'])) {
            abort(403, 'Hanya Super Admin yang dapat menugaskan peran Super Admin.');
        }

        $admin = Admin::create([
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'name' => $validated['name'],
            'no_wa' => $validated['no_wa'] ?? null,
        ]);

        $admin->assignRole($validated['role']);
        
        if (isset($validated['sub_units'])) {
            $admin->subUnits()->sync($validated['sub_units']);
        }

        if (isset($validated['units'])) {
            $admin->units()->sync($validated['units']);
        }

        if (! empty($validated['can_cleaning_checklist'])) {
            $perm = \Spatie\Permission\Models\Permission::firstOrCreate([
                'name' => 'akses-checklist-kebersihan',
                'guard_name' => 'admin',
            ]);
            $admin->givePermissionTo($perm);
        }

        \Illuminate\Support\Facades\Cache::forget("admin_perms_{$admin->id}");

        return back()->with('success', "Operator {$admin->username} berhasil ditambahkan.");
    }

    public function update(Request $request, Admin $manajemen_operator)
    {
        $admin = $manajemen_operator;

        $validated = $request->validate([
            'username' => ['required', 'string', 'max:50', Rule::unique('admins')->ignore($admin->id)],
            'email' => ['required', 'email', 'max:100', Rule::unique('admins')->ignore($admin->id)],
            'password' => 'nullable|string|min:8|confirmed',
            'role' => 'required|string|exists:roles,name',
            'name' => 'required|string|max:100',
            'no_wa' => 'nullable|string|max:20',
            'sub_units' => 'nullable|array',
            'sub_units.*' => 'exists:sub_units,id',
            'units' => 'nullable|array',
            'units.*' => 'exists:units,id',
            'can_cleaning_checklist' => 'nullable|boolean',
        ]);

        $currentAdmin = auth('admin')->user();
        $isTargetSuper = $admin->hasRole(['superadmin', 'Super Admin']);
        $isAssigningSuper = in_array(strtolower($validated['role']), ['superadmin', 'super admin']);
        if (($isTargetSuper || $isAssigningSuper) && !$currentAdmin->hasRole(['superadmin', 'Super Admin'])) {
            abort(403, 'Hanya Super Admin yang dapat mengelola akun Super Admin.');
        }

        $admin->update([
            'username' => $validated['username'],
            'email' => $validated['email'],
            'name' => $validated['name'],
            'no_wa' => $validated['no_wa'] ?? null,
        ]);

        if (!empty($validated['password'])) {
            AccountPasswordService::change($admin, $validated['password']);
        }

        $admin->syncRoles([$validated['role']]);
        \Illuminate\Support\Facades\Cache::forget("admin_perms_{$admin->id}");
        
        if (isset($validated['sub_units'])) {
            $admin->subUnits()->sync($validated['sub_units']);
        } else {
            $admin->subUnits()->detach();
        }

        if (isset($validated['units'])) {
            $admin->units()->sync($validated['units']);
        } else {
            $admin->units()->detach();
        }

        $perm = \Spatie\Permission\Models\Permission::firstOrCreate([
            'name' => 'akses-checklist-kebersihan',
            'guard_name' => 'admin',
        ]);
        if (! empty($validated['can_cleaning_checklist'])) {
            $admin->givePermissionTo($perm);
        } elseif ($admin->hasDirectPermission($perm)) {
            $admin->revokePermissionTo($perm);
        }
        \Illuminate\Support\Facades\Cache::forget("admin_perms_{$admin->id}");

        return back()->with('success', "Operator {$admin->username} berhasil diperbarui.");
    }

    public function destroy(Admin $manajemen_operator)
    {
        $admin = $manajemen_operator;

        if ($admin->id === auth('admin')->id()) {
            return back()->with('error', 'Kamu tidak bisa menghapus akun kamu sendiri.');
        }

        $currentAdmin = auth('admin')->user();
        if ($admin->hasRole(['superadmin', 'Super Admin']) && !$currentAdmin->hasRole(['superadmin', 'Super Admin'])) {
            abort(403, 'Hanya Super Admin yang dapat menghapus akun Super Admin.');
        }

        $admin->delete();
        \Illuminate\Support\Facades\Cache::forget("admin_perms_{$admin->id}");

        return back()->with('success', "Operator {$admin->username} berhasil dihapus.");
    }

    public function resetDevice(Admin $manajemen_operator)
    {
        $admin = $manajemen_operator;
        AccountDeviceService::reset($admin);

        return back()->with('success', 'Kunci perangkat admin ' . ($admin->name ?? $admin->username) . ' berhasil dibuka / di-reset.');
    }
    public function sendResetLink(Admin $manajemen_operator)
    {
        $admin = $manajemen_operator;
        if (empty($admin->email)) {
            return back()->with('error', 'Operator tidak memiliki alamat email.');
        }

        $status = \Illuminate\Support\Facades\Password::broker('admins')->sendResetLink([
            'email' => $admin->email,
        ]);

        return $status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT
            ? back()->with('success', "Link reset password berhasil dikirim ke {$admin->email}.")
            : back()->with('error', __($status));
    }
}

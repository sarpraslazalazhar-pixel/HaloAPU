<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempoten: aman dijalankan lewat `migrate --force` di cPanel tanpa `db:seed`
 * (seeder repo ini men-truncate tabel referensi dan tidak boleh dijalankan di produksi).
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'akses-kelola-kebersihan', 'guard_name' => 'admin']);

        Role::firstOrCreate(['name' => 'ob', 'guard_name' => 'admin']);
        $report = Role::firstOrCreate(['name' => 'ob_report', 'guard_name' => 'admin']);
        $report->givePermissionTo($permission);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::where('guard_name', 'admin')->whereIn('name', ['ob', 'ob_report'])->delete();
        Permission::where('guard_name', 'admin')->where('name', 'akses-kelola-kebersihan')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

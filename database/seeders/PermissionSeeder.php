<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'akses-layanan',
            'akses-struktur',
            'akses-konfigurasi',
            'akses-laporan',
            'akses-manajemen-akun',
            'akses-assign-operator',
            'akses-kelola-kebersihan',
            'akses-checklist-kebersihan',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin']);
        }

        $superAdmin = Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'admin']);
        $admin = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'admin']);
        $operator = Role::firstOrCreate(['name' => 'Operator', 'guard_name' => 'admin']);
        $koordinator = Role::firstOrCreate(['name' => 'Koordinator', 'guard_name' => 'admin']);

        $ob = Role::firstOrCreate(['name' => 'ob', 'guard_name' => 'admin']);
        $obReport = Role::firstOrCreate(['name' => 'ob_report', 'guard_name' => 'admin']);

        // Admin gets the helpdesk permissions by default; kebersihan OB diatur eksplisit per operator/peran.
        $admin->syncPermissions(array_values(array_diff($permissions, ['akses-kelola-kebersihan', 'akses-checklist-kebersihan'])));
        $ob->givePermissionTo('akses-checklist-kebersihan');
        $obReport->givePermissionTo('akses-kelola-kebersihan');
        $koordinator->givePermissionTo('akses-assign-operator');
    }
}

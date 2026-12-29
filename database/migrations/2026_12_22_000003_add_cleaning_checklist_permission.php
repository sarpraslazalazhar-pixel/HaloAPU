<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Menjadikan hak akses scan & checklist kebersihan (OB) sebagai permission
 * fleksibel (`akses-checklist-kebersihan`) yang dapat diberikan ke admin GA mana pun
 * tanpa memisahkan mereka ke role khusus OB.
 */
return new class extends Migration
{
    public function up(): void
    {
        $checklist = Permission::firstOrCreate([
            'name' => 'akses-checklist-kebersihan',
            'guard_name' => 'admin',
        ]);

        // Tetap kompatibel bila role `ob` lama masih ada.
        $legacyOb = Role::where('name', 'ob')->where('guard_name', 'admin')->first();
        if ($legacyOb) {
            $legacyOb->givePermissionTo($checklist);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('guard_name', 'admin')
            ->where('name', 'akses-checklist-kebersihan')
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

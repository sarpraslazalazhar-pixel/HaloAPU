<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->unsignedInteger('session_version')->default(0);
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->foreignId('account_device_id')->nullable()->constrained('account_devices')->cascadeOnDelete();
        });

        // Token lama tidak dapat dipetakan secara aman ke akun pemulihan atau perangkat.
        DB::table(config('auth.passwords.users.table'))->delete();
        DB::table(config('auth.passwords.admins.table'))->delete();
        DB::table('personal_access_tokens')->where('name', 'mobile-app-token')->delete();
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('account_device_id');
        });

        Schema::table('admins', function (Blueprint $table) {
            $table->dropColumn('session_version');
        });
    }
};

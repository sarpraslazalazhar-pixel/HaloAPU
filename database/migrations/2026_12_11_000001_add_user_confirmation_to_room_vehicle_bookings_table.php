<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('room_vehicle_bookings', function (Blueprint $table) {
            $table->string('user_confirmation_status', 32)->nullable()->after('status');
            $table->text('user_confirmation_note')->nullable()->after('user_confirmation_status');
            $table->timestamp('user_confirmed_at')->nullable()->after('user_confirmation_note');
            $table->string('user_confirmed_by_name', 120)->nullable()->after('user_confirmed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('room_vehicle_bookings', function (Blueprint $table) {
            $table->dropColumn([
                'user_confirmation_status',
                'user_confirmation_note',
                'user_confirmed_at',
                'user_confirmed_by_name',
            ]);
        });
    }
};

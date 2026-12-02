<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->boolean('restrict_to_submission_month')->default(true)->after('extends_resolution_sla');
        });

        DB::table('form_fields')
            ->where('tipe_field', '!=', 'tanggal')
            ->update(['restrict_to_submission_month' => false]);
    }

    public function down(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->dropColumn('restrict_to_submission_month');
        });
    }
};

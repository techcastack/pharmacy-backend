<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hms_appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('hms_appointments', 'cancel_reason')) {
                $table->string('cancel_reason', 255)->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hms_appointments', function (Blueprint $table) {
            if (Schema::hasColumn('hms_appointments', 'cancel_reason')) {
                $table->dropColumn('cancel_reason');
            }
        });
    }
};

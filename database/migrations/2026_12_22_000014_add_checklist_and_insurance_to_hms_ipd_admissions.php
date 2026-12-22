<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hms_ipd_admissions', function (Blueprint $table) {
            if (!Schema::hasColumn('hms_ipd_admissions', 'checklist_json')) {
                $table->json('checklist_json')->nullable();
            }
            if (!Schema::hasColumn('hms_ipd_admissions', 'insurance_status')) {
                $table->string('insurance_status', 20)->default('none');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hms_ipd_admissions', function (Blueprint $table) {
            $drop = [];
            foreach (['insurance_status', 'checklist_json'] as $col) {
                if (Schema::hasColumn('hms_ipd_admissions', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};

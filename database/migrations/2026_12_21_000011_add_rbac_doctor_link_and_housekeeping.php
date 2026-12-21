<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'hms_doctor_id')) {
                $table->unsignedBigInteger('hms_doctor_id')->nullable()->after('business_id');
            }
            if (!Schema::hasColumn('users', 'staff_preset')) {
                $table->string('staff_preset', 40)->nullable()->after('hms_doctor_id');
            }
        });

        if (!Schema::hasTable('hms_housekeeping_tasks')) {
            Schema::create('hms_housekeeping_tasks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('ward_id')->nullable();
                $table->unsignedBigInteger('bed_id')->nullable();
                $table->string('area_name', 120);
                $table->string('task_type', 30)->default('cleaning');
                $table->string('priority', 20)->default('routine');
                $table->string('assigned_to', 120)->nullable();
                $table->string('status', 20)->default('pending');
                $table->string('notes', 255)->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['business_id', 'status'], 'hms_hk_biz_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hms_housekeeping_tasks');

        Schema::table('users', function (Blueprint $table) {
            $drop = [];
            foreach (['staff_preset', 'hms_doctor_id'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};

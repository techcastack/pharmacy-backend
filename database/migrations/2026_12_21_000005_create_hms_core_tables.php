<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hms_departments')) {
            Schema::create('hms_departments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('name', 120);
                $table->string('code', 20)->nullable();
                $table->string('floor_room', 60)->nullable();
                $table->string('description', 255)->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();

                $table->index(['business_id', 'status'], 'hms_dept_biz_idx');
            });
        }

        if (!Schema::hasTable('hms_doctors')) {
            Schema::create('hms_doctors', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('department_id')->nullable();
                $table->string('name', 120);
                $table->string('qualification', 120)->nullable();
                $table->string('specialization', 120)->nullable();
                $table->string('reg_no', 60)->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('email', 120)->nullable();
                $table->decimal('consultation_fee', 10, 2)->default(0);
                $table->string('schedule_days', 120)->nullable();
                $table->string('schedule_time', 80)->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();

                $table->index(['business_id', 'department_id', 'status'], 'hms_doc_biz_dept_idx');
            });
        }

        if (!Schema::hasTable('hms_patients')) {
            Schema::create('hms_patients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('uhid', 40);
                $table->string('name', 120);
                $table->string('phone', 30)->nullable();
                $table->string('alt_phone', 30)->nullable();
                $table->string('gender', 15)->default('Male');
                $table->date('dob')->nullable();
                $table->unsignedSmallInteger('age')->nullable();
                $table->string('blood_group', 10)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('emergency_contact', 120)->nullable();
                $table->string('allergies', 255)->nullable();
                $table->string('chronic_conditions', 255)->nullable();
                $table->string('insurance_provider', 120)->nullable();
                $table->string('insurance_policy_no', 80)->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'uhid'], 'hms_pat_biz_uhid_uq');
                $table->index(['business_id', 'phone'], 'hms_pat_biz_phone_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hms_patients');
        Schema::dropIfExists('hms_doctors');
        Schema::dropIfExists('hms_departments');
    }
};

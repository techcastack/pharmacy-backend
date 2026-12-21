<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hms_wards')) {
            Schema::create('hms_wards', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('name', 120);
                $table->string('ward_type', 40)->default('General');
                $table->string('floor', 40)->nullable();
                $table->decimal('daily_rate', 10, 2)->default(0);
                $table->boolean('status')->default(true);
                $table->timestamps();

                $table->index(['business_id', 'status'], 'hms_ward_biz_idx');
            });
        }

        if (!Schema::hasTable('hms_beds')) {
            Schema::create('hms_beds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('ward_id');
                $table->string('bed_no', 30);
                $table->string('status', 20)->default('available');
                $table->unsignedBigInteger('current_admission_id')->nullable();
                $table->timestamps();

                $table->unique(['ward_id', 'bed_no'], 'hms_bed_ward_no_uq');
                $table->index(['business_id', 'status'], 'hms_bed_biz_status_idx');
            });
        }

        if (!Schema::hasTable('hms_ipd_admissions')) {
            Schema::create('hms_ipd_admissions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('admission_no', 40);
                $table->unsignedBigInteger('patient_id');
                $table->unsignedBigInteger('doctor_id');
                $table->unsignedBigInteger('ward_id');
                $table->unsignedBigInteger('bed_id');
                $table->timestamp('admitted_at')->useCurrent();
                $table->timestamp('discharged_at')->nullable();
                $table->string('admission_reason', 255)->nullable();
                $table->string('diagnosis', 255)->nullable();
                $table->decimal('advance_amount', 12, 2)->default(0);
                $table->string('status', 20)->default('admitted');
                $table->text('discharge_summary')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'admission_no'], 'hms_ipd_biz_no_uq');
                $table->index(['business_id', 'status'], 'hms_ipd_biz_status_idx');
            });
        }

        if (!Schema::hasTable('hms_nursing_notes')) {
            Schema::create('hms_nursing_notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('admission_id');
                $table->string('note_type', 20)->default('progress');
                $table->json('vitals')->nullable();
                $table->text('note');
                $table->string('recorded_by', 120)->nullable();
                $table->timestamp('recorded_at')->useCurrent();
                $table->timestamps();

                $table->index(['business_id', 'admission_id'], 'hms_nurse_adm_idx');
            });
        }

        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'ipd_admission_id')) {
                $table->unsignedBigInteger('ipd_admission_id')->nullable()->after('prescription_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            if (Schema::hasColumn('sales', 'ipd_admission_id')) {
                $table->dropColumn('ipd_admission_id');
            }
        });

        Schema::dropIfExists('hms_nursing_notes');
        Schema::dropIfExists('hms_ipd_admissions');
        Schema::dropIfExists('hms_beds');
        Schema::dropIfExists('hms_wards');
    }
};

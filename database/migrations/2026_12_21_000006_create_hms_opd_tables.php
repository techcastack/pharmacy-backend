<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hms_appointments')) {
            Schema::create('hms_appointments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('patient_id');
                $table->unsignedBigInteger('doctor_id');
                $table->unsignedBigInteger('department_id')->nullable();
                $table->date('appointment_date');
                $table->unsignedInteger('token_no');
                $table->string('visit_type', 20)->default('new');
                $table->decimal('consultation_fee', 10, 2)->default(0);
                $table->string('payment_status', 15)->default('pending');
                $table->string('status', 20)->default('waiting');
                $table->string('chief_complaint', 255)->nullable();
                $table->json('vitals')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['business_id', 'appointment_date', 'doctor_id', 'token_no'], 'hms_appt_queue_idx');
                $table->index(['business_id', 'patient_id'], 'hms_appt_pat_idx');
            });
        }

        if (!Schema::hasTable('hms_prescriptions')) {
            Schema::create('hms_prescriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('appointment_id')->nullable();
                $table->unsignedBigInteger('patient_id');
                $table->unsignedBigInteger('doctor_id');
                $table->string('rx_no', 40);
                $table->string('diagnosis', 255)->nullable();
                $table->text('advice')->nullable();
                $table->date('follow_up_date')->nullable();
                $table->unsignedBigInteger('dispensed_sale_id')->nullable();
                $table->string('status', 20)->default('active');
                $table->timestamps();

                $table->unique(['business_id', 'rx_no'], 'hms_rx_biz_no_uq');
                $table->index(['business_id', 'patient_id'], 'hms_rx_pat_idx');
            });
        }

        if (!Schema::hasTable('hms_prescription_items')) {
            Schema::create('hms_prescription_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('prescription_id');
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('medicine_name', 191);
                $table->string('dosage', 60)->nullable();
                $table->string('duration', 60)->nullable();
                $table->unsignedInteger('qty')->default(1);
                $table->string('instructions', 191)->nullable();

                $table->index('prescription_id', 'hms_rx_item_rx_idx');
            });
        }

        // Nullable cross-links on sales — zero hospital dependency in standalone pharmacy mode
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'patient_id')) {
                $table->unsignedBigInteger('patient_id')->nullable()->after('party_id');
            }
            if (!Schema::hasColumn('sales', 'doctor_id')) {
                $table->unsignedBigInteger('doctor_id')->nullable()->after('patient_id');
            }
            if (!Schema::hasColumn('sales', 'prescription_id')) {
                $table->unsignedBigInteger('prescription_id')->nullable()->after('doctor_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $drop = [];
            foreach (['prescription_id', 'doctor_id', 'patient_id'] as $col) {
                if (Schema::hasColumn('sales', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });

        Schema::dropIfExists('hms_prescription_items');
        Schema::dropIfExists('hms_prescriptions');
        Schema::dropIfExists('hms_appointments');
    }
};

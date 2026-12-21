<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hms_lab_tests')) {
            Schema::create('hms_lab_tests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('name', 150);
                $table->string('code', 30)->nullable();
                $table->string('category', 60)->default('Pathology');
                $table->string('sample_type', 60)->nullable();
                $table->decimal('price', 10, 2)->default(0);
                $table->string('normal_range', 120)->nullable();
                $table->string('unit', 30)->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();

                $table->index(['business_id', 'status'], 'hms_lab_test_biz_idx');
            });
        }

        if (!Schema::hasTable('hms_lab_orders')) {
            Schema::create('hms_lab_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('order_no', 40);
                $table->unsignedBigInteger('patient_id');
                $table->unsignedBigInteger('doctor_id')->nullable();
                $table->unsignedBigInteger('admission_id')->nullable();
                $table->unsignedBigInteger('test_id');
                $table->decimal('price', 10, 2)->default(0);
                $table->string('result_value', 191)->nullable();
                $table->text('result_notes')->nullable();
                $table->boolean('is_abnormal')->default(false);
                $table->string('status', 25)->default('ordered');
                $table->timestamp('ordered_at')->useCurrent();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'order_no'], 'hms_lab_ord_no_uq');
                $table->index(['business_id', 'admission_id'], 'hms_lab_ord_adm_idx');
            });
        }

        if (!Schema::hasTable('hms_insurance_providers')) {
            Schema::create('hms_insurance_providers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('name', 150);
                $table->string('tpa_code', 40)->nullable();
                $table->string('contact_person', 120)->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('email', 120)->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();

                $table->index(['business_id', 'status'], 'hms_tpa_biz_idx');
            });
        }

        if (!Schema::hasTable('hms_discharge_bills')) {
            Schema::create('hms_discharge_bills', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('bill_no', 40);
                $table->unsignedBigInteger('admission_id');
                $table->unsignedBigInteger('patient_id');
                $table->unsignedInteger('room_days')->default(1);
                $table->decimal('room_charges', 12, 2)->default(0);
                $table->decimal('pharmacy_charges', 12, 2)->default(0);
                $table->decimal('lab_charges', 12, 2)->default(0);
                $table->decimal('doctor_fees', 12, 2)->default(0);
                $table->decimal('other_charges', 12, 2)->default(0);
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->string('tpa_provider', 150)->nullable();
                $table->string('tpa_claim_no', 80)->nullable();
                $table->decimal('tpa_approved_amount', 12, 2)->default(0);
                $table->decimal('advance_paid', 12, 2)->default(0);
                $table->decimal('net_payable', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->decimal('balance_due', 12, 2)->default(0);
                $table->string('payment_status', 20)->default('pending');
                $table->string('notes', 255)->nullable();
                $table->timestamp('billed_at')->useCurrent();
                $table->timestamps();

                $table->unique(['business_id', 'bill_no'], 'hms_dbill_no_uq');
                $table->index(['business_id', 'admission_id'], 'hms_dbill_adm_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hms_discharge_bills');
        Schema::dropIfExists('hms_insurance_providers');
        Schema::dropIfExists('hms_lab_orders');
        Schema::dropIfExists('hms_lab_tests');
    }
};

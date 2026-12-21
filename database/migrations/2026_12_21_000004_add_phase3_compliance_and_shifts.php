<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_shifts')) {
            Schema::create('cash_shifts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('opened_at')->useCurrent();
                $table->timestamp('closed_at')->nullable();
                $table->decimal('opening_cash', 12, 2)->default(0);
                $table->decimal('cash_sales', 12, 2)->default(0);
                $table->decimal('upi_sales', 12, 2)->default(0);
                $table->decimal('card_sales', 12, 2)->default(0);
                $table->decimal('other_sales', 12, 2)->default(0);
                $table->decimal('cash_returns', 12, 2)->default(0);
                $table->decimal('expected_cash', 12, 2)->default(0);
                $table->decimal('counted_cash', 12, 2)->nullable();
                $table->decimal('variance', 12, 2)->default(0);
                $table->string('status', 15)->default('open');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['business_id', 'status', 'opened_at'], 'cash_shifts_biz_status_idx');
            });
        }

        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'prescriber_name')) {
                $table->string('prescriber_name', 120)->nullable()->after('type');
            }
            if (!Schema::hasColumn('sales', 'prescriber_reg_no')) {
                $table->string('prescriber_reg_no', 60)->nullable()->after('prescriber_name');
            }
            if (!Schema::hasColumn('sales', 'rx_patient_name')) {
                $table->string('rx_patient_name', 120)->nullable()->after('prescriber_reg_no');
            }
            if (!Schema::hasColumn('sales', 'rx_patient_age_gender')) {
                $table->string('rx_patient_age_gender', 40)->nullable()->after('rx_patient_name');
            }
            if (!Schema::hasColumn('sales', 'cash_shift_id')) {
                $table->unsignedBigInteger('cash_shift_id')->nullable()->after('user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $drop = [];
            foreach ([
                'cash_shift_id',
                'rx_patient_age_gender',
                'rx_patient_name',
                'prescriber_reg_no',
                'prescriber_name',
            ] as $col) {
                if (Schema::hasColumn('sales', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });

        Schema::dropIfExists('cash_shifts');
    }
};

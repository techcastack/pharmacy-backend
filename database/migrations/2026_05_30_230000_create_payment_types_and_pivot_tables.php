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
        // 1. Create payment_types table
        Schema::create('payment_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        // 2. Create pivot table payment_type_sale
        Schema::create('payment_type_sale', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_type_id')->constrained()->cascadeOnDelete();
            $table->double('amount', 10, 2)->default(0);
            $table->string('ref_code')->nullable();
            $table->timestamps();
        });

        // 3. Create pivot table payment_type_purchase
        Schema::create('payment_type_purchase', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_type_id')->constrained()->cascadeOnDelete();
            $table->double('amount', 10, 2)->default(0);
            $table->string('ref_code')->nullable();
            $table->timestamps();
        });

        // 4. Modify sales table to add missing columns
        Schema::table('sales', function (Blueprint $table) {
            if (!Schema::hasColumn('sales', 'payment_type_id')) {
                $table->foreignId('payment_type_id')->nullable()->constrained('payment_types')->nullOnDelete();
            }
            if (!Schema::hasColumn('sales', 'change_amount')) {
                $table->double('change_amount', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('sales', 'discount_type')) {
                $table->string('discount_type')->nullable()->default('flat');
            }
            if (!Schema::hasColumn('sales', 'discount_percent')) {
                $table->double('discount_percent', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('sales', 'shipping_charge')) {
                $table->double('shipping_charge', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('sales', 'rounding_amount')) {
                $table->double('rounding_amount', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('sales', 'rounding_option')) {
                $table->string('rounding_option')->nullable();
            }
            if (!Schema::hasColumn('sales', 'type')) {
                $table->string('type')->default('sale');
            }
        });

        // 5. Modify purchases table to add missing columns
        Schema::table('purchases', function (Blueprint $table) {
            if (!Schema::hasColumn('purchases', 'payment_type_id')) {
                $table->foreignId('payment_type_id')->nullable()->constrained('payment_types')->nullOnDelete();
            }
            if (!Schema::hasColumn('purchases', 'change_amount')) {
                $table->double('change_amount', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('purchases', 'discount_type')) {
                $table->string('discount_type')->nullable()->default('flat');
            }
            if (!Schema::hasColumn('purchases', 'discount_percent')) {
                $table->double('discount_percent', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('purchases', 'shipping_charge')) {
                $table->double('shipping_charge', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('purchases', 'status')) {
                $table->string('status')->default('final');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropForeign(['payment_type_id']);
            $table->dropColumn(['payment_type_id', 'change_amount', 'discount_type', 'discount_percent', 'shipping_charge', 'status']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['payment_type_id']);
            $table->dropColumn(['payment_type_id', 'change_amount', 'discount_type', 'discount_percent', 'shipping_charge', 'rounding_amount', 'rounding_option', 'type']);
        });

        Schema::dropIfExists('payment_type_purchase');
        Schema::dropIfExists('payment_type_sale');
        Schema::dropIfExists('payment_types');
    }
};

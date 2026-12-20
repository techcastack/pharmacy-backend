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
        Schema::table('stocks', function (Blueprint $table) {
            $table->double('purchase_without_tax')->default(0)->after('productStock');
            $table->double('purchase_with_tax')->default(0)->after('purchase_without_tax');
            $table->double('profit_percent')->default(0)->after('purchase_with_tax');
            $table->double('sales_price')->default(0)->after('profit_percent');
            $table->double('wholesale_price')->default(0)->after('sales_price');
            $table->double('dealer_price')->default(0)->after('wholesale_price');
            $table->date('mfg_date')->nullable()->after('batch_no');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            $table->dropColumn([
                'purchase_without_tax',
                'purchase_with_tax',
                'profit_percent',
                'sales_price',
                'wholesale_price',
                'dealer_price',
                'mfg_date'
            ]);
        });
    }
};

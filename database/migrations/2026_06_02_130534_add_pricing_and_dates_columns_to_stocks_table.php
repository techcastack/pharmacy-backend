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
            if (!Schema::hasColumn('stocks', 'purchase_without_tax')) {
                $table->double('purchase_without_tax')->default(0);
            }
            if (!Schema::hasColumn('stocks', 'purchase_with_tax')) {
                $table->double('purchase_with_tax')->default(0);
            }
            if (!Schema::hasColumn('stocks', 'profit_percent')) {
                $table->double('profit_percent')->default(0);
            }
            if (!Schema::hasColumn('stocks', 'sales_price')) {
                $table->double('sales_price')->default(0);
            }
            if (!Schema::hasColumn('stocks', 'wholesale_price')) {
                $table->double('wholesale_price')->default(0);
            }
            if (!Schema::hasColumn('stocks', 'dealer_price')) {
                $table->double('dealer_price')->default(0);
            }
            if (!Schema::hasColumn('stocks', 'mfg_date')) {
                $table->date('mfg_date')->nullable();
            }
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

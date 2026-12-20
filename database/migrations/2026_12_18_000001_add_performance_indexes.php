<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('options', function (Blueprint $table) {
            $table->index('key', 'options_key_idx');
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['business_id', 'saleDate'], 'sales_biz_date_idx');
        });
        Schema::table('purchases', function (Blueprint $table) {
            $table->index(['business_id', 'purchaseDate'], 'purchases_biz_date_idx');
        });
        Schema::table('stocks', function (Blueprint $table) {
            $table->index(['business_id', 'expire_date'], 'stocks_biz_exp_idx');
            $table->index(['business_id', 'product_id'], 'stocks_biz_prod_idx');
        });
        Schema::table('parties', function (Blueprint $table) {
            $table->index(['business_id', 'type'], 'parties_biz_type_idx');
        });
        Schema::table('currencies', function (Blueprint $table) {
            $table->index(['is_default', 'status'], 'currencies_def_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('options', fn (Blueprint $table) => $table->dropIndex('options_key_idx'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropIndex('sales_biz_date_idx'));
        Schema::table('purchases', fn (Blueprint $table) => $table->dropIndex('purchases_biz_date_idx'));
        Schema::table('stocks', function (Blueprint $table) {
            $table->dropIndex('stocks_biz_exp_idx');
            $table->dropIndex('stocks_biz_prod_idx');
        });
        Schema::table('parties', fn (Blueprint $table) => $table->dropIndex('parties_biz_type_idx'));
        Schema::table('currencies', fn (Blueprint $table) => $table->dropIndex('currencies_def_status_idx'));
    }
};

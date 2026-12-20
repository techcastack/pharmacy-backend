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
        Schema::table('purchase_details', function (Blueprint $table) {
            $table->unsignedBigInteger('stock_id')->nullable()->after('id');
            $table->decimal('dealer_price', 15, 2)->default(0)->after('wholesale_price');
            $table->date('mfg_date')->nullable()->after('expire_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_details', function (Blueprint $table) {
            $table->dropColumn(['stock_id', 'dealer_price', 'mfg_date']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_details', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_details', 'net_price')) {
                $table->decimal('net_price', 12, 2)->default(0)->after('price');
            }
            if (!Schema::hasColumn('sale_details', 'discount_amount')) {
                $table->decimal('discount_amount', 12, 2)->default(0)->after('net_price');
            }
            if (!Schema::hasColumn('sale_details', 'gst_rate')) {
                $table->decimal('gst_rate', 8, 2)->default(0)->after('discount_amount');
            }
            if (!Schema::hasColumn('sale_details', 'tax_type')) {
                $table->string('tax_type', 20)->default('cgst_sgst')->after('gst_rate');
            }
            if (!Schema::hasColumn('sale_details', 'cgst_percent')) {
                $table->decimal('cgst_percent', 8, 2)->default(0)->after('tax_type');
            }
            if (!Schema::hasColumn('sale_details', 'cgst_amount')) {
                // Stored as line-total CGST amount (cgstUnit * quantities) for accurate SQL GST reports
                $table->decimal('cgst_amount', 12, 2)->default(0)->after('cgst_percent');
            }
            if (!Schema::hasColumn('sale_details', 'sgst_percent')) {
                $table->decimal('sgst_percent', 8, 2)->default(0)->after('cgst_amount');
            }
            if (!Schema::hasColumn('sale_details', 'sgst_amount')) {
                $table->decimal('sgst_amount', 12, 2)->default(0)->after('sgst_percent');
            }
            if (!Schema::hasColumn('sale_details', 'igst_percent')) {
                $table->decimal('igst_percent', 8, 2)->default(0)->after('sgst_amount');
            }
            if (!Schema::hasColumn('sale_details', 'igst_amount')) {
                $table->decimal('igst_amount', 12, 2)->default(0)->after('igst_percent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sale_details', function (Blueprint $table) {
            $cols = [
                'net_price',
                'discount_amount',
                'gst_rate',
                'tax_type',
                'cgst_percent',
                'cgst_amount',
                'sgst_percent',
                'sgst_amount',
                'igst_percent',
                'igst_amount',
            ];
            $existing = array_filter($cols, fn ($c) => Schema::hasColumn('sale_details', $c));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};

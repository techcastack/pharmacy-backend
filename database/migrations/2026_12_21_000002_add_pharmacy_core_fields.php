<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'composition_salt')) {
                $table->string('composition_salt', 191)->nullable()->after('productName');
            }
            if (!Schema::hasColumn('products', 'hsn_code')) {
                $table->string('hsn_code', 20)->nullable()->after('productCode');
            }
            if (!Schema::hasColumn('products', 'drug_schedule')) {
                $table->string('drug_schedule', 10)->default('General')->after('hsn_code');
            }
            if (!Schema::hasColumn('products', 'rack_location')) {
                $table->string('rack_location', 50)->nullable()->after('drug_schedule');
            }
            if (!Schema::hasColumn('products', 'pack_size')) {
                $table->unsignedInteger('pack_size')->default(1)->after('rack_location');
            }
            if (!Schema::hasColumn('products', 'loose_unit_name')) {
                $table->string('loose_unit_name', 30)->nullable()->after('pack_size');
            }
            if (!Schema::hasColumn('products', 'allow_loose_sale')) {
                $table->boolean('allow_loose_sale')->default(false)->after('loose_unit_name');
            }
        });

        // Add composite index for fast salt/substitute lookups if missing
        $hasSaltIndex = collect(DB::select("SHOW INDEX FROM `products` WHERE Key_name = 'products_biz_salt_idx'"))->isNotEmpty();
        if (!$hasSaltIndex && Schema::hasColumn('products', 'composition_salt')) {
            Schema::table('products', function (Blueprint $table) {
                $table->index(['business_id', 'composition_salt'], 'products_biz_salt_idx');
            });
        }

        Schema::table('sale_details', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_details', 'sale_unit_type')) {
                $table->string('sale_unit_type', 10)->default('strip')->after('quantities');
            }
            if (!Schema::hasColumn('sale_details', 'pack_size')) {
                $table->unsignedInteger('pack_size')->default(1)->after('sale_unit_type');
            }
        });

        // Upgrade integer quantities to decimal for safe loose-unit fractional deductions
        if (Schema::hasColumn('stocks', 'productStock')) {
            DB::statement('ALTER TABLE `stocks` MODIFY `productStock` DECIMAL(12,4) NOT NULL DEFAULT 0.0000');
        }
        if (Schema::hasColumn('sale_details', 'quantities')) {
            DB::statement('ALTER TABLE `sale_details` MODIFY `quantities` DECIMAL(12,2) NOT NULL DEFAULT 0.00');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stocks', 'productStock')) {
            DB::statement('ALTER TABLE `stocks` MODIFY `productStock` INT(11) NOT NULL DEFAULT 0');
        }
        if (Schema::hasColumn('sale_details', 'quantities')) {
            DB::statement('ALTER TABLE `sale_details` MODIFY `quantities` INT(11) NOT NULL DEFAULT 0');
        }

        Schema::table('sale_details', function (Blueprint $table) {
            $drop = [];
            foreach (['pack_size', 'sale_unit_type'] as $col) {
                if (Schema::hasColumn('sale_details', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });

        $hasSaltIndex = collect(DB::select("SHOW INDEX FROM `products` WHERE Key_name = 'products_biz_salt_idx'"))->isNotEmpty();
        if ($hasSaltIndex) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex('products_biz_salt_idx');
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $drop = [];
            foreach ([
                'allow_loose_sale',
                'loose_unit_name',
                'pack_size',
                'rack_location',
                'drug_schedule',
                'hsn_code',
                'composition_salt',
            ] as $col) {
                if (Schema::hasColumn('products', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};

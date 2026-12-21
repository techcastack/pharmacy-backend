<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_details', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_details', 'free_qty')) {
                $table->decimal('free_qty', 12, 2)->default(0)->after('quantities');
            }
            if (!Schema::hasColumn('purchase_details', 'scheme_discount_pct')) {
                $table->decimal('scheme_discount_pct', 6, 2)->default(0)->after('free_qty');
            }
            if (!Schema::hasColumn('purchase_details', 'effective_landed_cost')) {
                $table->decimal('effective_landed_cost', 12, 4)->default(0)->after('scheme_discount_pct');
            }
        });

        if (Schema::hasColumn('purchase_details', 'quantities')) {
            DB::statement('ALTER TABLE `purchase_details` MODIFY `quantities` DECIMAL(12,2) NOT NULL DEFAULT 0.00');
        }

        Schema::table('purchase_returns', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_returns', 'credit_note_no')) {
                $table->string('credit_note_no', 60)->nullable()->after('return_date');
            }
            if (!Schema::hasColumn('purchase_returns', 'credit_note_date')) {
                $table->date('credit_note_date')->nullable()->after('credit_note_no');
            }
            if (!Schema::hasColumn('purchase_returns', 'credit_note_amount')) {
                $table->decimal('credit_note_amount', 12, 2)->default(0)->after('credit_note_date');
            }
            if (!Schema::hasColumn('purchase_returns', 'settlement_status')) {
                $table->string('settlement_status', 20)->default('pending')->after('credit_note_amount');
            }
            if (!Schema::hasColumn('purchase_returns', 'settlement_note')) {
                $table->string('settlement_note', 255)->nullable()->after('settlement_status');
            }
            if (!Schema::hasColumn('purchase_returns', 'settled_at')) {
                $table->timestamp('settled_at')->nullable()->after('settlement_note');
            }
        });

        $hasExpIndex = collect(DB::select("SHOW INDEX FROM `stocks` WHERE Key_name = 'stocks_biz_exp_idx'"))->isNotEmpty();
        if (!$hasExpIndex) {
            Schema::table('stocks', function (Blueprint $table) {
                $table->index(['business_id', 'expire_date'], 'stocks_biz_exp_idx');
            });
        }
    }

    public function down(): void
    {
        $hasExpIndex = collect(DB::select("SHOW INDEX FROM `stocks` WHERE Key_name = 'stocks_biz_exp_idx'"))->isNotEmpty();
        if ($hasExpIndex) {
            Schema::table('stocks', function (Blueprint $table) {
                $table->dropIndex('stocks_biz_exp_idx');
            });
        }

        Schema::table('purchase_returns', function (Blueprint $table) {
            $drop = [];
            foreach ([
                'settled_at',
                'settlement_note',
                'settlement_status',
                'credit_note_amount',
                'credit_note_date',
                'credit_note_no',
            ] as $col) {
                if (Schema::hasColumn('purchase_returns', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });

        if (Schema::hasColumn('purchase_details', 'quantities')) {
            DB::statement('ALTER TABLE `purchase_details` MODIFY `quantities` INT(11) NOT NULL DEFAULT 0');
        }

        Schema::table('purchase_details', function (Blueprint $table) {
            $drop = [];
            foreach (['effective_landed_cost', 'scheme_discount_pct', 'free_qty'] as $col) {
                if (Schema::hasColumn('purchase_details', $col)) {
                    $drop[] = $col;
                }
            }
            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};

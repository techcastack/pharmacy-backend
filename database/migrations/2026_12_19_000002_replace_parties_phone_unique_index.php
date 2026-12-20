<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexes = collect(DB::select('SHOW INDEX FROM parties'))->pluck('Key_name')->unique()->all();

        Schema::table('parties', function (Blueprint $table) use ($indexes) {
            if (in_array('parties_phone_unique', $indexes, true)) {
                $table->dropUnique('parties_phone_unique');
            }
            if (! in_array('parties_biz_phone_idx', $indexes, true)) {
                $table->index(['business_id', 'phone'], 'parties_biz_phone_idx');
            }
        });
    }

    public function down(): void
    {
        $indexes = collect(DB::select('SHOW INDEX FROM parties'))->pluck('Key_name')->unique()->all();

        Schema::table('parties', function (Blueprint $table) use ($indexes) {
            if (in_array('parties_biz_phone_idx', $indexes, true)) {
                $table->dropIndex('parties_biz_phone_idx');
            }
            if (! in_array('parties_phone_unique', $indexes, true)) {
                $table->unique('phone', 'parties_phone_unique');
            }
        });
    }
};

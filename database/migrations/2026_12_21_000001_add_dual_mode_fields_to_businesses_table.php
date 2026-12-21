<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            if (! Schema::hasColumn('businesses', 'app_mode')) {
                $table->string('app_mode', 20)->default('pharmacy')->after('business_category_id');
            }
            if (! Schema::hasColumn('businesses', 'enabled_modules')) {
                $table->json('enabled_modules')->nullable()->after('app_mode');
            }
            if (! Schema::hasColumn('businesses', 'dl_number')) {
                $table->string('dl_number', 120)->nullable()->after('tax_no');
            }
        });

        // Ensure 'Hospital' category exists without touching existing categories
        if (Schema::hasTable('business_categories')) {
            $exists = DB::table('business_categories')->where('name', 'Hospital')->exists();
            if (! $exists) {
                DB::table('business_categories')->insert([
                    'name' => 'Hospital',
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $cols = ['app_mode', 'enabled_modules', 'dl_number'];
            $existing = array_filter($cols, fn ($c) => Schema::hasColumn('businesses', $c));
            if (! empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};

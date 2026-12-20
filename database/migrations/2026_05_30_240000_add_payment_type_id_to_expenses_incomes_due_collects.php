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
        Schema::table('expenses', function (Blueprint $table) {
            if (!Schema::hasColumn('expenses', 'payment_type_id')) {
                $table->foreignId('payment_type_id')->nullable()->constrained('payment_types')->nullOnDelete();
            }
        });

        Schema::table('incomes', function (Blueprint $table) {
            if (!Schema::hasColumn('incomes', 'payment_type_id')) {
                $table->foreignId('payment_type_id')->nullable()->constrained('payment_types')->nullOnDelete();
            }
        });

        Schema::table('due_collects', function (Blueprint $table) {
            if (!Schema::hasColumn('due_collects', 'payment_type_id')) {
                $table->foreignId('payment_type_id')->nullable()->constrained('payment_types')->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('due_collects', function (Blueprint $table) {
            $table->dropForeign(['payment_type_id']);
            $table->dropColumn('payment_type_id');
        });

        Schema::table('incomes', function (Blueprint $table) {
            $table->dropForeign(['payment_type_id']);
            $table->dropColumn('payment_type_id');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['payment_type_id']);
            $table->dropColumn('payment_type_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hms_ward_indents')) {
            Schema::create('hms_ward_indents', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('indent_no', 40);
                $table->unsignedBigInteger('admission_id')->nullable();
                $table->unsignedBigInteger('ward_id')->nullable();
                $table->string('requested_by', 120)->nullable();
                $table->string('priority', 20)->default('routine');
                $table->string('status', 25)->default('pending');
                $table->unsignedBigInteger('issued_sale_id')->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'indent_no'], 'hms_ind_biz_no_uq');
                $table->index(['business_id', 'status'], 'hms_ind_biz_status_idx');
            });
        }

        if (!Schema::hasTable('hms_ward_indent_items')) {
            Schema::create('hms_ward_indent_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('indent_id');
                $table->unsignedBigInteger('product_id');
                $table->string('medicine_name', 191);
                $table->decimal('requested_qty', 10, 2)->default(1);
                $table->decimal('issued_qty', 10, 2)->default(0);
                $table->decimal('returned_qty', 10, 2)->default(0);
                $table->unsignedBigInteger('stock_id')->nullable();
                $table->string('batch_no', 100)->nullable();
                $table->decimal('unit_price', 12, 2)->default(0);

                $table->index('indent_id', 'hms_ind_item_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hms_ward_indent_items');
        Schema::dropIfExists('hms_ward_indents');
    }
};

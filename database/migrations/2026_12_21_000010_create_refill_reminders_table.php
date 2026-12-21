<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('refill_reminders')) {
            Schema::create('refill_reminders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->unsignedBigInteger('party_id')->nullable();
                $table->string('customer_name', 120);
                $table->string('phone', 30);
                $table->string('medicine_summary', 255);
                $table->unsignedSmallInteger('refill_interval_days')->default(30);
                $table->date('next_refill_date');
                $table->timestamp('last_reminded_at')->nullable();
                $table->string('status', 20)->default('active');
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['business_id', 'status', 'next_refill_date'], 'refill_biz_due_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('refill_reminders');
    }
};

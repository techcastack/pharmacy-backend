<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hms_visitor_passes')) {
            Schema::create('hms_visitor_passes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('pass_no', 30);
                $table->unsignedBigInteger('patient_id')->nullable();
                $table->unsignedBigInteger('bed_id')->nullable();
                $table->string('visitor_name', 120);
                $table->string('phone', 30)->nullable();
                $table->string('relation', 60)->nullable();
                $table->string('purpose', 40)->default('Family');
                $table->timestamp('in_time')->useCurrent();
                $table->timestamp('out_time')->nullable();
                $table->string('status', 20)->default('inside');
                $table->string('notes', 255)->nullable();
                $table->unsignedBigInteger('issued_by')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'pass_no'], 'hms_vp_biz_pass_uniq');
                $table->index(['business_id', 'status'], 'hms_vp_biz_status_idx');
            });
        }

        if (!Schema::hasTable('hms_frontdesk_logs')) {
            Schema::create('hms_frontdesk_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('log_type', 20)->default('call'); // call | message | complaint
                $table->string('name', 120);
                $table->string('phone', 30)->nullable();
                $table->string('assigned_to', 120)->nullable();
                $table->string('subject', 160);
                $table->text('notes')->nullable();
                $table->string('priority', 20)->default('normal'); // normal | urgent
                $table->string('status', 20)->default('open'); // open | done
                $table->unsignedBigInteger('logged_by')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['business_id', 'log_type', 'status'], 'hms_fd_biz_type_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hms_frontdesk_logs');
        Schema::dropIfExists('hms_visitor_passes');
    }
};

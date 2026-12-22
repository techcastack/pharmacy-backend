<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('business_user')) {
            Schema::create('business_user', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('business_id');
                $table->string('role', 30)->default('staff');
                $table->unsignedBigInteger('hms_doctor_id')->nullable();
                $table->string('staff_preset', 40)->nullable();
                $table->json('visibility')->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'business_id'], 'bu_user_biz_uniq');
                $table->index('business_id', 'bu_biz_idx');
            });
        }

        // Backfill all existing business users (owners & staff) safely with zero downtime
        $existingUsers = DB::table('users')
            ->whereNotNull('business_id')
            ->get(['id', 'business_id', 'role', 'hms_doctor_id', 'staff_preset', 'visibility']);

        $now = now();
        foreach ($existingUsers as $u) {
            $bizExists = DB::table('businesses')->where('id', $u->business_id)->exists();
            if (!$bizExists) {
                continue;
            }
            $already = DB::table('business_user')
                ->where('user_id', $u->id)
                ->where('business_id', $u->business_id)
                ->exists();
            if (!$already) {
                DB::table('business_user')->insert([
                    'user_id' => $u->id,
                    'business_id' => $u->business_id,
                    'role' => $u->role ?: 'staff',
                    'hms_doctor_id' => $u->hms_doctor_id,
                    'staff_preset' => $u->staff_preset,
                    'visibility' => $u->visibility,
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_user');
    }
};

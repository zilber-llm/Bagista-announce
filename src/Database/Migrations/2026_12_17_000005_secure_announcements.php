<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['announce_subscribers', 'announce_campaigns'] as $table) {
            $orphans = DB::table($table)->whereNotIn('product_id', DB::table('products')->select('id'))->count();

            if ($orphans) {
                throw new RuntimeException("{$table}: {$orphans} orphan rows. Export and resolve these records before retrying; no rows were deleted.");
            }
        }

        if (DB::table('announce_campaigns')->whereIn('status', ['queued', 'sending'])->exists()) {
            throw new RuntimeException('Drain the v1.0.0 queue and resolve unfinished campaigns before upgrading.');
        }

        Schema::table('announce_subscribers', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->string('confirmation_token', 64)->nullable();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });

        Schema::table('announce_campaigns', function (Blueprint $table) {
            $table->unsignedInteger('active_product_id')->nullable()->unique();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });

        Schema::create('announce_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('announce_campaigns')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('announce_subscribers')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'subscriber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announce_deliveries');
        Schema::table('announce_campaigns', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->dropUnique(['active_product_id']);
            $table->dropColumn('active_product_id');
        });
        Schema::table('announce_subscribers', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->dropColumn(['confirmed_at', 'unsubscribed_at', 'confirmation_sent_at', 'confirmation_token']);
        });
    }
};

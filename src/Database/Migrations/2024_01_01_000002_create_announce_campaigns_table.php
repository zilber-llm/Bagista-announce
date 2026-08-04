<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announce_campaigns')) {
            return;
        }

        Schema::create('announce_campaigns', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('product_id');
            $table->string('subject');
            $table->text('body');
            $table->string('locale', 10)->default('en');
            $table->string('recipients_mode', 20)->default('new'); // new | all
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->string('status', 20)->default('queued');       // queued | sending | done | failed
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announce_campaigns');
    }
};

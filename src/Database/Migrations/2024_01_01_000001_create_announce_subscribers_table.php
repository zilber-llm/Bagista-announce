<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announce_subscribers')) {
            return;
        }

        Schema::create('announce_subscribers', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('product_id');
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('locale', 10)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'email']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announce_subscribers');
    }
};

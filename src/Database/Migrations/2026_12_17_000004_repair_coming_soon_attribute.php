<?php

use Illuminate\Database\Migrations\Migration;
use Norea\Announce\Services\ComingSoonAttribute;

return new class extends Migration
{
    public function up(): void
    {
        app(ComingSoonAttribute::class)->install();
    }

    /** Restoring the inherited featured defaults would reintroduce the defect. */
    public function down(): void {}
};

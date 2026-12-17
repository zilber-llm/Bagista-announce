<?php

use Illuminate\Database\Migrations\Migration;
use Norea\Announce\Services\ComingSoonAttribute;

return new class extends Migration
{
    public function up(): void
    {
        app(ComingSoonAttribute::class)->install();
    }

    /** Retain merchant values on rollback; see the documented removal procedure. */
    public function down(): void {}
};

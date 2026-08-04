<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the boolean "coming soon" product attribute by cloning the column
 * shape of Bagisto's own "featured" attribute (so it stays compatible across
 * Bagisto versions) and mirroring its attribute-group placement, so the toggle
 * shows up in the product edit form exactly like the other setting switches.
 */
return new class extends Migration
{
    public function up(): void
    {
        $code = config('announce.attribute_code', 'coming_soon');

        if (! Schema::hasTable('attributes')) {
            return;
        }

        if (DB::table('attributes')->where('code', $code)->exists()) {
            return;
        }

        $template = DB::table('attributes')->where('code', 'featured')->first();

        if (! $template) {
            // Unexpected Bagisto install; skip rather than break the migration run.
            return;
        }

        $row = (array) $template;
        unset($row['id']);

        $row['code']       = $code;
        $row['admin_name'] = 'Coming soon';

        if (array_key_exists('position', $row)) {
            $row['position'] = ((int) ($row['position'] ?? 0)) + 50;
        }

        $attributeId = DB::table('attributes')->insertGetId($row);

        // Mirror the group placement of "featured" (column-safe copy).
        $mappings = DB::table('attribute_group_mappings')
            ->where('attribute_id', $template->id)
            ->get();

        foreach ($mappings as $mapping) {
            $map = (array) $mapping;
            unset($map['id']);
            $map['attribute_id'] = $attributeId;

            DB::table('attribute_group_mappings')->insert($map);
        }
    }

    public function down(): void
    {
        $code = config('announce.attribute_code', 'coming_soon');

        $attributeId = DB::table('attributes')->where('code', $code)->value('id');

        if (! $attributeId) {
            return;
        }

        DB::table('attribute_group_mappings')->where('attribute_id', $attributeId)->delete();
        DB::table('product_attribute_values')->where('attribute_id', $attributeId)->delete();
        DB::table('attributes')->where('id', $attributeId)->delete();
    }
};

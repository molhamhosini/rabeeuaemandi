<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-29: plates on a whole lamb (banquets and cooking service) are a counter, not
 * "one platter / several plates", with at most 8 plates per lamb.
 * A group with max_qty > 0 shows its choices as counters up to that number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_addon_groups', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_qty')->default(0)->after('required');
        });

        \App\Support\PlateCounter::apply();
    }

    public function down(): void
    {
        Schema::table('item_addon_groups', fn (Blueprint $table) => $table->dropColumn('max_qty'));
    }
};

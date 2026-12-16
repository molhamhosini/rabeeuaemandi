<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lamb cut for whole lambs and goats (owner's request 2026-12-16): picking a cut caps the plates.
 * Ghouzi and Mufattah on 1 plate, Arabic lengthwise up to 2, Awlaqi up to 4, joints up to 5.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('item_addons', 'max_plates')) {
            Schema::table('item_addons', function (Blueprint $table) {
                // picking this choice caps the plates of the dish
                $table->unsignedTinyInteger('max_plates')->nullable()->after('price');
            });
        }
        \App\Support\LambCut::apply();
    }

    public function down(): void
    {
        DB::table('item_addon_groups')->where('name_ar', 'نوع التقطيع')->delete();
        if (Schema::hasColumn('item_addons', 'max_plates')) {
            Schema::table('item_addons', fn (Blueprint $t) => $t->dropColumn('max_plates'));
        }
    }
};

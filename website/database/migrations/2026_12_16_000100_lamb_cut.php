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
    public const CUTS = [
        ['غوزي', 'Ghouzi (whole)', 1],
        ['مفطح', 'Mufattah (opened flat)', 1],
        ['عربي بالطول', 'Arabic, lengthwise', 2],
        ['عولقي', 'Awlaqi', 4],
        ['مفاصل', 'Joints', 5],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('item_addons', 'max_plates')) {
            Schema::table('item_addons', function (Blueprint $table) {
                // picking this choice caps the plate counter of the dish
                $table->unsignedTinyInteger('max_plates')->nullable()->after('price');
            });
        }

        // whole lambs in the banquets section that have a plate counter get the cut choice, once
        $items = DB::table('items')->join('categories', 'categories.id', '=', 'items.category_id')
            ->where('categories.slug', 'banquets')->pluck('items.id');
        foreach ($items as $itemId) {
            $plates = DB::table('item_addon_groups')->where('item_id', $itemId)->where('max_qty', '>', 0)->first();
            if (! $plates || DB::table('item_addon_groups')->where('item_id', $itemId)->where('name_ar', 'نوع التقطيع')->exists()) continue;
            // the cut goes right before the plates
            DB::table('item_addon_groups')->where('item_id', $itemId)->where('sort', '>=', $plates->sort)->increment('sort');
            $now = now();
            $gid = DB::table('item_addon_groups')->insertGetId([
                'item_id' => $itemId, 'name_ar' => 'نوع التقطيع', 'name_en' => 'Cut', 'multiple' => false, 'required' => true,
                'max_qty' => 0, 'sort' => $plates->sort, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (self::CUTS as $i => [$ar, $en, $max]) {
                DB::table('item_addons')->insert([
                    'item_addon_group_id' => $gid, 'name_ar' => $ar, 'name_en' => $en, 'price' => 0, 'max_plates' => $max,
                    'sort' => $i, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // the joints cut goes on up to 5 plates
            if ((int) $plates->max_qty < 5) DB::table('item_addon_groups')->where('id', $plates->id)->update(['max_qty' => 5]);
        }
    }

    public function down(): void
    {
        DB::table('item_addon_groups')->where('name_ar', 'نوع التقطيع')->delete();
        if (Schema::hasColumn('item_addons', 'max_plates')) {
            Schema::table('item_addons', fn (Blueprint $t) => $t->dropColumn('max_plates'));
        }
    }
};

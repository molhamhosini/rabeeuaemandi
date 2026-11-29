<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** "Number of plates" counter (1 to 8 per lamb) on banquets and the cooking service. */
final class PlateCounter
{
    public const MAX = 8;
    public const GROUP = ['عدد الصحون', 'Number of plates'];
    public const PLATE = ['صحن', 'Plate'];

    /** Replace the old "Serving" choice and add the counter where it is missing (safe to run again). */
    public static function apply(): void
    {
        $items = DB::table('items')->join('categories', 'categories.id', '=', 'items.category_id')
            ->whereIn('categories.slug', ['banquets', 'cooking-service'])
            ->where('items.name_ar', 'not like', '%بدون أرز%')
            ->pluck('items.id');

        foreach ($items as $itemId) {
            $old = DB::table('item_addon_groups')->where('item_id', $itemId)->where('name_en', 'Serving')->first();
            if ($old) {
                DB::table('item_addons')->where('item_addon_group_id', $old->id)->delete();
                DB::table('item_addon_groups')->where('id', $old->id)->delete();
            }
            if (DB::table('item_addon_groups')->where('item_id', $itemId)->where('name_en', self::GROUP[1])->exists()) continue;
            $sort = $old->sort ?? ((int) DB::table('item_addon_groups')->where('item_id', $itemId)->max('sort') + 1);
            $gid = DB::table('item_addon_groups')->insertGetId([
                'item_id' => $itemId, 'name_ar' => self::GROUP[0], 'name_en' => self::GROUP[1],
                'multiple' => false, 'required' => true, 'max_qty' => self::MAX, 'sort' => $sort,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('item_addons')->insert([
                'item_addon_group_id' => $gid, 'name_ar' => self::PLATE[0], 'name_en' => self::PLATE[1], 'price' => 0, 'sort' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}

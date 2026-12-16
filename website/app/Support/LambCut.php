<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Cut for whole lambs and goats (owner's request 2026-12-16).
 * The cut caps the plates: Ghouzi and Mufattah on 1 plate, Arabic lengthwise up to 2,
 * Awlaqi up to 4, joints up to 5. A whole lamb never goes on more than 5 plates.
 */
final class LambCut
{
    public const GROUP = ['نوع التقطيع', 'Cut'];
    public const MAX_PLATES = 5;
    public const COMES_WITH = [
        'يأتي مع الذبيحة: 25 نفر رز مع الخروف أو 20 نفر رز مع التيس، و10 شتني، و10 روب، وصحنان من الخضار.',
        'Comes with: rice for 25 with a lamb or 20 with a goat, 10 chutney, 10 yogurt and 2 plates of vegetables.',
    ];
    public const CUTS = [
        ['غوزي', 'Ghouzi (whole)', 1],
        ['مفطح', 'Mufattah (opened flat)', 1],
        ['عربي بالطول', 'Arabic, lengthwise', 2],
        ['عولقي', 'Awlaqi', 4],
        ['مفاصل', 'Joints', 5],
    ];

    /** Banquet dishes with a plate counter get the cut choice right before the plates (safe to run again). */
    public static function apply(): void
    {
        $items = DB::table('items')->join('categories', 'categories.id', '=', 'items.category_id')
            ->where('categories.slug', 'banquets')->pluck('items.id');
        foreach ($items as $itemId) {
            $plates = DB::table('item_addon_groups')->where('item_id', $itemId)->where('max_qty', '>', 0)->first();
            if (! $plates) continue;
            // what comes with every whole lamb or goat, added once to the dish description
            $d = DB::table('items')->where('id', $itemId)->first(['description_ar', 'description_en']);
            if (! str_contains((string) $d->description_ar, 'نفر رز')) {
                DB::table('items')->where('id', $itemId)->update([
                    'description_ar' => trim($d->description_ar.' '.self::COMES_WITH[0]),
                    'description_en' => trim($d->description_en.' '.self::COMES_WITH[1]),
                ]);
            }
            if ((int) $plates->max_qty > self::MAX_PLATES) {
                DB::table('item_addon_groups')->where('id', $plates->id)->update(['max_qty' => self::MAX_PLATES]);
            }
            if (DB::table('item_addon_groups')->where('item_id', $itemId)->where('name_ar', self::GROUP[0])->exists()) continue;
            DB::table('item_addon_groups')->where('item_id', $itemId)->where('sort', '>=', $plates->sort)->increment('sort');
            $now = now();
            $gid = DB::table('item_addon_groups')->insertGetId([
                'item_id' => $itemId, 'name_ar' => self::GROUP[0], 'name_en' => self::GROUP[1], 'multiple' => false, 'required' => true,
                'max_qty' => 0, 'sort' => $plates->sort, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (self::CUTS as $i => [$ar, $en, $max]) {
                DB::table('item_addons')->insert([
                    'item_addon_group_id' => $gid, 'name_ar' => $ar, 'name_en' => $en, 'price' => 0, 'max_plates' => $max,
                    'sort' => $i, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}

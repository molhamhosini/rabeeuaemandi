<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Extra rice portions sit right under the rice type, one counted choice per rice type
 * (owner's request 2026-12-16), so every extra portion says which rice it is.
 */
final class ExtraRice
{
    public const GROUP = ['نفر رز إضافي', 'Extra rice'];
    public const OLD = 'نفر رز إضافي';

    /** Move the old single "extra rice portion" from Extras into its own group after the rice type (safe to run again). */
    public static function apply(): void
    {
        $old = DB::table('item_addons')->join('item_addon_groups', 'item_addon_groups.id', '=', 'item_addons.item_addon_group_id')
            ->where('item_addons.name_ar', self::OLD)->where('item_addon_groups.name_ar', '!=', self::GROUP[0])
            ->get(['item_addons.id', 'item_addons.price', 'item_addon_groups.item_id']);
        foreach ($old as $o) {
            $rice = DB::table('item_addon_groups')->where('item_id', $o->item_id)
                ->where(fn ($q) => $q->where('name_ar', 'like', '%نوع الرز%')->orWhere('name_ar', 'like', '%نوع الأرز%'))->first();
            if (! $rice) continue;
            DB::table('item_addons')->where('id', $o->id)->delete();
            if (DB::table('item_addon_groups')->where('item_id', $o->item_id)->where('name_ar', self::GROUP[0])->exists()) continue;
            DB::table('item_addon_groups')->where('item_id', $o->item_id)->where('sort', '>', $rice->sort)->increment('sort');
            $now = now();
            $gid = DB::table('item_addon_groups')->insertGetId([
                'item_id' => $o->item_id, 'name_ar' => self::GROUP[0], 'name_en' => self::GROUP[1], 'multiple' => true, 'required' => false,
                'max_qty' => 0, 'sort' => $rice->sort + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach (DB::table('item_addons')->where('item_addon_group_id', $rice->id)->orderBy('sort')->get() as $i => $r) {
                DB::table('item_addons')->insert([
                    'item_addon_group_id' => $gid, 'name_ar' => $r->name_ar, 'name_en' => $r->name_en, 'price' => $o->price,
                    'sort' => $i, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}

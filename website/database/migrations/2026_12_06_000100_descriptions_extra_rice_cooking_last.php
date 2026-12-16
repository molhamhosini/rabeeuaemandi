<?php

use App\Support\MenuDescriptions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Owner's requests of 2026-12-06 on the live menu, without reseeding (that would undo the owner's edits):
// a description for every dish, an "extra rice portion" among the extras of meals that come with rice,
// and the cooking service shown last.
return new class extends Migration
{
    public function up(): void
    {
        MenuDescriptions::fill();

        [$ar, $en, $price] = DatabaseSeeder::EXTRA_RICE;
        $groups = DB::table('item_addon_groups')
            ->join('items', 'items.id', '=', 'item_addon_groups.item_id')
            ->where('item_addon_groups.name_en', 'Extras')
            ->where('items.name_en', 'not like', '% (no rice)')
            // dishes that already have extra rice by type (2026-12-16) keep it
            ->whereNotExists(fn ($q) => $q->from('item_addon_groups as x')->whereColumn('x.item_id', 'items.id')->where('x.name_en', 'Extra rice'))
            ->pluck('item_addon_groups.id');
        foreach ($groups as $gid) {
            if (DB::table('item_addons')->where('item_addon_group_id', $gid)->where('name_en', $en)->exists()) continue;
            DB::table('item_addons')->insert([
                'item_addon_group_id' => $gid, 'name_ar' => $ar, 'name_en' => $en, 'price' => $price,
                'sort' => (int) DB::table('item_addons')->where('item_addon_group_id', $gid)->max('sort') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $last = (int) DB::table('categories')->max('sort');
        DB::table('categories')->where('slug', 'cooking-service')->where('sort', '<', $last)->update(['sort' => $last + 1]);
    }

    public function down(): void
    {
        DB::table('item_addons')->where('name_en', DatabaseSeeder::EXTRA_RICE[1])->delete();
    }
};

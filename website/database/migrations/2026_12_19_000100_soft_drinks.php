<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Each soft drink becomes its own dish with its own can photo (owner's photos, 2026-12-19),
 * so a customer adds it in one tap and the owner can hide one flavour when it runs out.
 * They copy the price, branches and section of "Cold Drinks", which is then hidden (not deleted).
 */
return new class extends Migration
{
    public const DRINKS = [
        ['بيبسي', 'Pepsi', 'drink-pepsi'],
        ['كوكاكولا', 'Coca-Cola', 'drink-coca-cola'],
        ['كوكاكولا لايت', 'Coca-Cola Light', 'drink-coca-cola-light'],
        ['سفن أب', '7UP', 'drink-7up'],
        ['سبرايت', 'Sprite', 'drink-sprite'],
        ['ماونتن ديو', 'Mountain Dew', 'drink-mountain-dew'],
        ['فانتا برتقال', 'Fanta Orange', 'drink-fanta-orange'],
        ['فانتا فراولة', 'Fanta Strawberry', 'drink-fanta-strawberry'],
        ['فانتا حمضيات', 'Fanta Citrus', 'drink-fanta-citrus'],
    ];

    public function up(): void
    {
        $cold = DB::table('items')->where('name_en', 'Cold Drinks')->first();
        if (! $cold || DB::table('items')->where('name_en', 'Pepsi')->exists()) return;
        $n = count(self::DRINKS);
        DB::table('items')->where('category_id', $cold->category_id)->where('sort', '>', $cold->sort)->increment('sort', $n);
        $now = now();
        foreach (self::DRINKS as $i => [$ar, $en, $img]) {
            DB::table('items')->insert([
                'category_id' => $cold->category_id, 'name_ar' => $ar, 'name_en' => $en,
                'description_ar' => 'مشروب غازي بارد في علبة.', 'description_en' => 'A cold soft drink in a can.',
                'price' => $cold->price, 'image' => "images/menu/$img.webp",
                'is_active' => true, 'is_featured' => false, 'free_delivery' => $cold->free_delivery ?? false,
                'branch_ids' => $cold->branch_ids, 'sort' => $cold->sort + 1 + $i, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        // the combined card is hidden for good; the owner can show it again from the menu page
        DB::table('items')->where('id', $cold->id)->update(['is_active' => false, 'hidden_until' => null, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('items')->whereIn('name_en', array_column(self::DRINKS, 1))->delete();
        DB::table('items')->where('name_en', 'Cold Drinks')->update(['is_active' => true]);
    }
};

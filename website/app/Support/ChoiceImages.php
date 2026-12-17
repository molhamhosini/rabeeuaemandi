<?php

namespace App\Support;

/**
 * Pictures shown beside a dish's choices in the app (rice type, extras).
 * Matched by the Arabic name, so they survive the admin re-saving a dish's choices.
 * A choice with no picture here shows none; a dish option (size/type) falls back to the dish photo.
 */
class ChoiceImages
{
    public const ADDONS = [
        'مندي' => 'images/menu/rice-mandi.webp',
        'بخاري' => 'images/menu/rice-bukhari.webp',
        'زربيان' => 'images/menu/rice-zirbyan.webp',
        'كبسة' => 'images/menu/rice-kabsah.webp',
        'بشاور' => 'images/menu/rice-beshawer.webp',
        'نفر رز إضافي' => 'images/menu/rice-mandi.webp',
        'روب إضافي' => 'images/menu/yogurt.webp',
        'سلطة إضافية' => 'images/menu/salad-arabic.webp',
        // lamb cuts (stand-in photos until the owner sends their own)
        'غوزي' => 'images/menu/cooking-service.webp',
        'مفطح' => 'images/menu/banquet.webp',
        'عربي بالطول' => 'images/menu/lamb-platter.webp',
        'عولقي' => 'images/menu/lamb-hashi.webp',
        'مفاصل' => 'images/menu/lamb-mandi.webp',
    ];

    /** Most plates that have a picture (images/menu/plates-N.webp). */
    public const PLATES = 5;

    /** Pictures of 1 to N plates, for a plates counter shown as picture choices; none past PLATES. */
    public static function plates(int $max): array
    {
        if ($max < 1 || $max > self::PLATES) return [];
        return array_map(fn ($n) => asset(self::uploaded(self::platesKey($n)) ?? "images/menu/plates-$n.webp"), range(1, $max));
    }

    /** Settings key of the owner's own picture for a choice (by its Arabic name, shared by every dish). */
    public static function choiceKey(string $nameAr): string
    {
        return 'img.choice.'.md5(trim($nameAr));
    }

    public static function platesKey(int $n): string
    {
        return 'img.plates.'.$n;
    }

    /** A picture the owner uploaded in the admin, or null. */
    public static function uploaded(string $key): ?string
    {
        $v = \App\Models\Setting::get($key);
        return is_string($v) && $v !== '' ? $v : null;
    }

    /** The picture a choice shows now (owner's upload first), as a URL, or null. */
    public static function current(string $nameAr): ?string
    {
        $path = self::uploaded(self::choiceKey($nameAr)) ?? self::ADDONS[trim($nameAr)] ?? null;
        return $path ? asset($path) : null;
    }

    public static function addon(string $nameAr, ?string $dishImage = null, bool $counter = false): ?string
    {
        $path = self::uploaded(self::choiceKey($nameAr)) ?? self::ADDONS[trim($nameAr)] ?? null;
        if ($path) return asset($path);
        // a counter (number of plates) shows the dish itself
        return $counter ? $dishImage : null;
    }
}

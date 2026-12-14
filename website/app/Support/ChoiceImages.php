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
    ];

    public static function addon(string $nameAr, ?string $dishImage = null, bool $counter = false): ?string
    {
        $path = self::ADDONS[trim($nameAr)] ?? null;
        if ($path) return asset($path);
        // a counter (number of plates) shows the dish itself
        return $counter ? $dishImage : null;
    }
}

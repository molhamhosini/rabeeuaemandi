<?php

namespace App\Support;

use App\Models\Setting;

/**
 * What the owner sets on Admin > "الإعلان والفيديو": the home video, and an announcement picture
 * the app shows when it opens (an offer, something new) and keeps under the bell icon.
 */
final class Promo
{
    public const DEFAULT_VIDEO = 'images/brand/hero.mp4';

    /** The home video: the owner's upload, or the built-in one. */
    public static function videoPath(): string
    {
        $v = Setting::get('media.hero_video');
        return is_string($v) && $v !== '' ? $v : self::DEFAULT_VIDEO;
    }

    public static function videoUrl(): string
    {
        return asset(self::videoPath());
    }

    public static function customVideo(): bool
    {
        return self::videoPath() !== self::DEFAULT_VIDEO;
    }

    /** The announcement for the app, or null when it is off or has no picture. */
    public static function forApp(): ?array
    {
        $img = Setting::get('promo.image');
        if (! Setting::get('promo.on', false) || ! is_string($img) || $img === '') return null;
        return [
            // changes whenever the owner saves a new announcement, so the app shows it again
            'id' => (int) Setting::get('promo.id', 0),
            'image' => asset($img),
            'title' => ['ar' => (string) Setting::get('promo.title_ar', ''), 'en' => (string) Setting::get('promo.title_en', '')],
            'text' => ['ar' => (string) Setting::get('promo.text_ar', ''), 'en' => (string) Setting::get('promo.text_en', '')],
        ];
    }
}

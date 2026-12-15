<?php

namespace App\Support;

use App\Models\Setting;

/** Policy pages (terms, refunds, payment, privacy, account deletion) for the site and the app. The owner edits them in Admin > Pages. */
final class Pages
{
    public const SLUGS = ['terms', 'refund', 'payment', 'privacy', 'delete'];

    /** Site address of each page. */
    public const PATHS = ['terms' => 'terms', 'refund' => 'refund-policy', 'payment' => 'payment-policy', 'privacy' => 'privacy-policy', 'delete' => 'delete-account'];

    /** ['title' => ..., 'body' => ...] in the given language: the owner's text, or the default one. */
    public static function get(string $slug, ?string $locale = null): array
    {
        $locale = ($locale ?? app()->getLocale()) === 'en' ? 'en' : 'ar';
        $own = fn ($f) => trim((string) Setting::get("page.$slug.$f.$locale", ''));
        return [
            'title' => $own('title') ?: __("pages.$slug.title", [], $locale),
            'body' => $own('body') ?: __("pages.$slug.body", [], $locale),
        ];
    }

    /** The body split into paragraphs; lines starting with "•" are list items. */
    public static function blocks(string $body): array
    {
        $out = [];
        foreach (preg_split('/\R{2,}/u', trim($body)) as $para) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $para))));
            $head = $lines && ! str_starts_with($lines[0], '•') && count($lines) > 1 ? array_shift($lines) : null;
            $items = array_map(fn ($l) => ltrim($l, '• '), array_filter($lines, fn ($l) => str_starts_with($l, '•')));
            $text = array_filter($lines, fn ($l) => ! str_starts_with($l, '•'));
            $out[] = ['head' => $head, 'text' => implode("\n", $text), 'items' => array_values($items)];
        }
        return $out;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Services\OrderService;

class MenuController extends Controller
{
    /** [{slug, title, body, url}] for the account page of the app. */
    public function pages()
    {
        return collect(\App\Support\Pages::SLUGS)->map(fn ($s) => ['slug' => $s] + \App\Support\Pages::get($s)
            + ['url' => url(\App\Support\Pages::PATHS[$s])])->values();
    }

    public function config()
    {
        return [
            'currency' => 'AED',
            'card_payment' => OrderService::cardEnabled(),
            'whatsapp_payment' => in_array('whatsapp', OrderService::paymentMethods(), true),
            // the methods to offer, in order: card, cash (on delivery or pickup), whatsapp
            'payment_methods' => OrderService::paymentMethods(),
            // extra AED added to the total when paying cash (0 = none)
            'cash_fee' => OrderService::cashFee(),
            'online_only' => OrderService::onlineOnlyRule(),
            'delivery' => \App\Services\DeliveryService::rules(),
            // false while the owner has paused new orders from the admin
            'taking_orders' => ! \App\Models\Setting::ordersPaused(),
            // ordering hours in Abu Dhabi time, and how far ahead banquets can be booked
            'hours' => OrderService::hours(),
            'hero_video' => \App\Support\Promo::videoUrl(),
            // true when the owner uploaded their own video (the app streams it instead of its built-in copy)
            'hero_custom' => \App\Support\Promo::customVideo(),
            // announcement picture shown when the app opens and under the bell icon (null = none)
            'promo' => \App\Support\Promo::forApp(),
            'logo' => asset('images/brand/logo.png'),
            'instagram' => 'https://instagram.com/rabeeemaratmandi',
            // this server has customer accounts (sign in with a code); older servers lack it
            // sign-in shows in the app only once codes can reach phones (MSG91 keys set, or a test code locally)
            'accounts' => config('otp.driver') === 'msg91' ? filled(config('otp.msg91.auth_key')) && filled(config('otp.msg91.template_id')) : filled(config('otp.test_code')),
            // points and first-order discount rules (set in Admin > Settings)
            'loyalty' => \App\Services\LoyaltyService::forApp(null),
        ];
    }

    public function branches()
    {
        return Branch::active()->with(['areas' => fn ($q) => $q->where('is_active', true)])->get()->map(fn ($b) => [
            'id' => $b->id,
            'slug' => $b->slug,
            'name' => ['ar' => $b->name_ar, 'en' => $b->name_en],
            'address' => ['ar' => $b->address_ar, 'en' => $b->address_en],
            'phones' => $b->phones,
            'whatsapp' => $b->whatsapp,
            'map_url' => $b->map_url,
            'delivery_fee' => (float) $b->delivery_fee,
            // false while the branch has stopped delivering meals (pickup still works; banquets still deliver)
            'meal_delivery' => ! \App\Models\Setting::deliveryOff($b->id),
            'location' => $b->lat !== null ? ['lat' => (float) $b->lat, 'lng' => (float) $b->lng] : null,
            // the areas this branch delivers to
            'areas' => $b->areas->map(fn ($a) => ['id' => $a->id, 'name' => ['ar' => $a->name_ar, 'en' => $a->name_en],
                'delivery_fee' => \App\Services\DeliveryService::areaFee($b, $a)])->values(),
        ]);
    }

    public function menu()
    {
        return Category::active()->with('activeItems.options', 'activeItems.addonGroups.addons')->get()->map(fn ($c) => [
            'id' => $c->id,
            'slug' => $c->slug,
            'name' => ['ar' => $c->name_ar, 'en' => $c->name_en],
            'note' => ['ar' => $c->note_ar, 'en' => $c->note_en],
            'items' => $c->activeItems->map->toApi()->values(),
        ]);
    }
}

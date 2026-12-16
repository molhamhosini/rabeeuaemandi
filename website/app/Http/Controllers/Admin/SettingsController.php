<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Setting;
use Illuminate\Http\Request;

/** Owner settings: ordering hours, notice per section, payment methods, receipt printer. */
class SettingsController extends Controller
{
    public function index()
    {
        return view('admin.settings', [
            'hours' => [
                'open' => config('restaurant.open'), 'last' => config('restaurant.last'),
                'meal_minutes' => (int) config('restaurant.meal_minutes'), 'book_days' => (int) config('restaurant.book_days'),
            ],
            'categories' => Category::orderBy('sort')->get(),
            'pay' => [
                'cash' => (bool) Setting::get('pay.cash', false),
                'whatsapp' => (bool) Setting::get('pay.whatsapp', true),
                'card' => (bool) Setting::get('pay.card', true),
            ],
            'cash_fee' => \App\Services\OrderService::cashFee(),
            'online_only' => \App\Services\OrderService::onlineOnlyRule(),
            'stripe' => filled(config('services.stripe.secret')),
            'stripe_keys' => self::stripeKeys(),
            'stripe_webhook_url' => route('stripe.webhook'),
            'receipt' => self::receipt(),
            'loyalty' => \App\Services\LoyaltyService::points(),
            'first' => \App\Services\LoyaltyService::firstOrder(),
            'review_phone' => ($p = Setting::get('review.phone')) ? '0'.substr($p, 3) : '',
            'review_code_saved' => (bool) Setting::reviewCode(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'open' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'last' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'meal_minutes' => 'required|integer|min:0|max:240',
            'book_days' => 'required|integer|min:0|max:90',
            'lead' => 'array',
            'lead.*' => 'nullable|integer|min:0|max:72',
            'pay' => 'array',
            'cash_fee' => 'nullable|numeric|min:0|max:100',
            'online_only_meals' => 'nullable|integer|min:0|max:100',
            'stripe_key' => ['nullable', 'string', 'max:255', 'regex:/^pk_(test|live)_[A-Za-z0-9]+$/'],
            'stripe_secret' => ['nullable', 'string', 'max:255', 'regex:/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255', 'regex:/^whsec_[A-Za-z0-9]+$/'],
            'paper' => 'required|in:80,58',
            'receipt_footer' => 'nullable|string|max:200',
            'auto_print' => 'nullable|boolean',
            'loyalty_earn' => 'nullable|numeric|min:0|max:100',
            'loyalty_value' => 'nullable|numeric|min:0|max:100',
            'loyalty_min' => 'nullable|integer|min:0|max:1000000',
            'loyalty_max_percent' => 'nullable|integer|min:0|max:100',
            'first_type' => 'nullable|in:percent,fixed',
            'first_value' => 'nullable|numeric|min:0|max:10000',
            'first_max' => 'nullable|numeric|min:0|max:10000',
            'first_min' => 'nullable|numeric|min:0|max:100000',
            'review_phone' => 'nullable|string|max:25',
            'review_code' => 'nullable|digits:6',
        ]);
        $reviewPhone = filled($data['review_phone'] ?? null) ? \App\Models\Customer::normalizePhone($data['review_phone']) : null;
        if (filled($data['review_phone'] ?? null) && ! $reviewPhone) {
            return back()->withErrors(['review_phone' => __('admin.set.review_bad_phone')])->withInput();
        }
        if (($data['first_type'] ?? 'percent') === 'percent' && (float) ($data['first_value'] ?? 0) > 100) {
            return back()->withErrors(['first_value' => __('admin.set.percent_max')])->withInput();
        }
        // choices go every 30 minutes, so the times must be on the hour or half hour
        foreach (['open', 'last'] as $k) {
            if ((int) substr($data[$k], 3) % 30 !== 0) {
                return back()->withErrors(['open' => __('admin.set.half_hour')])->withInput();
            }
        }
        if ($data['last'] <= $data['open']) {
            return back()->withErrors(['open' => __('admin.set.last_after_open')])->withInput();
        }
        $stripe = $this->stripeInput($request);
        if ($stripe['key'] && $stripe['secret'] && self::mode($stripe['key']) !== self::mode($stripe['secret'])) {
            return back()->withErrors(['stripe_key' => __('admin.set.stripe_mode_mismatch')])->withInput();
        }
        $pay = collect(Setting::PAYMENTS)->mapWithKeys(fn ($m) => [$m => (bool) ($data['pay'][$m] ?? false)]);
        if (! $pay->contains(true)) {
            return back()->withErrors(['pay' => __('admin.set.one_payment')])->withInput();
        }

        foreach (Setting::HOURS as $k) Setting::put('hours.'.$k, $data[$k]);
        foreach ($pay as $m => $on) Setting::put('pay.'.$m, $on);
        Setting::put('pay.cash_fee', round((float) ($data['cash_fee'] ?? 0), 2));
        Setting::put('pay.online_only', $request->boolean('online_only'));
        Setting::put('pay.online_only_meals', (int) ($data['online_only_meals'] ?? 5));
        if ($request->boolean('stripe_clear')) {
            foreach (array_keys(Setting::STRIPE) as $k) Setting::putStripe($k, null);
        } else {
            // an empty box keeps the saved key, so the owner never has to type the secret again
            foreach ($stripe as $k => $v) if ($v) Setting::putStripe($k, $v);
        }
        foreach ($data['lead'] ?? [] as $id => $h) {
            Category::whereKey($id)->update(['lead_hours' => (int) $h]);
        }
        Setting::put('receipt.paper', (int) $data['paper']);
        Setting::put('receipt.footer', (string) ($data['receipt_footer'] ?? ''));
        Setting::put('receipt.auto_print', $request->boolean('auto_print'));

        // points and first-order discount for signed-in app customers
        if ($request->has('loyalty_earn')) {
            Setting::put('loyalty.enabled', $request->boolean('loyalty_enabled'));
            Setting::put('loyalty.earn_per_aed', (float) $data['loyalty_earn']);
            Setting::put('loyalty.point_value', (float) $data['loyalty_value']);
            Setting::put('loyalty.min_redeem', (int) $data['loyalty_min']);
            Setting::put('loyalty.max_percent', (int) $data['loyalty_max_percent']);
        }
        if ($request->has('first_value')) {
            Setting::put('first_order.enabled', $request->boolean('first_enabled'));
            Setting::put('first_order.type', $data['first_type'] ?? 'percent');
            Setting::put('first_order.value', (float) $data['first_value']);
            Setting::put('first_order.max', (float) ($data['first_max'] ?? 0));
            Setting::put('first_order.min_subtotal', (float) ($data['first_min'] ?? 0));
        }

        // Google Play review sign-in (an empty code box keeps the saved code)
        if ($request->boolean('review_clear')) {
            Setting::put('review.phone', null);
            Setting::put('review.code', null);
        } elseif ($request->has('review_phone')) {
            Setting::put('review.phone', $reviewPhone);
            if (filled($data['review_code'] ?? null)) Setting::put('review.code', \Illuminate\Support\Facades\Crypt::encryptString($data['review_code']));
        }

        return back()->with('ok', __('site.admin.saved'));
    }

    /**
     * "Check connection" button: asks Stripe who the secret key belongs to.
     * Uses the secret typed in the box if there is one (before saving), otherwise the saved one.
     */
    public function stripeTest(Request $request)
    {
        $secret = $this->stripeInput($request)['secret'] ?: config('services.stripe.secret');
        if (! $secret) {
            return back()->withErrors(['stripe_secret' => __('admin.set.stripe_no_secret')])->withInput();
        }
        try {
            $res = \Illuminate\Support\Facades\Http::withToken($secret)->timeout(15)->get('https://api.stripe.com/v1/account');
        } catch (\Throwable) {
            return back()->withErrors(['stripe_secret' => __('admin.set.stripe_unreachable')])->withInput();
        }
        if (! $res->successful()) {
            return back()->withErrors(['stripe_secret' => __('admin.set.stripe_bad_key')])->withInput();
        }
        $a = $res->json();
        $name = $a['settings']['dashboard']['display_name'] ?? $a['business_profile']['name'] ?? $a['email'] ?? $a['id'] ?? '';
        $msg = __('admin.set.stripe_ok', ['name' => $name, 'mode' => __('admin.set.stripe_mode_'.self::mode($secret))]);
        if (array_key_exists('charges_enabled', $a) && ! $a['charges_enabled']) $msg .= ' '.__('admin.set.stripe_charges_off');

        return back()->with('ok', $msg)->withInput();
    }

    /** The Stripe boxes as typed (trimmed; empty = keep the saved key). */
    private function stripeInput(Request $request): array
    {
        return collect(Setting::STRIPE)->map(fn ($_, $k) => trim((string) $request->input('stripe_'.$k, '')) ?: null)->all();
    }

    /** test or live, from the key's prefix (pk_test_..., sk_live_...). */
    private static function mode(string $key): string
    {
        return str_contains(substr($key, 0, 8), '_live') ? 'live' : 'test';
    }

    /** What the admin page shows about each Stripe key: never the secret itself, only its last 4 characters. */
    public static function stripeKeys(): array
    {
        $out = [];
        foreach (Setting::STRIPE as $k => $secret) {
            $v = config('services.stripe.'.$k);
            $out[$k] = filled($v) ? [
                'masked' => $secret ? substr($v, 0, strpos($v, '_', 3) + 1).'••••'.substr($v, -4) : $v,
                'from' => Setting::stripe($k) ? 'admin' : 'env',
            ] : null;
        }
        $out['mode'] = $out['secret'] ? self::mode(config('services.stripe.secret')) : null;
        return $out;
    }

    /** Receipt printer settings: paper width in mm, a line at the bottom, print when accepting. */
    public static function receipt(): array
    {
        return [
            'paper' => (int) Setting::get('receipt.paper', 80),
            'footer' => (string) Setting::get('receipt.footer', ''),
            'auto_print' => (bool) Setting::get('receipt.auto_print', false),
        ];
    }
}

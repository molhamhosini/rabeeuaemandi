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
            'stripe' => filled(config('services.stripe.secret')),
            'receipt' => self::receipt(),
            'loyalty' => \App\Services\LoyaltyService::points(),
            'first' => \App\Services\LoyaltyService::firstOrder(),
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
        ]);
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
        $pay = collect(Setting::PAYMENTS)->mapWithKeys(fn ($m) => [$m => (bool) ($data['pay'][$m] ?? false)]);
        if (! $pay->contains(true)) {
            return back()->withErrors(['pay' => __('admin.set.one_payment')])->withInput();
        }

        foreach (Setting::HOURS as $k) Setting::put('hours.'.$k, $data[$k]);
        foreach ($pay as $m => $on) Setting::put('pay.'.$m, $on);
        Setting::put('pay.cash_fee', round((float) ($data['cash_fee'] ?? 0), 2));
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

        return back()->with('ok', __('site.admin.saved'));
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

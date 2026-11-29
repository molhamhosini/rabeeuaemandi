<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPoint;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Points and the first-order discount, both for signed-in app customers and both set by the
 * owner in Admin > Settings.
 *
 * Points: a completed order earns `earn_per_aed` points for each dirham paid (after
 * discounts, without delivery). Each point is worth `point_value` AED when spent; spending
 * starts from `min_redeem` points and can cover at most `max_percent` % of the food.
 * First order: `type` percent or fixed `value`, with a cap (`max`) for percent and a minimum
 * food amount (`min_subtotal`).
 */
class LoyaltyService
{
    public static function points(): array
    {
        return [
            'enabled' => (bool) Setting::get('loyalty.enabled', false),
            'earn_per_aed' => (float) Setting::get('loyalty.earn_per_aed', 1),
            'point_value' => (float) Setting::get('loyalty.point_value', 0.05),
            'min_redeem' => (int) Setting::get('loyalty.min_redeem', 100),
            'max_percent' => (int) Setting::get('loyalty.max_percent', 50),
        ];
    }

    public static function firstOrder(): array
    {
        return [
            'enabled' => (bool) Setting::get('first_order.enabled', false),
            'type' => (string) Setting::get('first_order.type', 'percent'),
            'value' => (float) Setting::get('first_order.value', 10),
            'max' => (float) Setting::get('first_order.max', 0), // 0 = no cap
            'min_subtotal' => (float) Setting::get('first_order.min_subtotal', 0),
        ];
    }

    public static function balance(Customer $c): int
    {
        return (int) $c->points()->sum('points');
    }

    /** True while the customer has no order that went through (cancelled ones do not count). */
    public static function isFirstOrder(?Customer $c): bool
    {
        return $c !== null && ! $c->orders()->where('status', '!=', 'cancelled')->exists();
    }

    /** The first-order discount in AED for this food amount, or 0. */
    public static function firstOrderDiscount(?Customer $c, float $subtotal): float
    {
        $f = self::firstOrder();
        if (! $f['enabled'] || $f['value'] <= 0 || ! self::isFirstOrder($c) || $subtotal < $f['min_subtotal']) return 0;
        $d = $f['type'] === 'fixed' ? $f['value'] : $subtotal * $f['value'] / 100;
        if ($f['type'] !== 'fixed' && $f['max'] > 0) $d = min($d, $f['max']);
        return round(min($d, $subtotal), 2);
    }

    /**
     * How many of the wanted points can be spent on this order, and what they are worth:
     * [points, AED]. Spends nothing below the minimum or past the cap.
     */
    public static function redeem(?Customer $c, int $wanted, float $food): array
    {
        $p = self::points();
        if (! $c || ! $p['enabled'] || $wanted <= 0 || $p['point_value'] <= 0) return [0, 0.0];
        $have = self::balance($c);
        $pts = min($wanted, $have);
        if ($pts < $p['min_redeem']) return [0, 0.0];
        $cap = $food * $p['max_percent'] / 100;
        $pts = min($pts, (int) floor($cap / $p['point_value'] + 1e-9));
        if ($pts < $p['min_redeem']) return [0, 0.0];
        return [$pts, round($pts * $p['point_value'], 2)];
    }

    /** Points a paid amount earns. */
    public static function earnFor(float $paid): int
    {
        $p = self::points();
        return $p['enabled'] ? (int) floor($paid * $p['earn_per_aed'] + 1e-9) : 0;
    }

    /**
     * Called whenever an order's status changes: a completed order earns its points (once);
     * a cancelled order gives back the points it spent and takes back what it earned.
     */
    public static function onStatus(Order $order): void
    {
        if (! $order->customer_id) return;
        DB::transaction(function () use ($order) {
            $order->refresh();
            if ($order->status === 'completed' && $order->points_earned === null) {
                $earn = self::earnFor((float) $order->subtotal - (float) $order->discount - (float) $order->points_value);
                $order->forceFill(['points_earned' => $earn])->save();
                if ($earn > 0) CustomerPoint::create(['customer_id' => $order->customer_id, 'order_id' => $order->id, 'points' => $earn, 'reason' => 'earn']);
            }
            if ($order->status === 'cancelled') {
                $done = CustomerPoint::where('order_id', $order->id)->whereIn('reason', ['refund', 'unearn'])->exists();
                if ($done) return;
                if ($order->points_used > 0) {
                    CustomerPoint::create(['customer_id' => $order->customer_id, 'order_id' => $order->id, 'points' => $order->points_used, 'reason' => 'refund']);
                }
                if ($order->points_earned > 0) {
                    CustomerPoint::create(['customer_id' => $order->customer_id, 'order_id' => $order->id, 'points' => -$order->points_earned, 'reason' => 'unearn']);
                }
            }
        });
    }

    /** What the app shows: the rules, plus this customer's balance and first-order offer. */
    public static function forApp(?Customer $c): array
    {
        $p = self::points();
        $f = self::firstOrder();
        return [
            'points' => $p + ($c ? ['balance' => self::balance($c)] : []),
            'first_order' => $f + ['eligible' => $c ? self::isFirstOrder($c) : true],
        ];
    }
}

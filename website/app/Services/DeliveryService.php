<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Setting;

/**
 * Delivery fee: the area's own fee (far areas), else the branch's fee.
 * Free when the order has a dish the owner marked "free delivery", or at least N meals.
 */
class DeliveryService
{
    /** Side dishes; they don't count as meals for free delivery. */
    public const SIDES = ['rice', 'salads', 'sweets', 'drinks'];

    /** Meals needed for free delivery (0 = this rule is off). */
    public static function freeMeals(): int
    {
        return max(0, (int) Setting::get('delivery.free_meals', 0));
    }

    /** What the site and the app need to show the fee before ordering. */
    public static function rules(): array
    {
        return [
            'free_meals' => self::freeMeals(),
            'side_categories' => Category::whereIn('slug', self::SIDES)->pluck('id')->all(),
        ];
    }

    /** Branches with their areas and fees, for the site checkout. */
    public static function forSite(): array
    {
        $rules = self::rules();
        return [
            'free_meals' => $rules['free_meals'],
            'sides' => $rules['side_categories'],
            // banquets and the cooking service still deliver when a branch stops meal delivery
            'big' => Category::whereIn('slug', \App\Services\OrderService::ONLINE_ALWAYS)->pluck('id')->all(),
            'branches' => Branch::active()->with(['areas' => fn ($q) => $q->where('is_active', true)->orderBy('sort')->orderBy('id')])->get()
                ->map(fn (Branch $b) => [
                    'id' => $b->id,
                    'fee' => self::areaFee($b, null),
                    'off' => \App\Models\Setting::deliveryOff($b->id),
                    'areas' => $b->areas->map(fn (Area $a) => ['id' => $a->id, 'name' => $a->tr('name'), 'fee' => self::areaFee($b, $a)])->values()->all(),
                ])->all(),
        ];
    }

    /** Does any delivery cost money? (Then the site stops promising free delivery everywhere.) */
    public static function anyFee(): bool
    {
        return Branch::active()->where('delivery_fee', '>', 0)->exists()
            || Area::where('is_active', true)->where('delivery_fee', '>', 0)->exists();
    }

    public static function areaFee(Branch $branch, ?Area $area): float
    {
        return round((float) ($area?->delivery_fee ?? $branch->delivery_fee), 2);
    }

    /**
     * @param bool $freeDish the order has a dish marked free delivery
     * @param int $meals main dishes in the order (sides not counted)
     */
    public static function fee(Branch $branch, ?Area $area, bool $freeDish, int $meals): float
    {
        if ($freeDish) return 0.0;
        $n = self::freeMeals();
        if ($n > 0 && $meals >= $n) return 0.0;
        return self::areaFee($branch, $area);
    }
}

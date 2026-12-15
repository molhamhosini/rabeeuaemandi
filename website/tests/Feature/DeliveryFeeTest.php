<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Branch;
use App\Models\Item;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Delivery fees per area (far areas), and the free-delivery rules: chosen dishes, or N meals. */
class DeliveryFeeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Branch $branch;
    private Area $near;
    private Area $far;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        Setting::put('pay.whatsapp', true);
        Setting::put('pay.online_only', false);
        $this->branch = Branch::orderBy('sort')->first();
        $this->branch->update(['delivery_fee' => 5]);
        $this->near = Area::create(['branch_id' => $this->branch->id, 'name_ar' => 'قريبة', 'name_en' => 'Near', 'is_active' => true]);
        $this->far = Area::create(['branch_id' => $this->branch->id, 'name_ar' => 'بعيدة', 'name_en' => 'Far', 'delivery_fee' => 15, 'is_active' => true]);
    }

    private function simple(string $slug): Item
    {
        return Item::whereDoesntHave('addonGroups', fn ($q) => $q->where('required', true))
            ->whereDoesntHave('options')->whereHas('category', fn ($q) => $q->where('slug', $slug))->firstOrFail();
    }

    private function fee(?Area $area, array $lines, string $fulfillment = 'delivery'): float
    {
        $res = $this->postJson('/api/v1/orders', [
            'branch_id' => $this->branch->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => $fulfillment, 'address' => 'Street 1', 'area_id' => $area?->id, 'payment_method' => 'whatsapp',
            'items' => array_map(fn ($l) => ['item_id' => $l[0]->id, 'quantity' => $l[1]], $lines),
        ])->assertCreated();
        return (float) Order::where('code', $res->json('order.code'))->value('delivery_fee');
    }

    public function test_far_areas_have_their_own_fee_and_others_use_the_branch_fee(): void
    {
        $lamb = $this->simple('lamb');
        $this->assertSame(15.0, $this->fee($this->far, [[$lamb, 1]]));
        $this->assertSame(5.0, $this->fee($this->near, [[$lamb, 1]]));
        $this->assertSame(0.0, $this->fee($this->far, [[$lamb, 1]], 'pickup'));
    }

    public function test_dishes_marked_free_delivery_make_the_whole_order_free(): void
    {
        $lamb = $this->simple('lamb');
        $chicken = $this->simple('chicken');
        $chicken->update(['free_delivery' => true]);
        $this->assertSame(0.0, $this->fee($this->far, [[$lamb, 1], [$chicken, 1]]));
        $this->assertSame(15.0, $this->fee($this->far, [[$lamb, 1]]));
    }

    public function test_enough_meals_make_delivery_free_and_sides_do_not_count(): void
    {
        Setting::put('delivery.free_meals', 5);
        $lamb = $this->simple('lamb');
        $drink = $this->simple('drinks');
        $this->assertSame(15.0, $this->fee($this->far, [[$lamb, 4], [$drink, 3]]));
        $this->assertSame(0.0, $this->fee($this->far, [[$lamb, 5]]));
    }

    public function test_the_api_tells_the_app_the_fees_and_rules(): void
    {
        Setting::put('delivery.free_meals', 5);
        $this->simple('chicken')->update(['free_delivery' => true]);
        $this->getJson('/api/v1/config')->assertJsonPath('delivery.free_meals', 5);
        $areas = collect($this->getJson('/api/v1/branches')->json('data') ?? $this->getJson('/api/v1/branches')->json())
            ->firstWhere('id', $this->branch->id)['areas'];
        $this->assertEquals(15, collect($areas)->firstWhere('id', $this->far->id)['delivery_fee']);
        $this->assertEquals(5, collect($areas)->firstWhere('id', $this->near->id)['delivery_fee']);
    }

    public function test_admin_manages_areas_and_free_delivery_rules(): void
    {
        $this->actingAs(User::where('is_admin', true)->first());
        $this->get(route('admin.areas'))->assertOk()->assertSee('بعيدة')->assertSee(__('admin.ar.free_title'));
        $other = Branch::where('id', '!=', $this->branch->id)->first();

        $this->put(route('admin.areas.update'), [
            'areas' => [
                $this->far->id => ['name_ar' => 'بعيدة جدًا', 'name_en' => 'Very far', 'fee' => '20', 'branch_id' => $this->branch->id, 'active' => '1'],
                $this->near->id => ['name_ar' => 'قريبة', 'name_en' => 'Near', 'fee' => '', 'branch_id' => $other->id],
            ],
            'new' => [['name_ar' => 'جديدة', 'name_en' => '', 'fee' => '10', 'branch_id' => $this->branch->id], ['name_ar' => '', 'branch_id' => $this->branch->id]],
        ])->assertRedirect();
        $this->assertEquals(20, $this->far->fresh()->delivery_fee);
        $this->assertSame('بعيدة جدًا', $this->far->fresh()->name_ar);
        $this->assertSame($other->id, $this->near->fresh()->branch_id);
        $this->assertFalse($this->near->fresh()->is_active);
        $this->assertNull($this->near->fresh()->delivery_fee);
        $new = Area::where('name_ar', 'جديدة')->firstOrFail();
        $this->assertEquals(10, $new->delivery_fee);
        $this->assertSame('جديدة', $new->name_en);

        $dish = $this->simple('fish');
        $this->put(route('admin.areas.rules'), ['free_meals' => 4, 'free_items' => [$dish->id]])->assertRedirect();
        $this->assertSame(4, \App\Services\DeliveryService::freeMeals());
        $this->assertTrue($dish->fresh()->free_delivery);
        $this->assertSame(1, Item::where('free_delivery', true)->count());
    }

    public function test_site_checkout_shows_areas_with_fees(): void
    {
        $this->get('/checkout')->assertOk()->assertSee('data-delivery', false)->assertSee(__('site.delivery_to_door'));
    }
}

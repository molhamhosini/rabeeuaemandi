<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerPoint;
use App\Models\Item;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        config(['otp.driver' => 'log', 'otp.test_code' => '123456']);
    }

    private function token(string $phone = '0501234567'): array
    {
        $this->postJson('/api/v1/auth/otp', ['phone' => $phone])->assertOk();
        $t = $this->postJson('/api/v1/auth/verify', ['phone' => $phone, 'code' => '123456'])->json('token');
        return ['Authorization' => 'Bearer '.$t];
    }

    /** 1 × Mandi Lamb (73 AED), pickup. */
    private function order(array $h, array $extra = []): array
    {
        $lamb = Item::where('name_en', 'Mandi Lamb')->first();
        return $this->postJson('/api/v1/orders', $extra + [
            'branch_id' => Branch::first()->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp', 'items' => [['item_id' => $lamb->id, 'quantity' => 1]],
        ], $h)->assertCreated()->json();
    }

    private function setStatus(string $code, string $status): void
    {
        $admin = User::where('is_admin', true)->first() ?? User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->patchJson(route('admin.orders.update', Order::where('code', $code)->first()), ['status' => $status])->assertOk();
    }

    public function test_first_order_discount_only_once_and_set_by_owner(): void
    {
        Setting::put('first_order.enabled', true);
        Setting::put('first_order.type', 'percent');
        Setting::put('first_order.value', 20);
        Setting::put('first_order.max', 10);
        $h = $this->token();
        $this->assertTrue($this->getJson('/api/v1/me', $h)->json('first_order'));

        // 20% of 73 = 14.6, capped at 10
        $first = $this->order($h);
        $this->assertEquals(10, $first['order']['discount']);
        $this->assertEquals(63, $first['order']['total']);
        $this->assertStringContainsString(rawurlencode('خصم أول طلب: -10 AED'), $first['redirect']);

        $second = $this->order($h);
        $this->assertEquals(0, $second['order']['discount']);
        $this->assertEquals(73, $second['order']['total']);

        // a cancelled first order does not use up the offer
        $h2 = $this->token('0509990000');
        $o = $this->order($h2, ['customer_phone' => '0509990000']);
        $this->setStatus($o['order']['code'], 'cancelled');
        $this->assertEquals(10, $this->order($h2, ['customer_phone' => '0509990000'])['order']['discount']);

        // guests never get it
        $guest = $this->order([]);
        $this->assertEquals(0, $guest['order']['discount']);
    }

    public function test_fixed_first_order_discount_and_minimum(): void
    {
        Setting::put('first_order.enabled', true);
        Setting::put('first_order.type', 'fixed');
        Setting::put('first_order.value', 15);
        Setting::put('first_order.min_subtotal', 100);
        $h = $this->token();
        $this->assertEquals(0, $this->order($h)['order']['discount']); // 73 < 100
        Customer::first()->orders()->delete();
        Setting::put('first_order.min_subtotal', 50);
        $this->assertEquals(15, $this->order($h)['order']['discount']);
    }

    public function test_points_are_earned_on_completion_spent_and_refunded(): void
    {
        Setting::put('loyalty.enabled', true);
        Setting::put('loyalty.earn_per_aed', 2);
        Setting::put('loyalty.point_value', 0.1);
        Setting::put('loyalty.min_redeem', 50);
        Setting::put('loyalty.max_percent', 50);
        $h = $this->token();

        $o = $this->order($h);
        $this->assertSame(0, $this->getJson('/api/v1/me', $h)->json('points'));
        $this->setStatus($o['order']['code'], 'completed');
        $this->assertSame(146, $this->getJson('/api/v1/me', $h)->json('points')); // 73 × 2
        // completing twice does not earn twice
        $this->setStatus($o['order']['code'], 'completed');
        $this->assertSame(146, $this->getJson('/api/v1/me', $h)->json('points'));

        // spend: wants 146, cap is 50% of 73 = 36.5 AED = 365 points, so all 146 = 14.6 AED
        $paid = $this->order($h, ['use_points' => 500]);
        $this->assertSame(146, $paid['order']['points_used']);
        $this->assertEquals(14.6, $paid['order']['points_value']);
        $this->assertEquals(58.4, $paid['order']['total']);
        $this->assertSame(0, $this->getJson('/api/v1/me', $h)->json('points'));

        // cancelling gives the points back
        $this->setStatus($paid['order']['code'], 'cancelled');
        $this->assertSame(146, $this->getJson('/api/v1/me', $h)->json('points'));
        $this->setStatus($paid['order']['code'], 'cancelled');
        $this->assertSame(146, $this->getJson('/api/v1/me', $h)->json('points'));

        // below the minimum nothing is spent
        $small = $this->order($h, ['use_points' => 30]);
        $this->assertSame(0, $small['order']['points_used']);

        $hist = $this->getJson('/api/v1/me/points', $h)->assertOk()->json();
        $this->assertSame(146, $hist['balance']);
        $this->assertSame(['earn', 'redeem', 'refund'], collect($hist['history'])->pluck('reason')->reverse()->values()->all());
    }

    public function test_points_cap_and_off_switch(): void
    {
        Setting::put('loyalty.enabled', true);
        Setting::put('loyalty.point_value', 1);
        Setting::put('loyalty.min_redeem', 1);
        Setting::put('loyalty.max_percent', 10);
        $h = $this->token();
        CustomerPoint::create(['customer_id' => Customer::first()->id, 'points' => 1000, 'reason' => 'adjust']);
        // 10% of 73 = 7.3 AED -> 7 points
        $this->assertSame(7, $this->order($h, ['use_points' => 1000])['order']['points_used']);

        Setting::put('loyalty.enabled', false);
        $this->assertSame(0, $this->order($h, ['use_points' => 1000])['order']['points_used']);
    }

    public function test_admin_settings_page_saves_points_and_first_order(): void
    {
        $admin = User::where('is_admin', true)->first() ?? User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee(__('admin.set.loyalty'));
        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'open' => '12:00', 'last' => '23:30', 'meal_minutes' => 30, 'book_days' => 30, 'pay' => ['whatsapp' => 1], 'paper' => 80,
            'loyalty_enabled' => 1, 'loyalty_earn' => 1, 'loyalty_value' => 0.05, 'loyalty_min' => 100, 'loyalty_max_percent' => 50,
            'first_enabled' => 1, 'first_type' => 'percent', 'first_value' => 15, 'first_max' => 20, 'first_min' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue((bool) Setting::get('loyalty.enabled'));
        $this->assertEquals(15, Setting::get('first_order.value'));
        $cfg = $this->getJson('/api/v1/config')->json('loyalty');
        $this->assertTrue($cfg['first_order']['enabled']);
        $this->assertEquals(0.05, $cfg['points']['point_value']);
    }
}

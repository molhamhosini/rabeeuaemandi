<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashFeeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        Setting::put('pay.cash', true);
        Setting::put('pay.whatsapp', true);
    }

    private function order(string $method)
    {
        $item = Item::whereDoesntHave('addonGroups', fn ($q) => $q->where('required', true))
            ->whereDoesntHave('options')->whereHas('category', fn ($q) => $q->where('lead_hours', 0))->firstOrFail();
        return $this->postJson('/api/v1/orders', [
            'branch_id' => Branch::first()->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => $method,
            'items' => [['item_id' => $item->id, 'quantity' => 2]],
        ]);
    }

    public function test_cash_orders_carry_the_fee_the_owner_set(): void
    {
        Setting::put('pay.cash_fee', 5);
        $this->getJson('/api/v1/config')->assertJsonPath('cash_fee', 5)->assertJsonPath('payment_methods', ['cash', 'whatsapp']);

        $cash = $this->order('cash')->assertCreated()->json('order');
        $this->assertEquals(5, $cash['payment_fee']);
        $this->assertEquals($cash['subtotal'] + 5, $cash['total']);

        // other payment methods pay no fee
        $wa = $this->order('whatsapp')->assertCreated()->json('order');
        $this->assertEquals(0, $wa['payment_fee']);
        $this->assertEquals($wa['subtotal'], $wa['total']);
    }

    public function test_no_fee_by_default_and_cash_can_be_switched_off(): void
    {
        $cash = $this->order('cash')->assertCreated()->json('order');
        $this->assertEquals($cash['subtotal'], $cash['total']);

        Setting::put('pay.cash', false);
        $this->order('cash')->assertStatus(422);
        $this->getJson('/api/v1/config')->assertJsonPath('payment_methods', ['whatsapp']);
    }
}

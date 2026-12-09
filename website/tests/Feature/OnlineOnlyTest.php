<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The owner's rule: banquets, cooking service, or more than 5 lamb/fish meals are paid online only. */
class OnlineOnlyTest extends TestCase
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

    private function simple(string $slug): Item
    {
        return Item::whereDoesntHave('addonGroups', fn ($q) => $q->where('required', true))
            ->whereDoesntHave('options')->whereHas('category', fn ($q) => $q->where('slug', $slug))->firstOrFail();
    }

    private function order(string $method, array $lines)
    {
        return $this->postJson('/api/v1/orders', [
            'branch_id' => Branch::first()->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => $method,
            'scheduled_at' => now()->timezone('Asia/Dubai')->addHours(5)->format('Y-m-d\TH:i'),
            // the first choice of each required group, so the dish itself is valid
            'items' => array_map(fn ($l) => ['item_id' => $l[0]->id, 'quantity' => $l[1],
                'addon_ids' => $l[0]->addonGroups->where('required', true)->map(fn ($g) => $g->addons->first()->id)->values()->all()], $lines),
        ]);
    }

    public function test_banquets_and_cooking_service_need_online_payment(): void
    {
        $banquet = $this->simple('banquets');
        $this->order('whatsapp', [[$banquet, 1]])->assertStatus(422)->assertJsonValidationErrors('payment_method');

        $cooking = Item::with('addonGroups.addons')->whereHas('category', fn ($q) => $q->where('slug', 'cooking-service'))->firstOrFail();
        $this->order('cash', [[$cooking, 1]])->assertStatus(422)->assertJsonValidationErrors('payment_method');
    }

    public function test_more_than_five_lamb_and_fish_meals_need_online_payment(): void
    {
        $lamb = $this->simple('lamb');
        $fish = $this->simple('fish');
        // 5 meals is fine, lamb and fish count together
        $this->order('cash', [[$lamb, 3], [$fish, 2]])->assertCreated();
        $this->order('whatsapp', [[$lamb, 3], [$fish, 3]])->assertStatus(422)
            ->assertJsonValidationErrors('payment_method')
            ->assertJsonPath('errors.payment_method.0', __('site.online_only', ['n' => 5]));
        // chicken does not count
        $chicken = $this->simple('chicken');
        $this->order('cash', [[$lamb, 5], [$chicken, 4]])->assertCreated();
    }

    public function test_the_owner_can_switch_the_rule_off_or_change_the_limit(): void
    {
        $lamb = $this->simple('lamb');
        Setting::put('pay.online_only_meals', 8);
        $this->order('cash', [[$lamb, 8]])->assertCreated();
        $this->order('cash', [[$lamb, 9]])->assertStatus(422);

        Setting::put('pay.online_only', false);
        $this->order('cash', [[$lamb, 9]])->assertCreated();
        $this->getJson('/api/v1/config')->assertJsonPath('online_only.on', false)->assertJsonPath('online_only.max_meals', 8);
    }

    public function test_config_tells_the_app_the_rule(): void
    {
        $cfg = $this->getJson('/api/v1/config')->assertOk()->json('online_only');
        $this->assertTrue($cfg['on']);
        $this->assertSame(5, $cfg['max_meals']);
        $this->assertCount(2, $cfg['always']);
        $this->assertCount(2, $cfg['counted']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemAddonGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiceOffTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        ItemAddonGroup::forgetHiddenRice();
    }

    private function riceChoices(): array
    {
        $names = [];
        foreach ($this->getJson('/api/v1/menu')->assertOk()->json() as $c) {
            foreach ($c['items'] as $i) foreach ($i['addon_groups'] as $g) {
                if ($g['name']['ar'] === 'نوع الرز') foreach ($g['addons'] as $a) $names[$a['name']['ar']] = true;
            }
        }
        return array_keys($names);
    }

    public function test_a_hidden_rice_dish_hides_that_rice_choice_in_every_meal(): void
    {
        $this->assertContains('مندي', $this->riceChoices());

        $owner = \App\Models\User::where('is_admin', true)->whereNull('branch_id')->first();
        $rice = Item::where('name_ar', 'أرز مندي')->firstOrFail();
        $this->actingAs($owner)->patch(route('admin.items.toggle', $rice))->assertRedirect();
        $this->assertFalse($rice->fresh()->is_active);

        $choices = $this->riceChoices();
        $this->assertNotContains('مندي', $choices);
        $this->assertContains('بخاري', $choices);
        $this->get('/menu')->assertOk()->assertDontSee('"name":"مندي"', false);

        // an order that still asks for it is refused
        $group = ItemAddonGroup::where('name_ar', 'نوع الرز')->whereHas('item', fn ($q) => $q->whereDoesntHave('options'))->with('addons', 'item')->firstOrFail();
        $mandi = $group->addons->firstWhere('name_ar', 'مندي');
        $other = $group->item->addonGroups()->where('required', true)->where('id', '!=', $group->id)->with('addons')->get()
            ->map(fn ($g) => $g->addons->first()->id)->all();
        $order = fn ($addon) => $this->postJson('/api/v1/orders', [
            'branch_id' => Branch::first()->id, 'customer_name' => 'Test', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp',
            'items' => [['item_id' => $group->item_id, 'quantity' => 1, 'addon_ids' => array_merge([$addon], $other)]],
        ]);
        $order($mandi->id)->assertStatus(422);
        $order($group->addons->firstWhere('name_ar', 'بخاري')->id)->assertCreated();

        // switching it back on brings it back
        $this->patch(route('admin.items.toggle', $rice))->assertRedirect();
        $this->assertContains('مندي', $this->riceChoices());
    }
}

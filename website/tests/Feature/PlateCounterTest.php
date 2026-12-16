<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemAddonGroup;
use App\Support\PlateCounter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlateCounterTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        // these tests cover banquet rules with WhatsApp orders; the online-only rule has its own test
        \App\Models\Setting::put('pay.online_only', false);
    }

    private function lamb(): Item
    {
        // the cooking service keeps 1 to 8 plates (a whole lamb in banquets goes up to 5, see LambCutTest)
        return Item::whereHas('category', fn ($q) => $q->where('slug', 'cooking-service'))
            ->whereHas('addonGroups', fn ($q) => $q->where('name_en', PlateCounter::GROUP[1]))
            ->with('addonGroups.addons')->firstOrFail();
    }

    /** Ids for every required group (first choice) plus $plates plates. */
    private function addonIds(Item $item, int $plates): array
    {
        $ids = [];
        foreach ($item->addonGroups as $g) {
            if ((int) $g->max_qty > 0) {
                $ids = array_merge($ids, array_fill(0, $plates, $g->addons->first()->id));
            } elseif ($g->required) {
                $ids[] = $g->addons->first()->id;
            }
        }
        return $ids;
    }

    private function order(Item $item, array $ids)
    {
        return $this->postJson('/api/v1/orders', [
            'branch_id' => Branch::first()->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp', 'scheduled_at' => now('Asia/Dubai')->addHours(5)->format('Y-m-d\TH:i'),
            'items' => [['item_id' => $item->id, 'quantity' => 1, 'addon_ids' => $ids, 'option_id' => $item->options()->value('id')]],
        ]);
    }

    public function test_banquets_get_a_plate_counter_instead_of_serving(): void
    {
        $this->assertSame(0, ItemAddonGroup::where('name_en', 'Serving')->count());
        $g = $this->lamb()->addonGroups->firstWhere('name_en', PlateCounter::GROUP[1]);
        $this->assertSame(8, $g->max_qty);
        $this->assertTrue($g->required);
        $this->assertSame(8, $g->toApi()['max_qty']);

        // running it again adds nothing
        $before = ItemAddonGroup::count();
        PlateCounter::apply();
        $this->assertSame($before, ItemAddonGroup::count());
    }

    public function test_one_to_eight_plates_are_accepted(): void
    {
        $item = $this->lamb();
        $this->order($item, $this->addonIds($item, 1))->assertCreated();
        $this->order($item, $this->addonIds($item, 8))->assertCreated()
            ->assertJsonFragment(['ar' => 'عدد الصحون: 8']);
    }

    public function test_more_than_eight_plates_or_none_are_refused(): void
    {
        $item = $this->lamb();
        $this->order($item, $this->addonIds($item, 9))->assertStatus(422);
        $this->order($item, $this->addonIds($item, 0))->assertStatus(422);
    }
}

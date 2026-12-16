<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryOffTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
    }

    private function order(Branch $b, string $slug, string $fulfillment)
    {
        $item = Item::whereDoesntHave('addonGroups', fn ($q) => $q->where('required', true))->whereDoesntHave('options')
            ->whereHas('category', fn ($q) => $q->where('slug', $slug))->first()
            ?? Item::whereHas('category', fn ($q) => $q->where('slug', $slug))->with('options', 'addonGroups.addons')->firstOrFail();
        $line = ['item_id' => $item->id, 'quantity' => 1];
        if ($item->options->isNotEmpty()) $line['option_id'] = $item->options->first()->id;
        $line['addon_ids'] = $item->addonGroups->where('required', true)->map(fn ($g) => $g->addons->first()->id)->values()->all();
        return $this->postJson('/api/v1/orders', [
            'branch_id' => $b->id, 'customer_name' => 'Test', 'customer_phone' => '0501234567', 'fulfillment' => $fulfillment,
            'address' => 'Villa 5', 'payment_method' => 'whatsapp', 'scheduled_at' => $slug === 'banquets' ? '2026-11-28T18:00' : null,
            'items' => [$line],
        ]);
    }

    public function test_a_branch_stops_meal_delivery_but_keeps_pickup_and_banquets(): void
    {
        $danah = Branch::orderBy('sort')->first();
        $other = Branch::where('id', '!=', $danah->id)->first();
        $staff = User::create(['name' => 'Staff', 'email' => 's@x.test', 'password' => 'secret123', 'is_admin' => true, 'branch_id' => $danah->id]);

        $this->actingAs($staff)->get('/admin/board')->assertOk()->assertSee(__('admin.delivery_is_on'));
        // a branch account can only switch its own branch, whatever it sends
        $this->post('/admin/delivery', ['off' => 1, 'branch_id' => $other->id])->assertRedirect();
        $this->assertTrue(Setting::deliveryOff($danah->id));
        $this->assertFalse(Setting::deliveryOff($other->id));
        $this->get('/admin/board')->assertSee(__('admin.delivery_is_off'));

        $this->assertFalse(collect($this->getJson('/api/v1/branches')->json())->firstWhere('id', $danah->id)['meal_delivery']);
        $this->order($danah, 'lamb', 'delivery')->assertStatus(422)->assertJsonValidationErrors('fulfillment');
        $this->order($danah, 'lamb', 'pickup')->assertCreated();
        $this->order($other, 'lamb', 'delivery')->assertCreated();
        Setting::put('pay.online_only', false); // banquets are card-only by default; card isn't set up in tests
        $this->order($danah, 'banquets', 'delivery')->assertCreated();

        $this->post('/admin/delivery', ['off' => 0])->assertRedirect();
        $this->order($danah, 'lamb', 'delivery')->assertCreated();

        // the owner switches any branch
        $owner = User::where('is_admin', true)->whereNull('branch_id')->first();
        $this->actingAs($owner)->post('/admin/delivery', ['off' => 1, 'branch_id' => $other->id])->assertRedirect();
        $this->assertTrue(Setting::deliveryOff($other->id));
    }
}

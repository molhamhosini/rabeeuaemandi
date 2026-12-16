<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Support\MenuDescriptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuExtrasPagesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_every_dish_has_a_description_in_both_languages(): void
    {
        $missing = Item::where(fn ($q) => $q->whereNull('description_ar')->orWhere('description_ar', '')->orWhereNull('description_en'))->pluck('name_en');
        $this->assertSame([], $missing->all());
        $this->assertStringContainsString('دون أرز', Item::where('name_en', 'Mandi Lamb (no rice)')->value('description_ar'));
    }

    public function test_meals_with_rice_offer_an_extra_rice_portion_and_no_rice_twins_do_not(): void
    {
        $groups = fn ($name) => Item::where('name_en', $name)->firstOrFail()->addonGroups()->orderBy('sort')->pluck('name_en')->all();
        // extra rice sits right under the rice type, one choice per rice type
        $this->assertSame(['Rice type', 'Extra rice', 'Extras'], $groups('Mandi Lamb'));
        $this->assertNotContains('Extra rice', $groups('Mandi Lamb (no rice)'));
        $lamb = Item::where('name_en', 'Mandi Lamb')->first();
        $this->assertEquals(
            $lamb->addonGroups()->where('name_en', 'Rice type')->first()->addons()->pluck('name_ar')->all(),
            $lamb->addonGroups()->where('name_en', 'Extra rice')->first()->addons()->pluck('name_ar')->all());
        $this->assertNotContains('Extra rice portion', $lamb->addonGroups()->where('name_en', 'Extras')->first()->addons()->pluck('name_en')->all());
    }

    public function test_cooking_service_is_last_on_the_menu(): void
    {
        $slugs = collect($this->getJson('/api/v1/menu')->assertOk()->json())->pluck('slug')->all();
        $this->assertSame('cooking-service', end($slugs));
    }

    public function test_migration_fills_live_data_without_touching_the_owners_text(): void
    {
        $lamb = Item::where('name_en', 'Mandi Lamb')->first();
        $lamb->update(['description_ar' => 'نص المالك']);
        Item::where('name_en', 'Madhbi Lamb')->update(['description_ar' => null, 'description_en' => null]);
        Item::where('name_en', 'Mandi')->update(['description_ar' => MenuDescriptions::OLD_BANQUET]);
        DB::table('item_addons')->where('name_en', 'Extra rice portion')->delete();
        Category::where('slug', 'cooking-service')->update(['sort' => 1]);

        (require database_path('migrations/2026_12_06_000100_descriptions_extra_rice_cooking_last.php'))->up();
        (require database_path('migrations/2026_12_06_000100_descriptions_extra_rice_cooking_last.php'))->up();

        $this->assertSame('نص المالك', $lamb->fresh()->description_ar);
        $this->assertNotEmpty(Item::where('name_en', 'Madhbi Lamb')->value('description_en'));
        $this->assertNotSame(MenuDescriptions::OLD_BANQUET, Item::where('name_en', 'Mandi')->value('description_ar'));
        // extra rice by type is kept, not added again to Extras
        $this->assertSame(0, DB::table('item_addons')->where('name_en', 'Extra rice portion')->count());
        $this->assertSame(1, Item::where('name_en', 'Mandi Lamb')->first()->addonGroups()->where('name_en', 'Extra rice')->count());
        $this->assertSame('cooking-service', Category::orderByDesc('sort')->value('slug'));
    }

    public function test_extra_rice_is_charged(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        $item = Item::where('name_en', 'Mandi Chicken')->with('addonGroups.addons')->first();
        $rice = $item->addonGroups->firstWhere('name_en', 'Extra rice')->addons->firstWhere('name_ar', 'بخاري');
        $order = $this->postJson('/api/v1/orders', [
            'branch_id' => \App\Models\Branch::first()->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp',
            'items' => [['item_id' => $item->id, 'quantity' => 1, 'addon_ids' => [$rice->id, $rice->id]]],
        ])->assertCreated()->json('order');
        $this->assertEquals(30 + 2 * 8, $order['subtotal']);
        $this->assertStringContainsString('نفر رز إضافي: بخاري ×2', json_encode($order, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_dish_note_reaches_the_order_details(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        $item = Item::where('name_en', 'Arabic Salad')->first();
        $order = $this->postJson('/api/v1/orders', [
            'branch_id' => \App\Models\Branch::first()->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp',
            'items' => [['item_id' => $item->id, 'quantity' => 1, 'note' => "بدون  بصل\n"]],
        ])->assertCreated()->json('order');
        $this->assertSame('ملاحظة: بدون بصل', $order['items'][0]['details']['ar']);
        // the app reads status as a string: it must not come back null
        $this->assertSame('new', $order['status']);
    }

    public function test_policy_pages_on_site_api_and_admin(): void
    {
        $this->get('/terms')->assertOk()->assertSee('الشروط والأحكام');
        $this->get('/refund-policy')->assertOk();
        $this->get('/payment-policy')->assertOk()->assertSee('Stripe');
        $pages = $this->getJson('/api/v1/pages', ['X-Locale' => 'en'])->assertOk()->json();
        $this->assertSame(['terms', 'refund', 'payment', 'privacy', 'delete'], array_column($pages, 'slug'));
        $this->get('/privacy-policy')->assertOk()->assertSee('سياسة الخصوصية');
        $this->get('/delete-account')->assertOk()->assertSee('info@rabeeuaemandi.com');
        $this->assertSame('Payment policy', $pages[2]['title']);

        $admin = User::where('is_admin', true)->first();
        $this->actingAs($admin)->get('/admin/pages')->assertOk();
        $this->actingAs($admin)->put('/admin/pages', ['p' => ['refund' => ['ar' => ['title' => 'الاسترجاع', 'body' => "نص\n• بند"]]]])->assertRedirect();
        Setting::forget();
        $this->get('/refund-policy')->assertSee('الاسترجاع')->assertSee('بند');
        // a page left at the default text keeps following the default
        $this->assertSame('', Setting::get('page.terms.body.ar'));
    }

    public function test_menu_api_gives_pictures_for_choices(): void
    {
        $items = collect($this->getJson('/api/v1/menu')->assertOk()->json())->flatMap(fn ($c) => $c['items']);
        $addons = $items->flatMap(fn ($i) => collect($i['addon_groups'])->flatMap(fn ($g) => $g['addons']));
        $this->assertStringEndsWith('images/menu/rice-bukhari.webp', $addons->firstWhere('name.ar', 'بخاري')['image']);
        $this->assertStringEndsWith('images/menu/yogurt.webp', $addons->firstWhere('name.ar', 'روب إضافي')['image']);
        $this->assertNull($addons->firstWhere('name.ar', 'شتني إضافي')['image']);
        // a size or type choice shows the dish photo
        $banquet = $items->first(fn ($i) => count($i['options']) > 0);
        $this->assertSame($banquet['image'], $banquet['options'][0]['image']);
    }
}

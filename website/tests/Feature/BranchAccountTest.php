<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Item;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each branch has its own control panel account that sees only that branch. */
class BranchAccountTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Branch $danah;
    private Branch $shahamah;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-11-28 14:00', 'Asia/Dubai'));
        Setting::put('pay.whatsapp', true);
        Setting::put('pay.online_only', false);
        [$this->danah, $this->shahamah] = Branch::orderBy('sort')->take(2)->get()->all();
    }

    private function owner(): User
    {
        return User::where('is_admin', true)->whereNull('branch_id')->first();
    }

    private function staff(Branch $b): User
    {
        return User::create(['name' => 'Staff', 'email' => "s{$b->id}@x.test", 'password' => 'secret123', 'is_admin' => true, 'branch_id' => $b->id]);
    }

    private function order(Branch $b, string $name): Order
    {
        $item = Item::whereDoesntHave('addonGroups', fn ($q) => $q->where('required', true))->whereDoesntHave('options')
            ->whereHas('category', fn ($q) => $q->where('slug', 'lamb'))->firstOrFail();
        $code = $this->postJson('/api/v1/orders', [
            'branch_id' => $b->id, 'customer_name' => $name, 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp',
            'items' => [['item_id' => $item->id, 'quantity' => 1]],
        ])->assertCreated()->json('order.code');
        return Order::where('code', $code)->firstOrFail();
    }

    public function test_a_branch_account_sees_only_its_branch(): void
    {
        $mine = $this->order($this->danah, 'Danah Customer');
        $other = $this->order($this->shahamah, 'Shahamah Customer');
        $this->actingAs($this->staff($this->danah));

        $this->get('/admin/orders')->assertOk()->assertSee('Danah Customer')->assertDontSee('Shahamah Customer');
        $this->get('/admin/board')->assertOk()->assertSee('Danah Customer')->assertDontSee('Shahamah Customer');
        $this->get('/admin')->assertOk()->assertSee('Danah Customer')->assertDontSee('Shahamah Customer');
        $this->getJson('/admin/poll')->assertOk()->assertJsonPath('new', 1)->assertJsonPath('orders.0.customer', 'Danah Customer');

        $this->get("/admin/orders/{$mine->code}")->assertOk();
        $this->get("/admin/orders/{$other->code}")->assertForbidden();
        $this->get("/admin/orders/{$other->code}/ticket")->assertForbidden();
        $this->patchJson("/admin/orders/{$other->code}", ['status' => 'cancelled'])->assertForbidden();
        $this->assertSame('new', $other->fresh()->status);
        $this->patchJson("/admin/orders/{$mine->code}", ['status' => 'preparing'])->assertOk();
    }

    public function test_owner_pages_are_closed_to_branch_accounts(): void
    {
        $this->actingAs($this->staff($this->danah));
        foreach (['/admin/menu', '/admin/settings', '/admin/branches', '/admin/areas', '/admin/pages', '/admin/accounts'] as $url) {
            $this->get($url)->assertRedirect(route('admin.board'));
        }
        $this->get('/admin/board')->assertDontSee(route('admin.settings'));
    }

    public function test_the_owner_still_sees_everything(): void
    {
        $this->order($this->danah, 'Danah Customer');
        $this->order($this->shahamah, 'Shahamah Customer');
        $this->actingAs($this->owner());
        $this->get('/admin/orders')->assertSee('Danah Customer')->assertSee('Shahamah Customer');
        $this->getJson('/admin/poll')->assertJsonPath('new', 2);
        $this->get('/admin/accounts')->assertOk();
    }

    public function test_a_branch_pauses_only_its_own_orders(): void
    {
        $this->actingAs($this->staff($this->danah))->post('/admin/pause', ['paused' => 1])->assertRedirect();
        $this->assertTrue(Setting::branchPaused($this->danah->id));
        $this->assertFalse(Setting::ordersPaused());
        auth()->logout();
        $this->postJson('/api/v1/orders', [
            'branch_id' => $this->danah->id, 'customer_name' => 'A', 'customer_phone' => '0501234567',
            'fulfillment' => 'pickup', 'payment_method' => 'whatsapp', 'items' => [['item_id' => Item::first()->id, 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('branch_id');
        $this->order($this->shahamah, 'Still open');
    }

    public function test_the_owner_manages_accounts(): void
    {
        $this->actingAs($this->owner());
        $this->post('/admin/accounts', ['name' => 'Danah manager', 'email' => 'danah@x.test', 'password' => 'secret123', 'branch_id' => $this->danah->id])->assertRedirect();
        $u = User::where('email', 'danah@x.test')->firstOrFail();
        $this->assertTrue($u->is_admin);
        $this->assertSame($this->danah->id, $u->branch_id);

        // the new account signs in on the same page
        auth()->logout();
        $this->post('/admin/login', ['email' => 'danah@x.test', 'password' => 'secret123'])->assertRedirect(route('admin.board'));
        auth()->logout();

        $this->actingAs($this->owner());
        $this->put("/admin/accounts/{$u->id}", ['name' => 'Shahamah manager', 'email' => 'danah@x.test', 'password' => '', 'branch_id' => $this->shahamah->id])->assertRedirect();
        $this->assertSame($this->shahamah->id, $u->fresh()->branch_id);
        $this->assertTrue(\Hash::check('secret123', $u->fresh()->password));

        // the last owner can't be turned into a branch account or deleted
        $me = $this->owner();
        $this->put("/admin/accounts/{$me->id}", ['name' => $me->name, 'email' => $me->email, 'branch_id' => $this->danah->id])->assertSessionHasErrors('branch_id');
        $this->assertNull($me->fresh()->branch_id);

        $this->delete("/admin/accounts/{$u->id}")->assertRedirect();
        $this->assertNull(User::find($u->id));
    }

    public function test_the_owner_chooses_what_each_branch_account_may_do(): void
    {
        $staff = $this->staff($this->danah);
        $o = $this->order($this->danah, 'Danah Customer');
        $this->actingAs($this->owner())->put("/admin/accounts/{$staff->id}", [
            'name' => 'Staff', 'email' => $staff->email, 'branch_id' => $this->danah->id,
            'perms_sent' => 1, 'perms' => ['menu', 'history'],
        ])->assertRedirect();
        $this->assertSame(['history', 'menu'], $staff->fresh()->permissions);

        $this->actingAs($staff->fresh());
        $this->get('/admin/menu')->assertOk();
        $this->get('/admin/orders')->assertOk();
        $this->get('/admin')->assertRedirect(route('admin.board'));
        $this->post('/admin/pause', ['paused' => 1])->assertRedirect(route('admin.board'));
        $this->assertFalse(Setting::branchPaused($this->danah->id));
        $this->patchJson("/admin/orders/{$o->code}", ['status' => 'cancelled'])->assertForbidden();
        $this->get('/admin/board')->assertOk()->assertDontSee('data-status="cancelled"', false);
        $this->get('/admin/settings')->assertRedirect(route('admin.board'));
        $this->get('/admin/accounts')->assertRedirect(route('admin.board'));

        // nothing ticked = only the board
        $this->actingAs($this->owner())->put("/admin/accounts/{$staff->id}", [
            'name' => 'Staff', 'email' => $staff->email, 'branch_id' => $this->danah->id, 'perms_sent' => 1,
        ]);
        $this->assertSame([], $staff->fresh()->permissions);
    }

    public function test_an_account_locks_after_five_wrong_passwords(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $u = $this->staff($this->danah);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => $u->email, 'password' => 'wrong'.$i]);
        }
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}

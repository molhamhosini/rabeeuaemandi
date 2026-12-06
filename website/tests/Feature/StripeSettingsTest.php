<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripeSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const SECRET = 'sk_test_51AbCdEfGhIjKlMnOp1234';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.key' => null, 'services.stripe.secret' => null, 'services.stripe.webhook_secret' => null]);
    }

    private function save(array $extra = [])
    {
        return $this->actingAs(User::where('is_admin', true)->first())->put('/admin/settings', array_merge([
            'open' => '12:00', 'last' => '23:30', 'meal_minutes' => 30, 'book_days' => 30, 'paper' => 80,
            'pay' => ['whatsapp' => 1, 'card' => 1],
        ], $extra));
    }

    public function test_owner_saves_keys_encrypted_and_card_payment_turns_on(): void
    {
        $this->assertSame(['whatsapp'], OrderService::paymentMethods());

        $this->save(['stripe_key' => 'pk_test_abc123', 'stripe_secret' => self::SECRET, 'stripe_webhook_secret' => 'whsec_xyz789'])
            ->assertSessionHasNoErrors();

        // the secret is not stored in plain text
        $raw = Setting::find('stripe.secret')->value;
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertSame(self::SECRET, Setting::stripe('secret'));
        $this->assertSame('whsec_xyz789', config('services.stripe.webhook_secret'));
        $this->assertSame(['card', 'whatsapp'], OrderService::paymentMethods());
        $this->getJson('/api/v1/config')->assertJsonPath('payment_methods', ['card', 'whatsapp']);

        // the admin page shows only the last characters
        $this->get('/admin/settings')->assertOk()->assertDontSee(self::SECRET)->assertSee('sk_test_••••1234')
            ->assertSee(route('stripe.webhook'));

        // empty boxes keep the saved keys
        $this->save()->assertSessionHasNoErrors();
        $this->assertSame(self::SECRET, Setting::stripe('secret'));
    }

    public function test_card_toggle_off_hides_card_even_with_keys(): void
    {
        $this->save(['stripe_secret' => self::SECRET, 'pay' => ['whatsapp' => 1]]);
        $this->assertSame(['whatsapp'], OrderService::paymentMethods());
    }

    public function test_wrong_or_mixed_keys_are_refused_and_keys_can_be_deleted(): void
    {
        $this->save(['stripe_secret' => 'pk_test_wrong'])->assertSessionHasErrors('stripe_secret');
        $this->save(['stripe_key' => 'pk_live_abc', 'stripe_secret' => self::SECRET])->assertSessionHasErrors('stripe_key');
        $this->assertNull(Setting::stripe('secret'));

        $this->save(['stripe_secret' => self::SECRET]);
        $this->save(['stripe_clear' => 1]);
        $this->assertNull(Setting::stripe('secret'));
        Setting::forget();
        config(['services.stripe.secret' => null]);
        Setting::applyToConfig();
        $this->assertSame(['whatsapp'], OrderService::paymentMethods());
    }

    public function test_check_connection_button(): void
    {
        Http::fake(fn ($req) => $req->hasHeader('Authorization', 'Bearer '.self::SECRET)
            ? Http::response(['id' => 'acct_1', 'charges_enabled' => true, 'settings' => ['dashboard' => ['display_name' => 'Rabee']]])
            : Http::response(['error' => []], 401));
        $this->save(['stripe_secret' => self::SECRET]);
        $this->actingAs(User::where('is_admin', true)->first())->post('/admin/settings/stripe-test')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Rabee'));

        $this->post('/admin/settings/stripe-test', ['stripe_secret' => 'sk_test_bad'])->assertSessionHasErrors('stripe_secret');
    }
}

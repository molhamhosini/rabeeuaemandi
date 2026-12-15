<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = config('services.stripe.webhook_secret');
        $payload = $request->getContent();
        if (! $secret || ! OrderService::verifyStripeSignature($payload, $request->header('Stripe-Signature'), $secret)) {
            return response('invalid signature', 400);
        }

        $event = json_decode($payload, true);
        $session = $event['data']['object'] ?? [];
        $order = Order::where('stripe_session_id', $session['id'] ?? '')->first();
        if (! $order) return response('ok');

        // paid in full, in the right currency, for this very order
        $amountOk = (int) ($session['amount_total'] ?? -1) === (int) round($order->total * 100)
            && strtolower((string) ($session['currency'] ?? '')) === strtolower(config('services.stripe.currency', 'aed'))
            && ($session['metadata']['order_code'] ?? $session['client_reference_id'] ?? null) === $order->code;
        $paid = fn () => $order->payment_status !== 'paid' && $amountOk
            ? $order->update(['payment_status' => 'paid', 'status' => $order->status === 'new' ? 'confirmed' : $order->status])
            : null;

        match ($event['type'] ?? '') {
            'checkout.session.completed' => ($session['payment_status'] ?? '') === 'paid' ? $paid() : null,
            'checkout.session.async_payment_succeeded' => $paid(),
            // never paid: cancel it so it never reaches the kitchen, and give back any points spent on it
            'checkout.session.async_payment_failed', 'checkout.session.expired' => $order->payment_status === 'paid' ? null : $this->cancel($order),
            default => null,
        };
        if (! $amountOk && in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            \Log::warning('Stripe amount mismatch', ['order' => $order->code, 'amount' => $session['amount_total'] ?? null, 'total' => $order->total]);
        }

        return response('ok');
    }

    private function cancel(Order $order): void
    {
        $order->update(['payment_status' => 'failed', 'status' => 'cancelled']);
        \App\Services\LoyaltyService::onStatus($order);
    }
}

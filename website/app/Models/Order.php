<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime', 'subtotal' => 'decimal:2', 'delivery_fee' => 'decimal:2', 'payment_fee' => 'decimal:2', 'total' => 'decimal:2', 'discount' => 'decimal:2', 'points_value' => 'decimal:2'];

    public function branch() { return $this->belongsTo(Branch::class); }

    public function area() { return $this->belongsTo(Area::class); }

    public function customer() { return $this->belongsTo(Customer::class); }

    public function items() { return $this->hasMany(OrderItem::class); }

    // the link to an order uses the random code, so nobody can open other people's orders by counting
    public function getRouteKeyName(): string { return 'code'; }

    /** Google Maps link to the customer's pin, or null when they did not drop one. */
    public function getMapUrlAttribute(): ?string
    {
        return $this->lat !== null && $this->lng !== null ? 'https://maps.google.com/?q='.(float) $this->lat.','.(float) $this->lng : null;
    }

    /** Order number people see and say on the phone: 00001, 00002, ... */
    public function getNumberAttribute(): string
    {
        return str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /** "Saturday 28 November, 7:30 PM" in Abu Dhabi time, or "As soon as possible". */
    public function whenText(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        if (! $this->scheduled_at) return __('site.schedule.asap', [], $locale);
        return $this->scheduled_at->copy()->timezone(\App\Services\OrderService::TZ)->locale($locale)->translatedFormat($locale === 'ar' ? 'l j F، g:i A' : 'l j F, g:i A');
    }

    public function toApi(): array
    {
        return [
            'code' => $this->code,
            'number' => $this->number,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'fulfillment' => $this->fulfillment,
            'address' => $this->address,
            'area' => $this->area ? ['id' => $this->area->id, 'name' => ['ar' => $this->area->name_ar, 'en' => $this->area->name_en]] : null,
            'location' => $this->lat !== null ? ['lat' => (float) $this->lat, 'lng' => (float) $this->lng] : null,
            'subtotal' => (float) $this->subtotal,
            'delivery_fee' => (float) $this->delivery_fee,
            'payment_fee' => (float) $this->payment_fee,
            'discount' => (float) $this->discount,
            'points_used' => (int) $this->points_used,
            'points_value' => (float) $this->points_value,
            'points_earned' => $this->points_earned,
            'total' => (float) $this->total,
            'branch' => ['id' => $this->branch_id, 'name' => ['ar' => $this->branch->name_ar, 'en' => $this->branch->name_en]],
            'items' => $this->items->map(fn ($i) => [
                'name' => ['ar' => $i->name_ar, 'en' => $i->name_en],
                'details' => ['ar' => $i->details_ar, 'en' => $i->details_en], 'unit_price' => (float) $i->unit_price,
                'quantity' => $i->quantity, 'line_total' => (float) $i->line_total,
            ]),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'when' => ['ar' => $this->whenText('ar'), 'en' => $this->whenText('en')],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** Only the orders the signed-in admin account may see: a branch account sees its own branch. */
    public function scopeVisible($q, ?User $user = null)
    {
        $user ??= auth()->user();
        return $q->when($user?->branch_id, fn ($q, $b) => $q->where('branch_id', $b));
    }

    /** Orders the kitchen should see: a card order only once Stripe has confirmed the payment. */
    public function scopeReady($q)
    {
        $q->where(fn ($w) => $w->where('payment_method', '!=', 'card')->orWhere('payment_status', 'paid'));
        // orders placed by Google's reviewers (the review sign-in number) never reach the kitchen board
        if ($p = Setting::reviewPhone()) {
            $q->where(fn ($w) => $w->whereNull('customer_id')
                ->orWhereNotIn('customer_id', Customer::where('phone', $p)->select('id')));
        }
        return $q;
    }
}

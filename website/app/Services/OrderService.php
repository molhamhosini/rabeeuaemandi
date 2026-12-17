<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Item;
use App\Models\ItemOption;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public static function rules(): array
    {
        return [
            'branch_id' => 'required|exists:branches,id',
            'customer_name' => 'required|string|max:100',
            'customer_phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\s-]{7,20}$/'],
            'fulfillment' => 'required|in:delivery,pickup',
            'address' => 'required_if:fulfillment,delivery|nullable|string|max:300',
            'notes' => 'nullable|string|max:500',
            'area_id' => 'nullable|integer|exists:areas,id',
            // map pin from the app; must be inside the UAE
            'lat' => 'nullable|numeric|between:22,26.5|required_with:lng',
            'lng' => 'nullable|numeric|between:51,56.5|required_with:lat',
            // local Abu Dhabi time from the form, e.g. 2026-11-28T19:30; empty = as soon as possible
            'scheduled_at' => 'nullable|date_format:Y-m-d\TH:i',
            'payment_method' => 'required|in:cash,card,whatsapp',
            'items' => 'required|array|min:1|max:50',
            'items.*.item_id' => 'required|integer|exists:items,id',
            'items.*.option_id' => 'nullable|integer|exists:item_options,id',
            'items.*.addon_ids' => 'nullable|array|max:30',
            'items.*.addon_ids.*' => 'integer',
            'items.*.quantity' => 'required|integer|min:1|max:50',
            // the customer's note for this dish ("less salt", "no onion")
            'items.*.note' => 'nullable|string|max:200',
            // points the signed-in customer wants to spend on this order
            'use_points' => 'nullable|integer|min:0|max:10000000',
        ];
    }

    public const TZ = 'Asia/Dubai'; // same as config('restaurant.timezone')

    /** Ordering hours for the site and the app: {open, last, step, days}. */
    public static function hours(): array
    {
        return [
            'open' => config('restaurant.open'), 'last' => config('restaurant.last'),
            'step' => (int) config('restaurant.slot_minutes'), 'days' => (int) config('restaurant.book_days'),
            'meal' => (int) config('restaurant.meal_minutes'),
        ];
    }

    /** "12:00 PM to 11:30 PM" in the given language. */
    public static function hoursText(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $f = fn ($t) => Carbon::createFromFormat('H:i', $t, self::TZ)->locale($locale)->translatedFormat('g:i A');
        return __('site.schedule.hours', ['open' => $f(config('restaurant.open')), 'last' => $f(config('restaurant.last'))], $locale);
    }

    /**
     * Check the wanted time: inside ordering hours, on a 30-minute step, the same day for
     * ordinary dishes, and with enough notice for banquets and the cooking service (3 hours).
     * Returns the time in UTC, or null for "as soon as possible".
     */
    private function schedule(?string $at, int $lead): ?Carbon
    {
        $fail = fn (string $key) => throw ValidationException::withMessages(['scheduled_at' => __('site.schedule.'.$key, ['hours' => $lead, 'range' => self::hoursText()])]);
        $now = now(self::TZ);
        $open = $now->copy()->setTimeFromTimeString(config('restaurant.open'));
        $last = $now->copy()->setTimeFromTimeString(config('restaurant.last'));

        if (! $at) {
            if ($lead > 0) $fail('required');
            if ($now->lt($open) || $now->gt($last)) $fail('closed_now');
            return null;
        }

        $when = Carbon::createFromFormat('Y-m-d\TH:i', $at, self::TZ)->second(0);
        $minutes = $when->hour * 60 + $when->minute;
        [$oh, $om] = array_map('intval', explode(':', config('restaurant.open')));
        [$lh, $lm] = array_map('intval', explode(':', config('restaurant.last')));
        if ($minutes < $oh * 60 + $om || $minutes > $lh * 60 + $lm || $minutes % (int) config('restaurant.slot_minutes') !== 0) {
            $fail('bad_slot');
        }
        if ($lead === 0 && ! $when->isSameDay($now)) $fail('same_day');
        // a few minutes of slack for the time the customer spent on the form
        $notice = $lead > 0 ? $lead * 60 : (int) config('restaurant.meal_minutes');
        if ($when->lt($now->copy()->addMinutes($notice)->subMinutes(10))) $fail($lead > 0 ? 'too_soon' : 'past');
        if ($when->gt($now->copy()->addDays((int) config('restaurant.book_days'))->endOfDay())) $fail('too_far');

        return $when->utc();
    }

    /** Stripe is set up (the key is on the server) and the owner has card payments switched on. */
    public static function cardEnabled(): bool
    {
        return filled(config('services.stripe.secret')) && (bool) \App\Models\Setting::get('pay.card', true);
    }

    /** Extra charge on cash orders, in AED, as the owner set it in Admin > Settings (0 = none). */
    public static function cashFee(): float
    {
        return max(0.0, round((float) \App\Models\Setting::get('pay.cash_fee', 0), 2));
    }

    /** Banquets (whole lambs) and the cooking service always need online payment when the rule is on. */
    public const ONLINE_ALWAYS = ['banquets', 'cooking-service'];
    /** Lamb and fish meals count together towards the online-payment limit. */
    public const ONLINE_COUNTED = ['lamb', 'fish'];

    /**
     * The owner's rule for big orders, as the site and the app need it:
     * on, the category ids that always need card, the counted category ids, and the meal limit.
     */
    public static function onlineOnlyRule(): array
    {
        $ids = fn ($slugs) => \App\Models\Category::whereIn('slug', $slugs)->pluck('id')->all();
        return [
            'on' => (bool) \App\Models\Setting::get('pay.online_only', true),
            'always' => $ids(self::ONLINE_ALWAYS),
            'counted' => $ids(self::ONLINE_COUNTED),
            'max_meals' => max(0, (int) \App\Models\Setting::get('pay.online_only_meals', 5)),
        ];
    }

    /**
     * Payment methods customers can choose now, in display order.
     * cash: pay on delivery or pickup, the order goes straight to the admin board.
     * whatsapp: the order also opens a WhatsApp chat with the branch.
     * card: Stripe's payment page.
     */
    public static function paymentMethods(): array
    {
        $on = fn ($m, $default) => (bool) \App\Models\Setting::get('pay.'.$m, $default);
        return array_values(array_filter([
            self::cardEnabled() ? 'card' : null,
            $on('cash', false) ? 'cash' : null,
            $on('whatsapp', true) ? 'whatsapp' : null,
        ]));
    }

    /** Where the customer goes after placing the order. */
    public function redirectFor(Order $order): string
    {
        return match ($order->payment_method) {
            'card' => $this->stripeCheckoutUrl($order),
            'whatsapp' => $this->whatsappUrl($order),
            default => route('order.show', $order),
        };
    }

    /** Create the order with prices taken from the database, never from the client. */
    public function create(array $data, string $source = 'web'): Order
    {
        if (\App\Models\Setting::ordersPaused()) {
            throw ValidationException::withMessages(['items' => __('site.orders_paused')]);
        }
        if (! in_array($data['payment_method'], self::paymentMethods(), true)) {
            throw ValidationException::withMessages(['payment_method' => __($data['payment_method'] === 'card' ? 'site.card_unavailable' : 'site.payment_unavailable')]);
        }

        $branch = Branch::where('is_active', true)->findOrFail($data['branch_id']);
        if (\App\Models\Setting::branchPaused($branch->id)) {
            throw ValidationException::withMessages(['branch_id' => __('site.branch_paused', ['branch' => $branch->tr('name')])]);
        }
        $area = null;
        if ($data['fulfillment'] === 'delivery') {
            // the area decides the branch: Al Danah delivers in the city, New Shahamah around Shahamah
            if (! empty($data['area_id'])) {
                $area = \App\Models\Area::where('is_active', true)->find($data['area_id'])
                    ?? throw ValidationException::withMessages(['area_id' => __('site.area_unknown')]);
                if ($area->branch_id !== $branch->id) {
                    throw ValidationException::withMessages(['area_id' => __('site.area_other_branch', ['area' => $area->tr('name'), 'branch' => $area->branch->tr('name')])]);
                }
            }
        }

        return DB::transaction(function () use ($data, $branch, $source, $area) {
            $lines = [];
            $subtotal = 0;
            $lead = 0;
            $bigOrder = false; // a banquet or cooking service
            $freeDish = false; // a dish the owner marked free delivery
            $meals = 0; // main dishes, for the free-delivery rule
            $countedMeals = 0; // lamb and fish meals
            $hasMeal = false; // anything but a banquet or the cooking service
            foreach ($data['items'] as $row) {
                $item = Item::with('options', 'addonGroups.addons', 'category')->where('is_active', true)->findOrFail($row['item_id']);
                if (! $item->availableAt($branch->id)) {
                    throw ValidationException::withMessages(['items' => __('site.not_at_branch', ['item' => app()->getLocale() === 'en' ? $item->name_en : $item->name_ar, 'branch' => $branch->tr('name')])]);
                }
                $lead = max($lead, (int) $item->category?->lead_hours);
                $slug = $item->category?->slug;
                $freeDish = $freeDish || (bool) $item->free_delivery;
                if (! in_array($slug, DeliveryService::SIDES, true)) $meals += (int) $row['quantity'];
                $bigOrder = $bigOrder || in_array($slug, self::ONLINE_ALWAYS, true);
                $hasMeal = $hasMeal || ! in_array($slug, self::ONLINE_ALWAYS, true);
                if (in_array($slug, self::ONLINE_COUNTED, true)) $countedMeals += (int) $row['quantity'];
                $option = null;
                if ($item->options->isNotEmpty()) {
                    $option = $item->options->firstWhere('id', (int) ($row['option_id'] ?? 0));
                    if (! $option) {
                        throw ValidationException::withMessages(['items' => __('site.choose_option', ['item' => $item->name_ar])]);
                    }
                }
                [$addons, $extra, $detailsAr, $detailsEn] = $this->pickAddons($item, $row['addon_ids'] ?? []);
                // the dish note travels with the details, so the board, receipt and WhatsApp text show it
                if ($note = trim(preg_replace('/\s+/u', ' ', (string) ($row['note'] ?? '')))) {
                    $detailsAr = ltrim($detailsAr.' · ملاحظة: '.$note, ' ·');
                    $detailsEn = ltrim($detailsEn.' · Note: '.$note, ' ·');
                }
                $unit = (float) ($option?->price ?? $item->price) + $extra;
                $qty = (int) $row['quantity'];
                $subtotal += $unit * $qty;
                $lines[] = [
                    'item_id' => $item->id,
                    'item_option_id' => $option?->id,
                    'addons' => $addons ?: null,
                    'name_ar' => $item->name_ar.($option ? ' - '.$option->name_ar : ''),
                    'name_en' => $item->name_en.($option ? ' - '.$option->name_en : ''),
                    'details_ar' => $detailsAr ?: null,
                    'details_en' => $detailsEn ?: null,
                    'unit_price' => $unit,
                    'quantity' => $qty,
                    'line_total' => $unit * $qty,
                ];
            }

            // the branch stopped delivering meals for now (banquets and the cooking service still deliver)
            if ($data['fulfillment'] === 'delivery' && $hasMeal && \App\Models\Setting::deliveryOff($branch->id)) {
                throw ValidationException::withMessages(['fulfillment' => __('site.delivery_off', ['branch' => $branch->tr('name')])]);
            }

            // the owner's rule: banquets, cooking service, or more than N lamb/fish meals are paid online only
            $rule = self::onlineOnlyRule();
            if ($rule['on'] && $data['payment_method'] !== 'card' && ($bigOrder || $countedMeals > $rule['max_meals'])) {
                throw ValidationException::withMessages(['payment_method' => __('site.online_only', ['n' => $rule['max_meals']])]);
            }

            $scheduled = $this->schedule($data['scheduled_at'] ?? null, $lead);
            $fee = $data['fulfillment'] === 'delivery' ? DeliveryService::fee($branch, $area, $freeDish, $meals) : 0;
            $payFee = $data['payment_method'] === 'cash' ? self::cashFee() : 0;

            // signed-in app customers: first-order discount, then points (on what is left of the food)
            $customer = ! empty($data['customer_id']) ? \App\Models\Customer::lockForUpdate()->find($data['customer_id']) : null;
            $discount = LoyaltyService::firstOrderDiscount($customer, $subtotal);
            [$pointsUsed, $pointsValue] = LoyaltyService::redeem($customer, (int) ($data['use_points'] ?? 0), $subtotal - $discount);

            $order = Order::create([
                // the order link carries this code, so it must not be guessable (it opens the customer's name and address)
                'code' => self::newCode(),
                'branch_id' => $branch->id,
                'customer_id' => $data['customer_id'] ?? null,
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'fulfillment' => $data['fulfillment'],
                'address' => $data['address'] ?? null,
                'area_id' => $area?->id,
                'lat' => $data['fulfillment'] === 'delivery' ? ($data['lat'] ?? null) : null,
                'lng' => $data['fulfillment'] === 'delivery' ? ($data['lng'] ?? null) : null,
                'notes' => $data['notes'] ?? null,
                'scheduled_at' => $scheduled,
                'subtotal' => $subtotal,
                'delivery_fee' => $fee,
                'payment_fee' => $payFee,
                'discount' => $discount,
                'points_used' => $pointsUsed,
                'points_value' => $pointsValue,
                'total' => round($subtotal - $discount - $pointsValue + $fee + $payFee, 2),
                'payment_method' => $data['payment_method'],
                'payment_status' => $data['payment_method'] === 'card' ? 'pending' : 'unpaid',
                'source' => $source,
                'locale' => app()->getLocale(),
            ]);
            $order->items()->createMany($lines);
            if ($pointsUsed > 0) {
                \App\Models\CustomerPoint::create(['customer_id' => $customer->id, 'order_id' => $order->id, 'points' => -$pointsUsed, 'reason' => 'redeem']);
            }

            // refresh so database defaults (status = new) are on the model the API returns
            return $order->refresh()->load('items', 'branch');
        });
    }

    /**
     * Check the customer's extra choices (rice type, serving, extras) against the dish
     * and price them from the database.
     *
     * @return array{0: array, 1: float, 2: string, 3: string}
     */
    private function pickAddons(Item $item, array $ids): array
    {
        // an id may repeat: "two extra chutney" arrives as the chutney id twice
        $counts = collect($ids)->map(fn ($v) => (int) $v)->countBy();
        // a rice type the owner switched off can't be picked
        $valid = $item->addonGroups->flatMap(fn ($g) => $g->available())->pluck('id');
        if ($counts->keys()->diff($valid)->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => __('site.bad_addon', ['item' => $item->name_ar])]);
        }

        // a lamb cut caps the plates (Mufattah on 1 plate, joints up to 5)
        $cap = $item->addonGroups->flatMap(fn ($g) => $g->addons)
            ->filter(fn ($a) => $a->max_plates && $counts->has($a->id))->min('max_plates');

        $chosen = [];
        $extra = 0.0;
        $ar = [];
        $en = [];
        foreach ($item->addonGroups as $group) {
            $sel = $group->addons->filter(fn ($a) => $counts->has($a->id));
            // a counter group (e.g. number of plates, 1 to 8 per lamb)
            if ((int) $group->max_qty > 0 && $sel->sum(fn ($a) => $counts[$a->id]) > (int) $group->max_qty) {
                throw ValidationException::withMessages(['items' => __('site.too_many', ['group' => $group->name_ar, 'max' => $group->max_qty, 'item' => $item->name_ar])]);
            }
            if ($cap && (int) $group->max_qty > 0 && $sel->sum(fn ($a) => $counts[$a->id]) > $cap) {
                throw ValidationException::withMessages(['items' => __('site.too_many', ['group' => $group->name_ar, 'max' => $cap, 'item' => $item->name_ar])]);
            }
            if ($group->required && $sel->isEmpty() && $group->available()->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => __('site.choose_addon', ['group' => $group->name_ar, 'item' => $item->name_ar])]);
            }
            if (! $group->multiple && $sel->count() > 1) {
                throw ValidationException::withMessages(['items' => __('site.bad_addon', ['item' => $item->name_ar])]);
            }
            if ($sel->isEmpty()) continue;
            $partsAr = [];
            $partsEn = [];
            foreach ($sel as $a) {
                $n = $counts[$a->id];
                // only paid extras in a multi-choice group can be counted (2 chutney); a rice type is picked once
                if ($n > 1 && (int) $group->max_qty === 0 && (! $group->multiple || (float) $a->price <= 0 || $n > 10)) {
                    throw ValidationException::withMessages(['items' => __('site.bad_addon', ['item' => $item->name_ar])]);
                }
                $chosen[] = ['id' => $a->id, 'group_ar' => $group->name_ar, 'group_en' => $group->name_en,
                    'name_ar' => $a->name_ar, 'name_en' => $a->name_en, 'price' => (float) $a->price, 'qty' => $n];
                $extra += (float) $a->price * $n;
                if ((int) $group->max_qty > 0 && $group->addons->count() === 1) {
                    // a plain counter reads "Number of plates: 3"
                    $partsAr[] = $partsEn[] = (string) $n;
                    continue;
                }
                $partsAr[] = $a->name_ar.($n > 1 ? ' ×'.$n : '');
                $partsEn[] = $a->name_en.($n > 1 ? ' ×'.$n : '');
            }
            $ar[] = $group->name_ar.': '.implode('، ', $partsAr);
            $en[] = $group->name_en.': '.implode(', ', $partsEn);
        }

        return [$chosen, $extra, implode(' · ', $ar), implode(' · ', $en)];
    }

    /** wa.me link that opens WhatsApp to the branch with the order already written out. */
    public function whatsappUrl(Order $order): string
    {
        $ar = $order->locale !== 'en';
        $lines = [];
        $lines[] = $ar ? "طلب جديد #{$order->number}" : "New order #{$order->number}";
        $lines[] = ($ar ? 'الفرع: ' : 'Branch: ').($ar ? $order->branch->name_ar : $order->branch->name_en);
        $lines[] = ($ar ? 'الموعد: ' : 'Time: ').$order->whenText($ar ? 'ar' : 'en');
        $lines[] = '';
        foreach ($order->items as $i) {
            $lines[] = "{$i->quantity} × ".($ar ? $i->name_ar : $i->name_en).' = '.self::money($i->line_total);
            $details = $ar ? $i->details_ar : $i->details_en;
            if ($details) {
                foreach (explode(' · ', $details) as $d) $lines[] = '   - '.$d;
            }
        }
        $lines[] = '';
        if ((float) $order->delivery_fee > 0) $lines[] = ($ar ? 'رسوم التوصيل: ' : 'Delivery fee: ').self::money($order->delivery_fee).' AED';
        if ((float) $order->payment_fee > 0) $lines[] = ($ar ? 'رسوم الدفع نقدًا: ' : 'Cash payment fee: ').self::money($order->payment_fee).' AED';
        if ((float) $order->discount > 0) $lines[] = ($ar ? 'خصم أول طلب: -' : 'First-order discount: -').self::money($order->discount).' AED';
        if ($order->points_used > 0) $lines[] = ($ar ? 'خصم النقاط ('.$order->points_used.' نقطة): -' : 'Points ('.$order->points_used.'): -').self::money($order->points_value).' AED';
        $lines[] = ($ar ? 'الإجمالي: ' : 'Total: ').self::money($order->total).' AED';
        $lines[] = ($ar ? 'الاسم: ' : 'Name: ').$order->customer_name;
        $lines[] = ($ar ? 'الهاتف: ' : 'Phone: ').$order->customer_phone;
        $lines[] = $order->fulfillment === 'delivery'
            ? ($ar ? 'توصيل إلى: ' : 'Deliver to: ').($order->area ? ($ar ? $order->area->name_ar : $order->area->name_en).' - ' : '').$order->address
            : ($ar ? 'استلام من المطعم' : 'Pickup from restaurant');
        if ($order->map_url) $lines[] = ($ar ? 'الموقع على الخريطة: ' : 'Location on map: ').$order->map_url;
        if ($order->notes) $lines[] = ($ar ? 'ملاحظات: ' : 'Notes: ').$order->notes;

        return 'https://wa.me/'.$order->branch->whatsapp.'?text='.rawurlencode(implode("\n", $lines));
    }

    /** Stripe Checkout session (hosted payment page: cards, Apple Pay, Google Pay). */
    public function stripeCheckoutUrl(Order $order): string
    {
        $currency = config('services.stripe.currency', 'aed');
        $ar = $order->locale !== 'en';
        $form = [
            'mode' => 'payment',
            'locale' => $ar ? 'auto' : 'en',
            'client_reference_id' => $order->code,
            'metadata[order_code]' => $order->code,
            'success_url' => route('order.show', $order).'?paid=1',
            'cancel_url' => route('order.show', $order).'?cancelled=1',
            'phone_number_collection[enabled]' => 'false',
        ];
        $n = 0;
        foreach ($order->items as $i) {
            $form["line_items[$n][quantity]"] = $i->quantity;
            $form["line_items[$n][price_data][currency]"] = $currency;
            $form["line_items[$n][price_data][unit_amount]"] = (int) round($i->unit_price * 100);
            $form["line_items[$n][price_data][product_data][name]"] = $ar ? $i->name_ar : $i->name_en;
            if ($details = $ar ? $i->details_ar : $i->details_en) {
                $form["line_items[$n][price_data][product_data][description]"] = mb_substr($details, 0, 500);
            }
            $n++;
        }
        if ($order->delivery_fee > 0) {
            $form["line_items[$n][quantity]"] = 1;
            $form["line_items[$n][price_data][currency]"] = $currency;
            $form["line_items[$n][price_data][unit_amount]"] = (int) round($order->delivery_fee * 100);
            $form["line_items[$n][price_data][product_data][name]"] = $ar ? 'رسوم التوصيل' : 'Delivery fee';
        }

        // Stripe has no negative lines: with a discount or points, charge one line for the total
        if ((float) $order->discount > 0 || (float) $order->points_value > 0) {
            $form = array_filter($form, fn ($k) => ! str_starts_with($k, 'line_items'), ARRAY_FILTER_USE_KEY);
            $form['line_items[0][quantity]'] = 1;
            $form['line_items[0][price_data][currency]'] = $currency;
            $form['line_items[0][price_data][unit_amount]'] = (int) round($order->total * 100);
            $form['line_items[0][price_data][product_data][name]'] = ($ar ? 'طلب رقم ' : 'Order #').$order->number;
        }
        $res = Http::asForm()->withToken(config('services.stripe.secret'))
            ->post('https://api.stripe.com/v1/checkout/sessions', $form)->throw()->json();

        $order->update(['stripe_session_id' => $res['id']]);

        return $res['url'];
    }

    /** 14 random letters and digits (about 10^21 possibilities), unique. */
    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 14; $i++) $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
        } while (Order::where('code', $code)->exists());
        return $code;
    }

    /** A Stripe Checkout session paid in full, in the right currency, for this very order. */
    public static function stripeSessionMatches(array $session, Order $order): bool
    {
        return (int) ($session['amount_total'] ?? -1) === (int) round($order->total * 100)
            && strtolower((string) ($session['currency'] ?? '')) === strtolower(config('services.stripe.currency', 'aed'))
            && ($session['metadata']['order_code'] ?? $session['client_reference_id'] ?? null) === $order->code;
    }

    /** Mark the order paid from a Stripe session that says so (sent to the kitchen as confirmed). */
    public static function markStripePaid(Order $order, array $session): bool
    {
        if ($order->payment_status === 'paid') return true;
        if (($session['payment_status'] ?? '') !== 'paid' || ! self::stripeSessionMatches($session, $order)) return false;
        // it stays "new" so it rings on the board and the kitchen accepts it like any other order
        $order->update(['payment_status' => 'paid']);
        return true;
    }

    /** Card orders of the last two hours still waiting for Stripe's word (checked at most every 30 s each). */
    public static function refreshPendingCardOrders(): void
    {
        $pending = Order::where('payment_method', 'card')->where('payment_status', 'pending')->whereNotNull('stripe_session_id')
            ->where('created_at', '>=', now()->subHours(2))->whereNotIn('status', ['cancelled'])->latest('id')->limit(3)->get();
        foreach ($pending as $o) {
            if (\Illuminate\Support\Facades\Cache::add('stripe-check-'.$o->id, 1, 30)) self::refreshStripePayment($o);
        }
    }

    /**
     * Ask Stripe whether a card order was paid, for when the webhook has not arrived
     * (the customer comes back from the payment page, or the app refreshes the order).
     */
    public static function refreshStripePayment(Order $order): void
    {
        if ($order->payment_method !== 'card' || $order->payment_status === 'paid' || ! $order->stripe_session_id) return;
        if (! filled(config('services.stripe.secret'))) return;
        try {
            $session = Http::withToken(config('services.stripe.secret'))->timeout(8)
                ->get('https://api.stripe.com/v1/checkout/sessions/'.$order->stripe_session_id)->throw()->json();
            if (! self::markStripePaid($order, $session) && ($session['payment_status'] ?? '') === 'paid') {
                \Log::warning('Stripe amount mismatch', ['order' => $order->code, 'amount' => $session['amount_total'] ?? null, 'total' => $order->total]);
            }
        } catch (\Throwable $e) {
            \Log::warning('Stripe check failed', ['order' => $order->code, 'error' => $e->getMessage()]);
        }
    }

    /** Verify a Stripe webhook signature (Stripe-Signature: t=...,v1=...). */
    public static function verifyStripeSignature(string $payload, ?string $header, string $secret, int $tolerance = 300): bool
    {
        if (! $header) return false;
        $parts = [];
        foreach (explode(',', $header) as $kv) {
            [$k, $v] = array_pad(explode('=', $kv, 2), 2, null);
            $parts[$k][] = $v;
        }
        $t = (int) ($parts['t'][0] ?? 0);
        if (! $t || abs(time() - $t) > $tolerance) return false;
        $expected = hash_hmac('sha256', $t.'.'.$payload, $secret);
        foreach ($parts['v1'] ?? [] as $sig) {
            if (hash_equals($expected, (string) $sig)) return true;
        }
        return false;
    }

    public static function money($v): string
    {
        $v = (float) $v;
        return fmod($v, 1.0) == 0.0 ? number_format($v, 0) : number_format($v, 2);
    }
}

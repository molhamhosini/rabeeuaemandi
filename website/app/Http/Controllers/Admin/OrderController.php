<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Setting;
use App\Services\OrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /** Tabs on the order history page and the statuses each one shows. */
    public const TABS = [
        'all' => null,
        'new' => ['new'],
        'active' => ['confirmed', 'preparing', 'out_for_delivery'],
        'scheduled' => null, // bookings with a set time, not finished
        'done' => ['completed'],
        'cancelled' => ['cancelled'],
    ];

    /** Order history: tabs by status, search, branch and date filters. */
    public function index(Request $request)
    {
        $tab = array_key_exists($request->tab, self::TABS) ? $request->tab : 'all';
        $base = Order::visible()
            ->when($request->branch, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($request->from, fn ($q, $d) => $q->where('created_at', '>=', now(OrderService::TZ)->parse($d)->startOfDay()->utc()))
            ->when($request->to, fn ($q, $d) => $q->where('created_at', '<', now(OrderService::TZ)->parse($d)->addDay()->startOfDay()->utc()))
            ->when(trim((string) $request->q), function ($q, $s) {
                $digits = preg_replace('/\D/', '', $s);
                $q->where(function ($w) use ($s, $digits) {
                    $w->where('customer_name', 'like', "%{$s}%")->orWhere('code', $s);
                    if ($digits !== '') {
                        $w->orWhere('id', (int) $digits)->orWhere('customer_phone', 'like', '%'.substr($digits, -7).'%');
                    }
                });
            });

        $counts = [];
        foreach (array_keys(self::TABS) as $t) {
            $counts[$t] = $this->tab(clone $base, $t)->count();
        }
        $list = $this->tab(clone $base, $tab);

        return view('admin.orders', [
            'orders' => $list->with('branch')->when($tab === 'scheduled', fn ($q) => $q->orderBy('scheduled_at'), fn ($q) => $q->latest('id'))
                ->paginate(25)->withQueryString(),
            'sum' => (float) $this->tab(clone $base, $tab)->where('status', '!=', 'cancelled')->sum('total'),
            'counts' => $counts,
            'tab' => $tab,
            'branches' => Branch::orderBy('sort')->when($request->user()->branch_id, fn ($q, $b) => $q->whereKey($b))->get(),
        ]);
    }

    private function tab($q, string $tab)
    {
        if ($tab === 'scheduled') {
            return $q->whereNotNull('scheduled_at')->whereNotIn('status', ['completed', 'cancelled']);
        }
        return self::TABS[$tab] ? $q->whereIn('status', self::TABS[$tab]) : $q;
    }

    /** Live board like a delivery-app tablet: new, preparing, on the way, completed today. */
    public function board(Request $request)
    {
        $todayStart = now(OrderService::TZ)->startOfDay()->utc();
        $cols = [
            'new' => Order::visible()->ready()->with('items', 'branch')->where('status', 'new')->oldest('id')->get(),
            'preparing' => Order::visible()->ready()->with('items', 'branch')->whereIn('status', ['confirmed', 'preparing'])
                ->orderByRaw('scheduled_at IS NULL DESC')->orderBy('scheduled_at')->oldest('id')->get(),
            'out' => Order::visible()->with('items', 'branch')->where('status', 'out_for_delivery')->oldest('id')->get(),
            'done' => Order::visible()->with('items', 'branch')->where('status', 'completed')->where('updated_at', '>=', $todayStart)->latest('updated_at')->limit(12)->get(),
        ];
        return view($request->boolean('partial') ? 'admin._board' : 'admin.board', ['cols' => $cols]);
    }

    public function show(Order $order)
    {
        $this->guard($order);
        OrderService::refreshStripePayment($order);
        return view('admin.order', ['order' => $order->load('items', 'branch')]);
    }

    /** Kitchen ticket for an 80 mm receipt printer. */
    public function ticket(Order $order)
    {
        $this->guard($order);
        return view('admin.ticket', ['order' => $order->load('items', 'branch')]);
    }

    public function update(Request $request, Order $order)
    {
        $this->guard($order);
        if ($request->input('status') === 'cancelled' && ! $request->user()->allows('cancel')) {
            abort(403);
        }
        $order->update($request->validate([
            'status' => 'required|in:new,confirmed,preparing,out_for_delivery,completed,cancelled',
            'payment_status' => 'nullable|in:unpaid,pending,paid,failed,refunded',
        ]));
        // completed orders earn points; cancelled ones give back spent points
        \App\Services\LoyaltyService::onStatus($order);
        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'status' => $order->status]);
        }
        return back()->with('ok', __('site.admin.saved'));
    }

    /** A branch account may only open its own branch's orders. */
    private function guard(Order $order): void
    {
        abort_unless(request()->user()->canSee($order), 403);
    }

    /** Stop or restart meal delivery: a branch account for its own branch, the owner for the branch it picks. */
    public function delivery(Request $request)
    {
        $branch = auth()->user()->branch_id ?? (int) $request->validate(['branch_id' => 'required|integer|exists:branches,id'])['branch_id'];
        Setting::put('delivery_off.'.$branch, $request->boolean('off'));
        $name = \App\Models\Branch::find($branch)?->tr('name');
        return back()->with('ok', __($request->boolean('off') ? 'admin.delivery_off_on' : 'admin.delivery_off_off', ['branch' => $name]));
    }

    /** Pause or resume taking new orders: the owner pauses everything, a branch account only its branch. */
    public function pause(Request $request)
    {
        $branch = $request->user()->branch_id;
        Setting::put($branch ? 'orders_paused.'.$branch : 'orders_paused', $request->boolean('paused'));
        return back()->with('ok', __($request->boolean('paused') ? 'admin.paused_on' : 'admin.paused_off'));
    }

    /** The next step for an order (orders paid by card arrive "confirmed" and skip to the same step as "preparing"), as [status, label key], or null when it is finished. */
    public static function nextStep(Order $o): ?array
    {
        return match ($o->status) {
            // accepting an order starts preparing it straight away (no separate "start preparing" step)
            'new' => ['preparing', 'admin.next.new'],
            'confirmed', 'preparing' => $o->fulfillment === 'delivery' ? ['out_for_delivery', 'admin.next.preparing_delivery'] : ['completed', 'admin.next.preparing_pickup'],
            'out_for_delivery' => ['completed', 'admin.next.out_for_delivery'],
            default => null,
        };
    }
}

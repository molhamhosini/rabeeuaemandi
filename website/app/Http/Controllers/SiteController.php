<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;

class SiteController extends Controller
{
    public function home()
    {
        return view('site.home', [
            'featured' => Item::with('options', 'addonGroups.addons')->where('is_active', true)->where('is_featured', true)->orderBy('category_id')->get(),
            'categories' => Category::active()->get(),
            'branches' => Branch::active()->get(),
        ]);
    }

    public function menu()
    {
        return view('site.menu', [
            'categories' => Category::active()->with(['activeItems.options', 'activeItems.addonGroups.addons'])->get(),
            'branches' => Branch::active()->get(),
        ]);
    }

    /** Terms, refund policy, payment policy. */
    public function page(string $slug)
    {
        $page = \App\Support\Pages::get($slug);
        return view('site.page', ['slug' => $slug, 'page' => $page, 'blocks' => \App\Support\Pages::blocks($page['body'])]);
    }

    public function branches()
    {
        return view('site.branches', ['branches' => Branch::active()->get()]);
    }

    public function checkout()
    {
        return view('site.checkout', [
            'branches' => Branch::active()->get(),
            'cardEnabled' => OrderService::cardEnabled(),
            'methods' => OrderService::paymentMethods(),
            'delivery' => \App\Services\DeliveryService::forSite(),
            'anyFee' => \App\Services\DeliveryService::anyFee(),
        ]);
    }

    public function placeOrder(Request $request, OrderService $orders)
    {
        $data = $request->validate(OrderService::rules());
        $order = $orders->create($data, 'web');

        $redirect = $orders->redirectFor($order);

        return response()->json(['order' => $order->code, 'number' => $order->number, 'redirect' => $redirect, 'status_url' => route('order.show', $order)]);
    }

    public function order(Order $order, OrderService $orders)
    {
        OrderService::refreshStripePayment($order);
        $order->load('items', 'branch');
        return view('site.order', [
            'order' => $order,
            'whatsapp' => $orders->whatsappUrl($order),
        ]);
    }
}

@extends('layouts.site')
@section('title', __('site.checkout.title'))
@section('content')
@php($cashFee = \App\Services\OrderService::cashFee())
<div class="wrap">
  <form class="co" data-checkout data-action="{{ route('checkout.store') }}" novalidate>
    <div>
      <h1 style="font-size:2rem;margin-bottom:18px">{{ __('site.checkout.title') }}</h1>
      @if($paused = \App\Models\Setting::ordersPaused())<div class="card paused-note">{{ __('site.orders_paused_banner') }}</div>@endif
      <div class="card">
        <h3>{{ __('site.checkout.branch') }}</h3>
        <div class="seg">
          @foreach($branches as $i => $b)
          <label><input type="radio" name="branch_id" value="{{ $b->id }}" @checked($i === 0)><span><b>{{ $b->tr('name') }}</b><small>{{ $b->tr('address') }}</small></span></label>
          @endforeach
        </div>
      </div>
      <div class="card">
        <h3>{{ __('site.checkout.fulfillment') }}</h3>
        <div class="seg" style="margin-bottom:16px">
          <label><input type="radio" name="fulfillment" value="delivery" checked><span><b>{{ __('site.checkout.delivery') }}</b><small>{{ $anyFee ? __('site.delivery_to_door') : __('site.free_delivery') }}</small></span></label>
          <label><input type="radio" name="fulfillment" value="pickup"><span><b>{{ __('site.checkout.pickup') }}</b><small>{{ __('site.order.payments.unpaid') }}</small></span></label>
        </div>
        <p class="paused-note" data-delivery-off hidden style="margin:-6px 0 14px">{{ __('site.delivery_off_note') }}</p>
        <div class="field"><label for="n">{{ __('site.checkout.name') }}</label><input id="n" name="customer_name" autocomplete="name" required></div>
        <div class="field"><label for="p">{{ __('site.checkout.phone') }}</label><input id="p" name="customer_phone" type="tel" inputmode="tel" dir="ltr" placeholder="05X XXX XXXX" autocomplete="tel" required></div>
        <div class="field" hidden><label for="ar">{{ __('site.checkout.area') }}</label><select id="ar" name="area_id" data-ph="{{ __('site.checkout.area_ph') }}" data-req="{{ __('site.area_required_web') }}"></select></div>
        <div class="field" data-address><label for="a">{{ __('site.checkout.address') }}</label><textarea id="a" name="address" rows="2" placeholder="{{ __('site.checkout.address_ph') }}"></textarea></div>
        <div class="field"><label for="o">{{ __('site.checkout.notes') }}</label><textarea id="o" name="notes" rows="2" placeholder="{{ __('site.checkout.notes_ph') }}"></textarea></div>
      </div>
      <div class="card" data-when>
        <h3>{{ __('site.schedule.title') }}</h3>
        <div class="seg">
          <label data-asap><input type="radio" name="when" value="now" checked><span><b>{{ __('site.schedule.asap') }}</b><small>{{ __('site.schedule.asap_sub') }}</small></span></label>
          <label><input type="radio" name="when" value="later"><span><b>{{ __('site.schedule.later') }}</b><small>{{ __('site.schedule.later_sub') }}</small></span></label>
        </div>
        <p class="hours-note">{{ \App\Services\OrderService::hoursText() }}</p>
        <p class="lead-note" data-lead-note hidden></p>
        <div class="when-pick" data-when-at hidden>
          <div class="field" data-day-f><label for="wd">{{ __('site.schedule.day') }}</label><select id="wd" data-day></select></div>
          <div class="field"><label for="wt">{{ __('site.schedule.time') }}</label><select id="wt" data-time></select></div>
          <input type="hidden" name="scheduled_at">
        </div>
      </div>
      <div class="card">
        <h3>{{ __('site.checkout.payment') }}</h3>
        <div class="seg">
          @foreach($methods as $m)
          <label><input type="radio" name="payment_method" value="{{ $m }}" @checked($loop->first)><span><b>{{ __('site.checkout.pay_'.$m) }}</b><small>{{ __('site.checkout.pay_'.$m.'_sub') }}@if($m === 'cash' && $cashFee > 0) <b class="fee-note">(+{{ \App\Services\OrderService::money($cashFee) }} {{ __('site.aed') }})</b>@endif</small></span></label>
          @endforeach
        </div>
        @if(! $methods)<p class="err">{{ __('site.payment_unavailable') }}</p>@endif
        @php($rule = \App\Services\OrderService::onlineOnlyRule())
        <p class="lead-note" data-online-only="{{ json_encode($rule) }}" data-msg="{{ __('site.online_only', ['n' => $rule['max_meals']]) }}" data-no-card="{{ __('site.online_only_no_card') }}" hidden></p>
      </div>
    </div>
    <aside class="summary">
      <div class="card">
        <h3>{{ __('site.checkout.summary') }}</h3>
        <div data-cart-lines data-compact></div>
        <div class="sum" style="margin-top:10px"><span>{{ __('site.cart.subtotal') }}</span><span><span data-cart-total>0</span> {{ __('site.aed') }}</span></div>
        <div class="sum" data-delivery="{{ json_encode($delivery) }}" data-free="{{ __('site.cart.free') }}" data-hint="{{ __('site.free_hint') }}"><span>{{ __('site.cart.delivery') }}</span><span data-delivery-val>{{ __('site.cart.free') }}</span></div>
        <p class="lead-note" data-free-hint hidden></p>
        <div class="sum" data-cash-fee="{{ $cashFee }}" hidden><span>{{ __('site.cart.cash_fee') }}</span><span>{{ \App\Services\OrderService::money($cashFee) }} {{ __('site.aed') }}</span></div>
        <div class="sum total"><span>{{ __('site.cart.total') }}</span><span><span data-grand-total>0</span> {{ __('site.aed') }}</span></div>
        <button class="btn btn-primary btn-block" style="margin-top:14px" type="submit" data-submit @if($paused) data-paused @endif
          data-card="{{ __('site.checkout.submit_card') }}" data-wa="{{ __('site.checkout.submit_whatsapp') }}" data-cash="{{ __('site.checkout.submit_cash') }}"></button>
        <p class="err" data-branch-err hidden></p>
        <p class="err" data-err hidden></p>
      </div>
    </aside>
  </form>
</div>
@endsection

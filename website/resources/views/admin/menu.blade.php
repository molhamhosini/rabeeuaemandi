@extends('admin.layout')
@section('title', __('admin.menu'))
@section('heading', __('admin.menu'))
@section('top')<a class="btn-s gold" href="{{ route('admin.items.create') }}">+ {{ __('site.admin.add_item') }}</a>@endsection
@php($bn = $branches->keyBy('id'))
@section('content')
<div class="menu-bar" data-menu-bar>
<div class="fbar"><input class="q" type="search" placeholder="{{ __('admin.search_menu') }}" data-menu-q></div>
<div class="chips">@foreach($categories as $c)<a href="#cat-{{ $c->id }}">{{ $c->tr('name') }} <small>({{ $c->items->count() }})</small></a>@endforeach</div>
</div>
@foreach($categories as $c)
  <section data-cat id="cat-{{ $c->id }}">
  <h3 style="margin:22px 0 10px">{{ $c->tr('name') }} @if($c->lead_hours)<span class="when">⏰ {{ $c->lead_hours }} {{ __('admin.set.hours_unit') }}</span>@endif</h3>
  <table class="t">
    <tbody>
    @foreach($c->items as $i)
    <tr data-href="{{ route('admin.items.edit', $i) }}" data-name="{{ mb_strtolower($i->name_ar.' '.$i->name_en) }}">
      <td style="width:70px">@if($i->image)<img class="thumb" src="{{ $i->imageUrl() }}" alt="">@endif</td>
      <td><b>{{ $i->name_ar }}</b><br><small>{{ $i->name_en }}</small>
        @if($i->branchList())<br>@foreach($i->branchList() as $bid)<span class="branch-tag">{{ $bn->get($bid)?->tr('name') }}</span> @endforeach @endif</td>
      <td>{{ $i->price !== null ? \App\Services\OrderService::money($i->price) : $i->options->map(fn ($o) => $o->tr('name').' '.\App\Services\OrderService::money($o->price))->join(' · ') }}</td>
      <td>@if($i->is_featured)<span class="st">★</span>@endif</td>
      <td style="white-space:nowrap">
        <span class="st {{ $i->is_active ? 'st-paid' : 'st-cancelled' }}">{{ $i->is_active ? __('site.admin.active') : ($i->hidden_until ? __('admin.hidden_today') : __('admin.hidden_always')) }}</span>
        @if($i->is_active)
          <form method="post" action="{{ route('admin.items.hide_today', $i) }}" style="margin:0 4px 0 0;display:inline">@csrf @method('patch')<button class="st" style="border:0;cursor:pointer" title="{{ __('admin.hide_today_hint') }}">{{ __('admin.hide_today') }}</button></form>
          <form method="post" action="{{ route('admin.items.toggle', $i) }}" style="margin:0 4px 0 0;display:inline">@csrf @method('patch')<button class="st" style="border:0;cursor:pointer" title="{{ __('admin.hide_always_hint') }}">{{ __('admin.hide_always') }}</button></form>
        @else
          <form method="post" action="{{ route('admin.items.toggle', $i) }}" style="margin:0 4px 0 0;display:inline">@csrf @method('patch')<button class="st st-paid" style="border:0;cursor:pointer">{{ __('admin.show_now') }}</button></form>
        @endif
      </td>
      <td style="white-space:nowrap"><a class="link" href="{{ route('admin.items.edit', $i) }}">{{ __('site.admin.edit') }}</a>
        <form method="post" action="{{ route('admin.items.destroy', $i) }}" style="margin:0 10px 0 0;display:inline" onsubmit="return confirm(@js(__('admin.delete_confirm', ['item' => $i->name_ar])))">@csrf @method('delete')<button class="link" style="border:0;background:none;cursor:pointer;color:#B3261E;font:inherit">{{ __('admin.delete') }}</button></form></td>
    </tr>
    @endforeach
    </tbody>
  </table>
  </section>
@endforeach
@push('scripts')
<script>
  // the search and section tabs stay under the page header while scrolling
  const bar = document.querySelector('[data-menu-bar]'), head = document.querySelector('.top');
  const place = () => { const h = head ? head.offsetHeight : 0; bar.style.top = h + 'px'; document.querySelectorAll('[data-cat]').forEach(s => s.style.scrollMarginTop = (h + bar.offsetHeight + 8) + 'px'); };
  place(); addEventListener('resize', place);
  // after hiding, showing or deleting a dish, come back to the same place on the page
  const key = 'admin-menu-y';
  document.querySelectorAll('section[data-cat] form').forEach(f => f.addEventListener('submit', () => sessionStorage.setItem(key, scrollY)));
  const y = sessionStorage.getItem(key);
  if (y !== null) { sessionStorage.removeItem(key); history.scrollRestoration = 'manual'; const go = () => scrollTo(0, +y); go(); addEventListener('load', go); }
  document.querySelector('[data-menu-q]').addEventListener('input', e => {
    const q = e.target.value.trim().toLowerCase();
    document.querySelectorAll('[data-cat]').forEach(sec => {
      let any = false;
      sec.querySelectorAll('tr[data-name]').forEach(tr => { const on = !q || tr.dataset.name.includes(q); tr.hidden = !on; any ||= on; });
      sec.hidden = !any;
    });
  });
</script>
@endpush
@endsection

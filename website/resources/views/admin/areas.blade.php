@extends('admin.layout')
@section('title', __('admin.ar.title'))
@section('heading', __('admin.ar.title'))
@section('content')
<p class="sub" style="margin-bottom:16px;max-width:900px">{{ __('admin.ar.sub') }}</p>

{{-- delivery areas, one table per branch --}}
<form method="post" action="{{ route('admin.areas.update') }}" style="max-width:980px" data-areas>
  @csrf @method('put')
  @foreach($branches as $b)
    <div class="card set-sec" data-branch="{{ $b->id }}">
      <h3>{{ $b->tr('name') }}
        <small class="sub" style="font-weight:600">· {{ __('admin.ar.branch_fee') }}: {{ \App\Services\OrderService::money($b->delivery_fee) }} {{ __('site.aed') }}
          (<a href="{{ route('admin.branches') }}">{{ __('admin.ar.change_branch_fee') }}</a>)</small></h3>
      <table class="t areas-t">
        <thead><tr>
          <th>{{ __('admin.ar.name_ar') }}</th><th>{{ __('admin.ar.name_en') }}</th>
          <th style="width:130px">{{ __('admin.ar.fee') }}</th><th style="width:170px">{{ __('admin.ar.branch') }}</th>
          <th style="width:70px">{{ __('admin.ar.active') }}</th>
        </tr></thead>
        <tbody>
          @foreach($areas->get($b->id, collect()) as $a)
            <tr @class(['off' => ! $a->is_active])>
              <td><input name="areas[{{ $a->id }}][name_ar]" value="{{ $a->name_ar }}"></td>
              <td><input name="areas[{{ $a->id }}][name_en]" value="{{ $a->name_en }}" dir="ltr"></td>
              <td><input name="areas[{{ $a->id }}][fee]" type="number" min="0" step="0.5" dir="ltr" value="{{ $a->delivery_fee !== null ? (float) $a->delivery_fee : '' }}" placeholder="{{ (float) $b->delivery_fee }}"></td>
              <td><select name="areas[{{ $a->id }}][branch_id]">@foreach($branches as $o)<option value="{{ $o->id }}" @selected($o->id === $a->branch_id)>{{ $o->tr('name') }}</option>@endforeach</select></td>
              <td style="text-align:center"><input type="checkbox" name="areas[{{ $a->id }}][active]" value="1" @checked($a->is_active)></td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <template data-new-row>
        <tr class="new">
          <td><input name="new[__N__][name_ar]" placeholder="{{ __('admin.ar.new_ph') }}"></td>
          <td><input name="new[__N__][name_en]" dir="ltr"></td>
          <td><input name="new[__N__][fee]" type="number" min="0" step="0.5" dir="ltr" placeholder="{{ (float) $b->delivery_fee }}"></td>
          <td><select name="new[__N__][branch_id]">@foreach($branches as $o)<option value="{{ $o->id }}" @selected($o->id === $b->id)>{{ $o->tr('name') }}</option>@endforeach</select></td>
          <td></td>
        </tr>
      </template>
      <button type="button" class="btn-s ghost" style="margin-top:10px" data-add-area>+ {{ __('admin.ar.add') }}</button>
    </div>
  @endforeach
  <p class="sub" style="margin:-4px 0 12px">{{ __('admin.ar.fee_help') }}</p>
  <button class="btn btn-primary">{{ __('admin.ar.save_areas') }}</button>
</form>

{{-- free delivery rules --}}
<form method="post" action="{{ route('admin.areas.rules') }}" style="max-width:980px;margin-top:22px">
  @csrf @method('put')
  <div class="card set-sec">
    <h3>{{ __('admin.ar.free_title') }}</h3>
    <div class="field" style="max-width:360px"><label>{{ __('admin.ar.free_meals') }}</label>
      <input name="free_meals" type="number" min="0" max="100" step="1" dir="ltr" value="{{ $freeMeals }}">
      <small class="sub">{{ __('admin.ar.free_meals_sub') }}</small></div>
    <label style="font-weight:800;display:block;margin:14px 0 6px">{{ __('admin.ar.free_items') }}</label>
    <small class="sub" style="display:block;margin-bottom:10px">{{ __('admin.ar.free_items_sub') }}</small>
    @foreach($categories as $c)
      @continue($c->items->isEmpty())
      <details class="free-cat" @if($c->items->contains('free_delivery', true)) open @endif>
        <summary><b>{{ $c->tr('name') }}</b> <small class="sub">({{ $c->items->where('free_delivery', true)->count() }}/{{ $c->items->count() }})</small>
          <button type="button" class="btn-s ghost" data-all style="margin-inline-start:8px">{{ __('admin.ar.select_all') }}</button></summary>
        <div class="free-grid">
          @foreach($c->items as $i)
            <label><input type="checkbox" name="free_items[]" value="{{ $i->id }}" @checked($i->free_delivery)> {{ $i->tr('name') }}</label>
          @endforeach
        </div>
      </details>
    @endforeach
  </div>
  <button class="btn btn-primary">{{ __('admin.ar.save_rules') }}</button>
</form>

<style>
  .areas-t input,.areas-t select{width:100%;border:1px solid var(--line);border-radius:8px;padding:7px 8px;font:inherit;background:#fff}
  .areas-t tbody tr:hover{cursor:default}
  .areas-t tr.off td{opacity:.55}
  .areas-t tr.new td{background:#FFF9EE}
  .free-cat{border:1px solid var(--line);border-radius:12px;padding:8px 12px;margin-bottom:8px;background:#fff}
  .free-cat summary{cursor:pointer}
  .free-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px 14px;margin-top:10px}
  .free-grid label{display:flex;gap:8px;align-items:center;font-size:.92rem}
</style>
<script>
  (() => {
    let n = 0;
    document.querySelectorAll('[data-add-area]').forEach(btn => btn.addEventListener('click', () => {
      const card = btn.closest('[data-branch]');
      const html = card.querySelector('[data-new-row]').innerHTML.replaceAll('__N__', 'n' + (n++));
      card.querySelector('tbody').insertAdjacentHTML('beforeend', html);
      card.querySelector('tbody tr:last-child input').focus();
    }));
    document.querySelectorAll('[data-all]').forEach(b => b.addEventListener('click', e => {
      e.preventDefault();
      const boxes = [...b.closest('details').querySelectorAll('input[type=checkbox]')];
      const on = !boxes.every(x => x.checked);
      boxes.forEach(x => x.checked = on);
      b.closest('details').open = true;
    }));
  })();
</script>
@endsection

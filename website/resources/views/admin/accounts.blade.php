@extends('admin.layout')
@section('title', __('admin.acc.title'))
@section('heading', __('admin.acc.title'))
@section('content')
<p class="sub" style="margin-bottom:16px;max-width:860px;color:var(--muted)">{{ __('admin.acc.sub') }}</p>

@foreach($accounts as $u)
<form class="card acc" method="post" action="{{ route('admin.accounts.update', $u) }}" style="max-width:860px">
  @csrf @method('put')
  <div class="acc-h">
    <span class="tag {{ $u->branch_id ? 'br' : 'own' }}">{{ $u->branch ? $u->branch->tr('name') : __('admin.acc.owner') }}</span>
    @if($u->id === auth()->id())<small style="color:var(--muted)">{{ __('admin.acc.you') }}</small>@endif
  </div>
  <div class="two">
    <div class="field"><label>{{ __('admin.acc.name') }}</label><input name="name" value="{{ $u->name }}" required></div>
    <div class="field"><label>{{ __('admin.acc.email') }}</label><input name="email" type="email" value="{{ $u->email }}" dir="ltr" required></div>
    <div class="field"><label>{{ __('admin.acc.new_password') }}</label><input name="password" type="password" dir="ltr" autocomplete="new-password" placeholder="{{ __('admin.acc.keep_password') }}"></div>
    <div class="field"><label>{{ __('admin.acc.sees') }}</label>
      <select name="branch_id">
        <option value="">{{ __('admin.acc.all') }}</option>
        @foreach($branches as $b)<option value="{{ $b->id }}" @selected($u->branch_id === $b->id)>{{ __('admin.acc.only', ['b' => $b->tr('name')]) }}</option>@endforeach
      </select></div>
  </div>
  <div class="perms" data-perms @if($u->isOwner()) hidden @endif>
    <input type="hidden" name="perms_sent" value="1">
    <label class="ph">{{ __('admin.acc.perms') }}</label>
    <div class="pgrid">
      <label class="fixed"><input type="checkbox" checked disabled> {{ __('admin.acc.p.board') }}</label>
      @foreach(\App\Models\User::PERMISSIONS as $perm)
        <label><input type="checkbox" name="perms[]" value="{{ $perm }}" @checked(in_array($perm, $u->permissions ?? \App\Models\User::DEFAULT_PERMISSIONS, true))> {{ __('admin.acc.p.'.$perm) }}</label>
      @endforeach
    </div>
  </div>
  <div style="display:flex;gap:8px">
    <button class="btn-s">{{ __('site.admin.save') }}</button>
    @if($u->id !== auth()->id())
      <button class="btn-s no" form="del-{{ $u->id }}" onclick="return confirm({{ json_encode(__('admin.acc.delete_confirm', ['n' => $u->name])) }})">{{ __('admin.acc.delete') }}</button>
    @endif
  </div>
</form>
@if($u->id !== auth()->id())
<form id="del-{{ $u->id }}" method="post" action="{{ route('admin.accounts.destroy', $u) }}" hidden>@csrf @method('delete')</form>
@endif
@endforeach

<form class="card" method="post" action="{{ route('admin.accounts.store') }}" style="max-width:860px;border-style:dashed">
  @csrf
  <h3>{{ __('admin.acc.add') }}</h3>
  <div class="two">
    <div class="field"><label>{{ __('admin.acc.name') }}</label><input name="name" value="{{ old('name') }}" placeholder="{{ __('admin.acc.name_ph') }}" required></div>
    <div class="field"><label>{{ __('admin.acc.email') }}</label><input name="email" type="email" value="{{ old('email') }}" dir="ltr" placeholder="danah@rabeeuaemandi.com" required></div>
    <div class="field"><label>{{ __('admin.acc.password') }}</label><input name="password" type="password" dir="ltr" autocomplete="new-password" minlength="8" required></div>
    <div class="field"><label>{{ __('admin.acc.sees') }}</label>
      <select name="branch_id">
        @foreach($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') == $b->id)>{{ __('admin.acc.only', ['b' => $b->tr('name')]) }}</option>@endforeach
        <option value="">{{ __('admin.acc.all') }}</option>
      </select></div>
  </div>
  <div class="perms" data-perms @if(false) hidden @endif>
    <input type="hidden" name="perms_sent" value="1">
    <label class="ph">{{ __('admin.acc.perms') }}</label>
    <div class="pgrid">
      <label class="fixed"><input type="checkbox" checked disabled> {{ __('admin.acc.p.board') }}</label>
      @foreach(\App\Models\User::PERMISSIONS as $perm)
        <label><input type="checkbox" name="perms[]" value="{{ $perm }}" @checked(in_array($perm, old('perms', \App\Models\User::DEFAULT_PERMISSIONS), true))> {{ __('admin.acc.p.'.$perm) }}</label>
      @endforeach
    </div>
  </div>
  <small style="display:block;color:var(--muted);margin-bottom:12px">{{ __('admin.acc.password_help') }}</small>
  <button class="btn btn-primary">{{ __('admin.acc.create') }}</button>
</form>

<script>
  // the permission boxes matter only for branch accounts
  document.querySelectorAll('select[name=branch_id]').forEach(sel => {
    const box = sel.closest('form').querySelector('[data-perms]');
    const sync = () => { if (box) box.hidden = sel.value === ''; };
    sel.addEventListener('change', sync); sync();
  });
</script>
<style>
  .perms{border-top:1px dashed var(--line);margin:4px 0 14px;padding-top:12px}
  .perms .ph{display:block;font-weight:800;margin-bottom:8px}
  .pgrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px 14px}
  .pgrid label{display:flex;gap:8px;align-items:center;font-size:.92rem}
  .pgrid label.fixed{color:var(--muted)}
  .acc-h{display:flex;align-items:center;gap:10px;margin-bottom:10px}
  .acc .tag{display:inline-block;padding:4px 12px;border-radius:99px;font-weight:800;font-size:.85rem}
  .acc .tag.own{background:var(--brown);color:#fff}
  .acc .tag.br{background:#F4ECDD;color:var(--brown)}
</style>
@endsection

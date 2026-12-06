@extends('admin.layout')
@section('title', __('admin.pages'))
@section('heading', __('admin.pg.title'))
@section('content')
<form method="post" action="{{ route('admin.pages.update') }}" style="max-width:900px">
  @csrf @method('put')
  <p class="sub" style="margin-bottom:16px">{{ __('admin.pg.sub') }}</p>
  @foreach($pages as $slug => $langs)
    <div class="card set-sec">
      <h3>{{ $langs['ar']['default']['title'] }} · <span dir="ltr">{{ $langs['en']['default']['title'] }}</span>
        <a class="btn-s ghost" style="float:inline-end" href="{{ route('page.'.$slug) }}" target="_blank">{{ __('admin.pg.view') }}</a></h3>
      <div class="two">
        @foreach(['ar', 'en'] as $l)
          <div>
            <div class="field"><label>{{ __('admin.pg.title_f') }} ({{ strtoupper($l) }})</label>
              <input name="p[{{ $slug }}][{{ $l }}][title]" maxlength="120" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}" value="{{ old("p.$slug.$l.title", $langs[$l]['title']) }}" placeholder="{{ $langs[$l]['default']['title'] }}"></div>
            <div class="field"><label>{{ __('admin.pg.body_f') }} ({{ strtoupper($l) }})</label>
              <textarea name="p[{{ $slug }}][{{ $l }}][body]" rows="14" dir="{{ $l === 'ar' ? 'rtl' : 'ltr' }}">{{ old("p.$slug.$l.body", $langs[$l]['body'] !== '' ? $langs[$l]['body'] : $langs[$l]['default']['body']) }}</textarea></div>
          </div>
        @endforeach
      </div>
    </div>
  @endforeach
  <button class="btn btn-primary">{{ __('admin.pg.save') }}</button>
</form>
@endsection

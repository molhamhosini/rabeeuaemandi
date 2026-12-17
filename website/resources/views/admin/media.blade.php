@extends('admin.layout')
@section('title', __('admin.md.nav'))
@section('heading', __('admin.md.nav'))
@section('content')
<form method="post" action="{{ route('admin.media.update') }}" enctype="multipart/form-data" style="max-width:900px">
  @csrf @method('put')
  <div class="card set-sec">
    <h3>{{ __('admin.md.video') }}</h3>
    <p class="sub">{{ __('admin.md.video_sub') }}</p>
    <video src="{{ $video }}" controls muted playsinline style="width:100%;max-width:360px;border-radius:14px;background:#000;display:block;margin:10px 0"></video>
    <div class="field"><label>{{ __('admin.md.video_new') }}</label><input type="file" name="video" accept="video/mp4,video/quicktime,video/webm"><small style="color:var(--muted)">{{ __('admin.md.video_hint') }}</small></div>
    @if($customVideo)<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="video_default" value="1"> {{ __('admin.md.video_default') }}</label>@endif
  </div>

  <div class="card set-sec">
    <h3>{{ __('admin.md.promo') }}</h3>
    <p class="sub">{{ __('admin.md.promo_sub') }}</p>
    <label style="display:flex;gap:8px;align-items:center;font-weight:700;margin:8px 0"><input type="checkbox" name="promo_on" value="1" @checked($promo['on'])> {{ __('admin.md.promo_on') }}</label>
    @if($promo['image'])<img src="{{ $promo['image'] }}" alt="" style="width:100%;max-width:300px;border-radius:14px;display:block;margin:8px 0">@endif
    <div class="field"><label>{{ __('admin.md.promo_image') }}</label><input type="file" name="promo_image" accept="image/*"></div>
    <div class="two">
      <div class="field"><label>{{ __('admin.md.promo_title') }} (AR)</label><input name="title_ar" maxlength="120" value="{{ old('title_ar', $promo['title_ar']) }}"></div>
      <div class="field"><label>{{ __('admin.md.promo_title') }} (EN)</label><input name="title_en" maxlength="120" dir="ltr" value="{{ old('title_en', $promo['title_en']) }}"></div>
      <div class="field"><label>{{ __('admin.md.promo_text') }} (AR)</label><textarea name="text_ar" rows="3" maxlength="500">{{ old('text_ar', $promo['text_ar']) }}</textarea></div>
      <div class="field"><label>{{ __('admin.md.promo_text') }} (EN)</label><textarea name="text_en" rows="3" maxlength="500" dir="ltr">{{ old('text_en', $promo['text_en']) }}</textarea></div>
    </div>
  </div>
  <button class="btn btn-primary">{{ __('site.admin.save') }}</button>
</form>
@endsection

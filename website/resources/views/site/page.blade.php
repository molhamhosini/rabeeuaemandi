@extends('layouts.site')
@section('title', $page['title'])
@section('content')
<section class="menu-hero"><div class="wrap"><span class="eyebrow light">{{ __('site.brand') }}</span><h1>{{ $page['title'] }}</h1><i class="orn"></i></div></section>
<section class="section" style="padding-top:36px">
  <div class="wrap policy">
    @foreach($blocks as $b)
      @if($b['head'])<h3>{{ $b['head'] }}</h3>@endif
      @if($b['text'] !== '')<p>{!! nl2br(e($b['text'])) !!}</p>@endif
      @if($b['items'])<ul>@foreach($b['items'] as $li)<li>{{ $li }}</li>@endforeach</ul>@endif
    @endforeach
    <p class="policy-links">
      @foreach(\App\Support\Pages::SLUGS as $s)@if($s !== $slug)<a href="{{ route('page.'.$s) }}">{{ \App\Support\Pages::get($s)['title'] }}</a>@endif @endforeach
    </p>
  </div>
</section>
@endsection

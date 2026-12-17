<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Promo;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** The home video and the announcement picture the app shows when it opens. */
class MediaController extends Controller
{
    public function index()
    {
        return view('admin.media', [
            'video' => Promo::videoUrl(),
            'customVideo' => Promo::customVideo(),
            'promo' => [
                'on' => (bool) Setting::get('promo.on', false),
                'image' => ($i = Setting::get('promo.image')) ? asset($i) : null,
                'title_ar' => Setting::get('promo.title_ar', ''), 'title_en' => Setting::get('promo.title_en', ''),
                'text_ar' => Setting::get('promo.text_ar', ''), 'text_en' => Setting::get('promo.text_en', ''),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'video' => 'nullable|file|mimetypes:video/mp4,video/quicktime,video/webm|max:61440',
            'video_default' => 'nullable|boolean',
            'promo_image' => 'nullable|image|max:6144',
            'promo_on' => 'nullable|boolean',
            'title_ar' => 'nullable|string|max:120', 'title_en' => 'nullable|string|max:120',
            'text_ar' => 'nullable|string|max:500', 'text_en' => 'nullable|string|max:500',
        ]);

        if ($request->hasFile('video')) {
            Setting::put('media.hero_video', $this->store($request->file('video'), 'video-'));
        } elseif ($request->boolean('video_default')) {
            Setting::put('media.hero_video', '');
        }

        $changed = false;
        if ($request->hasFile('promo_image')) {
            Setting::put('promo.image', $this->store($request->file('promo_image'), 'promo-'));
            $changed = true;
        }
        foreach (['title_ar', 'title_en', 'text_ar', 'text_en'] as $f) {
            $v = trim((string) ($data[$f] ?? ''));
            if ($v !== (string) Setting::get("promo.$f", '')) $changed = true;
            Setting::put("promo.$f", $v);
        }
        $on = $request->boolean('promo_on');
        if ($on && ! Setting::get('promo.on', false)) $changed = true;
        Setting::put('promo.on', $on);
        // a new or edited announcement shows again to everyone
        if ($changed) Setting::put('promo.id', time());

        return back()->with('ok', __('site.admin.saved'));
    }

    private function store(UploadedFile $file, string $prefix): string
    {
        $name = uniqid($prefix).'.'.($file->extension() ?: 'bin');
        $file->move(public_path('uploads'), $name);
        return 'uploads/'.$name;
    }
}

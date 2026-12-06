<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Pages;
use Illuminate\Http\Request;

/** The owner's own text for the terms, refund policy and payment policy (empty = the default text). */
class PagesController extends Controller
{
    public function index()
    {
        $pages = [];
        foreach (Pages::SLUGS as $s) {
            foreach (['ar', 'en'] as $l) {
                $pages[$s][$l] = [
                    'title' => (string) Setting::get("page.$s.title.$l", ''),
                    'body' => (string) Setting::get("page.$s.body.$l", ''),
                    'default' => Pages::get($s, $l),
                ];
            }
        }
        return view('admin.pages', ['pages' => $pages]);
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (Pages::SLUGS as $s) {
            foreach (['ar', 'en'] as $l) {
                $rules["p.$s.$l.title"] = 'nullable|string|max:120';
                $rules["p.$s.$l.body"] = 'nullable|string|max:20000';
            }
        }
        $data = $request->validate($rules);
        foreach (Pages::SLUGS as $s) {
            foreach (['ar', 'en'] as $l) {
                foreach (['title', 'body'] as $f) {
                    $v = trim(str_replace("\r\n", "\n", (string) ($data['p'][$s][$l][$f] ?? '')));
                    // the default text left as it is stays the default (so later wording fixes reach it)
                    if ($v === trim(__("pages.$s.$f", [], $l))) $v = '';
                    Setting::put("page.$s.$f.$l", $v);
                }
            }
        }
        return back()->with('ok', __('site.admin.saved'));
    }
}

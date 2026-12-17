<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Item;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index()
    {
        return view('admin.menu', [
            'categories' => Category::orderBy('sort')->with('items.options', 'items.addonGroups')->get(),
            'branches' => \App\Models\Branch::orderBy('sort')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.item', ['item' => new Item(['is_active' => true]), 'categories' => Category::orderBy('sort')->get(), 'branches' => \App\Models\Branch::orderBy('sort')->get()]);
    }

    public function edit(Item $item)
    {
        return view('admin.item', ['item' => $item->load('options', 'addonGroups.addons'), 'categories' => Category::orderBy('sort')->get(), 'branches' => \App\Models\Branch::orderBy('sort')->get()]);
    }

    public function store(Request $request)
    {
        $item = Item::create($this->data($request));
        $this->syncOptions($item, $request);
        $this->syncAddonGroups($item, $request);
        $this->saveChoiceImages($request);
        return redirect()->route('admin.menu')->with('ok', __('site.admin.saved'));
    }

    public function update(Request $request, Item $item)
    {
        $item->update($this->data($request, $item));
        $this->syncOptions($item, $request);
        $this->syncAddonGroups($item, $request);
        $this->saveChoiceImages($request);
        return redirect()->route('admin.menu')->with('ok', __('site.admin.saved'));
    }

    /**
     * Pictures for the dish's choices and for 1 to 5 plates, uploaded beside them on the dish page.
     * Kept by the choice's Arabic name, so the same choice in other dishes shows it too.
     */
    private function saveChoiceImages(Request $request): void
    {
        $request->validate([
            'choice_img.*' => 'nullable|image|max:4096',
            'plates_img.*' => 'nullable|image|max:4096',
            'choice_name.*' => 'nullable|string|max:120',
        ]);
        $names = (array) $request->input('choice_name', []);
        foreach ((array) $request->file('choice_img', []) as $i => $file) {
            $name = trim((string) ($names[$i] ?? ''));
            if ($name === '' || ! $file) continue;
            \App\Models\Setting::put(\App\Support\ChoiceImages::choiceKey($name), $this->storeUpload($file, 'choice-'));
        }
        foreach ((array) $request->file('plates_img', []) as $n => $file) {
            $n = (int) $n;
            if ($n < 1 || $n > \App\Support\ChoiceImages::PLATES || ! $file) continue;
            \App\Models\Setting::put(\App\Support\ChoiceImages::platesKey($n), $this->storeUpload($file, 'plates-'));
        }
    }

    private function storeUpload(\Illuminate\Http\UploadedFile $file, string $prefix): string
    {
        $name = uniqid($prefix).'.'.$file->extension();
        $file->move(public_path('uploads'), $name);
        return 'uploads/'.$name;
    }

    public function toggle(Item $item)
    {
        $item->update(['is_active' => ! $item->is_active, 'hidden_until' => null]);
        return back()->with('ok', __('site.admin.saved'));
    }

    /** Hide a dish for the rest of today; it shows again at midnight. */
    public function hideToday(Item $item)
    {
        $item->update(['is_active' => false, 'hidden_until' => Item::endOfToday()]);
        return back()->with('ok', __('admin.hidden_today_ok', ['item' => $item->name_ar]));
    }

    public function destroy(Item $item)
    {
        $name = $item->name_ar;
        $item->delete(); // past orders keep the dish name in their lines
        return redirect()->route('admin.menu')->with('ok', __('admin.deleted_ok', ['item' => $name]));
    }

    private function data(Request $request, ?Item $item = null): array
    {
        $data = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name_ar' => 'required|string|max:120',
            'name_en' => 'required|string|max:120',
            'description_ar' => 'nullable|string|max:1000',
            'description_en' => 'nullable|string|max:1000',
            'price' => 'nullable|numeric|min:0|max:100000',
            'image' => 'nullable|image|max:4096',
            'options' => 'array',
            'options.*.name_ar' => 'nullable|string|max:80',
            'options.*.name_en' => 'nullable|string|max:80',
            'options.*.price' => 'nullable|numeric|min:0',
            'groups' => 'array|max:10',
            'groups.*.name_ar' => 'nullable|string|max:80',
            'groups.*.name_en' => 'nullable|string|max:80',
            'groups.*.lines' => 'nullable|string|max:3000',
            'groups.*.max_qty' => 'nullable|integer|min:0|max:50',
            'branches' => 'array',
            'branches.*' => 'integer|exists:branches,id',
        ]);
        // ticking every branch (or none) means the dish is everywhere
        $ids = array_values(array_unique(array_map('intval', $data['branches'] ?? [])));
        $data['branch_ids'] = $ids && count($ids) < \App\Models\Branch::count() ? $ids : null;
        unset($data['branches']);
        $data['is_active'] = $request->boolean('is_active');
        // switched on by hand: no longer waiting for tomorrow
        if ($data['is_active']) $data['hidden_until'] = null;
        $data['is_featured'] = $request->boolean('is_featured');
        unset($data['options'], $data['groups']);

        if ($request->hasFile('image')) {
            $name = uniqid('item-').'.'.$request->file('image')->extension();
            $request->file('image')->move(public_path('uploads'), $name);
            $data['image'] = 'uploads/'.$name;
        } else {
            unset($data['image']);
        }
        return $data;
    }

    private function syncOptions(Item $item, Request $request): void
    {
        $item->options()->delete();
        foreach (array_values($request->input('options', [])) as $i => $o) {
            if (blank($o['name_ar'] ?? null) || ! is_numeric($o['price'] ?? null)) continue;
            $item->options()->create([
                'name_ar' => $o['name_ar'], 'name_en' => $o['name_en'] ?: $o['name_ar'], 'price' => $o['price'], 'sort' => $i,
            ]);
        }
    }

    /**
     * Each group is typed as one choice per line: "Arabic name | English name | price | most plates".
     * The price is added to the dish price and may be left out (free); most plates (a lamb cut) is optional.
     */
    private function syncAddonGroups(Item $item, Request $request): void
    {
        $item->addonGroups()->delete();
        $sort = 0;
        foreach (array_values($request->input('groups', [])) as $g) {
            if (blank($g['name_ar'] ?? null)) continue;
            $lines = collect(preg_split('/\R/u',(string) ($g['lines'] ?? '')))
                ->map(fn ($l) => array_map('trim', explode('|', $l)))
                ->filter(fn ($p) => filled($p[0]));
            if ($lines->isEmpty()) continue;
            $group = $item->addonGroups()->create([
                'name_ar' => $g['name_ar'], 'name_en' => ($g['name_en'] ?? null) ?: $g['name_ar'],
                'required' => ! empty($g['required']), 'multiple' => ! empty($g['multiple']), 'sort' => $sort++,
                // above 0 makes the group a counter, e.g. 1 to 8 plates per lamb
                'max_qty' => max(0, min(50, (int) ($g['max_qty'] ?? 0))),
            ]);
            foreach ($lines->values() as $i => $p) {
                $group->addons()->create([
                    'name_ar' => $p[0], 'name_en' => ($p[1] ?? '') ?: $p[0],
                    'price' => is_numeric($p[2] ?? null) ? max(0, (float) $p[2]) : 0, 'sort' => $i,
                    // optional 4th column: most plates with this choice (a lamb cut)
                    'max_plates' => ctype_digit($p[3] ?? '') && (int) $p[3] > 0 ? min(50, (int) $p[3]) : null,
                ]);
            }
        }
    }
}

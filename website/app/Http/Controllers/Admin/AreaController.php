<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Item;
use App\Models\Setting;
use App\Services\DeliveryService;
use Illuminate\Http\Request;

/**
 * Delivery areas and fees: each area belongs to the branch that delivers there and may have
 * its own fee (far areas). Also the free-delivery rules: dishes that always deliver free, and
 * the number of meals that makes delivery free.
 */
class AreaController extends Controller
{
    public function index()
    {
        return view('admin.areas', [
            'branches' => Branch::orderBy('sort')->get(),
            'areas' => Area::orderBy('branch_id')->orderByDesc('is_active')->orderBy('sort')->orderBy('id')->get()->groupBy('branch_id'),
            'categories' => Category::with(['items' => fn ($q) => $q->orderBy('sort')])->orderBy('sort')->get(),
            'freeMeals' => DeliveryService::freeMeals(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'areas' => 'array',
            'areas.*.name_ar' => 'nullable|string|max:100',
            'areas.*.name_en' => 'nullable|string|max:100',
            'areas.*.fee' => 'nullable|numeric|min:0|max:500',
            'areas.*.branch_id' => 'required|exists:branches,id',
            'areas.*.active' => 'nullable|boolean',
            'new' => 'array',
            'new.*.name_ar' => 'nullable|string|max:100',
            'new.*.name_en' => 'nullable|string|max:100',
            'new.*.fee' => 'nullable|numeric|min:0|max:500',
            'new.*.branch_id' => 'required|exists:branches,id',
        ]);
        foreach ($data['areas'] ?? [] as $id => $a) {
            $area = Area::find($id);
            if (! $area) continue;
            $ar = trim((string) ($a['name_ar'] ?? ''));
            // an emptied name switches the area off rather than deleting it (old orders keep it)
            $area->fill([
                'name_ar' => $ar !== '' ? $ar : $area->name_ar,
                'name_en' => trim((string) ($a['name_en'] ?? '')) ?: ($ar !== '' ? $ar : $area->name_en),
                'delivery_fee' => ($a['fee'] ?? '') === '' || $a['fee'] === null ? null : round((float) $a['fee'], 2),
                'branch_id' => (int) $a['branch_id'],
                'is_active' => $ar !== '' && ! empty($a['active']),
            ])->save();
        }
        foreach ($data['new'] ?? [] as $a) {
            $ar = trim((string) ($a['name_ar'] ?? ''));
            if ($ar === '') continue;
            Area::create([
                'branch_id' => (int) $a['branch_id'],
                'name_ar' => $ar,
                'name_en' => trim((string) ($a['name_en'] ?? '')) ?: $ar,
                'delivery_fee' => ($a['fee'] ?? '') === '' || $a['fee'] === null ? null : round((float) $a['fee'], 2),
                'sort' => (int) Area::where('branch_id', $a['branch_id'])->max('sort') + 1,
                'is_active' => true,
            ]);
        }
        return back()->with('ok', __('site.admin.saved'));
    }

    public function rules(Request $request)
    {
        $data = $request->validate([
            'free_meals' => 'nullable|integer|min:0|max:100',
            'free_items' => 'array',
            'free_items.*' => 'integer|exists:items,id',
        ]);
        Setting::put('delivery.free_meals', (int) ($data['free_meals'] ?? 0));
        $ids = $data['free_items'] ?? [];
        Item::whereIn('id', $ids)->update(['free_delivery' => true]);
        Item::whereNotIn('id', $ids)->update(['free_delivery' => false]);
        return back()->with('ok', __('site.admin.saved'));
    }
}

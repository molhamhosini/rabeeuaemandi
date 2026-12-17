<?php

namespace App\Models;

use App\Support\Localized;
use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    use Localized;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'is_featured' => 'boolean', 'free_delivery' => 'boolean', 'price' => 'decimal:2', 'branch_ids' => 'array', 'hidden_until' => 'datetime'];

    public function category() { return $this->belongsTo(Category::class); }

    public function options() { return $this->hasMany(ItemOption::class)->orderBy('sort'); }

    protected static function booted(): void
    {
        // switching a rice dish on or off changes the rice choices in every meal
        static::saved(fn () => ItemAddonGroup::forgetHiddenRice());
        static::deleted(fn () => ItemAddonGroup::forgetHiddenRice());
    }

    /** Dishes hidden for today only come back once their time is up (checked at the start of each request). */
    public static function bringBackHidden(): void
    {
        try {
            $n = static::where('is_active', false)->whereNotNull('hidden_until')->where('hidden_until', '<=', now())
                ->update(['is_active' => true, 'hidden_until' => null]);
            if ($n) ItemAddonGroup::forgetHiddenRice();
        } catch (\Throwable) {
            // column not migrated yet
        }
    }

    /** Midnight tonight in Abu Dhabi: when a dish hidden for today shows again. */
    public static function endOfToday(): \Illuminate\Support\Carbon
    {
        return now('Asia/Dubai')->addDay()->startOfDay()->utc();
    }

    public function addonGroups() { return $this->hasMany(ItemAddonGroup::class)->orderBy('sort'); }

    /** The customer has something to pick before adding to the cart. */
    public function hasChoices(): bool
    {
        return $this->options->isNotEmpty() || $this->addonGroups->isNotEmpty();
    }

    /** Empty branch list means every branch makes this dish. */
    public function availableAt(int|string|null $branchId): bool
    {
        return empty($this->branch_ids) || in_array((int) $branchId, array_map('intval', $this->branch_ids), true);
    }

    /** The branch ids that have it, or [] for all branches. */
    public function branchList(): array
    {
        return array_values(array_map('intval', $this->branch_ids ?? []));
    }

    public function imageUrl(): ?string
    {
        if (! $this->image) return null;
        return str_starts_with($this->image, 'http') ? $this->image : asset($this->image);
    }

    /** Lowest price shown on the card ("from 1225"). */
    public function displayPrice(): ?float
    {
        if ($this->price !== null) return (float) $this->price;
        $min = $this->options->min('price');
        return $min !== null ? (float) $min : null;
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name' => ['ar' => $this->name_ar, 'en' => $this->name_en],
            'description' => ['ar' => $this->description_ar, 'en' => $this->description_en],
            'price' => $this->price !== null ? (float) $this->price : null,
            'image' => $this->imageUrl(),
            'featured' => $this->is_featured,
            'free_delivery' => (bool) $this->free_delivery,
            'options' => $this->options->map(fn ($o) => [
                'id' => $o->id, 'name' => ['ar' => $o->name_ar, 'en' => $o->name_en], 'price' => (float) $o->price,
                'image' => $this->imageUrl(),
            ])->values(),
            'addon_groups' => $this->addonGroups->filter(fn ($g) => $g->available()->isNotEmpty())->map(fn ($g) => $g->toApi($this->imageUrl()))->values(),
            'lead_hours' => (int) $this->category?->lead_hours,
            // only these branches make it; empty = every branch
            'branch_ids' => $this->branchList(),
        ];
    }
}

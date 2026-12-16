<?php

namespace App\Models;

use App\Support\Localized;
use Illuminate\Database\Eloquent\Model;

class ItemAddonGroup extends Model
{
    use Localized;

    protected $guarded = [];

    protected $casts = ['multiple' => 'boolean', 'required' => 'boolean', 'max_qty' => 'integer'];

    public function item() { return $this->belongsTo(Item::class); }

    public function addons() { return $this->hasMany(ItemAddon::class)->orderBy('sort'); }

    private static ?array $hiddenRice = null;

    /**
     * Rice types the owner switched off: a rice dish in the rice section ("أرز مندي") that is hidden
     * also hides the matching "نوع الرز" choice ("مندي") in every meal.
     */
    public static function hiddenRice(): array
    {
        if (static::$hiddenRice === null) {
            static::$hiddenRice = Item::where('is_active', false)
                ->whereHas('category', fn ($q) => $q->where('slug', 'rice'))
                ->pluck('name_ar')->map(fn ($n) => static::riceName($n))->filter()->values()->all();
        }
        return static::$hiddenRice;
    }

    public static function forgetHiddenRice(): void
    {
        static::$hiddenRice = null;
    }

    /** "أرز مندي" / "رز مندي" -> "مندي" */
    public static function riceName(string $name): string
    {
        return trim(preg_replace('/^\s*(أرز|ارز|رز)\s+/u', '', $name));
    }

    /** A rice-type group ("نوع الرز", or extra rice by type), where switched-off rice types are left out. */
    public function isRiceType(): bool
    {
        return str_contains($this->name_ar, 'نوع الرز') || str_contains($this->name_ar, 'نوع الأرز')
            || $this->name_ar === \App\Support\ExtraRice::GROUP[0];
    }

    /** The choices customers can pick now. */
    public function available()
    {
        if (! $this->isRiceType() || ! static::hiddenRice()) return $this->addons;
        return $this->addons->reject(fn ($a) => in_array(static::riceName($a->name_ar), static::hiddenRice(), true))->values();
    }

    public function toApi(?string $dishImage = null): array
    {
        return [
            'id' => $this->id,
            'name' => ['ar' => $this->name_ar, 'en' => $this->name_en],
            'multiple' => $this->multiple,
            'max_qty' => (int) $this->max_qty, // above 0: a counter, e.g. 1 to 8 plates
            'required' => $this->required,
            // pictures of 1, 2, 3... plates: the app shows the counter as picture choices
            'count_images' => \App\Support\ChoiceImages::plates((int) $this->max_qty),
            'addons' => $this->available()->map(fn ($a) => [
                'id' => $a->id, 'name' => ['ar' => $a->name_ar, 'en' => $a->name_en], 'price' => (float) $a->price,
                'image' => \App\Support\ChoiceImages::addon($a->name_ar, $dishImage, (int) $this->max_qty > 0),
                // a lamb cut caps the plates
                'max_plates' => $a->max_plates ? (int) $a->max_plates : null,
            ])->values(),
        ];
    }
}

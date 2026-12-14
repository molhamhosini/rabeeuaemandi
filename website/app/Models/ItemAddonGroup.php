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

    public function toApi(?string $dishImage = null): array
    {
        return [
            'id' => $this->id,
            'name' => ['ar' => $this->name_ar, 'en' => $this->name_en],
            'multiple' => $this->multiple,
            'max_qty' => (int) $this->max_qty, // above 0: a counter, e.g. 1 to 8 plates
            'required' => $this->required,
            'addons' => $this->addons->map(fn ($a) => [
                'id' => $a->id, 'name' => ['ar' => $a->name_ar, 'en' => $a->name_en], 'price' => (float) $a->price,
                'image' => \App\Support\ChoiceImages::addon($a->name_ar, $dishImage, (int) $this->max_qty > 0),
            ])->values(),
        ];
    }
}

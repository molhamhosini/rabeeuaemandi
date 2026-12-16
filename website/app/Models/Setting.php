<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Small key/value store for what the owner changes from the admin (hours, payment methods, pause). */
class Setting extends Model
{
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];

    /** Restaurant config keys the admin settings page can override. */
    public const HOURS = ['open', 'last', 'meal_minutes', 'book_days'];

    /** Payment methods the owner can switch on and off. Card also needs the Stripe key. */
    public const PAYMENTS = ['cash', 'whatsapp', 'card'];

    private static ?array $cache = null;

    private static function values(): array
    {
        if (static::$cache === null) {
            try {
                static::$cache = static::query()->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all();
            } catch (\Throwable) {
                static::$cache = []; // table not migrated yet
            }
        }
        return static::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, static::values()) ? static::values()[$key] : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        static::$cache = null;
        if (str_starts_with($key, 'hours.')) static::applyToConfig();
    }

    public static function forget(): void
    {
        static::$cache = null;
    }

    /** The owner paused new orders from the admin (kitchen too busy). */
    public static function ordersPaused(): bool
    {
        return (bool) static::get('orders_paused', false);
    }

    /** A branch account paused its own branch (the other branch keeps taking orders). */
    public static function branchPaused(?int $branchId): bool
    {
        return $branchId !== null && (bool) static::get('orders_paused.'.$branchId, false);
    }

    /**
     * Google Play review account: one phone number that signs in with a fixed code the owner sets
     * in Admin > Settings (Google's reviewers can't receive our SMS). Its orders stay off the kitchen board.
     */
    public static function reviewPhone(): ?string
    {
        $p = static::get('review.phone');
        return is_string($p) && $p !== '' && static::reviewCode() ? $p : null;
    }

    public static function reviewCode(): ?string
    {
        $v = static::get('review.code');
        if (! is_string($v) || $v === '') return null;
        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($v);
        } catch (\Throwable) {
            return null;
        }
    }

    /** A branch stopped delivering meals for now (pickup, banquets and cooking service still go on). */
    public static function deliveryOff(?int $branchId): bool
    {
        return $branchId !== null && (bool) static::get('delivery_off.'.$branchId, false);
    }

    /** Stripe keys the owner enters in Admin > Settings. Secret ones are stored encrypted with APP_KEY. */
    public const STRIPE = ['key' => false, 'secret' => true, 'webhook_secret' => true];

    /** A Stripe key from the admin settings (decrypted), or null when the owner has not entered one. */
    public static function stripe(string $name): ?string
    {
        $v = static::get('stripe.'.$name);
        if (! is_string($v) || $v === '') return null;
        if (! self::STRIPE[$name]) return $v;
        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($v);
        } catch (\Throwable) {
            return null; // APP_KEY changed: the owner has to enter the key again
        }
    }

    /** Save (or with null, remove) a Stripe key from the admin settings. */
    public static function putStripe(string $name, ?string $value): void
    {
        if ($value === null || $value === '') {
            static::whereKey('stripe.'.$name)->delete();
            static::$cache = null;
        } else {
            static::put('stripe.'.$name, self::STRIPE[$name] ? \Illuminate\Support\Facades\Crypt::encryptString($value) : $value);
        }
        static::applyToConfig();
    }

    /** Copy the owner's hours and Stripe keys into config so the ordering rules and payments use them. */
    public static function applyToConfig(): void
    {
        foreach (self::HOURS as $k) {
            $v = static::get('hours.'.$k);
            if ($v !== null && $v !== '') config(['restaurant.'.$k => $v]);
        }
        // keys entered in the admin win over STRIPE_* in .env
        foreach (array_keys(self::STRIPE) as $k) {
            if ($v = static::stripe($k)) config(['services.stripe.'.$k => $v]);
        }
    }
}

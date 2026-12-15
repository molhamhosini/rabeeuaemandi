<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_admin', 'branch_id', 'permissions'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** A branch account sees and runs only this branch; the owner (no branch) sees everything. */
    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function isOwner(): bool
    {
        return $this->is_admin && $this->branch_id === null;
    }

    /**
     * What the owner can give a branch account. The order board is always there.
     * dashboard/history/cancel/pause concern only the account's branch; menu/areas/pages change the
     * whole restaurant. Settings (payments, Stripe), branches and accounts stay with the owner.
     */
    public const PERMISSIONS = ['dashboard', 'history', 'cancel', 'pause', 'menu', 'areas', 'pages'];

    /** A new branch account starts with these. */
    public const DEFAULT_PERMISSIONS = ['dashboard', 'history', 'cancel', 'pause'];

    public function allows(string $permission): bool
    {
        if ($this->isOwner()) return true;
        return $this->is_admin && in_array($permission, $this->permissions ?? self::DEFAULT_PERMISSIONS, true);
    }

    /** May this account open the order? */
    public function canSee(Order $order): bool
    {
        return $this->is_admin && ($this->branch_id === null || $this->branch_id === $order->branch_id);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'permissions' => 'array',
        ];
    }
}

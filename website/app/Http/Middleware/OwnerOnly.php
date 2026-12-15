<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * owner           pages only the owner opens (settings, branches, accounts)
 * owner:menu      the owner, or a branch account the owner gave that permission
 */
class OwnerOnly
{
    public function handle(Request $request, Closure $next, ?string $permission = null)
    {
        $user = $request->user();
        $ok = $permission ? $user?->allows($permission) : $user?->isOwner();
        if (! $ok) {
            if ($request->expectsJson()) abort(403);
            return redirect()->route('admin.board')->withErrors(['owner' => __('admin.acc.not_allowed')]);
        }
        return $next($request);
    }
}

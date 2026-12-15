<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Pages only the owner may open (menu, settings, branches, areas, pages, accounts); branch accounts get the board. */
class OwnerOnly
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()?->isOwner()) {
            if ($request->expectsJson()) abort(403);
            return redirect()->route('admin.board')->withErrors(['owner' => __('admin.acc.owner_only')]);
        }
        return $next($request);
    }
}

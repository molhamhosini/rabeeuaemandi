<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Dishes the owner hid for today only show again once the day is over. */
class BringBackHiddenDishes
{
    public function handle(Request $request, Closure $next)
    {
        \App\Models\Item::bringBackHidden();
        return $next($request);
    }
}

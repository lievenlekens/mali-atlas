<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Alleen medewerkers van Mali Media. Externen gaan naar hun eigen omgeving. */
class EnsureInternal
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()?->isInternal()) {
            return redirect()->route('portal.home');
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Team van Mali Media: Nederlands. Klanten en partners: de taal van hun klant (nl, fr of en).
 * Op een plan geldt altijd de taal van de klant van dat plan (zie PortalController).
 */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $locale = 'nl';
        if ($user && ! $user->isInternal()) {
            $locale = $user->clients()->orderBy('clients.id')->value('language') ?: ($user->language ?: 'en');
        }
        app()->setLocale(in_array($locale, ['nl', 'fr', 'en'], true) ? $locale : 'en');

        return $next($request);
    }
}

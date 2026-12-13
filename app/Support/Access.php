<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eén plek die beslist wie wat ziet. Elke controller en elke weergave vraagt het hier.
 * Regel: standaard dicht. Een externe ziet niets tenzij Mali Media het deelde.
 */
class Access
{
    /** De rol van een gebruiker bij een klant, of null. Een verlopen toegang telt niet. */
    public static function roleAt(User $user, Client|int $client): ?string
    {
        $clientId = $client instanceof Client ? $client->id : $client;
        $row = $user->clients()->where('clients.id', $clientId)->first();
        if (! $row) {
            return null;
        }
        $expires = $row->pivot->expires_on;
        if ($expires && now()->startOfDay()->gt(\Illuminate\Support\Carbon::parse($expires))) {
            return null;
        }

        return $row->pivot->access_role;
    }

    /** Klanten die deze gebruiker mag openen. */
    public static function clients(User $user): Builder
    {
        if ($user->isAdmin()) {
            return Client::query();
        }

        return Client::query()->whereIn('id', $user->clients()
            ->where(fn ($q) => $q->whereNull('client_user.expires_on')->orWhereDate('client_user.expires_on', '>=', now()->toDateString()))
            ->pluck('clients.id'));
    }

    public static function canSeeClient(User $user, Client $client): bool
    {
        return $user->isAdmin() || self::roleAt($user, $client) !== null;
    }

    /** Intern team met toegang tot deze klant. */
    public static function isTeam(User $user, Client|int $client): bool
    {
        return $user->isAdmin() || ($user->isInternal() && self::roleAt($user, $client) === 'team');
    }

    /** Plannen opmaken, wijzigen, delen: beheerder of accountmanager in het team van de klant. */
    public static function canManagePlan(User $user, Plan $plan): bool
    {
        return $user->isAdmin() || ($user->role === 'accountmanager' && self::isTeam($user, $plan->client_id));
    }

    /** Inkoop, managementvergoeding, commissie, facturatieverhouding: nooit buiten beheerder en accountmanager. */
    public static function canSeeInternalFinance(User $user, Plan $plan): bool
    {
        return self::canManagePlan($user, $plan);
    }

    /** Mag deze gebruiker het plan bekijken? */
    public static function canSeePlan(User $user, Plan $plan): bool
    {
        if (self::isTeam($user, $plan->client_id)) {
            return true;
        }
        if ($user->isInternal()) {
            return false;
        }

        return $plan->isShared() && self::roleAt($user, $plan->client_id) !== null;
    }

    /** Ziet deze gebruiker bedragen in het plan? */
    public static function canSeeAmounts(User $user, Plan $plan): bool
    {
        if (self::isTeam($user, $plan->client_id)) {
            return true;
        }

        return $plan->isShared() && $plan->share_budget && self::roleAt($user, $plan->client_id) === 'klant_beslisser';
    }

    /** Welke taak-zichtbaarheden ziet deze gebruiker? */
    public static function taskVisibilities(User $user, Plan $plan): array
    {
        if (self::isTeam($user, $plan->client_id)) {
            return ['intern', 'klant', 'partner'];
        }

        return match (self::roleAt($user, $plan->client_id)) {
            'klant_beslisser', 'klant_medewerker' => ['klant', 'partner'],
            'partner' => ['partner'],
            default => [],
        };
    }

    public static function canSeeDecisions(User $user, Plan $plan): array
    {
        if (self::isTeam($user, $plan->client_id)) {
            return ['intern', 'klant'];
        }

        return self::roleAt($user, $plan->client_id) === 'klant_beslisser' && $plan->isShared() ? ['klant'] : [];
    }

    /** Partners zien alleen plaatsingen die voor hen zichtbaar zijn gezet. */
    public static function placementFilter(User $user, Plan $plan): ?\Closure
    {
        if (self::isTeam($user, $plan->client_id)) {
            return null;
        }
        if (self::roleAt($user, $plan->client_id) === 'partner') {
            return fn ($placement) => $placement->visible_to_partners;
        }

        return null;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Client;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $clients = Access::clients($request->user())->withCount('plans')->with(['plans' => fn ($q) => $q->orderByDesc('year')->orderBy('name')])->orderBy('name')->get();

        return view('clients.index', compact('clients'));
    }

    public function store(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['beheerder', 'accountmanager'], true), 403);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'language' => 'required|in:nl,fr,en',
            'vat_regime' => ['nullable', Rule::in(array_keys(Client::VAT_REGIMES))],
        ]);
        $data['vat_regime'] ??= 'be';
        $client = Client::create($data);
        // Wie een klant aanmaakt, hoort meteen bij het team van die klant.
        if (! $request->user()->isAdmin()) {
            $client->users()->attach($request->user()->id, ['access_role' => 'team']);
        }
        Activity::record('klant aangemaakt', client: $client);

        return redirect()->route('clients.show', $client)->with('status', 'Klant aangemaakt.');
    }

    public function show(Request $request, Client $client)
    {
        abort_unless(Access::isTeam($request->user(), $client), 403);
        $client->load(['plans' => fn ($q) => $q->orderByDesc('year')->orderBy('name'), 'users']);
        $users = User::orderBy('name')->get();
        $canManage = in_array($request->user()->role, ['beheerder', 'accountmanager'], true);

        return view('clients.show', compact('client', 'users', 'canManage'));
    }

    public function update(Request $request, Client $client)
    {
        $this->authorizeManage($request, $client);
        $data = $request->validate([
            'name' => 'required|string|max:150', 'language' => 'required|in:nl,fr,en', 'notes' => 'nullable|string|max:5000',
            'country' => 'nullable|string|size:2', 'vat_number' => 'nullable|string|max:30',
            'vat_regime' => ['required', Rule::in(array_keys(Client::VAT_REGIMES))],
        ]);
        $data['country'] = isset($data['country']) ? strtoupper($data['country']) : null;
        $client->update($data);
        Activity::record('klant gewijzigd', client: $client);

        return back()->with('status', 'Klant bewaard.');
    }

    public function attach(Request $request, Client $client)
    {
        $this->authorizeManage($request, $client);
        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'access_role' => ['required', Rule::in(array_keys(Client::ACCESS_ROLES))],
            'expires_on' => 'nullable|date|after:today',
        ]);
        $user = User::findOrFail($data['user_id']);
        // Een interne medewerker kan geen klantrol krijgen en omgekeerd.
        if ($user->isInternal() !== ($data['access_role'] === 'team')) {
            return back()->withErrors(['access_role' => 'Medewerkers van Mali Media krijgen de rol "Team"; externen een klant- of partnerrol.']);
        }
        $client->users()->syncWithoutDetaching([$user->id => ['access_role' => $data['access_role'], 'expires_on' => $data['expires_on'] ?? null]]);
        Activity::record('toegang gegeven', client: $client, details: $user->email.' als '.Client::ACCESS_ROLES[$data['access_role']]);

        return back()->with('status', $user->name.' heeft nu toegang.');
    }

    public function detach(Request $request, Client $client, User $user)
    {
        $this->authorizeManage($request, $client);
        $client->users()->detach($user->id);
        Activity::record('toegang ingetrokken', client: $client, details: $user->email);

        return back()->with('status', 'Toegang ingetrokken voor '.$user->name.'.');
    }

    private function authorizeManage(Request $request, Client $client): void
    {
        $u = $request->user();
        abort_unless($u->isAdmin() || ($u->role === 'accountmanager' && Access::isTeam($u, $client)), 403);
    }

    /** Logo opladen (PNG, JPG of WebP). SVG niet: dat kan code bevatten. */
    public function logo(Request $request, Client $client)
    {
        $this->authorizeManage($request, $client);
        if ($request->boolean('remove')) {
            if ($client->logo_path) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($client->logo_path);
            }
            $client->forceFill(['logo_path' => null])->save();

            return back()->with('status', 'Logo verwijderd.');
        }
        $request->validate(['logo' => 'required|file|max:2048|mimes:png,jpg,jpeg,webp']);
        if ($client->logo_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($client->logo_path);
        }
        $ext = strtolower($request->file('logo')->getClientOriginalExtension());
        $path = $request->file('logo')->storeAs('logos', $client->id.'-'.\Illuminate\Support\Str::random(8).'.'.$ext, 'local');
        $client->forceFill(['logo_path' => $path])->save();
        Activity::record('logo opgeladen', client: $client);

        return back()->with('status', 'Logo bewaard. Het staat nu bovenaan in de omgeving van de klant.');
    }

    /** Logo tonen aan wie bij deze klant hoort (of intern). */
    public function showLogo(Request $request, Client $client)
    {
        $u = $request->user();
        abort_unless($client->logo_path && ($u->isInternal() || $u->clients()->whereKey($client->id)->exists()), 404);

        return response()->file(\Illuminate\Support\Facades\Storage::disk('local')->path($client->logo_path), ['Cache-Control' => 'private, max-age=86400']);
    }
}

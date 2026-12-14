<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ExactConnection;
use App\Services\ExactOnline;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Koppeling met Exact Online beheren (alleen beheerders). */
class ExactController extends Controller
{
    public function index()
    {
        return view('exact.index', [
            'configured' => ExactOnline::configured(),
            'connection' => ExactOnline::connection(),
            'redirect' => ExactOnline::redirectUri(),
            'clientId' => ExactOnline::clientId(),
        ]);
    }

    /** Client ID en secret van de app-registratie bewaren (versleuteld). Het secret wordt nooit teruggetoond. */
    public function credentials(Request $request)
    {
        $data = $request->validate(['client_id' => 'required|string|max:100', 'client_secret' => 'nullable|string|max:200']);
        \App\Support\Settings::set('exact_client_id', trim($data['client_id']));
        if (filled($data['client_secret'] ?? null)) {
            \App\Support\Settings::set('exact_client_secret', trim($data['client_secret']));
        }
        Activity::record('Exact-app ingesteld');

        return redirect()->route('exact.index')->with('status', 'Gegevens van de Exact-app bewaard. Klik nu op "Exact Online koppelen".');
    }

    public function connect(Request $request)
    {
        abort_unless(ExactOnline::configured(), 404);
        $state = Str::random(40);
        $request->session()->put('exact_state', $state);

        return redirect()->away(ExactOnline::authUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull('exact_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state')) || ! $request->filled('code')) {
            return redirect()->route('exact.index')->withErrors(['exact' => 'De koppeling werd niet bevestigd. Probeer opnieuw.']);
        }
        try {
            $c = ExactOnline::connect($request->query('code'), $request->user()->id);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('exact.index')->withErrors(['exact' => 'Koppelen mislukt: '.$e->getMessage()]);
        }
        Activity::record('Exact Online gekoppeld', details: 'administratie '.$c->division.' '.$c->division_name);

        return redirect()->route('exact.index')->with('status', 'Exact Online is gekoppeld.');
    }

    public function disconnect()
    {
        ExactConnection::query()->delete();
        Activity::record('Exact Online ontkoppeld');

        return redirect()->route('exact.index')->with('status', 'Exact Online is ontkoppeld.');
    }
}

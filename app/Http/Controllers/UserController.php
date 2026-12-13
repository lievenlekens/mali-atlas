<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Gebruikers beheren: alleen beheerders. Nieuwe gebruikers krijgen een uitnodiging per mail. */
class UserController extends Controller
{
    public function index()
    {
        $users = User::with('clients')->orderByRaw("role = 'extern'")->orderBy('name')->get();
        $mailReady = ! in_array(config('mail.default'), ['log', 'array'], true);

        return view('users.index', compact('users', 'mailReady'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:191|unique:users,email',
            'organisation' => 'nullable|string|max:150',
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'language' => 'required|in:nl,fr,en',
        ]);
        // Niemand kent dit wachtwoord: de gebruiker kiest zelf een wachtwoord via de uitnodiging.
        $user = User::create($data + ['password' => Hash::make(Str::random(40)), 'email' => mb_strtolower($data['email'])]);
        Activity::record('gebruiker aangemaakt', details: $user->email.' ('.$user->role.')');

        return $this->sendInvite($user, 'Gebruiker aangemaakt en uitgenodigd.');
    }

    public function invite(User $user)
    {
        return $this->sendInvite($user, 'Nieuwe uitnodiging verstuurd naar '.$user->email.'.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'language' => 'required|in:nl,fr,en',
        ]);
        if ($user->id === $request->user()->id && $data['role'] !== 'beheerder') {
            return back()->withErrors(['role' => 'Je kan je eigen beheerdersrol niet afnemen.']);
        }
        $user->forceFill($data)->save();
        Activity::record('gebruiker gewijzigd', details: $user->email);

        return redirect()->route('users.index')->with('status', 'Gebruiker bewaard.');
    }

    private function sendInvite(User $user, string $message)
    {
        try {
            $url = \App\Http\Controllers\PasswordController::invite($user);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('users.index')->withErrors(['email' => 'De uitnodiging kon niet verstuurd worden: '.$e->getMessage()]);
        }
        Activity::record('uitnodiging verstuurd', details: $user->email);
        $r = redirect()->route('users.index')->with('status', $message);
        // Zolang er geen mail ingesteld is, toont Atlas de link zodat je hem zelf kan doorsturen.
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $r = $r->with('invite_link', $url)->with('invite_email', $user->email);
        }

        return $r;
    }
}

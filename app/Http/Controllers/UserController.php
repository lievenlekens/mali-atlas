<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Gebruikers beheren: alleen beheerders. Een nieuw wachtwoord wordt één keer getoond. */
class UserController extends Controller
{
    public function index()
    {
        $users = User::with('clients')->orderByRaw("role = 'extern'")->orderBy('name')->get();

        return view('users.index', compact('users'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:191|unique:users,email',
            'organisation' => 'nullable|string|max:150',
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);
        $password = Str::password(16, symbols: false);
        $user = User::create($data + ['password' => Hash::make($password), 'email' => mb_strtolower($data['email'])]);
        Activity::record('gebruiker aangemaakt', details: $user->email.' ('.$user->role.')');

        return redirect()->route('users.index')->with('status', 'Gebruiker aangemaakt. Geef dit tijdelijke wachtwoord veilig door; het wordt niet opnieuw getoond.')
            ->with('new_password', $password)->with('new_email', $user->email);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'reset_password' => 'nullable|boolean',
        ]);
        if ($user->id === $request->user()->id && $data['role'] !== 'beheerder') {
            return back()->withErrors(['role' => 'Je kan je eigen beheerdersrol niet afnemen.']);
        }
        $user->role = $data['role'];
        $password = null;
        if ($request->boolean('reset_password')) {
            $password = Str::password(16, symbols: false);
            $user->password = Hash::make($password);
        }
        $user->save();
        Activity::record('gebruiker gewijzigd', details: $user->email);

        $r = redirect()->route('users.index')->with('status', 'Gebruiker bewaard.');

        return $password ? $r->with('new_password', $password)->with('new_email', $user->email) : $r;
    }
}

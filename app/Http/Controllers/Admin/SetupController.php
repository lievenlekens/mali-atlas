<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/** Eerste beheerder aanmaken. Werkt enkel zolang er nog geen enkele gebruiker bestaat. */
class SetupController extends Controller
{
    public function show()
    {
        abort_if(User::exists(), 404);

        return view('auth.setup');
    }

    public function store(Request $request)
    {
        abort_if(User::exists(), 404);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:191',
            'password' => 'required|min:12|confirmed',
        ]);
        $user = User::create(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => Hash::make($data['password']), 'role' => 'beheerder', 'organisation' => 'Mali Media Group']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('clients.index')->with('status', 'Welkom! Je bent de eerste beheerder.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Mail\AccessLink;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Uitnodigen, wachtwoord vergeten en een wachtwoord kiezen via een link. */
class PasswordController extends Controller
{
    /** Stuurt een uitnodiging en geeft de link terug (handig als de mail nog niet ingesteld is). */
    public static function invite(User $user): string
    {
        $token = Password::broker('invites')->createToken($user);
        $url = route('password.reset', ['token' => $token, 'email' => $user->email, 'invite' => 1]);
        Mail::to($user->email)->send(new AccessLink($user, $url, 'invite'));
        $user->forceFill(['invited_at' => now()])->save();

        return $url;
    }

    public function showForgot()
    {
        app()->setLocale('en');

        return view('auth.forgot');
    }

    public function sendReset(Request $request)
    {
        app()->setLocale('en');
        $data = $request->validate(['email' => 'required|email']);
        $user = User::where('email', mb_strtolower($data['email']))->first();
        if ($user) {
            $token = Password::broker('users')->createToken($user);
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
            Mail::to($user->email)->send(new AccessLink($user, $url, 'reset'));
        }

        // Altijd hetzelfde antwoord: zo verraadt de pagina niet welke adressen bestaan.
        return back()->with('status', __('atlas.forgot_sent'));
    }

    public function showReset(Request $request, string $token)
    {
        $user = User::where('email', mb_strtolower((string) $request->query('email')))->first();
        app()->setLocale(in_array($user?->language, ['nl', 'fr', 'en'], true) ? $user->language : 'en');

        return view('auth.reset', ['token' => $token, 'email' => $request->query('email'), 'invite' => $request->boolean('invite')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|min:12|confirmed',
            'invite' => 'nullable|boolean',
        ]);
        $user = User::where('email', mb_strtolower($data['email']))->first();
        app()->setLocale(in_array($user?->language, ['nl', 'fr', 'en'], true) ? $user->language : 'en');
        $broker = $request->boolean('invite') ? 'invites' : 'users';
        $status = Password::broker($broker)->reset(
            ['email' => mb_strtolower($data['email']), 'token' => $data['token'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation')],
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            }
        );
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __('atlas.link_invalid')]);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        Activity::record($request->boolean('invite') ? 'uitnodiging aanvaard' : 'wachtwoord opnieuw ingesteld');

        return redirect()->route($user->isInternal() ? 'clients.index' : 'portal.home')->with('status', __('atlas.welcome'));
    }
}

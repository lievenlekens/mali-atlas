<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Uitnodiging of nieuw-wachtwoordlink, in de taal van de gebruiker. */
class AccessLink extends Mailable
{
    public function __construct(public User $user, public string $url, public string $type = 'invite')
    {
        $this->locale(in_array($user->language, ['nl', 'fr', 'en'], true) ? $user->language : 'en');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->type === 'invite' ? 'atlas.invite_subject' : 'atlas.reset_subject'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.access-link');
    }
}

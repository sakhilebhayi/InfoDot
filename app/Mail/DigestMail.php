<?php

namespace App\Mail;

use App\Models\DigestEdition;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/**
 * One edition of the Business Growth Digest as email (owner brief 2026-12-15). Sent from the digest's own address, apart from account
 * and security email. Every copy carries a one-click unsubscribe for its recipient, also as the List-Unsubscribe header (D2); a test goes
 * only to the administrator who asks.
 */
class DigestMail extends Mailable
{
    public function __construct(public DigestEdition $edition, public User $recipient, public bool $test = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('digest.from.address'), (string) config('digest.from.name')),
            subject: ($this->test ? '[Test] ' : '').$this->edition->title,
        );
    }

    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('digest.unsubscribe', ['user' => $this->recipient->id]);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl().'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.digest', with: [
            'edition' => $this->edition,
            'date' => $this->edition->send_at->timezone((string) config('app.display_timezone'))->format('l j F Y'),
            'medium' => 'email',
            'archiveUrl' => route('digest.show', $this->edition),
            'test' => $this->test,
            'unsubscribeUrl' => $this->unsubscribeUrl(),
            'settingsUrl' => route('notices.preferences'),
        ]);
    }
}

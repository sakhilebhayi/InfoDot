<?php

namespace App\Mail;

use App\Models\DigestEdition;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One edition of the Business Growth Digest as email (owner brief 2026-12-15). Sent from the digest's own address, apart from account
 * and security email. In D1 it only goes as a test to the administrator who asks; D2 adds consent and the unsubscribe link before anyone
 * else can receive it.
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

    public function content(): Content
    {
        return new Content(markdown: 'emails.digest', with: [
            'edition' => $this->edition,
            'date' => $this->edition->send_at->timezone((string) config('app.display_timezone'))->format('l j F Y'),
            'medium' => 'email',
            'archiveUrl' => route('digest.show', $this->edition),
            'test' => $this->test,
        ]);
    }
}

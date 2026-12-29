<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailText;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To someone who was already a member: the terms changed, what changed, and the day the new version applies to them. */
class TermsChangedMail extends Mailable
{
    public function __construct(public readonly User $recipient, public readonly CarbonInterface $appliesOn) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'We have updated InfoDot\'s terms');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.terms-changed', with: [
            'name' => MailText::safe((string) $this->recipient->name, ''),
            'day' => $this->appliesOn->format('j F Y'),
            'termsUrl' => route('terms'),
        ]);
    }
}

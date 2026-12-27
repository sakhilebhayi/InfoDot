<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The Monday email of last week's numbers to the platform administrators (market brief, 2026-12-15). Plain text, counts only. */
class WeeklyNumbersMail extends Mailable
{
    /** @param  array<string, mixed>  $report  the result of WeeklyNumbers::report() */
    public function __construct(public array $report) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'InfoDot numbers for the week of '.$this->report['from']->format('j M Y'));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.weekly-numbers');
    }
}

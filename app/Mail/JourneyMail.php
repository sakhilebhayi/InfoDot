<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailText;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * A journey email (R-78 phase 2): a few plain lines, one button; a heading, a named step above the button and a line below it when the words have them. Sent at once by the engine so a failure is recorded and retried.
 * Guidance emails carry a one-click unsubscribe (also as the List-Unsubscribe header); the confirm-your-address reminders do not.
 */
class JourneyMail extends Mailable
{
    use SerializesModels;

    /** @param  array<string, mixed>  $copy */
    public function __construct(public readonly User $recipient, public readonly array $copy, public readonly string $url, public readonly ?string $unsubscribeUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) $this->copy['subject']);
    }

    public function headers(): Headers
    {
        return $this->unsubscribeUrl === null
            ? new Headers
            : new Headers(text: ['List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.journey', with: [
            'name' => MailText::safe((string) $this->recipient->name, ''),
            'heading' => (string) ($this->copy['heading'] ?? ''),
            'lines' => $this->lines('lines'),
            'item' => array_map(fn ($l) => $this->clean((string) $l), (array) ($this->copy['item'] ?? [])),
            'more' => $this->lines('more'),
            'after' => $this->lines('after'),
            'action' => (string) $this->copy['action'],
            'url' => $this->url,
            'unsubscribeUrl' => $this->unsubscribeUrl,
            'settingsUrl' => route('notices.preferences'),
        ]);
    }

    /** @return list<string> */
    private function lines(string $part): array
    {
        return array_values(array_map(fn ($l) => $this->clean((string) $l), (array) ($this->copy[$part] ?? [])));
    }

    /** Cleaned like any text from outside, with quotation marks that survive it, and our own address left whole so that it can be copied. */
    private function clean(string $line): string
    {
        $line = (string) preg_replace(["/(?<=\\w)'(?=\\w)/u", '/"([^"]*)"/'], ['’', '“$1”'], $line);

        return str_replace("support@\u{200B}infodot.co.za", 'support@infodot.co.za', MailText::safe($line, '', 400));
    }
}

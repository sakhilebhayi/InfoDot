<?php

namespace App\Mail\Support;

use App\Models\SupportEnquiry;
use App\Services\Support\SupportRouting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Log;

/**
 * Base of the four support emails. Sent at once (not queued), and a failure is the caller's to record on the enquiry: the enquiry is already saved.
 * Everything a person typed goes through MailText before it reaches the Markdown.
 */
abstract class SupportMail extends Mailable
{
    public function __construct(public readonly SupportEnquiry $enquiry) {}

    abstract protected function subjectLine(): string;

    abstract protected function viewName(): string;

    /** @return array<string, mixed> */
    abstract protected function data(): array;

    /** True for the emails a person receives: they come from "InfoDot Support" and a reply goes to the team's own mailbox. */
    protected function toPerson(): bool
    {
        return false;
    }

    public function envelope(): Envelope
    {
        if (! $this->toPerson()) {
            return new Envelope(subject: $this->subjectLine());
        }

        $replyTo = app(SupportRouting::class)->recipient($this->enquiry->routed_to);

        return new Envelope(
            from: new Address((string) config('mail.from.address'), 'InfoDot Support'),
            replyTo: $replyTo ? [new Address($replyTo, 'InfoDot '.$this->enquiry->teamLabel())] : [],
            subject: $this->subjectLine(),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: $this->viewName(), with: $this->data() + ['enquiry' => $this->enquiry]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('support.mail_failed', ['category' => 'mail', 'mail' => static::class, 'exception' => $e::class]);
    }
}

<?php

namespace App\Mail\Support;

use App\Support\MailText;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;

/** To the department: a new enquiry, with who sent it and a link to the desk. Replying to this email writes to the sender. */
class EnquiryReceived extends SupportMail
{
    protected function subjectLine(): string
    {
        return '['.$this->enquiry->reference.'] '.MailText::safe($this->enquiry->departmentLabel(), 'Enquiry', 60).': '.MailText::safe($this->enquiry->title(), 'New enquiry', 80);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->enquiry->email, MailText::safe($this->enquiry->name, 'Sender', 80))],
            subject: $this->subjectLine(),
        );
    }

    protected function viewName(): string
    {
        return 'emails.support.received';
    }

    protected function data(): array
    {
        $e = $this->enquiry;

        return [
            'from' => MailText::safe($e->name, 'Someone', 80),
            'fromEmail' => MailText::safe($e->email, '', 190),
            'business' => MailText::safe((string) $e->business_name, '', 120),
            'accountEmail' => MailText::safe((string) $e->account_email, '', 190),
            'department' => MailText::safe($e->departmentLabel(), '', 60),
            'platform' => MailText::safe((string) $e->platformLabel(), '', 60),
            'subject' => MailText::safe((string) $e->subject, '', 150),
            'lines' => MailText::lines($e->message),
            'files' => $e->attachments()->count(),
            'deskUrl' => route('admin.support.show', $e),
        ];
    }
}

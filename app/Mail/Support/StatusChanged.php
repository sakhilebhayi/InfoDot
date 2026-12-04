<?php

namespace App\Mail\Support;

use App\Support\MailText;

/** To the person: their enquiry was marked resolved or closed. Sent only for those two, so they are never emailed for every small step. */
class StatusChanged extends SupportMail
{
    protected function toPerson(): bool
    {
        return true;
    }

    protected function subjectLine(): string
    {
        return ($this->enquiry->status === 'closed' ? 'Closed: ' : 'Resolved: ').MailText::safe($this->enquiry->title(), 'Your enquiry', 80).' ['.$this->enquiry->reference.']';
    }

    protected function viewName(): string
    {
        return 'emails.support.status';
    }

    protected function data(): array
    {
        return [
            'name' => MailText::safe($this->enquiry->name, '', 80),
            'closed' => $this->enquiry->status === 'closed',
            'mineUrl' => route('support.show', $this->enquiry),
            'contactUrl' => route('contact'),
        ];
    }
}

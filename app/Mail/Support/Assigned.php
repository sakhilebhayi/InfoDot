<?php

namespace App\Mail\Support;

use App\Support\MailText;

/** To a member of staff: an enquiry was given to them. */
class Assigned extends SupportMail
{
    protected function subjectLine(): string
    {
        return '['.$this->enquiry->reference.'] Assigned to you: '.MailText::safe($this->enquiry->title(), 'Enquiry', 80);
    }

    protected function viewName(): string
    {
        return 'emails.support.assigned';
    }

    protected function data(): array
    {
        return [
            'team' => MailText::safe($this->enquiry->teamLabel(), '', 60),
            'from' => MailText::safe($this->enquiry->name, 'Someone', 80),
            'deskUrl' => route('admin.support.show', $this->enquiry),
        ];
    }
}

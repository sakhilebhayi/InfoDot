<?php

namespace App\Mail\Support;

use App\Models\SupportEnquiry;
use App\Models\SupportMessage;
use App\Support\MailText;

/** To staff: the person answered in the thread. */
class PersonReplied extends SupportMail
{
    public function __construct(SupportEnquiry $enquiry, public readonly SupportMessage $reply)
    {
        parent::__construct($enquiry);
    }

    protected function subjectLine(): string
    {
        return '['.$this->enquiry->reference.'] '.MailText::safe($this->enquiry->name, 'The sender', 60).' replied';
    }

    protected function viewName(): string
    {
        return 'emails.support.person-replied';
    }

    protected function data(): array
    {
        return [
            'from' => MailText::safe($this->enquiry->name, 'The sender', 80),
            'lines' => MailText::lines($this->reply->body),
            'deskUrl' => route('admin.support.show', $this->enquiry),
        ];
    }
}

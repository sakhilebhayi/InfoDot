<?php

namespace App\Mail\Support;

use App\Models\SupportEnquiry;
use App\Models\SupportMessage;
use App\Support\MailText;

/** To the person: InfoDot answered. The words are in the email; the conversation, and the reply box, are behind sign-in. */
class StaffReplied extends SupportMail
{
    public function __construct(SupportEnquiry $enquiry, public readonly SupportMessage $reply)
    {
        parent::__construct($enquiry);
    }

    protected function toPerson(): bool
    {
        return true;
    }

    protected function subjectLine(): string
    {
        return 'Re: '.MailText::safe($this->enquiry->title(), 'Your enquiry', 80).' ['.$this->enquiry->reference.']';
    }

    protected function viewName(): string
    {
        return 'emails.support.replied';
    }

    protected function data(): array
    {
        return [
            'name' => MailText::safe($this->enquiry->name, '', 80),
            'lines' => MailText::lines($this->reply->body),
            'mineUrl' => route('support.show', $this->enquiry),
        ];
    }
}

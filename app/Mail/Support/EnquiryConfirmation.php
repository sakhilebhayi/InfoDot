<?php

namespace App\Mail\Support;

use App\Services\Support\SupportRouting;
use App\Support\MailText;

/** To the person: we have it, here is the reference, here is what happens next. Promises a time only if InfoDot has set one it can keep. */
class EnquiryConfirmation extends SupportMail
{
    protected function toPerson(): bool
    {
        return true;
    }

    protected function subjectLine(): string
    {
        return 'We have your message: '.$this->enquiry->reference;
    }

    protected function viewName(): string
    {
        return 'emails.support.confirmation';
    }

    protected function data(): array
    {
        $e = $this->enquiry;

        return [
            'name' => MailText::safe($e->name, '', 80),
            'team' => MailText::safe($e->teamLabel(), 'InfoDot Support', 60),
            'department' => MailText::safe($e->departmentLabel(), '', 60),
            'platform' => MailText::safe((string) $e->platformLabel(), '', 60),
            'subject' => MailText::safe($e->title(), '', 150),
            'lines' => MailText::lines($e->message, 12, 300),
            'target' => MailText::safe((string) config('support.response_target'), '', 120),
            'helpUrl' => route('help'),
            'mineUrl' => route('support.index'),
            'mailbox' => (string) app(SupportRouting::class)->recipient($e->routed_to),
        ];
    }
}

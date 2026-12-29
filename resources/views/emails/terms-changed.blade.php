@component('mail::message')
Hello{{ $name !== '' ? ' '.$name : '' }},

We have updated the Terms & Conditions for InfoDot and the Dot platforms. For you, as an existing member, the new terms apply from **{{ $day }}**.

**What changed**

- **What our guidance is, and what it is not.** The terms now say this at the top. The guides, processes, answers, examples and templates are general information to help you on your way. They are not financial, tax, legal or other professional advice, and they are not business advice written for your situation.
- **It has not been tested in real businesses.** Unless a page says otherwise, we have not tried this content out in real businesses. We do not promise that it will work for you.
- **Who writes it.** We write some of the content on InfoDot, and members write the rest. The old terms said that only members write it. That was wrong, and we have corrected it.
- **Our company name.** The terms and the privacy policy now give our registered name: BluePin Media, trading as BluPin Inc. This update does not change how we use your personal information.

@component('mail::button', ['url' => $termsUrl])
Read the new terms
@endcomponent

**What you need to do**

If you agree, you do not need to do anything. If you keep using InfoDot from {{ $day }}, the new terms apply to you. If you do not agree, you can close your account before then. Your rights under South African law, including the Consumer Protection Act, stay the same.

Before a decision that matters, check the official source and speak to a registered professional.

Questions? Write to [support@infodot.co.za](mailto:support@infodot.co.za).

The InfoDot team<br>
BluePin Media, trading as BluPin Inc

You get this because you have an InfoDot account. It is about your account and is not marketing.
@endcomponent

@component('mail::message')
Thank you{{ $name !== '' ? ', '.$name : '' }}. We have your message.

Your reference is **{{ $enquiry->reference }}**. Keep it: it is how we find your enquiry if you write to us again.

**Sent to:** {{ $team }}@if ($team !== $department) ({{ $department }})@endif
@if ($platform !== '')
**About:** {{ $platform }}
@endif
**Subject:** {{ $subject }}

What you sent:

@foreach ($lines as $line)
@if ($line === '')

@else
> {{ $line }}
@endif
@endforeach

@if ($target !== '')
{{ $target }}
@else
We read every message and answer as soon as we can. We cannot promise a time, so we will not pretend to.
@endif

While you wait, the [Help centre]({{ $helpUrl }}) has step-by-step answers to the most common problems. If you have an InfoDot account, you can [see this enquiry and our replies]({{ $mineUrl }}) after you sign in.

@if ($mailbox !== '')
You can reply to this email, or write to {{ $mailbox }}, and quote {{ $enquiry->reference }}.

@endif
Please do not reply with a password or any other secret. No one at InfoDot will ever ask for one.
@endcomponent

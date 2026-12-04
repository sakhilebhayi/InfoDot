@component('mail::message')
A new enquiry, **{{ $enquiry->reference }}**.

**From:** {{ $from }} ({{ $fromEmail }})
@if ($business !== '')
**Business:** {{ $business }}
@endif
@if ($accountEmail !== '')
**InfoDot account email:** {{ $accountEmail }}
@endif
**Sent to:** {{ $department }}
@if ($platform !== '')
**About:** {{ $platform }}
@endif
@if ($subject !== '')
**Subject:** {{ $subject }}
@endif

@foreach ($lines as $line)
@if ($line === '')

@else
> {{ $line }}
@endif
@endforeach

@if ($files > 0)
{{ $files }} {{ $files === 1 ? 'file is' : 'files are' }} attached to the enquiry: open it to see {{ $files === 1 ? 'it' : 'them' }}.
@endif

@component('mail::button', ['url' => $deskUrl])
Open the enquiry
@endcomponent

Replying to this email writes to the sender. To keep the conversation in one place, reply from the enquiry page instead.
@endcomponent

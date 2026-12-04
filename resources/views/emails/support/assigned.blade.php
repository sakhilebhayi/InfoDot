@component('mail::message')
Enquiry **{{ $enquiry->reference }}** from {{ $from }} ({{ $team }}) was assigned to you.

@component('mail::button', ['url' => $deskUrl])
Open the enquiry
@endcomponent
@endcomponent

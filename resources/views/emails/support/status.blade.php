@component('mail::message')
Hello{{ $name !== '' ? ' '.$name : '' }},

@if ($closed)
We have closed your enquiry **{{ $enquiry->reference }}**. If something is still wrong, write to us again from the contact page and mention that reference.
@else
We have marked your enquiry **{{ $enquiry->reference }}** as resolved. If it is not, reply on the enquiry page and we will pick it up again.
@endif

@component('mail::button', ['url' => $mineUrl])
See the enquiry
@endcomponent

You will be asked to sign in, so only you can read it.
@endcomponent

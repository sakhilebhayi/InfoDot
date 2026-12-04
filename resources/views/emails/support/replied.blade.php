@component('mail::message')
Hello{{ $name !== '' ? ' '.$name : '' }},

InfoDot has answered your enquiry **{{ $enquiry->reference }}**.

@foreach ($lines as $line)
@if ($line === '')

@else
> {{ $line }}
@endif
@endforeach

@component('mail::button', ['url' => $mineUrl])
See the conversation and reply
@endcomponent

You will be asked to sign in, so only you can read it. Please do not reply with a password or any other secret.
@endcomponent

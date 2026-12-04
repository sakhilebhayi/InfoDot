@component('mail::message')
{{ $from }} replied on **{{ $enquiry->reference }}**.

@foreach ($lines as $line)
@if ($line === '')

@else
> {{ $line }}
@endif
@endforeach

@component('mail::button', ['url' => $deskUrl])
Open the enquiry
@endcomponent
@endcomponent

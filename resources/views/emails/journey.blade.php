@component('mail::message')
# {{ $heading }}

{{ $name !== '' ? 'Hello '.$name.',' : 'Hello,' }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@component('mail::button', ['url' => $url])
{{ $action }}
@endcomponent

@if ($unsubscribeUrl)
You get these emails to help you move your business forward. [Stop these emails]({{ $unsubscribeUrl }}) or [choose which emails you get]({{ $settingsUrl }}). Account protection emails are not affected.
@else
You get this because your InfoDot account is not confirmed yet. Once you confirm it, these reminders stop.
@endif
@endcomponent

@component('mail::message')
@if ($heading !== '')
# {{ $heading }}

@endif
{{ $name !== '' ? 'Hello '.$name.',' : 'Hello,' }}

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($item !== [])
**{{ $item['title'] }}**<br>
{{ $item['why'] }}

@endif
@foreach ($more as $line)
{{ $line }}

@endforeach
@component('mail::button', ['url' => $url])
{{ $action }}
@endcomponent

@foreach ($after as $line)
{{ $line }}

@endforeach
The InfoDot team

@if ($unsubscribeUrl)
<x-slot:subcopy>
You get this because you have an InfoDot account. [Stop these emails]({{ $unsubscribeUrl }}), or [choose which emails you get]({{ $settingsUrl }}). Emails that protect your account still reach you.
</x-slot:subcopy>
@endif
@endcomponent

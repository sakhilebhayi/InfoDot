@component('mail::message')
{{ $edition->themeName() }}, {{ $date }}

# {{ $edition->title }}

@if ($test)
*A test sent to you only. Nobody else gets this edition until it is approved and its send time comes.*

@endif
@if (filled($edition->opening))
{{ $edition->opening }}

@endif
@foreach (array_keys(\App\Models\DigestEdition::SECTIONS) as $kind)
@php($section = $edition->section($kind))
@continue($section === null || $kind === 'action')
@if (filled($section->heading))
## {{ $section->heading }}

@endif
@if (filled($section->body))
{{ $section->body }}

@endif
@if (filled($section->link_url))
[{{ $section->link_label ?: 'Read more on InfoDot' }}]({{ $section->trackedUrl($medium, $edition->slug) }})

@endif
@if (filled($section->source_url))
Source: [{{ $section->source_name ?: parse_url($section->source_url, PHP_URL_HOST) }}]({{ $section->source_url }})

@endif
@endforeach
@php($action = $edition->section('action'))
@if ($action && filled($action->link_url))
@if (filled($action->heading))
## {{ $action->heading }}

@endif
@if (filled($action->body))
{{ $action->body }}

@endif
@component('mail::button', ['url' => $action->trackedUrl($medium, $edition->slug)])
{{ $action->link_label ?: 'Continue on InfoDot' }}
@endcomponent
@endif

[Read this edition on InfoDot]({{ $archiveUrl }}) or [see earlier editions]({{ route('digest.index') }}).

You get this because you chose the InfoDot Business Growth Digest. [Stop the digest]({{ $unsubscribeUrl }}) or [change how it reaches you]({{ $settingsUrl }}). Account and security emails are not affected.
@endcomponent

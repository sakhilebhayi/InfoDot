{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<feed xmlns="http://www.w3.org/2005/Atom">
    <title>{{ $title }}</title>
    <id>{{ $self }}</id>
    <link rel="self" type="application/atom+xml" href="{{ $self }}"/>
    <link rel="alternate" type="text/html" href="{{ route('digest.index') }}"/>
    <updated>{{ ($editions->first()?->send_at ?? now())->toAtomString() }}</updated>
    <author><name>InfoDot</name></author>
@foreach ($editions as $edition)
    <entry>
        <title>{{ $edition->title }}</title>
        <id>{{ route('digest.show', $edition) }}</id>
        <link rel="alternate" type="text/html" href="{{ route('digest.show', $edition) }}"/>
        <published>{{ $edition->send_at->toAtomString() }}</published>
        <updated>{{ $edition->send_at->toAtomString() }}</updated>
        <category term="{{ $edition->theme }}" label="{{ $edition->themeName() }}"/>
        <summary>{{ \Illuminate\Support\Str::limit((string) ($edition->opening ?: $edition->section('main')?->body), 300) }}</summary>
    </entry>
@endforeach
</feed>

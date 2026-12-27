@props(['template' => null])
{{-- Guided onboarding G1: how far to trust the guidance beside it. Said the same way wherever InfoDot tells a business what to do. --}}
<p {{ $attributes->class(['ix-hint', 'ix-gnote']) }} data-guidance-note>
    @if ($template)
        {{ $template->reviewed_at ? 'Checked by InfoDot on '.$template->reviewed_at->format('j M Y').'.' : 'Not yet checked by a reviewer.' }}
    @endif
    Written for South Africa. This is general guidance, not legal, tax or financial advice. Rules change, so check the official source before you act, and try something new on a small scale before you spend much on it.
</p>

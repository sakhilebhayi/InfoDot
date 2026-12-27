@props(['fit'])
{{-- Guided onboarding G1: why a process is in this business's journey. A duty in law always shows the official source it comes from. --}}
<span class="ix-jdesk__area">{{ $fit['reason'] }}@if ($fit['source']) <a href="{{ $fit['source'] }}" rel="noopener noreferrer" target="_blank">Required by law: official source</a>@endif</span>

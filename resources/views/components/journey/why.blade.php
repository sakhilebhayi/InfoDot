@props(['fit', 'template'])
{{-- Guided onboarding G1: why a process is in this business's journey. A duty in law always shows the official source it comes from. One
     that is simply good practice says which part of the business it is, as before. --}}
<span class="ix-jdesk__area">{{ $fit['reason'] ?: $template->functionName() }}@if ($fit['source']) <a href="{{ $fit['source'] }}" rel="noopener noreferrer" target="_blank">Required by law: official source<span class="ix-sr"> (opens in a new tab)</span></a>@endif</span>

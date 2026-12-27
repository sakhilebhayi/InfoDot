{{-- With nothing typed, chosen or paged, the knowledge centre; otherwise the results ledger. --}}
@php($body = isset($centre) ? 'knowledge.centre' : 'partials.search-results')
@auth
    <x-app-layout>
        @include($body)
    </x-app-layout>
@else
    <x-public-layout :title="isset($centre) ? 'Answers for your business' : 'Search'" band="KNOW" :crumb="isset($centre) ? 'Answers' : 'Search'">
        @include($body)
    </x-public-layout>
@endauth

{{-- Admin pages that have no link anywhere else (owner 2026-12-26). Shown only to the official account (info@infodot.co.za):
     the include is behind User::isOfficialAccount(), and each page keeps its own guard. --}}
@php
    $canModerate = auth()->user()?->isModerator() ?? false;
    $morePages = [
        ['Homepage', 'Choose which of the six homepages visitors see at infodot.co.za.', route('admin.homepage'), true],
        ['Gig reviews', 'Delivered work in dispute, where you decide how a held payment is shared, and reports about gigs.', route('moderation.gigs'), $canModerate],
        ['Business models review', 'Business models sent in to be published, checked before anyone sees them.', route('earn.models.review'), $canModerate],
        ['Score appeals', 'People asking for their progress score to be looked at again.', route('moderation.reputation'), $canModerate],
        ['Seminar payments', 'Seminar ticket payments that need a person to look at them.', route('moderation.seminar-payments'), $canModerate],
    ];
@endphp
<section class="hv-more" aria-labelledby="hv-more-title">
    <div class="hv-more__head">
        <h2 id="hv-more-title">More admin pages</h2>
        <p class="hv-more__note">Pages with no link anywhere else. Only this account sees this list.</p>
    </div>
    <ul class="hv-more__list" role="list">
        @foreach ($morePages as [$name, $about, $url, $open])
            <li class="hv-more__item">
                @if ($open)
                    <a class="hv-more__link" href="{{ $url }}">{{ $name }}</a>
                @else
                    <span class="hv-more__name">{{ $name }}</span>
                @endif
                <span class="hv-more__about">{{ $about }}</span>
                @unless ($open)
                    <span class="hv-more__needs">Opens with the moderator role and two-factor sign-in on this account.</span>
                @endunless
            </li>
        @endforeach
    </ul>
</section>

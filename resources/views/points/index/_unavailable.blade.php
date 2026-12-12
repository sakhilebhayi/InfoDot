        <section class="ix-pts__down" aria-labelledby="pts-down">
            <h2 id="pts-down">Points are unavailable right now</h2>
            @if ($state === 'not_configured')
                <p>The points service is not connected to InfoDot yet, so there is no balance or catalogue to show. Nothing is lost: your points are kept and will appear here once it is.</p>
            @else
                <p>InfoDot could not reach the points service. Your points are not lost and nothing has been spent. Try this page again in a few minutes.</p>
            @endif
            <p><a href="{{ route('points') }}" class="ix-btn">Try again</a></p>
        </section>

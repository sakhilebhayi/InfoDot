                @if ($profile?->description || $profile?->industries_served)
                    <section class="ix-bizsec">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl">What this business does</h2></div>
                        @if ($profile?->description)<p class="ix-biz__prose">{{ $profile->description }}</p>@endif
                        @if ($profile?->industries_served)
                            <p class="ix-served"><span>Industries served</span> {{ $profile->industries_served }}</p>
                        @endif
                    </section>
                @endif

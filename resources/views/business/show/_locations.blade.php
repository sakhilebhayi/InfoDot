                @if ($team->locations->isNotEmpty())
                    <section class="ix-bizsec" aria-labelledby="loc-h">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl" id="loc-h">Locations</h2></div>
                        <ul class="ix-locs">
                            @foreach ($team->locations as $loc)
                                <li>
                                    <b>{{ $loc->label }}</b>
                                    <span>{{ $loc->publicLine() }}</span>
                                    <a href="{{ $loc->mapUrl($team->name) }}" rel="noopener nofollow" target="_blank">{{ $loc->show_address && $loc->address ? 'Directions' : 'On the map' }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

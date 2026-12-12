                @if ($gallery->isNotEmpty())
                    <section class="ix-bizsec">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl">In the yard</h2></div>
                        <ul class="ix-biz__gallery">
                            @foreach ($gallery as $shot)
                                <li>
                                    <figure>
                                        <img src="{{ route('attachments.show', $shot) }}" alt="{{ $shot->caption ?: $team->name.' — photograph' }}" loading="lazy" width="{{ $shot->meta['width'] ?? 1600 }}" height="{{ $shot->meta['height'] ?? 1200 }}">
                                        @if ($shot->caption)<figcaption>{{ $shot->caption }}</figcaption>@endif
                                    </figure>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

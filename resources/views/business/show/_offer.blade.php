                @foreach ([['Services', $services], ['Products', $products]] as [$heading, $items])
                    @if ($items->isNotEmpty())
                        <section class="ix-bizsec">
                            <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl">{{ $heading }}</h2></div>
                            {{-- A demonstration business says once, for the whole block, that its prices are not offers; each price then reads as a price. --}}
                            @if ($demo)<p class="ix-hint ix-offers__demo">Demonstration prices: nothing in this list is an offer.</p>@endif
                            <ul class="ix-offers">
                                @foreach ($items as $item)
                                    @php
                                        $pic = $offeringPictures->get($item->id)?->last();
                                    @endphp
                                    <li @class(['has-pic' => $pic])>
                                        @if ($pic)
                                            <img src="{{ route('attachments.show', $pic) }}" alt="{{ $item->name }}" loading="lazy" width="{{ $pic->meta['width'] ?? 800 }}" height="{{ $pic->meta['height'] ?? 600 }}">
                                        @endif
                                        <div class="ix-offers__body">
                                            <h3>{{ $item->name }}</h3>
                                            @if ($item->description)<p>{{ $item->description }}</p>@endif
                                            @if ($item->price_note)<p class="ix-offers__price"><span>Price</span> {{ $demo ? \Illuminate\Support\Str::of($item->price_note)->replaceMatches('/^Demonstration price:\s*/i', '')->ucfirst() : $item->price_note }}</p>@endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach

                @if ($profile?->products_services)
                    <section class="ix-bizsec">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl">{{ $team->services->isEmpty() ? 'Products and services' : 'More about what they offer' }}</h2></div>
                        <p class="ix-biz__prose">{{ $profile->products_services }}</p>
                    </section>
                @endif

                @if ($announcements->isNotEmpty())
                    <section class="ix-bizsec" aria-labelledby="news-h">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl" id="news-h">Announcements</h2></div>
                        <ul class="ix-news">
                            @foreach ($announcements as $a)
                                <li>
                                    <h3>{{ $a->title }}</h3>
                                    <p class="ix-news__when"><time datetime="{{ $a->publishedOn()->toDateString() }}">{{ $a->publishedOn()->format('j M Y') }}</time>@if ($a->ends_at), until {{ $a->endsOn()->format('j M Y') }}@endif</p>
                                    <p class="ix-biz__prose">{{ $a->body }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

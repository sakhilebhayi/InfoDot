                @if (! empty($similar))
                    <section class="ix-similar" aria-labelledby="sim-h">
                        <h2 id="sim-h" class="ix-dir__h2">Similar businesses</h2>
                        <ul class="ix-dir__results is-grid">
                            @foreach ($similar as $row)
                                @include('businesses._card', ['team' => $row['team'], 'why' => $row['why']])
                            @endforeach
                        </ul>
                    </section>
                @endif

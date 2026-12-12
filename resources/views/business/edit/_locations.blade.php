            <section id="locations" class="ix-settings__sec">
                <h2>Locations</h2>
                <p class="ix-hint">Offices, branches, workshops or stores. The street address shows only where you tick it; otherwise people see the town and province. Searches by town find these too.</p>
                @if ($locations->isNotEmpty())
                    <ul class="ix-svclist">
                        @foreach ($locations as $loc)
                            <li>
                                <div><b>{{ $loc->label }}</b><p class="ix-hint">{{ collect([$loc->address, $loc->city, $loc->province, $loc->postal_code])->filter()->implode(', ') }}. {{ $loc->show_address ? 'Address shown.' : 'Town and province only.' }}</p></div>
                                <div class="ix-svclist__tools">
                                    <details class="ix-itemedit" @if(old('location_form') === (string) $loc->id) open @endif>
                                        <summary class="ix-btn ix-btn--ghost ix-btn--sm">Edit</summary>
                                        <form method="post" action="{{ route('business.locations.update', [$team, $loc]) }}" class="ix-form">
                                            @csrf
                                            @include('business._location-fields', ['l' => $loc, 'sfx' => $loc->id])
                                            <button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Save</button>
                                        </form>
                                    </details>
                                    <form method="post" action="{{ route('business.locations.destroy', [$team, $loc]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm" aria-label="Remove {{ $loc->label }}">Remove</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('business.locations.store', $team) }}" class="ix-form">
                    @csrf
                    @include('business._location-fields', ['l' => null, 'sfx' => 'new'])
                    <button type="submit" class="ix-btn">Add the location</button>
                </form>
            </section>

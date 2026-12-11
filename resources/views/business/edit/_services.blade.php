            <section id="services" class="ix-settings__sec">
                <h2>Services and products</h2>
                <p class="ix-hint">One entry for each thing a customer can come to you for. The directory searches them on their own, so “Borehole drilling” finds you even when the description does not say it. A price shows only if you write one.</p>
                @if ($services->isNotEmpty())
                    <ul class="ix-svclist">
                        @foreach ($services as $service)
                            @php
                                $pic = $offeringPictures->get($service->id)?->last();
                            @endphp
                            <li>
                                <div class="ix-svclist__item">
                                    @if ($pic)<img src="{{ route('attachments.show', $pic) }}" alt="" width="56" height="42">@endif
                                    <div>
                                        <b>{{ $service->name }}</b> <span class="ix-chip">{{ \App\Models\BusinessService::KINDS[$service->kind] ?? 'Service' }}</span>
                                        @if ($service->description)<p class="ix-hint">{{ $service->description }}</p>@endif
                                        @if ($service->price_note)<p class="ix-hint">Price: {{ $service->price_note }}</p>@endif
                                    </div>
                                </div>
                                <div class="ix-svclist__tools">
                                    <details class="ix-itemedit">
                                        <summary class="ix-btn ix-btn--ghost ix-btn--sm">Edit</summary>
                                        <form method="post" action="{{ route('business.services.update', [$team, $service]) }}" enctype="multipart/form-data" class="ix-form">
                                            @csrf
                                            @include('business._offering-fields', ['s' => $service, 'sfx' => $service->id])
                                            @if ($pic)<label class="ix-choice__chk"><input type="checkbox" name="remove_image" value="1"> Take the picture down</label>@endif
                                            <button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Save</button>
                                        </form>
                                    </details>
                                    <form method="post" action="{{ route('business.services.destroy', [$team, $service]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm" aria-label="Remove {{ $service->name }}">Remove</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('business.services.store', $team) }}" enctype="multipart/form-data" class="ix-form">
                    @csrf
                    @include('business._offering-fields', ['s' => null, 'sfx' => 'new'])
                    <button type="submit" class="ix-btn">Add it</button>
                </form>
            </section>

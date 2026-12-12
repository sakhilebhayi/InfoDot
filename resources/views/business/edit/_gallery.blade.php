            <section id="gallery" class="ix-settings__sec">
                <h2>Gallery</h2>
                <p class="ix-hint">Photographs of the real thing: premises, products, projects, people at work. A caption says what each one shows. Taking one down keeps it on the record.</p>
                @if ($gallery->isNotEmpty())
                    <ul class="ix-biz__gallery ix-biz__gallery--manage">
                        @foreach ($gallery as $shot)
                            <li>
                                <figure>
                                    <img src="{{ route('attachments.show', $shot) }}" alt="{{ $shot->caption ?: 'Gallery photograph' }}" loading="lazy" decoding="async">
                                    @if ($shot->caption)<figcaption>{{ $shot->caption }}</figcaption>@endif
                                </figure>
                                <form method="post" action="{{ route('business.media.remove', [$team, $shot]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm">Take down</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('business.media', $team) }}" enctype="multipart/form-data" class="ix-form">
                    @csrf
                    <input type="hidden" name="role" value="gallery">
                    <div class="ix-form__row"><label class="ix-label" for="gallery_file">Photograph</label><input class="ix-input" type="file" id="gallery_file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" required></div>
                    <div class="ix-form__row"><label class="ix-label" for="gallery_caption">Caption</label><input class="ix-input" id="gallery_caption" name="caption" maxlength="500" placeholder="What this shows"></div>
                    <button type="submit" class="ix-btn ix-btn--primary">Add to the gallery</button>
                </form>
            </section>

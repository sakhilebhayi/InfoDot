            <section id="brochures" class="ix-settings__sec">
                <h2>Brochures</h2>
                <p class="ix-hint">PDFs people can open from your page: a company profile, a price list, a product sheet. Up to five, each at most {{ round((int) config('attachments.kinds.pdf.max_bytes') / 1048576) }} MB. Taking one down keeps it on the record.</p>
                @if ($brochures->isNotEmpty())
                    <ul class="ix-svclist">
                        @foreach ($brochures as $doc)
                            <li>
                                <div><a href="{{ route('attachments.show', $doc) }}" target="_blank" rel="noopener"><b>{{ $doc->caption ?: $doc->name }}</b></a> <span class="ix-hint">PDF, {{ $doc->sizeLabel() }}</span></div>
                                <form method="post" action="{{ route('business.pictures.remove', [$team, $doc]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm" aria-label="Take down {{ $doc->caption }}">Take down</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('business.brochures.store', $team) }}" enctype="multipart/form-data" class="ix-form">
                    @csrf
                    <div class="ix-form__row"><label class="ix-label" for="b_title">Title</label><input class="ix-input" id="b_title" name="title" minlength="3" maxlength="140" required placeholder="For example: Company profile 2026"></div>
                    <div class="ix-form__row"><label class="ix-label" for="b_file">PDF</label><input class="ix-input" type="file" id="b_file" name="file" accept="application/pdf" required></div>
                    <button type="submit" class="ix-btn">Add the brochure</button>
                </form>
            </section>

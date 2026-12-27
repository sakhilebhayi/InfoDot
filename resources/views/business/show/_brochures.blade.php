                @if ($brochures->isNotEmpty())
                    <section class="ix-bizsec" aria-labelledby="doc-h">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl" id="doc-h">Brochures</h2></div>
                        <ul class="ix-docs">
                            @foreach ($brochures as $doc)
                                <li>
                                    <span class="material-symbols-rounded" aria-hidden="true">picture_as_pdf</span>
                                    <a href="{{ route('attachments.show', $doc) }}" target="_blank" rel="noopener">{{ $doc->caption ?: $doc->name }}</a>
                                    <span class="ix-hint">PDF, {{ $doc->sizeLabel() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

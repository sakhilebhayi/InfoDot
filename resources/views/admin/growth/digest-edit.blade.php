{{-- Writing one edition of the Business Growth Digest (owner brief 2026-12-15). Any platform administrator may approve it. A published
     edition is read-only: it stays as readers received it. --}}
@php($local = $edition->send_at->timezone($tz))
@php($state = $edition->state())
@php($locked = $state === 'published')
<x-app-layout :title="'Digest: '.$edition->title">
    <a class="ix-back" href="{{ route('admin.growth', 'digest') }}"><span class="material-symbols-rounded" aria-hidden="true">arrow_back</span>All editions</a>

    <div class="ix-pagehead">
        <div>
            <h1 class="ix-h1">{{ $edition->title }}</h1>
            <p class="ix-lede">
                @switch($state)
                    @case('published') Published {{ $local->format('l j F \a\t H:i') }}. It stays as readers received it. @break
                    @case('approved') Approved by {{ $edition->approver?->name ?? 'an administrator' }}. It is published {{ $local->format('l j F \a\t H:i') }}. @break
                    @case('skipped') Its send time passed before it was approved, so it was skipped. Choose a new time to use it. @break
                    @default Draft. It is published only once approved, at {{ $local->format('l j F \a\t H:i') }}.
                @endswitch
            </p>
        </div>
        <div class="ix-actions">
            <a class="ix-btn" href="{{ route('admin.growth.digest.preview', $edition) }}">Preview</a>
            <form method="POST" action="{{ route('admin.growth.digest.test', $edition) }}">
                @csrf
                <button class="ix-btn">Email me a test</button>
            </form>
        </div>
    </div>

    @error('approve')<p class="ix-error" role="alert">{{ $message }}</p>@enderror

    <form method="POST" action="{{ route('admin.growth.digest.update', $edition) }}" class="dg-editor">
        @csrf
        <fieldset class="ix-panel dg-fieldset" @disabled($locked)>
            <legend class="ix-sr">The edition</legend>
            <div class="ix-panel__head"><h2 aria-hidden="true">The edition</h2></div>
            <div class="ix-panel__body">
                <div class="ix-field">
                    <label for="dg-theme">Theme</label>
                    <select id="dg-theme" name="theme" class="ix-select">
                        @foreach ($themes as $key => $theme)
                            <option value="{{ $key }}" @selected(old('theme', $edition->theme) === $key)>{{ $theme['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ix-field">
                    <label for="dg-title">Title</label>
                    <input id="dg-title" class="ix-input" name="title" type="text" required maxlength="160" value="{{ old('title', $edition->title) }}">
                </div>
                <div class="dg-when">
                    <div class="ix-field">
                        <label for="dg-date">Send date</label>
                        <input id="dg-date" class="ix-input" name="date" type="date" required value="{{ old('date', $local->toDateString()) }}">
                    </div>
                    <div class="ix-field">
                        <label for="dg-time">Time</label>
                        <input id="dg-time" class="ix-input" name="time" type="time" required value="{{ old('time', $local->format('H:i')) }}" aria-describedby="dg-time-h">
                        <p class="ix-hint" id="dg-time-h">South African time.</p>
                    </div>
                </div>
                <div class="ix-field">
                    <label for="dg-opening">Opening</label>
                    <textarea id="dg-opening" class="ix-textarea" name="opening" rows="3" maxlength="1200" aria-describedby="dg-opening-h">{{ old('opening', $edition->opening) }}</textarea>
                    <p class="ix-hint" id="dg-opening-h">A question, challenge or opportunity the reader recognises. One or two sentences.</p>
                </div>
                <div class="ix-field">
                    <label for="dg-audience">Written for</label>
                    <input id="dg-audience" class="ix-input" name="audience" type="text" maxlength="160" value="{{ old('audience', $edition->audience) }}" aria-describedby="dg-audience-h">
                    <p class="ix-hint" id="dg-audience-h">Optional, for editors. For example "Businesses that are just starting".</p>
                </div>
            </div>
        </fieldset>

        @foreach ($sections as $kind => $meta)
            @php($section = $edition->section($kind))
            <fieldset class="ix-panel ix-vgap dg-fieldset" @disabled($locked)>
                <legend class="ix-sr">{{ $meta['name'] }}</legend>
                <div class="ix-panel__head"><h2 aria-hidden="true">{{ $meta['name'] }}@if (! $meta['required']) <span class="muted">optional</span>@endif</h2></div>
                <div class="ix-panel__body">
                    <p class="ix-hint">{{ $meta['hint'] }}</p>
                    <div class="ix-field">
                        <label for="dg-{{ $kind }}-heading">Heading</label>
                        <input id="dg-{{ $kind }}-heading" class="ix-input" name="sections[{{ $kind }}][heading]" type="text" maxlength="160" value="{{ old("sections.$kind.heading", $section?->heading) }}">
                    </div>
                    <div class="ix-field">
                        <label for="dg-{{ $kind }}-body">Text</label>
                        <textarea id="dg-{{ $kind }}-body" class="ix-textarea" name="sections[{{ $kind }}][body]" rows="{{ $kind === 'main' ? 8 : 4 }}" maxlength="4000" aria-describedby="dg-{{ $kind }}-body-h">{{ old("sections.$kind.body", $section?->body) }}</textarea>
                        <p class="ix-hint" id="dg-{{ $kind }}-body-h">Plain text. Leave a blank line between paragraphs.</p>
                    </div>
                    <div class="dg-when">
                        <div class="ix-field">
                            <label for="dg-{{ $kind }}-link">Link on InfoDot or a Dot platform</label>
                            <input id="dg-{{ $kind }}-link" class="ix-input" name="sections[{{ $kind }}][link_url]" type="text" maxlength="500" value="{{ old("sections.$kind.link_url", $section?->link_url) }}" placeholder="/business-processes/invoicing-and-following-up" @error("sections.$kind.link_url") aria-invalid="true" aria-describedby="dg-{{ $kind }}-link-e" @enderror>
                            @error("sections.$kind.link_url")<p class="ix-error" id="dg-{{ $kind }}-link-e">{{ $message }}</p>@enderror
                        </div>
                        <div class="ix-field">
                            <label for="dg-{{ $kind }}-label">Link words</label>
                            <input id="dg-{{ $kind }}-label" class="ix-input" name="sections[{{ $kind }}][link_label]" type="text" maxlength="120" value="{{ old("sections.$kind.link_label", $section?->link_label) }}" placeholder="Read the invoicing process">
                        </div>
                    </div>
                    @if ($kind !== 'action')
                        <div class="dg-when">
                            <div class="ix-field">
                                <label for="dg-{{ $kind }}-src">Outside source</label>
                                <input id="dg-{{ $kind }}-src" class="ix-input" name="sections[{{ $kind }}][source_url]" type="url" maxlength="500" value="{{ old("sections.$kind.source_url", $section?->source_url) }}" placeholder="https://" @error("sections.$kind.source_url") aria-invalid="true" aria-describedby="dg-{{ $kind }}-src-e" @enderror>
                                @error("sections.$kind.source_url")<p class="ix-error" id="dg-{{ $kind }}-src-e">{{ $message }}</p>@enderror
                            </div>
                            <div class="ix-field">
                                <label for="dg-{{ $kind }}-srcname">Source name</label>
                                <input id="dg-{{ $kind }}-srcname" class="ix-input" name="sections[{{ $kind }}][source_name]" type="text" maxlength="160" value="{{ old("sections.$kind.source_name", $section?->source_name) }}" placeholder="SEDA">
                            </div>
                        </div>
                    @endif
                </div>
            </fieldset>
        @endforeach

        @unless ($locked)
            <p class="ix-vgap"><button class="ix-btn ix-btn--primary">Save</button></p>
        @endunless
    </form>

    @unless ($locked)
        <section class="ix-panel ix-vgap" aria-labelledby="dg-approve-h">
            <div class="ix-panel__head"><h2 id="dg-approve-h">Approval</h2></div>
            <div class="ix-panel__body">
                @if ($state === 'approved')
                    <p>Approved. It is published {{ $local->format('l j F \a\t H:i') }} unless you take it back.</p>
                    <form method="POST" action="{{ route('admin.growth.digest.withdraw', $edition) }}">
                        @csrf
                        <button class="ix-btn">Back to draft</button>
                    </form>
                @else
                    <p>Check it in the preview first. Only announce what is live on InfoDot or a Dot platform today, and give the source of anything from outside InfoDot.</p>
                    <form method="POST" action="{{ route('admin.growth.digest.approve', $edition) }}">
                        @csrf
                        <button class="ix-btn ix-btn--primary">Approve</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.growth.digest.delete', $edition) }}" class="ix-vgap" data-confirm="Delete this edition? It has not been published." data-confirm-label="Delete">
                    @csrf
                    <button class="ix-btn ix-btn--ghost">Delete the edition</button>
                </form>
            </div>
        </section>
    @endunless
</x-app-layout>

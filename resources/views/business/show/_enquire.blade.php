                @if (! $isMember && ! $preview)
                    <section class="ix-biz__card" aria-labelledby="save-h">
                        <h2 id="save-h">Save</h2>
                        @auth
                            @if ($savedIn->isNotEmpty())<p class="ix-trust__line">In your {{ \Illuminate\Support\Str::plural('collection', $savedIn->count()) }}: {{ $savedIn->implode(', ') }}. <a href="{{ route('collections') }}">Your collections</a></p>@endif
                            <form method="post" action="{{ route('business.save', $team) }}" class="ix-form ix-saveform">
                                @csrf
                                <label class="ix-label" for="collection_id">To a collection</label>
                                <select class="ix-select" id="collection_id" name="collection_id">
                                    @foreach ($collections as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                                    <option value="">A new collection…</option>
                                </select>
                                <input class="ix-input" name="new_name" maxlength="80" list="collection-names" placeholder="New collection name" aria-label="New collection name">
                                <datalist id="collection-names">@foreach (\App\Models\BusinessCollection::SUGGESTED as $name)<option value="{{ $name }}">@endforeach</datalist>
                                <input class="ix-input" name="note" maxlength="300" placeholder="A note for yourself (optional)" aria-label="Note">
                                <button type="submit" class="ix-btn"><span class="material-symbols-rounded" aria-hidden="true">bookmark_add</span>Save</button>
                            </form>
                            <p class="ix-hint">Only you see your collections.</p>
                        @else
                            <p class="ix-trust__line"><a href="{{ route('login') }}">Sign in</a> to save businesses to your own lists: suppliers, contractors, businesses to contact later.</p>
                        @endauth
                    </section>
                    <p class="ix-reportlink"><a href="{{ route('business.report', $team) }}"><span class="material-symbols-rounded" aria-hidden="true">flag</span>Report this business</a></p>
                @endif

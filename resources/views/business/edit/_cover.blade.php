            <section id="cover" class="ix-settings__sec">
                <h2>Cover photograph</h2>
                <p class="ix-hint">The wide picture across the top of the page: the premises, the workshop, the people, the work itself. At least 800×250.</p>
                @if ($cover)
                    <img class="ix-biz__coverprev" src="{{ route('attachments.show', $cover) }}" alt="Current cover photograph" loading="lazy" decoding="async">
                @endif
                <form method="post" action="{{ route('business.media', $team) }}" enctype="multipart/form-data" class="ix-form" data-crop-form data-crop-aspect="3.2">
                    @csrf
                    <input type="hidden" name="role" value="cover">
                    <input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" required class="ix-input" data-crop-file aria-label="Cover photograph">
                    <div class="ix-crop" data-crop-frame hidden>
                        <div class="ix-crop__window" style="aspect-ratio: 16 / 5"><img alt="" data-crop-img draggable="false"></div>
                        <label class="ix-crop__zoom">Zoom <input type="range" min="1" max="3" step="0.01" value="1" data-crop-zoom></label>
                        <p class="ix-hint">Drag the picture to place it; zoom to crop tighter.</p>
                    </div>
                    <button type="submit" class="ix-btn ix-btn--primary">{{ $cover ? 'Replace the cover' : 'Put the cover up' }}</button>
                </form>
            </section>

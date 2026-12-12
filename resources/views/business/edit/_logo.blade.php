            <section id="logo" class="ix-settings__sec">
                <h2>Logo</h2>
                <p class="ix-hint">Square, at least 128×128. It stands for the business everywhere its name shows. Replacing it keeps the old one on the record.</p>
                <div class="ix-biz__mediarow">
                    <span class="ix-biz__logo ix-biz__logo--lg">
                        @if ($logo)<img src="{{ route('attachments.show', $logo) }}" alt="Current logo" width="96" height="96">@else{{ mb_substr(trim($team->name), 0, 1) }}@endif
                    </span>
                    <form method="post" action="{{ route('business.media', $team) }}" enctype="multipart/form-data" class="ix-form" data-crop-form data-crop-aspect="1">
                        @csrf
                        <input type="hidden" name="role" value="logo">
                        <input type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" required class="ix-input" data-crop-file aria-label="Logo picture">
                        <div class="ix-crop" data-crop-frame hidden>
                            <div class="ix-crop__window" style="aspect-ratio: 1 / 1"><img alt="" data-crop-img draggable="false"></div>
                            <label class="ix-crop__zoom">Zoom <input type="range" min="1" max="3" step="0.01" value="1" data-crop-zoom></label>
                            <p class="ix-hint">Drag the picture to place it; zoom to crop tighter.</p>
                        </div>
                        <button type="submit" class="ix-btn ix-btn--primary">{{ $logo ? 'Replace the logo' : 'Put the logo up' }}</button>
                    </form>
                </div>
            </section>

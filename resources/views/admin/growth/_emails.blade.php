        <section class="ix-panel" aria-labelledby="jm-h" data-journey-mail>
            <div class="ix-panel__head"><h2 id="jm-h">Journey emails</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">
                    @if (config('journey_mail.enabled')) Sending is on. @else Sending is switched off (JOURNEY_MAIL_ENABLED). Nothing below has been sent yet. @endif
                    Counts are emails recorded by the engine. Opens and clicks are not tracked: we do not use tracking pixels. People who asked to stop guidance emails: {{ number_format($journeyMail['opted_out']) }}. Suppressed addresses: {{ number_format($journeyMail['suppressed']) }}.
                </p>
                @if ($journeyMail['rows'] === [])
                    <p>No journey email has been recorded yet.</p>
                @else
                    <table class="ix-table">
                        <thead><tr><th scope="col">Sequence</th><th scope="col">Email</th><th scope="col">Sent</th><th scope="col">Failed</th></tr></thead>
                        <tbody>
                            @foreach ($journeyMail['rows'] as $row)
                                <tr><td>{{ $row['label'] }}</td><td>{{ $row['step'] }}</td><td>{{ number_format($row['sent']) }}</td><td>{{ number_format($row['failed']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>

        <form method="POST" action="{{ route('admin.growth.emails') }}" class="ix-panel ix-vgap" data-mail-settings>
            @csrf
            <div class="ix-panel__head"><h2>Change the emails</h2></div>
            <div class="ix-panel__body">
                <p class="ix-hint">Switch a sequence or one email off, change how many hours after its trigger it is due, or change the words. Plain text only, and no links: the button carries the one link. Write :business for the business’s name and :missing for what its page still needs. A name that ends in _new is the version for people who have no business yet. Leave a field as it is to keep the built-in wording. Changes apply from the next hourly run.</p>
                @foreach ($mailForms as $seq)
                    <fieldset class="ix-choice">
                        <legend class="ix-label">{{ $seq['label'] }}{{ $seq['transactional'] ? ' (reminders to confirm an address; people cannot opt out of these)' : '' }}</legend>
                        <input type="hidden" name="sequences[{{ $seq['key'] }}][enabled]" value="0">
                        <label class="ix-choice__opt"><input type="checkbox" name="sequences[{{ $seq['key'] }}][enabled]" value="1" @checked($seq['enabled'])><span><b>Send this sequence</b></span></label>
                        @foreach ($seq['steps'] as $st)
                            <div class="ix-field" data-step="{{ $st['step'] }}">
                                <input type="hidden" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][enabled]" value="0">
                                <label class="ix-choice__opt"><input type="checkbox" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][enabled]" value="1" @checked($st['form']['enabled'])><span><b>{{ $st['step'] }}</b></span></label>
                                @if ($st['hours'])
                                    <label class="ix-label" for="h-{{ $st['step'] }}">Hours after the trigger</label>
                                    <input id="h-{{ $st['step'] }}" class="ix-input" type="number" min="1" max="2160" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][after_hours]" value="{{ $st['form']['after_hours'] }}">
                                @endif
                                <label class="ix-label" for="s-{{ $st['step'] }}">Subject</label>
                                <input id="s-{{ $st['step'] }}" class="ix-input" type="text" maxlength="120" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][subject]" value="{{ $st['form']['subject'] }}">
                                <label class="ix-label" for="g-{{ $st['step'] }}">Heading</label>
                                <input id="g-{{ $st['step'] }}" class="ix-input" type="text" maxlength="120" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][heading]" value="{{ $st['form']['heading'] }}">
                                <label class="ix-label" for="b-{{ $st['step'] }}">Text (a blank line starts a new paragraph)</label>
                                <textarea id="b-{{ $st['step'] }}" class="ix-textarea" rows="4" maxlength="2000" name="steps[{{ $seq['key'] }}][{{ $st['step'] }}][body]">{{ $st['form']['body'] }}</textarea>
                            </div>
                        @endforeach
                        @if ($seq['steps'] === [])
                            <p class="ix-hint">Written from each person's real situation (their next step, or what they named), so only the on and off switch applies.</p>
                        @endif
                    </fieldset>
                @endforeach
                <button class="ix-btn ix-btn--primary">Save changes</button>
            </div>
        </form>

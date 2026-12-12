<x-app-layout :title="'Ask: '.$team->name">
    <div class="ix-ask" x-data="brainsAsk({ tokenUrl: @js(route('business.ask.token', $team)), brainsUrl: @js($brainsUrl), platformUrls: @js($platformUrls) })">
        <div class="ix-pagehead">
            <div>
                <h1 class="ix-h1">Ask about {{ $team->name }}</h1>
                <p class="ix-lede">Answers come from {{ $team->name }}'s own profile, processes and goals, and the figures its Dot platforms report. Each statement says what it rests on, and nothing changes in the business until you approve it.</p>
            </div>
        </div>

        <form class="ix-ask__form" @submit.prevent="ask()">
            <label class="ix-label" for="brains-question">Your question</label>
            <textarea class="ix-textarea ix-ask__box" id="brains-question" x-ref="box" x-model="question" rows="3" maxlength="4000" required
                      placeholder="For example: what should we finish before we hire our first employee?"
                      @keydown.enter.meta.prevent="ask()" @keydown.enter.ctrl.prevent="ask()" :disabled="busy"></textarea>
            <div class="ix-ask__formfoot">
                <p class="ix-hint">An answer can take a minute.<span class="ix-ask__keys"> <kbd>Ctrl</kbd> <kbd>Enter</kbd> sends it.</span></p>
                <button type="submit" class="ix-btn ix-btn--primary" :disabled="busy || ! question.trim()">
                    <span class="material-symbols-rounded" aria-hidden="true">arrow_upward</span>
                    <span x-text="busy ? 'Working it out' : 'Ask'">Ask</span>
                </button>
            </div>
            <p class="ix-ask__error" role="alert" x-show="error" x-text="error" x-cloak></p>
        </form>

        <section class="ix-ask__starters" x-show="turns.length === 0 && ! busy" aria-labelledby="starters-h">
            <h2 class="ix-procsec" id="starters-h">Questions to start with</h2>
            <ul>
                @foreach (['What should we work on next, and why?', 'Which of our processes are not finished yet?', 'How much of our work is overdue?', 'What do you still need to know about us to give better answers?'] as $starter)
                    <li><button type="button" class="ix-ask__starter" @click="ask(@js($starter))">{{ $starter }}<span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></button></li>
                @endforeach
            </ul>
        </section>

        <div class="ix-ask__thread" x-ref="thread" aria-live="polite">
            <template x-for="turn in turns" :key="turn.key">
                <article class="ix-ask__turn">
                    <h2 class="ix-ask__q" x-text="turn.question"></h2>

                    <div class="ix-ask__working" x-show="! turn.answer" role="status">
                        <span class="ix-ask__rule" aria-hidden="true"></span>
                        Reading {{ $team->name }}'s profile, processes and figures
                    </div>

                    <template x-if="turn.answer">
                        <div class="ix-ask__ledger">
                            <h3>Answer</h3>
                            <div>
                                <p class="ix-alert ix-alert--danger" x-show="turn.answer.degraded">No model could answer just now, so this is only what the records say. Ask again later for a full answer.</p>
                                <p class="ix-ask__summary" x-text="turn.answer.summary"></p>
                                <p class="ix-hint" x-show="turn.answer.unavailable.length">Could not be reached for this answer: <span x-text="turn.answer.unavailable.map(platform).join(', ')"></span>. The answer leaves them out.</p>
                            </div>

                            <template x-if="turn.answer.claims.length">
                                <h3>What it rests on</h3>
                            </template>
                            <template x-if="turn.answer.claims.length">
                                <ol class="ix-ask__claims">
                                    <template x-for="(claim, i) in turn.answer.claims" :key="i">
                                        <li :class="confirmed(claim) ? '' : 'is-unsupported'">
                                            <span class="ix-ask__kind" :data-kind="claim.kind" x-text="claimKind(claim.kind)"></span>
                                            <span class="ix-ask__claim" x-text="claim.text"></span>
                                            <span class="ix-ask__refs">
                                                <template x-for="id in claim.source_ids" :key="id">
                                                    <a class="ix-ref" :href="'#src-' + turn.key + '-' + id" x-text="source(turn.answer, id)?.title ?? id"></a>
                                                </template>
                                                <span class="ix-chip ix-chip--open" x-show="! confirmed(claim)">Not confirmed by a source</span>
                                            </span>
                                        </li>
                                    </template>
                                </ol>
                            </template>

                            <template x-if="turn.answer.recommendations.length">
                                <h3>Recommended</h3>
                            </template>
                            <template x-if="turn.answer.recommendations.length">
                                <div class="ix-ask__recs">
                                    <template x-for="(rec, i) in turn.answer.recommendations" :key="i">
                                        <section>
                                            <h4 x-text="rec.title"></h4>
                                            <p x-text="rec.why"></p>
                                            <ol x-show="rec.steps.length"><template x-for="(step, n) in rec.steps" :key="n"><li x-text="step"></li></template></ol>
                                            <p class="ix-hint" x-show="rec.platform">Done in <span x-text="platform(rec.platform)"></span></p>
                                        </section>
                                    </template>
                                </div>
                            </template>

                            <template x-if="turn.answer.actions.length">
                                <h3>Prepared for you</h3>
                            </template>
                            <template x-if="turn.answer.actions.length">
                                <ul class="ix-ask__actions">
                                    <template x-for="action in turn.answer.actions" :key="action.id">
                                        <li>
                                            <div class="ix-ask__acthead">
                                                <strong x-text="action.title"></strong>
                                                <span class="ix-chip" :class="{ 'ix-chip--done': ['approved','executed'].includes(action.status), 'ix-chip--open': action.status === 'prepared' && action.action_class !== 'restricted', 'ix-chip--info': action.action_class === 'restricted' || ! ['approved','executed','prepared'].includes(action.status) }" x-text="actionState(action)"></span>
                                            </div>
                                            <p x-text="action.description"></p>
                                            <ul class="ix-ask__items" x-show="action.items.length"><template x-for="(item, n) in action.items" :key="n"><li x-text="item"></li></template></ul>
                                            <p class="ix-hint" x-show="action.reason" x-text="action.reason"></p>
                                            <div class="ix-actions" x-show="canReject(action) || (action.action_class !== 'confirm_and_execute' && openUrl(action))">
                                                <button type="button" class="ix-btn ix-btn--primary ix-btn--sm" x-show="canApprove(action)" :disabled="action.busy === true" @click="decide(action, true)"><span x-text="'Approve and add to ' + platform(action.platform)"></span></button>
                                                <template x-if="action.action_class !== 'confirm_and_execute' && openUrl(action)">
                                                    <a class="ix-btn ix-btn--sm ix-ask__open" :href="openUrl(action)" target="_blank" rel="noopener"><span x-text="'Open ' + platform(action.platform)"></span><span class="material-symbols-rounded" aria-hidden="true">open_in_new</span></a>
                                                </template>
                                                <button type="button" class="ix-btn ix-btn--ghost ix-btn--sm" x-show="canReject(action)" :disabled="action.busy === true" @click="decide(action, false)">Reject</button>
                                            </div>
                                            <p class="ix-ask__error" role="alert" x-show="action.problem" x-text="action.problem"></p>
                                        </li>
                                    </template>
                                </ul>
                            </template>

                            <template x-if="turn.answer.missing_information.length">
                                <h3>Not known yet</h3>
                            </template>
                            <template x-if="turn.answer.missing_information.length">
                                <ul class="ix-ask__plain"><template x-for="(m, i) in turn.answer.missing_information" :key="i"><li x-text="m"></li></template></ul>
                            </template>

                            <template x-if="turn.answer.sources.length">
                                <h3>Sources</h3>
                            </template>
                            <template x-if="turn.answer.sources.length">
                                <dl class="ix-ask__sources">
                                    <template x-for="src in turn.answer.sources" :key="src.id">
                                        <div :id="'src-' + turn.key + '-' + src.id">
                                            <dt x-text="src.title"></dt>
                                            <dd><span x-text="platform(src.platform)"></span> · <span x-text="trust(src.trust)"></span><template x-if="src.as_of"><span> · as of <span x-text="date(src.as_of)"></span></span></template></dd>
                                        </div>
                                    </template>
                                </dl>
                            </template>

                            <template x-if="turn.answer.follow_up_questions.length">
                                <h3>Ask next</h3>
                            </template>
                            <template x-if="turn.answer.follow_up_questions.length">
                                <ul class="ix-ask__next">
                                    <template x-for="(f, i) in turn.answer.follow_up_questions" :key="i">
                                        <li><button type="button" class="ix-ask__starter" :disabled="busy" @click="ask(f)"><span x-text="f"></span><span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span></button></li>
                                    </template>
                                </ul>
                            </template>
                        </div>
                    </template>
                </article>
            </template>
        </div>
    </div>
</x-app-layout>

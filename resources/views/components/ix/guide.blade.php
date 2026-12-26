{{-- Business Guide (G2): a button at the bottom right of every signed-in page and the panel it opens. Answers come from GuideAnswers
     through POST /guide/answer: InfoDot's own pages, help articles, platforms and processes, only what this person may open. Without
     scripting the button is a link to the help centre. Shown only when the business_guide feature is available. Nothing is stored. --}}
{{-- On a business's own pages (business/{team}/…) the guide answers for that business, which need not be the current one. --}}
@php($routeTeam = request()->route('team'))
@php($team = $routeTeam instanceof \App\Models\Team && auth()->user()->belongsToTeam($routeTeam) ? $routeTeam : auth()->user()->currentTeam)
@php($company = $team && ! $team->personal_team ? $team->name : null)
<div class="ix-guide" data-guide x-data="businessGuide(@js(['url' => route('guide.answer'), 'suggestionsUrl' => route('guide.suggestions'), 'page' => request()->route()?->getName(), 'team' => $team?->id]))" x-on:keydown.escape.window="if (open && ! $event.defaultPrevented) close()">
    <a href="{{ route('help') }}" class="ix-guide__open" x-ref="opener" x-show="! open" x-bind:role="'button'" x-bind:aria-expanded="open.toString()" aria-controls="ix-guide-panel" x-on:click.prevent="show()" data-guide-open>
        <span class="material-symbols-rounded" aria-hidden="true">travel_explore</span>
        <span>Business Guide</span>
    </a>

    <section id="ix-guide-panel" class="ix-guide__panel" role="dialog" aria-modal="false" aria-labelledby="ix-guide-title" x-show="open" x-cloak
        x-transition:enter="ix-guide-anim" x-transition:enter-start="ix-guide-from" x-transition:enter-end="ix-guide-to"
        x-transition:leave="ix-guide-anim" x-transition:leave-start="ix-guide-to" x-transition:leave-end="ix-guide-from">
        <header class="ix-guide__head">
            <span class="ix-guide__plate" aria-hidden="true">GUIDE</span>
            <h2 id="ix-guide-title" class="ix-guide__title">Business Guide</h2>
            <button type="button" class="ix-guide__close" x-on:click="close()" aria-label="Close the Business Guide">
                <span class="material-symbols-rounded" aria-hidden="true">close</span>
            </button>
        </header>

        <div class="ix-guide__body">
            <p class="ix-guide__scope">
                Finds the page, platform, process or help article for what you need to do in InfoDot.
                @if ($company)
                    Answers are for <strong>{{ $company }}</strong> and what you can open there.
                @else
                    Answers are for your own account. Switch to a company to see its pages.
                @endif
            </p>

            <form class="ix-guide__form" x-on:submit.prevent="ask()">
                <label for="ix-guide-q" class="ix-guide__label">What do you need to do?</label>
                <div class="ix-guide__ask">
                    <input id="ix-guide-q" class="ix-input" type="search" maxlength="200" autocomplete="off" enterkeyhint="search" x-ref="box" x-model="question" placeholder="For example: send an invoice">
                    <button type="submit" class="ix-btn ix-btn--primary" x-bind:disabled="busy" x-bind:class="busy && 'is-busy'">Find</button>
                </div>
                <p class="ix-guide__note">We keep your questions to improve InfoDot, as the <a href="{{ route('policy') }}">Privacy Policy</a> explains.</p>
            </form>

            <p class="ix-guide__status" role="status" aria-live="polite" x-text="status"></p>
            <span class="ix-guide__working" x-show="busy" aria-hidden="true"></span>

            <div x-show="! asked && ! busy && suggestions.length" x-cloak class="ix-guide__start">
                <h3 class="ix-guide__h">Start from one of these</h3>
                <ul class="ix-guide__suggest">
                    <template x-for="suggestion in suggestions" x-bind:key="suggestion">
                        <li>
                            <button type="button" class="ix-guide__suggestion" x-on:click="ask(suggestion)" x-bind:disabled="busy">
                                <span x-text="suggestion"></span>
                                <span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>

            <div x-show="error" x-cloak class="ix-guide__error">
                <p x-text="error"></p>
                <button type="button" class="ix-btn" x-on:click="ask(last)">Try again</button>
            </div>

            <template x-if="asked && ! error && found">
                <ol class="ix-guide__results" aria-label="Answers">
                    <template x-for="result in results" x-bind:key="result.url">
                        <li class="ix-guide__result">
                            <span class="ix-guide__kind" x-bind:data-kind="result.kind" x-bind:title="kindName(result.kind)">
                                <span aria-hidden="true" x-text="kindCode(result.kind)"></span>
                                <span class="sr-only" x-text="kindName(result.kind)"></span>
                            </span>
                            <div class="ix-guide__what">
                                <p class="ix-guide__name" x-text="result.title"></p>
                                <p class="ix-guide__text" x-text="result.text"></p>
                                <span class="ix-guide__here" x-show="result.here">You are on this page</span>
                                <a class="ix-guide__go" x-show="! result.here" x-bind:href="result.url">
                                    <span x-text="result.action"></span>
                                    <span class="material-symbols-rounded" aria-hidden="true">arrow_forward</span>
                                </a>
                            </div>
                        </li>
                    </template>
                </ol>
            </template>

            <div x-show="asked && ! error && ! found" x-cloak class="ix-guide__none">
                <p>Try other words, or:</p>
                <ul>
                    <li><a href="{{ route('help') }}">Search the help centre</a></li>
                    <li><a href="{{ route('contact') }}">Ask the InfoDot team</a></li>
                </ul>
            </div>

            <button type="button" class="ix-guide__again" x-show="asked && ! busy" x-cloak x-on:click="reset()">Back to the suggestions</button>
        </div>
    </section>
</div>

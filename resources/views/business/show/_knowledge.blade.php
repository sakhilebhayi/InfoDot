                @if ($questions->isNotEmpty() || $solutions->isNotEmpty())
                    <section class="ix-fieldblock">
                        <div class="ix-fieldblock__head"><span class="ix-stencil-num ix-fieldblock__num">{{ $no() }}</span><h2 class="ix-fieldblock__lbl">Questions and solutions on InfoDot</h2></div>
                        {{-- The same reference, title and date rows as the Knowledge field on Home: white ink on the blue, never page-coloured chips. --}}
                        <ul>
                            @foreach ($questions as $question)
                                <li>
                                    <a href="{{ route('questions.view', ['qid' => $question->id]) }}">
                                        <span class="ix-ref">Question</span>
                                        <span class="t">{{ $question->question }}</span>
                                        <time class="w" datetime="{{ $question->created_at->toDateString() }}">{{ $question->created_at->format('j M Y') }}</time>
                                    </a>
                                </li>
                            @endforeach
                            @foreach ($solutions as $solution)
                                <li>
                                    <a href="{{ route('solutions.view', ['id' => $solution->id]) }}">
                                        <span class="ix-ref">Solution</span>
                                        <span class="t">{{ $solution->solution_title }}</span>
                                        <time class="w" datetime="{{ $solution->created_at->toDateString() }}">{{ $solution->created_at->format('j M Y') }}</time>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                        @unless ($isMember)
                            <p class="ix-fieldblock__foot">Only what this business has shared with everyone is listed here.</p>
                        @endunless
                    </section>
                @endif

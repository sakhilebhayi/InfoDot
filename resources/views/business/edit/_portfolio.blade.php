            <section id="portfolio" class="ix-settings__sec">
                <h2>Portfolio</h2>
                <p class="ix-hint">Work you have done, with photographs of the real thing. Name a client only if they agreed to it.</p>
                @if ($projects->isNotEmpty())
                    <ul class="ix-svclist">
                        @foreach ($projects as $project)
                            @php
                                $pics = $projectPictures->get($project->id) ?? collect();
                            @endphp
                            <li>
                                <div>
                                    <b>{{ $project->title }}</b>@if ($project->year) <span class="ix-hint">{{ $project->year }}</span>@endif
                                    @if ($project->summary)<p class="ix-hint">{{ \Illuminate\Support\Str::limit($project->summary, 160) }}</p>@endif
                                    @if ($pics->isNotEmpty())
                                        <ul class="ix-thumbs">
                                            @foreach ($pics as $shot)
                                                <li>
                                                    <img src="{{ route('attachments.show', $shot) }}" alt="{{ $shot->caption ?: 'Project photograph' }}" width="96" height="72" loading="lazy">
                                                    <form method="post" action="{{ route('business.pictures.remove', [$team, $shot]) }}">
                                                        @csrf @method('DELETE')
                                                        <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm" aria-label="Take this picture down">Take down</button>
                                                    </form>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                                <div class="ix-svclist__tools">
                                    <details class="ix-itemedit">
                                        <summary class="ix-btn ix-btn--ghost ix-btn--sm">Edit or add pictures</summary>
                                        <form method="post" action="{{ route('business.projects.update', [$team, $project]) }}" enctype="multipart/form-data" class="ix-form">
                                            @csrf
                                            @include('business._project-fields', ['p' => $project, 'sfx' => $project->id])
                                            <button type="submit" class="ix-btn ix-btn--primary ix-btn--sm">Save</button>
                                        </form>
                                    </details>
                                    <form method="post" action="{{ route('business.projects.destroy', [$team, $project]) }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="ix-btn ix-btn--ghost ix-btn--sm" aria-label="Remove {{ $project->title }}">Remove</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <form method="post" action="{{ route('business.projects.store', $team) }}" enctype="multipart/form-data" class="ix-form">
                    @csrf
                    @include('business._project-fields', ['p' => null, 'sfx' => 'new'])
                    <button type="submit" class="ix-btn">Add the project</button>
                </form>
            </section>

                @if ($team->projects->isNotEmpty())
                    <section class="ix-bizsec" aria-labelledby="work-h">
                        <div class="ix-bizsec__head"><span class="ix-bizsec__num">{{ $no() }}</span><h2 class="ix-bizsec__lbl" id="work-h">Portfolio</h2></div>
                        <ol class="ix-work">
                            @foreach ($team->projects as $project)
                                @php
                                    $pics = $projectPictures->get($project->id) ?? collect();
                                @endphp
                                <li>
                                    <div class="ix-work__head">
                                        <h3>{{ $project->title }}</h3>
                                        <p class="ix-bizcard__meta">
                                            @if ($project->year)<span>{{ $project->year }}</span>@endif
                                            @if ($project->location)<span><span class="material-symbols-rounded" aria-hidden="true">location_on</span>{{ $project->location }}</span>@endif
                                        </p>
                                    </div>
                                    @if ($project->summary)<p class="ix-biz__prose">{{ $project->summary }}</p>@endif
                                    @if ($pics->isNotEmpty())
                                        <ul class="ix-work__pics">
                                            @foreach ($pics as $shot)
                                                <li><figure>
                                                    <img src="{{ route('attachments.show', $shot) }}" alt="{{ $shot->caption ?: $project->title.' — photograph' }}" loading="lazy" width="{{ $shot->meta['width'] ?? 1600 }}" height="{{ $shot->meta['height'] ?? 1200 }}">
                                                    @if ($shot->caption)<figcaption>{{ $shot->caption }}</figcaption>@endif
                                                </figure></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    </section>
                @endif

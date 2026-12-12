                @if ($facts)
                    <section class="ix-biz__card">
                        <h2>Registry</h2>
                        <dl class="ix-biz__facts">
                            @foreach ($facts as $label => $value)
                                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                    </section>
                @endif

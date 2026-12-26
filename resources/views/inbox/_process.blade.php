{{-- Business Operating System R6, behind its switch: the processes started from this enquiry, and one to start. --}}
@if ($work !== null)
    <section class="ix-biz__card" aria-labelledby="enq-work-h">
        <h2 id="enq-work-h">Work from this enquiry</h2>
        @foreach ($work['runs'] as $run)
            <p class="ix-trust__line"><a href="{{ route('business.processes.run', [$team, $run]) }}">{{ $run->process->name }}</a>, {{ match ($run->status) { 'done' => 'finished', 'cancelled' => 'cancelled', default => $run->done_count.' of '.$run->steps_count.' steps done' } }}</p>
        @endforeach
        @if ($work['starts'] && $work['choices']->isNotEmpty())
            <form method="post" action="{{ route('business.inbox.process', [$team, $enquiry]) }}" class="ix-form ix-vgap">
                @csrf
                <div class="ix-field">
                    <label class="ix-label" for="enq-process">Start a process</label>
                    <select class="ix-select" id="enq-process" name="process" required aria-describedby="enq-process-h">
                        <option value="">Choose a process</option>
                        @foreach ($work['choices'] as $process)<option value="{{ $process->id }}" @selected((int) old('process', $work['usual']) === $process->id)>{{ $process->name }}</option>@endforeach
                    </select>
                    <p class="ix-hint" id="enq-process-h">The people following it see that a customer enquiry started it. Only those who handle the enquiry can open it, and the run does not name the customer.</p>
                </div>
                <button type="submit" class="ix-btn">Start the process</button>
            </form>
        @elseif ($work['starts'])
            <p class="ix-hint">Once a process is in use, such as writing a quote, you can start it from here. <a href="{{ route('business.processes', $team) }}">See your processes</a>.</p>
        @endif
    </section>
@endif

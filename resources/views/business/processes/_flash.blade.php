{{-- What went wrong with a change. (The message a change leaves behind is shown by the layout's toast.) --}}
@if ($errors->any())
    <div class="ix-alert ix-alert--danger" role="alert">
        <p class="ix-alert__head">That was not saved.</p>
        <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

{{-- A short way in near the top of a page people reach from search or a post, before the long read (growth phase, 2027-01-01). Visitors only.
     $say: what an account adds here. $from: the page, recorded with the account (CreateNewUser::SIGNUP_SOURCES). --}}
@guest
    <div class="ix-joinhere">
        <p>{{ $say }}</p>
        <a class="ix-btn" href="{{ route('register', ['from' => $from]) }}">Create an account</a>
    </div>
@endguest

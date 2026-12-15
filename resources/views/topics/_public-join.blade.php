{{-- The way in at the foot of a public topic page. --}}
<section class="tp-join" aria-labelledby="tp-join-h">
    <h2 id="tp-join-h">Ask about your own business</h2>
    <p>With an account you can ask a question of your own, answer someone else's, and turn an answer into steps for your business.</p>
    <p class="ix-actions">
        <a class="ix-btn ix-btn--primary" href="{{ route('register', ['from' => 'topics']) }}">Create account</a>
        <a class="ix-btn" href="{{ route('login') }}">Sign in</a>
    </p>
</section>

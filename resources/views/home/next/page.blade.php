{{-- The next step page (owner brief 2026-12-27): the office page's sections under a hero of its own. The visitor says where they are and sees
     the next step for it, from the published library. Only the hero, the description and the join words differ from the office page. --}}
@include('welcome', [
    'hero' => 'home.next.hero',
    'picksInHero' => \App\Support\NextSteps::get() !== [],
    'joinWords' => 'Create your account',
    'pageDescription' => 'InfoDot gives you step-by-step business processes, researched answers and connected tools, so you can start, run and grow a business without working it all out alone.',
])

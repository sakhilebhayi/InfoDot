@php($processes = max(112, \App\Models\ProcessTemplate::published()->count()))
@php($creative = \App\Models\ProcessTemplate::published()->where('function', \App\Support\Processes\IndustryLibrary::CREATIVE)->exists())
<x-public-layout title="About" reveal band="ABOUT" crumb="About" description="InfoDot helps business owners start, run and grow their businesses: answers from other owners, {{ $processes }} ready-to-use business processes, and the Dot platforms to do the work.">
    <article class="ix-prose ix-prose--ledger pg-prose">
        <span class="pg-plate" data-pg-plate>Who we are</span>
        <h1 class="ix-h1 pg-title" data-pg-in>About InfoDot</h1>
        <p class="ix-lede" data-pg-in>InfoDot helps business owners start, run and grow their businesses. Business is hard enough. Getting the support you need shouldn't be.</p>

        <figure class="pg-strip" data-pg-photo>
            <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/img/landing/market.jpg') }}" alt="Colourful shirts and dresses hanging at a market stall in Cape Town" width="1400" height="1050" loading="eager" decoding="async">
        </figure>

        <h2>Answers from people who have dealt with it</h2>
        <p class="pg-promise"><strong>Every business owner has questions the books don't answer:</strong> how to register, how to hire your first employee, how to get paid on time.</p>
        <p>On InfoDot you ask those questions and get answers from other business owners who have dealt with the same thing. Our <a href="{{ route('solution_search_results') }}">library</a> holds practical solutions, each checked against its source.</p>

        <h2>Ready-to-use business processes</h2>
        <p>When you know what to do, InfoDot helps you do it. Choose from {{ $processes }} ready-to-use <a href="{{ route('process-library') }}">business process templates</a>, grouped by where your business is: starting, managing or growing. @if ($creative)There are also step-by-step processes for building a creative business, from film and music to events. @endif Adopt one and it becomes your own process, with clear steps and a place to name who is responsible for each.</p>

        <h2>The work happens where it belongs</h2>
        <p>Those steps connect to the <a href="{{ route('business-tools') }}">Dot platforms</a>. A step can become a task for someone in your business in Dot.Tasks, an onboarding checklist in Dot.HR, or an invoice, expense claim or supplier bill in Dot.Finance. A completed form in Dot.Forms can start a process for you. You move between the platforms without signing in again, and every finished step is recorded against your process.</p>
        <p>Which platforms your business can open depends on your business and how access is arranged. To ask what yours can open, <a href="{{ route('contact') }}">use the contact form</a>.</p>

        <h2>Customers can find you</h2>
        <p>Your business can also have a profile in the InfoDot <a href="{{ route('businesses.index') }}">Business Network</a>, so customers can find you and book you online.</p>

        <h2>How it is run</h2>
        <ul>
            <li><strong>Your company's work stays with your company</strong> unless someone chooses to make it public.</li>
            <li><strong>Nobody approves their own work.</strong> An answer is accepted by the person who asked; a solution is verified by a moderator who did not write it.</li>
            <li><strong>A person is in charge of anything automated.</strong> Where one of InfoDot's tools suggests something, a person decides and the record shows who.</li>
            <li><strong>No guarantees.</strong> InfoDot shares experience. It does not replace an accountant, a lawyer or an adviser, and it cannot promise that a business will succeed.</li>
        </ul>

        <h2 id="photo-credits">Photograph credits</h2>
        <p>Every photograph on InfoDot was taken in South Africa. Most come from Unsplash and are used under the <a href="https://unsplash.com/license" rel="noopener">Unsplash licence</a>; one comes from Wikimedia Commons. Each was cropped and resized. Where each one appears is noted after its title.</p>
        <ul>
            <li><a href="https://unsplash.com/photos/a-group-of-colorful-bags-sitting-on-top-of-a-table-9o5zeS6QbgM" rel="noopener">Rosebank Sunday Market, Johannesburg</a> by Vije Vijendranath (home page)</li>
            <li><a href="https://unsplash.com/photos/johannesburg-skyline-at-golden-hour-_h-L45TSmGM" rel="noopener">Johannesburg skyline at golden hour</a> by Simon Hurry (home page)</li>
            <li><a href="https://unsplash.com/photos/ODZIiIsn490" rel="noopener">Bo-Kaap, Cape Town</a> by Devon Janse van Rensburg (home page)</li>
            <li><a href="https://unsplash.com/photos/tCLU5Ofe-Dg" rel="noopener">Kalk Bay Trading Post sign</a> by ryan mayes (home page)</li>
            <li><a href="https://unsplash.com/photos/2GZvGZh4dJc" rel="noopener">Vineyard rows near Stellenbosch</a> by Nenad Gataric (home page)</li>
            <li><a href="https://unsplash.com/photos/C77n2yK8brk" rel="noopener">Goods market, Cape Town</a> by FitNish Media (home page)</li>
            <li><a href="https://unsplash.com/photos/y0njljTYxHA" rel="noopener">Market stall, Cape Town</a> by FitNish Media (home page)</li>
            <li><a href="https://unsplash.com/photos/ime_dBOnmwY" rel="noopener">Fishing boats at Kalk Bay</a> by M Lagan (home page)</li>
            <li><a href="https://unsplash.com/photos/mQ2mZMcI1dc" rel="noopener">Produce stall, Cape Town market</a> by FitNish Media (home page)</li>
            <li><a href="https://unsplash.com/photos/TJTw4djEhGg" rel="noopener">Writing notes at a desk, Johannesburg</a> by Sweet Life (home page)</li>
            <li><a href="https://unsplash.com/photos/fO7HyMzfe14" rel="noopener">People working around a table, Johannesburg</a> by Sweet Life (home page)</li>
            <li><a href="https://unsplash.com/photos/yWlex9d7900" rel="noopener">Sandton skyline, Johannesburg</a> by Sipho Ndebele (home page)</li>
            <li><a href="https://unsplash.com/photos/INhWlJf6oFA" rel="noopener">Corner restaurant in Camps Bay, Cape Town</a> by Timo Wielink (home page)</li>
            <li><a href="https://unsplash.com/photos/hgm1xkVxsX0" rel="noopener">Outdoor cafe, Cape Town</a> by Mario Scheibl (Contact)</li>
            <li><a href="https://unsplash.com/photos/TxoIosWDP7M" rel="noopener">Hout Bay harbour, Cape Town</a> by Gerhard Venter (home page)</li>
            <li><a href="https://unsplash.com/photos/EdWqdnOJ4e8" rel="noopener">Cafe table, Cape Town</a> by Narissa de Villiers (Sign in)</li>
            <li><a href="https://unsplash.com/photos/udbcIP_f6kA" rel="noopener">"Please start here", a Cape Town coffee shop</a> by Sincerely Media (Create your account)</li>
            <li><a href="https://unsplash.com/photos/PgSm_blvwLo" rel="noopener">Rosebank Sunday Market hall, Johannesburg</a> by Vije Vijendranath (password and account pages)</li>
            <li><a href="https://unsplash.com/photos/NLVj-FTLwu4" rel="noopener">Stained glass door at a Cape Town market</a> by Amy Harrison (Businesses)</li>
            <li><a href="https://unsplash.com/photos/xvJVDUoGpoU" rel="noopener">Johannesburg views</a> by Clodagh Da Paixao (What InfoDot does)</li>
            <li><a href="https://unsplash.com/photos/D4l8jOd-7jI" rel="noopener">Bo-Kaap street and mural</a> by Nigel SB Photography (Questions people ask)</li>
        </ul>
        <p>On the home page and About page, one photograph comes from Wikimedia Commons under the Creative Commons Attribution-ShareAlike 4.0 licence (<a href="https://creativecommons.org/licenses/by-sa/4.0/" rel="noopener">CC BY-SA 4.0</a>):</p>
        <ul>
            <li><a href="https://commons.wikimedia.org/wiki/File:Greenmarket,_Cape_Town_(P1050987).jpg" rel="noopener">"Greenmarket, Cape Town"</a> by Matti Blume (About)</li>
        </ul>

        <h2>Get in touch</h2>
        <p>Questions, ideas or concerns: use the <a href="{{ route('contact') }}">contact form</a>. For anything about your personal information, write to <a href="mailto:privacy@infodot.co.za">privacy@infodot.co.za</a>. If something on InfoDot is wrong, see <a href="{{ route('complains') }}">how to complain</a>.</p>

        @guest
            <h2>There's a place for your business here</h2>
            <p>Bring your questions, set up your first process, and run your business with clearer steps.</p>
            <p><a class="ix-btn ix-btn--primary" href="{{ route('register') }}">Join InfoDot</a> <a class="ix-btn" href="{{ route('process-library') }}">See the process templates</a></p>
        @endguest
    </article>
</x-public-layout>

{{-- The picture a chat or a feed shows when an InfoDot link is passed on (1200 by 630). It sits at a fixed address in
     public/ and is on the deploy's list of static files copied to the web root (.github/workflows/deploy.yml). Chats keep
     the picture they fetched for an address, so a new design needs a new file name here and in that list.
     A business page never uses this: it shows the business's own logo (business/show). --}}
<meta property="og:image" content="{{ asset('infodot-share.jpg') }}">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="InfoDot: Our biggest WHY is because you're struggling at doing business">
<meta name="twitter:card" content="summary_large_image">

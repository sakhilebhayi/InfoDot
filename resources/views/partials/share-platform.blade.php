{{-- The share tags of a sign-in page that wears a platform's brand: the platform's name and its own picture (1200 by 630,
     config/share_pictures.php). No og:url: a reset or invitation address carries a token. A platform without a picture gets
     no tags rather than InfoDot's picture under its name. --}}
@php($picture = \App\Support\Branding\SharePicture::for($brand->slug))
@if ($picture)
<meta property="og:site_name" content="{{ $brand->name }}">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ ($title ?? null) ? $title.' · '.$brand->name : $brand->name }}">
@if ($brand->description)<meta property="og:description" content="{{ $brand->description }}">@endif

<meta property="og:image" content="{{ $picture->url }}">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $picture->alt }}">
<meta name="twitter:card" content="summary_large_image">
@endif

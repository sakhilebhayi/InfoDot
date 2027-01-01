{{-- What a chat is given when someone passes on a platform's sign-in link (App\Http\Middleware\Oidc\AnswerLinkPreview). People never see it. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.head-icons')
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · {{ $brand->name }}</title>
    @include('partials.share-platform')
</head>
<body>
    <h1>{{ $title }} · {{ $brand->name }}</h1>
</body>
</html>

@props(['title'])
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('support.company') }}</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
</head>
<body>
    <header class="topbar">
        <a class="brand" href="{{ route('tickets.index') }}">{{ config('support.company') }}</a>
        @auth
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <span class="muted">{{ auth()->user()->name }}</span>
                <button class="link">Sign out</button>
            </form>
        @endauth
    </header>
    <main>
        @if (session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        @if (session('error'))<p class="notice bad" role="alert">{{ session('error') }}</p>@endif
        {{ $slot }}
    </main>
</body>
</html>

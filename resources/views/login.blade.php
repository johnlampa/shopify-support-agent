<x-layout title="Sign in">
    <form class="panel narrow" method="post" action="{{ route('login') }}">
        @csrf
        <h1>Sign in</h1>
        @error('email')<p class="notice bad" role="alert">{{ $message }}</p>@enderror
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
        <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
        <button class="primary">Sign in</button>
        @if (app()->isLocal())<p class="muted">Demo accounts: agent@fernwood.test or lead@fernwood.test / password</p>@endif
    </form>
</x-layout>

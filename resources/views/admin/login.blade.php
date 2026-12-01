@extends('admin.base')
@section('admin')
<main class="admin-login">
    <div class="admin-login-backdrop" aria-hidden="true"><span class="admin-login-glow"></span><span class="admin-login-glow"></span><span class="admin-login-rings"></span></div>
    <form method="post" action="/admin/login" class="admin-panel">
        @csrf
        <a href="/" class="admin-brand" aria-label="moneyauraa.com EBOOKS Admin Panel"><x-brand subtitle="Admin Panel" /></a>
        @include('admin.heading', ['title' => 'Admin sign in', 'description' => 'Sign in to manage your storefront.'])
        <label>Username<input name="username" value="{{ old('username') }}" autocomplete="username" required></label>
        <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
        @if($errors->any())<p role="alert" class="admin-error">{{ $errors->first() }}</p>@endif
        <button class="admin-primary">Sign in</button>
    </form>
</main>
@endsection

@extends('admin.base')
@section('admin')
@php
    $groups = [
        'Overview' => [['/admin', 'Dashboard', 'layout-dashboard', 'blue']],
        'Website Management' => [['/admin/landing-page', 'Landing Page', 'layout-template', 'purple'], ['/admin/footer', 'Footer', 'layout-template', 'teal']],
        'Collection Management' => [['/admin/books', 'All Books', 'library', 'blue'], ['/admin/categories', 'Categories', 'tags', 'teal'], ['/admin/authors', 'Authors', 'user-round', 'purple']],
        'Settings' => [['/admin/notifications', 'Notification Settings', 'bell', 'amber'], ['/admin/password', 'Change Password', 'key-round', 'purple']],
    ];
    $selected = collect($groups)->flatten(1)->first(fn ($item) => $item[0] === '/'.request()->path() || ($item[0] !== '/admin' && str_starts_with('/'.request()->path(), $item[0].'/')));
@endphp
<div class="admin-shell">
    <div class="admin-sidebar-slot"><aside id="admin-sidebar" class="admin-sidebar">
        <a href="/admin" class="admin-brand" aria-label="moneyauraa.com EBOOKS Admin Panel"><x-brand subtitle="Admin Panel" /></a>
        <nav aria-label="Admin navigation">
            @foreach($groups as $group => $items)
            <details class="admin-nav-group" open><summary>{{ $group }}<x-icon name="chevron-down" size="13" /></summary><div>
                @foreach($items as [$url, $label, $icon, $tone])
                <a href="{{ $url }}" title="{{ $label }}" @class(['admin-nav-item', 'active' => ($selected[0] ?? '') === $url])>
                    <span class="admin-nav-icon {{ $tone }}"><x-icon :name="$icon" /></span><span class="admin-nav-label">{{ $label }}</span>
                </a>
                @endforeach
            </div></details>
            @endforeach
            <details class="admin-nav-group admin-account" open><summary>Account<x-icon name="chevron-down" size="13" /></summary><div>
                <form method="post" action="/admin/logout">@csrf<button class="admin-nav-item" title="Logout"><span class="admin-nav-icon rose"><x-icon name="log-out" /></span><span class="admin-nav-label">Logout</span></button></form>
            </div></details>
        </nav>
    </aside></div>
    <button class="admin-scrim d-none" aria-label="Close navigation"></button>
    <div class="admin-content">
        <header class="admin-topbar">
            <button class="admin-icon-button" data-menu-toggle aria-label="Toggle sidebar" aria-controls="admin-sidebar" aria-expanded="true"><x-icon name="panel-left" size="17" /></button>
            <nav class="admin-crumb" aria-label="Breadcrumb"><a href="/admin">Admin</a><x-icon name="chevron-right" size="13" /><span aria-current="page">{{ $selected[1] ?? '' }}</span></nav>
            <button type="button" class="admin-icon-button admin-profile" aria-label="Admin profile" popovertarget="admin-profile"><x-icon name="user-round" size="17" /></button>
                <div class="admin-popover" id="admin-profile" popover="auto" aria-label="Admin profile"><p>{{ auth()->user()->username }}</p><a href="/"><x-icon name="external-link" />View website</a>
                <form method="post" action="/admin/logout">@csrf<button><x-icon name="log-out" />Logout</button></form></div>

        </header>
        <main class="admin-main">@yield('main')</main>
    </div>
</div>
@if(session('message'))<div class="admin-toast success" role="status">{{ session('message') }} <button aria-label="Dismiss message">×</button></div>@endif
@if($errors->any())<div class="admin-toast error" role="alert">{{ $errors->first() }} <button aria-label="Dismiss message">×</button></div>@endif
@endsection



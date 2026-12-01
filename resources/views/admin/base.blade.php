@extends('layout')
@push('head')
<link rel="stylesheet" href="/assets/admin.css">
<script src="/assets/admin.js" defer></script>
@endpush
@section('body')
<div class="admin">@yield('admin')</div>
@endsection

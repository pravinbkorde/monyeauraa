@extends('layout')
@push('head')
<link rel="stylesheet" href="/assets/PurchaseNotification.css">
<script src="/assets/storefront.js" defer></script>
@endpush
@section('body')
@php
    $palettes = [
        ['#253e37', '#e8d4a2', '#e6ddc8'], ['#aa684f', '#fff0d7', '#f0dcd0'],
        ['#d3bd8c', '#463d2a', '#eae5d7'], ['#293851', '#d7dcef', '#d9e0e6'],
        ['#73566e', '#f2dce4', '#e9dce5'], ['#687451', '#f0e4bc', '#e1e3d4'],
    ];
@endphp
<header>
    <nav class="wrap" aria-label="Main navigation">
        <a class="brand" href="#home"><x-brand /></a>
        <div class="links"><a href="#books">Books</a><a href="#author">The author</a></div>
        <button class="pill" data-action="bag">Bag (0)</button>
    </nav>
    <div class="purchase-notice-region" role="status" aria-atomic="true"></div>
</header>
<main id="home">
    @if($landing)
    <section class="hero wrap">
        <div class="hero-copy">
            <div class="eyebrow">Independent stories · Edition 01</div>
            <h1>{{ $landing->heading }}<br><em>{{ $landing->subheading }}</em></h1>
            <p>{{ $landing->description }}</p>
            <a class="primary" href="{{ $landing->button_link }}">{{ $landing->button_text }}</a>
        </div>
        <div class="stage" aria-label="Featured edition, {{ $landing->book_title }}" role="img">
            <div class="orbit"></div><div class="orbit two"></div>
            <div class="float"><x-book-cover :title="$landing->book_title" :image="$landing->book_image" /></div>
            <div class="stage-note"><span>FEATURED EDITION</span>@if($books->isNotEmpty())<span>01 / {{ str_pad($books->count(), 2, '0', STR_PAD_LEFT) }}</span>@endif</div>
        </div>
    </section>
    @endif
    <div class="strip" aria-hidden="true"><div class="ticker">
        @for($copy = 0; $copy < 2; $copy++)
        <span>✦ &nbsp; Stories to keep &nbsp; · &nbsp; Read a little deeper &nbsp; · &nbsp; Independent writing &nbsp; · &nbsp; Made for curious minds &nbsp; ·</span>
        @endfor
    </div></div>
    <section class="section wrap" id="books">
        <div class="heading"><div><div class="eyebrow">The collection</div><h2>Find your chapter.</h2></div><span class="muted">Digital editions · INR</span></div>
        <div class="tools">
            <button class="active" data-category="" aria-pressed="true">All books</button>
            @foreach($categories as $category)
                <button data-category="{{ $category->id }}" aria-pressed="false">{{ $category->name }}</button>
            @endforeach
            <input type="search" aria-label="Search books" placeholder="Search books…">
        </div>
        <div class="grid">
            @foreach($books as $book)
                @php([$color, $ink, $background] = $palettes[($book->id - 1) % count($palettes)])
                <article class="card" data-book="{{ $book->id }}" data-category-id="{{ $book->category_id }}">
                    <button class="art" style="--bg:{{ $background }}" aria-label="View {{ $book->title }}" data-action="details" data-id="{{ $book->id }}">
                        <x-book-cover :title="$book->title" :image="$book->cover_image" :color="$color" :ink="$ink" />
                    </button>
                    <h3>{{ $book->title }}</h3><div class="muted">{{ $book->category->name }} · eBook</div>
                    <div class="card-bottom"><span class="price" data-price="{{ $book->price_cents / 100 }}">₹{{ rtrim(rtrim(number_format($book->price_cents / 100, 2, '.', ''), '0'), '.') }}</span><button class="buy-now" data-action="checkout" data-id="{{ $book->id }}">Buy now</button></div>
                </article>
            @endforeach
            <p role="status" id="no-books" @if($books->isNotEmpty()) hidden @endif>No books match your search.</p>
        </div>
    </section>
    <div id="author">
        @if($author)
        <section class="author" aria-labelledby="author-heading"><div class="wrap">
            <div class="author-copy"><div class="eyebrow">Meet the author</div><h2 id="author-heading">{{ $author->name }}</h2>
                @if($author->bio)<p>{{ $author->bio }}</p>@endif
                <a href="#books" class="outline author-link">Explore the books</a>
            </div>
            <div class="author-portrait">
                @if($author->photo)<img src="/media/images/{{ rawurlencode($author->photo) }}" alt="">
                @else<span aria-hidden="true">{{ collect(preg_split('/\s+/u', $author->name))->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('') }}</span>@endif
            </div>
        </div></section>
        @endif
    </div>
</main>
@include('components.store-footer')
<dialog aria-labelledby="store-dialog-title"><button class="close" aria-label="Close" data-action="close">×</button><h2 id="store-dialog-title" tabindex="-1"></h2><div id="store-dialog-body"></div></dialog>
@php($storeData = ['books' => $books->map(fn ($book) => ['id' => $book->id, 'title' => $book->title, 'category' => $book->category->name, 'price' => $book->price_cents / 100, 'description' => $book->description]), 'notices' => $notices])
<script type="application/json" id="store-data">{!! \Illuminate\Support\Js::encode($storeData) !!}</script>
@endsection

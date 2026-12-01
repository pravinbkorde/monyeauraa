<footer class="site-footer">
    <section class="author author-note" aria-labelledby="behind-the-pages"><div class="wrap" data-quote="{{ $footer->quote ? 'true' : 'false' }}">
        <div class="footer-copy">
            @if($footer->eyebrow)<div class="eyebrow">{{ $footer->eyebrow }}</div>@endif
            <h2 id="behind-the-pages">{{ $footer->heading }}</h2>
            @if($footer->description)<p>{{ $footer->description }}</p>@endif
            @if($footer->links)<nav class="footer-links" aria-label="Footer links">
                @foreach($footer->links as $link)<a href="{{ $link['url'] }}" class="outline author-link">{{ $link['label'] }}</a>@endforeach
            </nav>@endif
        </div>
        @if($footer->quote)<div class="quote">{{ $footer->quote }}</div>@endif
    </div></section>
    @if($footer->copyright)<div class="wrap footer-copyright">{{ $footer->copyright }}</div>@endif
</footer>


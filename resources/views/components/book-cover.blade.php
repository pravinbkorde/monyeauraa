@props(['title', 'image' => null, 'color' => '#253e37', 'ink' => '#e8d4a2'])
<span class="cover" style="--c:{{ $color }};--ink:{{ $ink }}" aria-hidden="true">
    @if($image)
        <img class="uploaded-cover" src="/media/images/{{ rawurlencode($image) }}" alt="">
    @else
        <small>moneyauraa.com EBOOKS</small><strong>{{ $title }}</strong>
        <svg viewBox="0 0 100 85" fill="none" stroke="currentColor" stroke-width=".7">
            @for($index = 0; $index < 9; $index++)
                <ellipse cx="50" cy="42" rx="{{ 13 + $index * 1.6 }}" ry="38" transform="rotate({{ $index * 20 }} 50 42)"/>
            @endfor
            <circle cx="50" cy="42" r="7"/>
        </svg>
        <small>INDEPENDENT WRITING</small>
    @endif
</span>

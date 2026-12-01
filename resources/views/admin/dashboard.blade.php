@extends('admin.shell')
@section('main')
<div class="admin-dashboard">
    <div class="admin-page-heading"><div><h1>Dashboard</h1><p>Track your collection and manage your moneyauraa.com EBOOKS storefront.</p></div><a class="admin-primary" href="/admin/books">Manage books <x-icon name="arrow-right" /></a></div>
    <dl class="admin-cards" aria-label="Catalog totals">
        @foreach($counts as [$label, $total, $icon, $tone])
        <div class="admin-panel admin-stat"><dt><span class="admin-nav-icon {{ $tone }}"><x-icon :name="$icon" size="16" /></span>{{ $label }}</dt><dd>{{ number_format($total) }}</dd></div>
        @endforeach
    </dl>
    <div class="admin-dashboard-grid">
        <section class="admin-panel admin-dashboard-recent">
            <div class="admin-dashboard-panel-heading"><h2>Recently added books</h2><a href="/admin/books">View all <x-icon name="arrow-right" size="13" /></a></div>
            @if($books->isEmpty())<p class="admin-muted">No books have been added yet.</p>
            @else<ul class="admin-recent">
                @foreach($books as $book)
                <li><div class="admin-record-name">
                    @if($book->cover_image)<img src="/admin/media/images/{{ rawurlencode($book->cover_image) }}" alt="">
                    @else<span class="admin-cover-fallback"><x-icon name="book-open" size="14" /></span>@endif
                    <div><strong>{{ $book->title }}</strong><small>{{ $book->category->name }}</small></div>
                </div><span @class(['admin-status','active' => $book->active])>{{ $book->active ? 'Active' : 'Inactive' }}</span><time data-admin-date="{{ $book->created_at?->toIso8601String() }}" datetime="{{ $book->created_at?->toIso8601String() }}">{{ $book->created_at?->format('M j, Y') }}</time></li>
                @endforeach
            </ul>@endif
        </section>
        <div class="admin-dashboard-side">
            <section class="admin-panel"><h2>Publication status</h2>
                @if($bookTotal)
                <p class="admin-share"><strong>{{ $activeShare }}%</strong> <span>of books marked active</span></p>
                <div class="admin-share-bar" aria-hidden="true"><span style="width:{{ $activeShare }}%"></span></div>
                <div class="admin-share-labels"><span>{{ $activeBooks }} active</span><span>{{ $bookTotal - $activeBooks }} inactive</span></div>
                @else<p class="admin-muted">Add a book to see its publication status here.</p>@endif
            </section>
            <section class="admin-panel"><h2>Quick links</h2><ul class="admin-shortcuts">
                @foreach([['/admin/landing-page','Landing Page','layout-template','purple'],['/admin/categories','Categories','tags','teal'],['/admin/authors','Authors','user-round','blue'],['/admin/footer','Footer','file-text','amber']] as [$url,$label,$icon,$tone])
                <li><a href="{{ $url }}"><span class="admin-nav-icon {{ $tone }}"><x-icon :name="$icon" size="14" /></span>{{ $label }}<x-icon name="arrow-right" size="14" /></a></li>
                @endforeach
            </ul></section>
        </div>
    </div>
</div>
@endsection




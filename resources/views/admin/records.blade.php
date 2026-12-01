@extends('admin.shell')
@section('main')
@php
    $isBook = $section === 'books';
    $ordered = in_array($section, ['authors', 'categories']);
    $single = ['books'=>'Book','authors'=>'Author','categories'=>'Category','landing-page'=>'Landing Page'][$section];
    $descriptions = [
        'books' => 'Manage your book collection and digital catalogue.',
        'authors' => 'The active author with the lowest display order is featured below the book collection.',
        'categories' => 'Organize books into categories for your collection.',
        'landing-page' => 'Manage the featured content on your storefront.',
    ];
    $fields = match ($section) {
        'books' => [['title','Book title','input'],['category_id','Category','select'],['description','Description','textarea'],['cover_image','Cover image','image'],['pdf','PDF file','pdf'],['price','Price (₹)','price'],['display_order','Display order','number']],
        'authors' => [['name','Author name','input'],['bio','Biography','textarea'],['photo','Author photo','image'],['display_order','Display order','number']],
        'categories' => [['name','Category name','input'],['description','Description','textarea'],['display_order','Display order','number']],
        'landing-page' => [['heading','Heading','input'],['subheading','Subheading','input'],['description','Description','textarea'],['book_title','Book title','input'],['book_image','Book image','image'],['button_text','Button text','input'],['button_link','Button link','input']],
    };
    $mode = request('mode', 'view');
    $editorRecord = $mode === 'edit' ? $record : null;
@endphp
<div class="admin-page-heading"><div><h1>{{ $label }}</h1><p>{{ $descriptions[$section] }}</p></div>
    <button class="admin-primary" data-open-modal="editor" @disabled($isBook && $categories->isEmpty())><x-icon name="plus" size="16" />Add {{ $single }}</button>
</div>
<section class="admin-list">
    @if($isBook)<form class="admin-filters" method="get" action="/admin/books" data-book-filters>
        <div class="admin-search"><x-icon name="search" /><input type="search" name="search" aria-label="Search books" placeholder="Search books…" value="{{ request('search') }}" maxlength="200"></div>
        <select aria-label="Filter by category" name="category_id"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>@endforeach</select>
        <select aria-label="Filter by status" name="status"><option value="">All statuses</option><option value="active" @selected(request('status') === 'active')>Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select>
        <input type="hidden" name="sort" value="{{ request('sort') }}"><input type="hidden" name="direction" value="{{ request('direction') }}">
    </form>
    @if($categories->isEmpty())<p>Create a <a href="/admin/categories">category</a> before adding books.</p>@endif
    @endif
    <div class="admin-table"><table aria-label="{{ $label }}">
        <thead><tr><th scope="col">ID</th>
            @if($isBook)<x-admin-sort field="title" label="Book title" /><th scope="col">Category</th><x-admin-sort field="price" label="Price" /><th scope="col">PDF file</th>
            @else <th scope="col">{{ $ordered ? $single : 'Heading' }}</th>@if($ordered)<th scope="col">Display order</th>@endif <th scope="col">Updated</th>@endif
            <th scope="col">Status</th><th scope="col">Actions</th>
        </tr></thead>
        <tbody>
            @forelse($records as $item)
            <tr>
                <td class="admin-muted">{{ str_pad($item->id,3,'0',STR_PAD_LEFT) }}</td>
                <th scope="row"><div class="admin-record-name">
                    @if($image && $item->$image)<img src="/admin/media/images/{{ rawurlencode($item->$image) }}" alt="">
                    @elseif($isBook)<span class="admin-cover-fallback"><x-icon name="book-open" size="14" /></span>@endif
                    <span>{{ $item->$name }}</span>
                </div></th>
                @if($isBook)
                    <td><span class="admin-category">{{ $item->category->name }}</span></td><td data-admin-amount="{{ $item->price_cents / 100 }}">₹{{ number_format($item->price_cents / 100, 2) }}</td>
                    <td class="admin-muted">@if($item->pdf_filename)<span class="admin-pdf-name" title="{{ $item->pdf_filename }}"><x-icon name="file-text" size="14" />{{ $item->pdf_filename }}</span>@else—@endif</td>
                @else
                    @if($ordered)<td>{{ $item->display_order }}</td>@endif
                    <td class="admin-muted" data-admin-date="{{ $item->updated_at?->toIso8601String() }}">{{ $item->updated_at?->format('j M Y') }}</td>
                @endif
                <td><span @class(['admin-status','active' => $item->active])>{{ $item->active ? 'Active' : 'Inactive' }}</span></td>
                <td><button type="button" class="admin-icon-button" aria-label="Actions for {{ $item->$name }}" popovertarget="actions-{{ $item->id }}"><x-icon name="ellipsis" size="17" /></button>
                    <div class="admin-popover" id="actions-{{ $item->id }}" popover="auto" aria-label="Actions for {{ $item->$name }}">
                        <a href="/admin/{{ $section }}/{{ $item->id }}">View</a>
                        <a href="/admin/{{ $section }}/{{ $item->id }}?mode=edit">Edit</a>
                        <a href="/admin/{{ $section }}/{{ $item->id }}?mode=delete">Delete</a>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="admin-empty">No {{ strtolower($label) }} found.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if($isBook)
    <div class="admin-pagination">
        <span>{{ $records->count() ? 'Showing '.$records->firstItem().'–'.$records->lastItem().' of '.$records->total().' books' : '0 books' }}</span>
        <div class="admin-actions">
            <button type="button" data-page-url="{{ $records->previousPageUrl() }}" @disabled(!$records->previousPageUrl())>Previous</button>
            <span aria-label="Page {{ $records->currentPage() }} of {{ $records->lastPage() }}">{{ $records->currentPage() }}</span>
            <button type="button" data-page-url="{{ $records->nextPageUrl() }}" @disabled(!$records->nextPageUrl())>Next</button>
        </div>
    </div>
    @endif
</section>

<dialog id="editor" class="admin-modal" aria-labelledby="editor-heading" @if(($record && $mode === 'edit') || (!$record && old('_editor'))) data-auto-open @endif>
    <div class="admin-modal-heading"><h2 id="editor-heading">{{ $editorRecord ? 'Edit' : 'Add' }} {{ $single }}</h2><a class="admin-icon-button" href="/admin/{{ $section }}" data-close-modal>×</a></div>
    <form class="admin-form" method="post" action="/admin/{{ $section }}{{ $editorRecord ? '/'.$editorRecord->id : '' }}" enctype="multipart/form-data">
        @csrf @if($editorRecord) @method('PUT') @endif <input type="hidden" name="_editor" value="1">
        @foreach($fields as [$field, $fieldLabel, $type])
            @php($value = old($field, $field === 'price' && $editorRecord ? $editorRecord->price_cents / 100 : ($editorRecord?->$field ?? ($field === 'display_order' ? 0 : ''))))
            @if($type === 'image')
                <div class="admin-upload"><label>{{ $fieldLabel }}<input type="file" name="{{ $field }}" accept="image/jpeg,image/png,image/gif,image/webp" data-image-preview aria-describedby="{{ $field }}-help"></label><small id="{{ $field }}-help">JPEG, PNG, WebP or GIF, up to 5 MB</small>
                    <img class="admin-cover-preview" alt="{{ $fieldLabel }} preview" @if($value) src="/admin/media/images/{{ rawurlencode($value) }}" @else hidden @endif>
                </div>
            @elseif($type === 'pdf')
                <div class="admin-upload">
                    <label>{{ $fieldLabel }}<input name="pdf" type="file" accept="application/pdf" aria-describedby="pdf-help" data-pdf-upload></label>
                    <small id="pdf-help">PDF, up to 25 MB</small>
                    @if($editorRecord?->pdf_filename)<small data-current-pdf>{{ $editorRecord->pdf_filename }}</small>@endif
                    <a class="d-none" data-pdf-upload-link target="_blank" rel="noreferrer"></a>
                </div>
            @elseif($type === 'select')
                <label>{{ $fieldLabel }}<select name="{{ $field }}" required><option value="">Select a category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected($category->id == $value)>{{ $category->name }}</option>@endforeach</select></label>
            @elseif($type === 'textarea')
                <label>{{ $fieldLabel }}<textarea name="{{ $field }}">{{ $value }}</textarea></label>
            @else
                <label>{{ $fieldLabel }}<input name="{{ $field }}" value="{{ $value }}" @if(in_array($type,['price','number'])) type="number" min="0" max="{{ $type === 'price' ? '9999999.99' : '1000000' }}" step="{{ $type === 'price' ? '0.01' : '1' }}" @endif @required($field !== 'subheading')></label>
            @endif
        @endforeach
        <label class="admin-check"><input type="checkbox" name="active" value="1" @checked(old('_editor') ? old('active') : ($editorRecord?->active ?? true))>Active</label>
        @if($errors->any())<p class="admin-error" role="alert">{{ $errors->first() }}</p>@endif
        <div class="admin-actions"><a class="admin-secondary" href="/admin/{{ $section }}" data-close-modal>Cancel</a><button class="admin-primary">Save</button></div>
    </form>
</dialog>
@if($record && $mode !== 'edit')
<dialog id="record" class="admin-modal" aria-labelledby="record-heading" data-auto-open>
    <div class="admin-modal-heading"><h2 id="record-heading">{{ $mode === 'delete' ? 'Delete '.$single : $record->$name }}</h2><a class="admin-icon-button" href="/admin/{{ $section }}">×</a></div>
    @if($mode === 'delete')
        <p>Delete {{ $record->$name }}? This action cannot be undone.</p>
        <form method="post" action="/admin/{{ $section }}/{{ $record->id }}" class="admin-actions">@csrf @method('DELETE')
            <a class="admin-secondary" href="/admin/{{ $section }}">Cancel</a><button class="admin-danger">Delete</button>
        </form>
    @else
        @if($image && $record->$image)<img class="admin-cover-preview" src="/admin/media/images/{{ rawurlencode($record->$image) }}" alt="{{ $record->$name }}">@endif
        <dl class="admin-details"><dt>ID</dt><dd>{{ $record->id }}</dd>
            @foreach($fields as [$field, $fieldLabel, $type])
                @continue($field === $name || in_array($type, ['image','pdf']))
                <div><dt>{{ $fieldLabel }}</dt><dd>{{ match($type) {'price' => '₹'.number_format($record->price_cents/100,2), 'select' => $record->category->name, default => $record->$field ?: '—'} }}</dd></div>
            @endforeach
            <dt>Status</dt><dd><span @class(['admin-status','active' => $record->active])>{{ $record->active ? 'Active' : 'Inactive' }}</span></dd>
            <dt>Created</dt><dd data-admin-date="{{ $record->created_at?->toIso8601String() }}">—</dd>
            <dt>Updated</dt><dd data-admin-date="{{ $record->updated_at?->toIso8601String() }}">—</dd>
            @if($isBook)<dt>PDF filename</dt><dd>{{ $record->pdf_filename ?? '—' }}</dd>@endif
        </dl>
        @if($isBook && $record->pdf_file)
            <button type="button" data-pdf-preview aria-expanded="false">Preview PDF</button>
            <template id="pdf-preview">
                <div class="admin-pdf">
                    <a href="/admin/books/{{ $record->id }}/pdf?preview=1" target="_blank" rel="noreferrer">Open PDF in a new tab ↗</a>
                    <iframe title="PDF preview for {{ $record->title }}" src="/admin/books/{{ $record->id }}/pdf?preview=1"></iframe>
                </div>
            </template>
        @endif
    @endif
</dialog>
@endif
@endsection





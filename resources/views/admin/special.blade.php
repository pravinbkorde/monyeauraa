@extends('admin.shell')
@section('main')
@if($page === 'password')
    @include('admin.heading', ['title' => 'Change Password', 'description' => 'Set a new password for your admin account.'])
    <form method="post" class="admin-panel admin-form admin-password">
        @csrf
        <label>New password<input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="1024" aria-describedby="admin-password-help" required></label>
        <p id="admin-password-help" class="admin-muted">Use at least 12 characters. Saving signs you out of all admin sessions.</p>
        <div class="admin-actions"><button class="admin-primary">Change password</button></div>
    </form>
@elseif($page === 'notifications')
    @include('admin.heading', ['title' => 'Notification Settings', 'description' => 'Manage which messages appear while you work in the admin panel.'])
    <section class="admin-panel admin-preferences"><h2>In-app notifications</h2>
        <label class="admin-check"><input type="checkbox" id="success-notices" checked>Show success messages</label>
        <p>Applies to this browser. Error messages are always shown.</p>
    </section>
    <form method="post" class="admin-panel admin-form">
        @csrf
        <h2>Record a verified purchase</h2>
        <label>Book<select name="book_id" required>@foreach($books as $book)<option value="{{ $book->id }}">{{ $book->title }}</option>@endforeach</select></label>
        <label>Public display name<input name="display_name" maxlength="80" required></label>
        <label>Purchase reference<input name="reference" maxlength="255" required></label>
        <label class="admin-check"><input type="checkbox" name="confirmed" value="1" required>I verified this purchase and have permission to display the name.</label>
        <div class="admin-actions"><button class="admin-primary">Save verified purchase</button></div>
    </form>
@else
    @include('admin.heading', ['title' => 'Footer', 'description' => 'Edit the text and links shown below the featured author.'])
    <form method="post" class="admin-panel admin-form admin-footer-form">
        @csrf @method('PUT')
        <fieldset class="admin-form admin-footer-fields">
            @foreach(['eyebrow'=>'Section label','heading'=>'Heading','description'=>'Description','quote'=>'Quote','copyright'=>'Copyright line'] as $name=>$label)
                <label>{{ $label }}
                @if(in_array($name,['description','quote']))<textarea name="{{ $name }}" rows="3" maxlength="10000">{{ old($name, $footer->$name ?? '') }}</textarea>
                @else<input name="{{ $name }}" value="{{ old($name, $footer->$name ?? '') }}" @required($name === 'heading')>@endif
                </label>
            @endforeach
            <div class="admin-footer-links-header"><h2>Footer links</h2><button type="button" class="admin-secondary" data-add-link><x-icon name="plus" size="14" /> Add link</button></div>
            <p class="admin-muted">Use an HTTP(S) address, a site path, or a section link like #books.</p>
            <div id="footer-links">
                @foreach(old('links', $footer->links ?? []) as $index => $link)
                <div class="admin-footer-link"><label>Label<input name="links[{{ $index }}][label]" value="{{ $link['label'] }}"></label><label>URL<input name="links[{{ $index }}][url]" value="{{ $link['url'] }}"></label><button type="button" class="admin-secondary" data-remove-link>Remove</button></div>
                @endforeach
            </div>
        </fieldset>
        <div class="admin-actions"><button class="admin-primary">Save footer</button></div>
    </form>
@endif
@endsection



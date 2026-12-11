<?php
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
?>
<div class="admin-page-heading"><div><h1><?= e($label) ?></h1><p><?= e($descriptions[$section]) ?></p></div>
    <button class="admin-primary" data-open-modal="editor" <?= ($isBook && ($categories === [])) ? 'disabled' : '' ?>><?= partial('components/icon', ['name' => 'plus', 'size' => '16']) ?>Add <?= e($single) ?></button>
</div>
<section class="admin-list">
    <?php if ($isBook): ?><form class="admin-filters" method="get" action="/admin/books" data-book-filters>
        <div class="admin-search"><?= partial('components/icon', ['name' => 'search']) ?><input type="search" name="search" aria-label="Search books" placeholder="Search books…" value="<?= e(request('search')) ?>" maxlength="200"></div>
        <select aria-label="Filter by category" name="category_id"><option value="">All categories</option><?php foreach ($categories as $category): ?><option value="<?= e($category->id) ?>" <?= (request('category_id') == $category->id) ? 'selected' : '' ?>><?= e($category->name) ?></option><?php endforeach; ?></select>
        <select aria-label="Filter by status" name="status"><option value="">All statuses</option><option value="active" <?= (request('status') === 'active') ? 'selected' : '' ?>>Active</option><option value="inactive" <?= (request('status') === 'inactive') ? 'selected' : '' ?>>Inactive</option></select>
        <input type="hidden" name="sort" value="<?= e(request('sort')) ?>"><input type="hidden" name="direction" value="<?= e(request('direction')) ?>">
    </form>
    <?php if (($categories === [])): ?><p>Create a <a href="/admin/categories">category</a> before adding books.</p><?php endif; ?>
    <?php endif; ?>
    <div class="admin-table"><table aria-label="<?= e($label) ?>">
        <thead><tr><th scope="col">ID</th>
            <?php if ($isBook): ?><?= partial('components/admin-sort', ['field' => 'title', 'label' => 'Book title']) ?><th scope="col">Category</th><?= partial('components/admin-sort', ['field' => 'price', 'label' => 'Price']) ?><th scope="col">PDF file</th>
            <?php else: ?> <th scope="col"><?= e($ordered ? $single : 'Heading') ?></th><?php if ($ordered): ?><th scope="col">Display order</th><?php endif; ?> <th scope="col">Updated</th><?php endif; ?>
            <th scope="col">Status</th><th scope="col">Actions</th>
        </tr></thead>
        <tbody>
            <?php if (count($records)): foreach ($records as $item): ?>
            <tr>
                <td class="admin-muted"><?= e(str_pad($item->id,3,'0',STR_PAD_LEFT)) ?></td>
                <th scope="row"><div class="admin-record-name">
                    <?php if ($image && $item->$image): ?><img src="/admin/media/images/<?= e(rawurlencode($item->$image)) ?>" alt="">
                    <?php elseif ($isBook): ?><span class="admin-cover-fallback"><?= partial('components/icon', ['name' => 'book-open', 'size' => '14']) ?></span><?php endif; ?>
                    <span><?= e($item->$name) ?></span>
                </div></th>
                <?php if ($isBook): ?>
                    <td><span class="admin-category"><?= e($item->category->name) ?></span></td><td data-admin-amount="<?= e($item->price_cents / 100) ?>">₹<?= e(number_format($item->price_cents / 100, 2)) ?></td>
                    <td class="admin-muted"><?php if ($item->pdf_filename): ?><span class="admin-pdf-name" title="<?= e($item->pdf_filename) ?>"><?= partial('components/icon', ['name' => 'file-text', 'size' => '14']) ?><?= e($item->pdf_filename) ?></span><?php else: ?>—<?php endif; ?></td>
                <?php else: ?>
                    <?php if ($ordered): ?><td><?= e($item->display_order) ?></td><?php endif; ?>
                    <td class="admin-muted" data-admin-date="<?= e($item->updated_at?->format(DATE_ATOM)) ?>"><?= e($item->updated_at?->format('j M Y')) ?></td>
                <?php endif; ?>
                <td><span class="<?= e(cssClasses(['admin-status','active' => $item->active])) ?>"><?= e($item->active ? 'Active' : 'Inactive') ?></span></td>
                <td><button type="button" class="admin-icon-button" aria-label="Actions for <?= e($item->$name) ?>" popovertarget="actions-<?= e($item->id) ?>"><?= partial('components/icon', ['name' => 'ellipsis', 'size' => '17']) ?></button>
                    <div class="admin-popover" id="actions-<?= e($item->id) ?>" popover="auto" aria-label="Actions for <?= e($item->$name) ?>">
                        <a href="/admin/<?= e($section) ?>/<?= e($item->id) ?>">View</a>
                        <a href="/admin/<?= e($section) ?>/<?= e($item->id) ?>?mode=edit">Edit</a>
                        <a href="/admin/<?= e($section) ?>/<?= e($item->id) ?>?mode=delete">Delete</a>
                    </div>
                </td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="7" class="admin-empty">No <?= e(strtolower($label)) ?> found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table></div>
    <?php if ($isBook): ?>
    <div class="admin-pagination">
        <span><?= e($records ? 'Showing '.($offset + 1).'–'.($offset + count($records)).' of '.$total.' books' : '0 books') ?></span>
        <div class="admin-actions">
            <button type="button" data-page-url="<?= e($previousPage) ?>" <?= $previousPage === '' ? 'disabled' : '' ?>>Previous</button>
            <span aria-label="Page <?= e($currentPage) ?> of <?= e($lastPage) ?>"><?= e($currentPage) ?></span>
            <button type="button" data-page-url="<?= e($nextPage) ?>" <?= $nextPage === '' ? 'disabled' : '' ?>>Next</button>
        </div>
    </div>
    <?php endif; ?>
</section>

<dialog id="editor" class="admin-modal" aria-labelledby="editor-heading" <?php if (($record && $mode === 'edit') || (!$record && old('_editor'))): ?> data-auto-open <?php endif; ?>>
    <div class="admin-modal-heading"><h2 id="editor-heading"><?= e($editorRecord ? 'Edit' : 'Add') ?> <?= e($single) ?></h2><a class="admin-icon-button" href="/admin/<?= e($section) ?>" data-close-modal>×</a></div>
    <form class="admin-form" method="post" action="/admin/<?= e($section) ?><?= e($editorRecord ? '/'.$editorRecord->id : '') ?>" enctype="multipart/form-data">
        <?= csrfField() ?> <?php if ($editorRecord): ?> <?= methodField('PUT') ?> <?php endif; ?> <input type="hidden" name="_editor" value="1">
        <?php foreach ($fields as [$field, $fieldLabel, $type]): ?>
            <?php $value = old($field, $field === 'price' && $editorRecord ? $editorRecord->price_cents / 100 : ($editorRecord?->$field ?? ($field === 'display_order' ? 0 : ''))); ?>
            <?php if ($type === 'image'): ?>
                <div class="admin-upload"><label><?= e($fieldLabel) ?><input type="file" name="<?= e($field) ?>" accept="image/jpeg,image/png,image/gif,image/webp" data-image-preview aria-describedby="<?= e($field) ?>-help"></label><small id="<?= e($field) ?>-help">JPEG, PNG, WebP or GIF, up to 5 MB</small>
                    <img class="admin-cover-preview" alt="<?= e($fieldLabel) ?> preview" <?php if ($value): ?> src="/admin/media/images/<?= e(rawurlencode($value)) ?>" <?php else: ?> hidden <?php endif; ?>>
                </div>
            <?php elseif ($type === 'pdf'): ?>
                <div class="admin-upload">
                    <label><?= e($fieldLabel) ?><input name="pdf" type="file" accept="application/pdf" aria-describedby="pdf-help" data-pdf-upload></label>
                    <small id="pdf-help">PDF, up to 25 MB</small>
                    <?php if ($editorRecord?->pdf_filename): ?><small data-current-pdf><?= e($editorRecord->pdf_filename) ?></small><?php endif; ?>
                    <a class="d-none" data-pdf-upload-link target="_blank" rel="noreferrer"></a>
                </div>
            <?php elseif ($type === 'select'): ?>
                <label><?= e($fieldLabel) ?><select name="<?= e($field) ?>" required><option value="">Select a category</option><?php foreach ($categories as $category): ?><option value="<?= e($category->id) ?>" <?= ($category->id == $value) ? 'selected' : '' ?>><?= e($category->name) ?></option><?php endforeach; ?></select></label>
            <?php elseif ($type === 'textarea'): ?>
                <label><?= e($fieldLabel) ?><textarea name="<?= e($field) ?>"><?= e($value) ?></textarea></label>
            <?php else: ?>
                <label><?= e($fieldLabel) ?><input name="<?= e($field) ?>" value="<?= e($value) ?>" <?php if (in_array($type,['price','number'])): ?> type="number" min="0" max="<?= e($type === 'price' ? '9999999.99' : '1000000') ?>" step="<?= e($type === 'price' ? '0.01' : '1') ?>" <?php endif; ?> <?= ($field !== 'subheading') ? 'required' : '' ?>></label>
            <?php endif; ?>
        <?php endforeach; ?>
        <label class="admin-check"><input type="checkbox" name="active" value="1" <?= (old('_editor') ? old('active') : ($editorRecord?->active ?? true)) ? 'checked' : '' ?>>Active</label>
        <?php if ($error !== ''): ?><p class="admin-error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <div class="admin-actions"><a class="admin-secondary" href="/admin/<?= e($section) ?>" data-close-modal>Cancel</a><button class="admin-primary">Save</button></div>
    </form>
</dialog>
<?php if ($record && $mode !== 'edit'): ?>
<dialog id="record" class="admin-modal" aria-labelledby="record-heading" data-auto-open>
    <div class="admin-modal-heading"><h2 id="record-heading"><?= e($mode === 'delete' ? 'Delete '.$single : $record->$name) ?></h2><a class="admin-icon-button" href="/admin/<?= e($section) ?>">×</a></div>
    <?php if ($mode === 'delete'): ?>
        <p>Delete <?= e($record->$name) ?>? This action cannot be undone.</p>
        <form method="post" action="/admin/<?= e($section) ?>/<?= e($record->id) ?>" class="admin-actions"><?= csrfField() ?> <?= methodField('DELETE') ?>
            <a class="admin-secondary" href="/admin/<?= e($section) ?>">Cancel</a><button class="admin-danger">Delete</button>
        </form>
    <?php else: ?>
        <?php if ($image && $record->$image): ?><img class="admin-cover-preview" src="/admin/media/images/<?= e(rawurlencode($record->$image)) ?>" alt="<?= e($record->$name) ?>"><?php endif; ?>
        <dl class="admin-details"><dt>ID</dt><dd><?= e($record->id) ?></dd>
            <?php foreach ($fields as [$field, $fieldLabel, $type]): ?>
                <?php if ($field === $name || in_array($type, ['image','pdf'])) continue; ?>
                <div><dt><?= e($fieldLabel) ?></dt><dd><?= e(match($type) {'price' => '₹'.number_format($record->price_cents/100,2), 'select' => $record->category->name, default => $record->$field ?: '—'}) ?></dd></div>
            <?php endforeach; ?>
            <dt>Status</dt><dd><span class="<?= e(cssClasses(['admin-status','active' => $record->active])) ?>"><?= e($record->active ? 'Active' : 'Inactive') ?></span></dd>
            <dt>Created</dt><dd data-admin-date="<?= e($record->created_at?->format(DATE_ATOM)) ?>">—</dd>
            <dt>Updated</dt><dd data-admin-date="<?= e($record->updated_at?->format(DATE_ATOM)) ?>">—</dd>
            <?php if ($isBook): ?><dt>PDF filename</dt><dd><?= e($record->pdf_filename ?? '—') ?></dd><?php endif; ?>
        </dl>
        <?php if ($isBook && $record->pdf_file): ?>
            <button type="button" data-pdf-preview aria-expanded="false">Preview PDF</button>
            <template id="pdf-preview">
                <div class="admin-pdf">
                    <a href="/admin/books/<?= e($record->id) ?>/pdf?preview=1" target="_blank" rel="noreferrer">Open PDF in a new tab ↗</a>
                    <iframe title="PDF preview for <?= e($record->title) ?>" src="/admin/books/<?= e($record->id) ?>/pdf?preview=1"></iframe>
                </div>
            </template>
        <?php endif; ?>
    <?php endif; ?>
</dialog>
<?php endif; ?>

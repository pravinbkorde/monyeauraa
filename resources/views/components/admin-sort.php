<?php $selected = request('sort') === $field; ?>
<?php $ascending = request('direction') !== 'desc'; ?>
<th scope="col" aria-sort="<?= e($selected ? ($ascending ? 'ascending' : 'descending') : 'none') ?>">
    <a class="admin-sort" href="/admin/books?<?= e(http_build_query([...array_intersect_key($_GET, array_flip(['search', 'category_id', 'status'])), 'sort'=>$field, 'direction'=>$selected && $ascending ? 'desc' : 'asc'])) ?>">
        <?= e($label) ?><?= partial('components/icon', ['name' => $selected ? ($ascending ? 'arrow-up' : 'arrow-down') : 'arrow-up-down', 'size' => '13']) ?>
    </a>
</th>

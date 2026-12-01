@props(['field', 'label'])
@php($selected = request('sort') === $field)
@php($ascending = request('direction') !== 'desc')
<th scope="col" aria-sort="{{ $selected ? ($ascending ? 'ascending' : 'descending') : 'none' }}">
    <a class="admin-sort" href="/admin/books?{{ http_build_query([...request()->only('search','category_id','status'), 'sort'=>$field, 'direction'=>$selected && $ascending ? 'desc' : 'asc']) }}">
        {{ $label }}<x-icon :name="$selected ? ($ascending ? 'arrow-up' : 'arrow-down') : 'arrow-up-down'" size="13" />
    </a>
</th>

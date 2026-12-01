<?php

namespace App\Http\Controllers;

use App\Models\{Author, Book, Category, Landing, StorefrontFooter};
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function books(Request $request)
    {
        $filters = $request->validate([
            'page' => 'sometimes|integer|min:1|max:1000000',
            'page_size' => 'sometimes|integer|min:1|max:100',
            'search' => 'sometimes|nullable|string|max:200',
            'category_id' => 'sometimes|integer|min:1',
        ]);
        $query = $this->visibleBooks();
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn ($q) => $q->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$pattern]));
        }
        if (isset($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        $page = $query->orderBy('display_order')->orderBy('id')
            ->paginate($filters['page_size'] ?? 20, page: $filters['page'] ?? 1);
        return response()->json([
            'items' => $page->getCollection()->map(fn ($book) => $this->bookData($book)),
            'total' => $page->total(),
        ]);
    }

    public function book(int $id)
    {
        return response()->json($this->bookData($this->visibleBooks()->findOrFail($id)));
    }

    public function categories()
    {
        return response()->json(Category::where('active', true)->orderBy('display_order')->orderBy('id')->get()
            ->map(fn ($category) => $category->only('id', 'name', 'description', 'display_order', 'created_at', 'updated_at') + ['active' => true]));
    }

    public function landing()
    {
        $entry = Landing::where('active', true)->latest('id')->first();
        return response()->json($entry ? $entry->only('id', 'heading', 'subheading', 'description', 'book_title',
            'button_text', 'button_link', 'created_at', 'updated_at') + [
                'active' => true, 'image_url' => $this->imageUrl($entry->book_image),
            ] : null);
    }

    public function authors()
    {
        return response()->json(Author::where('active', true)->orderBy('display_order')->orderBy('id')->get()
            ->map(fn ($author) => $author->only('id', 'name', 'bio') + ['image_url' => $this->imageUrl($author->photo)]));
    }

    public function footer()
    {
        return response()->json(StorefrontFooter::content());
    }

    private function visibleBooks()
    {
        return Book::with('category')->where('active', true)->whereHas('category', fn ($q) => $q->where('active', true));
    }

    private function bookData(Book $book): array
    {
        return $book->only('id', 'title', 'category_id', 'description', 'display_order', 'created_at', 'updated_at') + [
            'active' => true, 'category_name' => $book->category->name, 'price' => $book->price_cents / 100,
            'cover_url' => $this->imageUrl($book->cover_image),
        ];
    }

    private function imageUrl(?string $filename): ?string
    {
        return $filename ? '/api/media/images/'.rawurlencode($filename) : null;
    }
}


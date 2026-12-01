<?php

namespace App\Http\Controllers;

use App\Models\{Author, Book, Category, Landing, StorefrontFooter, VerifiedPurchase};
use Illuminate\Support\Facades\Storage;

class StorefrontController extends Controller
{
    public function index()
    {
        $categories = Category::where('active', true)->orderBy('display_order')->orderBy('id')->get();
        $books = Book::with('category')->where('active', true)->whereIn('category_id', $categories->modelKeys())
            ->orderBy('display_order')->orderBy('id')->get();
        return view('storefront', [
            'categories' => $categories,
            'books' => $books,
            'landing' => Landing::where('active', true)->latest('id')->first(),
            'author' => Author::where('active', true)->orderBy('display_order')->orderBy('id')->first(),
            'footer' => (object) StorefrontFooter::content(),
            'notices' => VerifiedPurchase::with('book')->whereIn('book_id', $books->modelKeys())
                ->where('verified_at', '<=', now())->latest('verified_at')->limit(20)->get()
                ->map(fn ($p) => ['name' => $p->display_name, 'title' => $p->book->title]),
        ]);
    }

    public function image(string $filename)
    {
        abort_unless(
            Book::where('cover_image', $filename)->where('active', true)->whereHas('category', fn ($q) => $q->where('active', true))->exists()
            || Landing::where('active', true)->latest('id')->value('book_image') === $filename
            || Author::where('photo', $filename)->where('active', true)->exists(), 404
        );
        return $this->adminImage($filename);
    }

    public function adminImage(string $filename)
    {
        abort_if(in_array($filename, ['.', '..']), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists('images/'.$filename), 404);
        return $disk->response('images/'.$filename, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}



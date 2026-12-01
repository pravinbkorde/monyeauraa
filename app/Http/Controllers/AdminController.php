<?php

namespace App\Http\Controllers;

use App\Models\{Author, Book, Category, Landing, StorefrontFooter, VerifiedPurchase};
use App\Support\LegacyPassword;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash, Storage};
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    private const SECTIONS = [
        'landing-page' => [Landing::class, 'Landing page', 'heading', 'book_image'],
        'categories' => [Category::class, 'Categories', 'name', null],
        'authors' => [Author::class, 'Authors', 'name', 'photo'],
        'books' => [Book::class, 'Books', 'title', 'cover_image'],
    ];

    public function loginForm()
    {
        return Auth::check() ? redirect('/admin') : view('admin.login');
    }

    public function login(Request $request)
    {
        $fields = $request->validate(['username' => 'required|string|max:255', 'password' => 'required|string|max:1024']);
        if (!Auth::attempt($fields) && !LegacyPassword::attempt($fields['username'], $fields['password'])) {
            return redirect('/admin/login')->withInput($request->only('username'))->withErrors(['username' => 'Invalid username or password.']);
        }
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', $request->user()->getAuthPassword());

        return redirect()->intended('/admin');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/admin/login');
    }

    public function passwordForm()
    {
        return view('admin.special', ['page' => 'password']);
    }

    public function password(Request $request)
    {
        $fields = $request->validate(['password' => 'required|string|min:12|max:1024']);
        $request->user()->forceFill(['password' => Hash::make($fields['password']), 'legacy_password' => null])->save();
        return $this->logout($request);
    }

    public function dashboard()
    {
        $bookTotal = Book::count();
        $activeBooks = Book::where('active', true)->count();
        return view('admin.dashboard', [
            'counts' => [
                ['Total books', $bookTotal, 'library', 'blue'],
                ['Categories', Category::count(), 'tags', 'purple'],
                ['Active books', $activeBooks, 'circle-check', 'teal'],
                ['Inactive books', $bookTotal - $activeBooks, 'layers', 'amber'],
            ],
            'bookTotal' => $bookTotal,
            'activeBooks' => $activeBooks,
            'activeShare' => $bookTotal ? (int) round($activeBooks * 100 / $bookTotal) : 0,
            'books' => Book::with('category')->latest('created_at')->latest('id')->limit(5)->get(),
        ]);
    }

    public function notifications()
    {
        return view('admin.special', ['page' => 'notifications', 'books' => Book::orderBy('title')->get()]);
    }

    public function verifyPurchase(Request $request)
    {
        $fields = $request->validate([
            'book_id' => 'required|exists:books,id',
            'display_name' => 'required|string|max:80',
            'reference' => 'required|string|max:255|unique:verified_purchases',
            'confirmed' => 'accepted',
        ]);
        unset($fields['confirmed']);
        VerifiedPurchase::create($fields + ['verified_at' => now()]);
        return back()->with('message', 'Verified purchase saved.');
    }

    public function footer()
    {
        return view('admin.special', ['page' => 'footer', 'footer' => (object) StorefrontFooter::content()]);
    }

    public function updateFooter(Request $request)
    {
        $fields = $request->validate([
            'eyebrow' => 'nullable|string|max:255', 'heading' => 'required|string|max:255',
            'description' => 'nullable|string|max:10000', 'quote' => 'nullable|string|max:10000',
            'copyright' => 'nullable|string|max:10000', 'links' => 'nullable|array|max:20',
            'links.*.label' => 'nullable|required_with:links.*.url|string|max:160',
            'links.*.url' => ['nullable', 'required_with:links.*.label', $this->safeLink()],
        ]);
        $fields += array_fill_keys(['eyebrow', 'description', 'quote', 'copyright'], '');
        $fields['links'] = array_values(array_filter($fields['links'] ?? [], fn ($link) => !empty($link['label'])));
        StorefrontFooter::updateOrCreate(['id' => 1], array_map(fn ($v) => $v ?? '', $fields));
        return back()->with('message', 'Footer saved.');
    }

    public function records(Request $request, string $section, ?int $id = null)
    {
        [$model, $label, $name, $image] = self::SECTIONS[$section];
        $query = $model::query();
        if ($section === 'books') {
            $query->with('category')->when($request->filled('search'), fn ($q) => $q->where('title', 'like', '%'.$request->string('search').'%'))
                ->when($request->integer('category_id'), fn ($q, $value) => $q->where('category_id', $value));
        }
        if ($section === 'books' && in_array($request->input('status'), ['active', 'inactive'], true)) {
            $query->where('active', $request->input('status') === 'active');
        }
        $sort = $section === 'books' ? ['title' => 'title', 'price' => 'price_cents'][$request->string('sort')->toString()] ?? null : null;
        if ($sort) {
            $query->orderBy($sort, $request->input('direction') === 'desc' ? 'desc' : 'asc');
        } elseif ($section !== 'landing-page') {
            $query->orderBy('display_order');
        }
        $query->orderBy('id', $section === 'landing-page' ? 'desc' : 'asc');
        return view('admin.records', [
            'section' => $section, 'label' => $label, 'name' => $name, 'image' => $image,
            'records' => $query->paginate($section === 'books' ? 10 : 500)->withQueryString(), 'record' => $id ? $model::findOrFail($id) : null,
            'categories' => $section === 'books' ? Category::orderBy('display_order')->orderBy('id')->get() : collect(),
        ]);
    }

    public function save(Request $request, string $section, ?int $id = null)
    {
        [$model, , , $image] = self::SECTIONS[$section];
        $record = $id ? $model::findOrFail($id) : new $model();
        $fields = match ($section) {
            'books' => ['title' => 'required|string|max:255', 'category_id' => 'required|exists:categories,id',
                'description' => 'nullable|string|max:10000', 'price' => 'required|numeric|decimal:0,2|min:0|max:9999999.99',
                'pdf' => 'nullable|file|mimes:pdf|max:25600'],
            'categories' => ['name' => 'required|string|max:255', 'description' => 'nullable|string|max:10000'],
            'authors' => ['name' => 'required|string|max:255', 'bio' => 'nullable|string|max:10000'],
            'landing-page' => ['heading' => 'required|string|max:255', 'subheading' => 'nullable|string|max:255',
                'description' => 'nullable|string|max:10000', 'book_title' => 'required|string|max:255',
                'button_text' => 'required|string|max:255', 'button_link' => ['required', $this->safeLink()]],
        };
        if ($section !== 'landing-page') {
            $fields['display_order'] = 'required|integer|min:0|max:1000000';
        }
        if ($image) {
            $fields[$image] = 'nullable|file|mimes:jpg,jpeg,png,gif,webp|max:5120';
        }
        $values = array_map(fn ($v) => $v ?? '', $request->validate($fields));
        $values['active'] = $request->boolean('active');
        foreach (['description', 'subheading', 'bio'] as $optional) {
            if (array_key_exists($optional, $fields)) {
                $values[$optional] ??= '';
            }
        }
        if ($section === 'books') {
            $values['price_cents'] = (int) round($values['price'] * 100);
            unset($values['price'], $values['pdf']);
        }
        if ($section === 'categories') {
            $normalized = mb_strtolower($values['name']);
            $request->merge(['normalized_name' => $normalized]);
            $request->validate(['normalized_name' => Rule::unique('categories')->ignore($record)]);
            $values['normalized_name'] = $normalized;
        }
        if ($image) {
            unset($values[$image]);
        }

        $new = $old = [];
        try {
            DB::transaction(function () use ($model, $id, $record, $image, $section, $request, $values, &$new, &$old) {
                if ($id) {
                    $record = $model::lockForUpdate()->findOrFail($id);
                }
                if ($image && $request->hasFile($image)) {
                    $new[] = $path = $this->store($request, $image, 'images');
                    $old[] = $record->$image ? 'images/'.$record->$image : null;
                    $values[$image] = basename($path);
                }
                if ($section === 'books' && $request->hasFile('pdf')) {
                    $new[] = $path = $this->store($request, 'pdf', 'pdfs');
                    $old[] = $record->pdf_file ? 'pdfs/'.$record->pdf_file : null;
                    $values['pdf_file'] = basename($path);
                    $values['pdf_filename'] = mb_substr(basename(str_replace('\\', '/', $request->file('pdf')->getClientOriginalName())), 0, 255);
                }
                $record->fill($values)->save();
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($new);
            throw $error;
        }
        Storage::disk('local')->delete(array_values(array_filter($old)));
        return redirect('/admin/'.$section)->with('message', 'Record saved.');
    }

    public function delete(string $section, int $id)
    {
        [$model, , , $image] = self::SECTIONS[$section];
        try {
            $record = DB::transaction(function () use ($model, $id) {
                $record = $model::lockForUpdate()->findOrFail($id);
                $record->delete();
                return $record;
            });
        } catch (QueryException $error) {
            if ($section !== 'categories' || !Book::where('category_id', $id)->exists()) {
                throw $error;
            }
            return back()->withErrors(['delete' => 'This category is assigned to books.']);
        }
        if ($image && $record->$image) {
            Storage::disk('local')->delete('images/'.$record->$image);
        }
        if ($section === 'books' && $record->pdf_file) {
            Storage::disk('local')->delete('pdfs/'.$record->pdf_file);
        }
        return redirect('/admin/'.$section)->with('message', 'Record deleted.');
    }

    public function pdf(Request $request, Book $book)
    {
        $disk = Storage::disk('local');
        abort_unless($book->pdf_file && $disk->exists('pdfs/'.$book->pdf_file), 404);
        $name = preg_replace('/[\x00-\x1f\x7f\/\\\\%]/u', '_', $book->pdf_filename ?: 'book.pdf');
        $headers = [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $path = 'pdfs/'.$book->pdf_file;

        return $request->boolean('preview') ? $disk->response($path, $name, $headers) : $disk->download($path, $name, $headers);
    }

    private function store(Request $request, string $field, string $directory): string
    {
        $path = $request->file($field)->store($directory, 'local');
        if (!$path) {
            throw new \RuntimeException('The uploaded file could not be stored.');
        }
        return $path;
    }

    private function safeLink(): \Closure
    {
        return static function ($attribute, $value, $fail) {
            if (!is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\\\\]/', $value)
                || !(str_starts_with($value, '#') || preg_match('~^/(?!/)~', $value)
                    || (preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL)))) {
                $fail('Enter a valid website link.');
            }
        };
    }
}









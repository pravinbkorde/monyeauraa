<?php

namespace Tests\Feature;

use App\Models\{Book, Category, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Hash, Storage};
use Tests\TestCase;

class StoreMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_and_admin_boundary(): void
    {
        $this->seed();
        $this->get('/')->assertOk()->assertSee('Find your chapter.')->assertSee('The Shape of Silence');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/books/1/pdf')->assertRedirect('/admin/login');
        $this->get('/storage/pdfs/hidden.pdf')->assertNotFound();
    }

    public function test_admin_crud_and_private_media(): void
    {
        Storage::fake('local');
        $this->signIn();
        foreach (['', '/books', '/categories', '/authors', '/landing-page', '/footer', '/password', '/notifications'] as $page) {
            $this->get('/admin'.$page)->assertOk();
        }
        $this->post('/admin/categories', ['name' => 'Fiction', 'display_order' => 1, 'active' => 1])->assertRedirect('/admin/categories');
        $category = Category::firstOrFail();
        $this->put('/admin/categories/'.$category->id, ['name' => 'Novels', 'display_order' => 1, 'active' => 1])->assertRedirect('/admin/categories');
        $this->post('/admin/books', [
            'title' => 'Private Edition', 'category_id' => $category->id, 'price' => '12.50', 'display_order' => 0,
            'active' => 1, 'cover_image' => UploadedFile::fake()->createWithContent('cover.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRuoAAAAASUVORK5CYII=')),
            'pdf' => UploadedFile::fake()->createWithContent('edition.pdf', "%PDF-1.7\n%%EOF\n"),
        ])->assertRedirect('/admin/books');
        $book = Book::firstOrFail();
        $this->assertSame(1250, $book->price_cents);
        Storage::disk('local')->assertExists('pdfs/'.$book->pdf_file);
        $this->get('/admin/books/'.$book->id.'/pdf')->assertOk()->assertDownload('edition.pdf');
        $this->get('/media/images/'.$book->cover_image)->assertOk();
        $this->get('/admin/books/'.$book->id.'?mode=edit')->assertOk()->assertSee('Edit Book');
        $this->from('/admin/categories')->delete('/admin/categories/'.$category->id)->assertSessionHasErrors('delete');
        $this->put('/admin/books/'.$book->id, [
            'title' => 'Hidden Edition', 'category_id' => $category->id, 'price' => '42.00', 'display_order' => 1,
        ])->assertRedirect('/admin/books');
        $this->get('/media/images/'.$book->cover_image)->assertNotFound();
        $this->get('/')->assertDontSee('Hidden Edition');
        $this->delete('/admin/books/'.$book->id)->assertRedirect('/admin/books');
        Storage::disk('local')->assertMissing('pdfs/'.$book->pdf_file);
        $this->delete('/admin/categories/'.$category->id)->assertRedirect('/admin/categories');
    }

    public function test_publication_footer_and_verified_notices(): void
    {
        $this->seed();
        $this->signIn();
        $this->post('/admin/landing-page', ['heading' => 'New heading', 'book_title' => 'Edition', 'button_text' => 'Browse',
            'button_link' => '#books', 'active' => 1])->assertRedirect('/admin/landing-page');
        $this->post('/admin/authors', ['name' => 'Featured Author', 'display_order' => 0, 'active' => 1])->assertRedirect('/admin/authors');
        $this->put('/admin/footer', ['heading' => 'New footer', 'links' => [['url' => '#books', 'label' => 'Browse']]])->assertSessionHasNoErrors();
        $purchase = ['book_id' => 1, 'display_name' => 'Verified Reader', 'reference' => 'offline-1'];
        $this->post('/admin/notifications', $purchase)->assertSessionHasErrors('confirmed');
        $this->get('/')->assertDontSee('Verified Reader');
        $this->post('/admin/notifications', $purchase + ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->post('/admin/notifications', $purchase + ['confirmed' => 1])->assertSessionHasErrors('reference');
        $this->get('/')->assertOk()->assertSee('New heading')->assertSee('Featured Author')->assertSee('New footer')->assertSee('Verified Reader');
    }

    public function test_password_change_and_logout(): void
    {
        $this->signIn();
        $this->post('/admin/password', ['password' => 'Replacement123!'])->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->post('/admin/login', ['username' => 'tester', 'password' => 'Replacement123!'])->assertRedirect('/admin');
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_public_catalog_api_preserves_filters_and_hides_private_fields(): void
    {
        $this->seed();
        $this->getJson('/api/books?page_size=1&category_id=1')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.title', 'The Shape of Silence')->assertJsonMissingPath('items.0.pdf_file');
        $this->getJson('/api/books?search=memory')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/books?search=%25')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/footer')->assertOk()->assertJsonPath('heading', 'Writing is a way of paying attention.');
    }

    public function test_original_password_upgrades_after_a_successful_login(): void
    {
        $user = User::factory()->create(['username' => 'imported']);
        $password = 'LegacyPassword123!';
        $salt = random_bytes(16);
        $hash = 'pbkdf2_sha256$'.base64_encode($salt).'$'.base64_encode(hash_pbkdf2('sha256', $password, $salt, 600000, 32, true));
        $user->forceFill(['legacy_password' => $hash])->save();
        $this->post('/admin/login', ['username' => 'imported', 'password' => 'incorrect'])->assertRedirect('/admin/login');
        $this->assertGuest();
        $this->post('/admin/login', ['username' => 'imported', 'password' => $password])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->legacy_password);
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
    }

    private function signIn(): void
    {
        User::factory()->create(['username' => 'tester', 'password' => Hash::make('Original123!')]);
        $this->post('/admin/login', ['username' => 'tester', 'password' => 'Original123!'])->assertRedirect('/admin');
        $this->assertAuthenticated();
    }
}



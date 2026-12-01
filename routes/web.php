<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index']);
Route::get('/media/images/{filename}', [StorefrontController::class, 'image'])->where('filename', '[A-Za-z0-9_.-]+');
Route::prefix('api')->group(function () {
    Route::get('/books', [CatalogController::class, 'books']);
    Route::get('/books/{id}', [CatalogController::class, 'book'])->whereNumber('id');
    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/landing-page', [CatalogController::class, 'landing']);
    Route::get('/authors', [CatalogController::class, 'authors']);
    Route::get('/footer', [CatalogController::class, 'footer']);
    Route::get('/media/images/{filename}', [StorefrontController::class, 'image'])->where('filename', '[A-Za-z0-9_.-]+');
    Route::get('/admin/books/{book}/pdf', [AdminController::class, 'pdf'])->middleware(['auth', 'auth.session']);
    Route::get('/admin/media/images/{filename}', [StorefrontController::class, 'adminImage'])
        ->where('filename', '[A-Za-z0-9_.-]+')->middleware(['auth', 'auth.session']);
});
Route::prefix('admin')->group(function () {
    Route::get('/login', [AdminController::class, 'loginForm'])->name('login');
    Route::post('/login', [AdminController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware(['auth', 'auth.session'])->group(function () {
        Route::get('/', [AdminController::class, 'dashboard']);
        Route::post('/logout', [AdminController::class, 'logout']);
        Route::get('/password', [AdminController::class, 'passwordForm']);
        Route::post('/password', [AdminController::class, 'password']);
        Route::get('/notifications', [AdminController::class, 'notifications']);
        Route::post('/notifications', [AdminController::class, 'verifyPurchase']);
        Route::get('/footer', [AdminController::class, 'footer']);
        Route::put('/footer', [AdminController::class, 'updateFooter']);
        Route::get('/books/{book}/pdf', [AdminController::class, 'pdf']);
        Route::get('/media/images/{filename}', [StorefrontController::class, 'adminImage'])->where('filename', '[A-Za-z0-9_.-]+');
        $sections = 'landing-page|categories|authors|books';
        Route::get('/{section}', [AdminController::class, 'records'])->where('section', $sections);
        Route::get('/{section}/{id}', [AdminController::class, 'records'])->where('section', $sections)->whereNumber('id');
        Route::post('/{section}', [AdminController::class, 'save'])->where('section', $sections);
        Route::put('/{section}/{id}', [AdminController::class, 'save'])->where('section', $sections)->whereNumber('id');
        Route::delete('/{section}/{id}', [AdminController::class, 'delete'])->where('section', $sections)->whereNumber('id');
    });
});




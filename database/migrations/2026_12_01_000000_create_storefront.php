<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('username')->nullable()->unique());
        Schema::create('categories', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('normalized_name')->unique();
            $t->text('description'); $t->unsignedInteger('display_order'); $t->boolean('active'); $t->timestamps();
        });
        Schema::create('books', function (Blueprint $t) {
            $t->id(); $t->string('title'); $t->foreignId('category_id')->constrained()->restrictOnDelete();
            $t->text('description'); $t->string('cover_image')->nullable(); $t->string('pdf_file')->nullable();
            $t->string('pdf_filename')->nullable(); $t->unsignedInteger('price_cents');
            $t->unsignedInteger('display_order'); $t->boolean('active'); $t->timestamps();
        });
        Schema::create('landing_content', function (Blueprint $t) {
            $t->id(); $t->string('heading'); $t->string('subheading'); $t->text('description');
            $t->string('book_title'); $t->string('book_image')->nullable(); $t->string('button_text');
            $t->text('button_link'); $t->boolean('active'); $t->timestamps();
        });
        Schema::create('authors', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->text('bio'); $t->string('photo')->nullable();
            $t->unsignedInteger('display_order'); $t->boolean('active'); $t->timestamps();
        });
        Schema::create('storefront_footer', function (Blueprint $t) {
            $t->id(); $t->string('eyebrow'); $t->string('heading'); $t->text('description');
            $t->text('quote'); $t->text('copyright'); $t->json('links');
        });
        Schema::create('verified_purchases', function (Blueprint $t) {
            $t->id(); $t->foreignId('book_id')->constrained()->cascadeOnDelete();
            $t->string('display_name'); $t->string('reference')->unique(); $t->timestamp('verified_at');
        });
    }

    public function down(): void
    {
        foreach (['verified_purchases', 'storefront_footer', 'authors', 'landing_content', 'books', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('username'));
    }
};


<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontFooter extends Model
{
    protected $table = 'storefront_footer';
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['links' => 'array'];

    public static function content(): array
    {
        return static::find(1)?->only('eyebrow', 'heading', 'description', 'quote', 'copyright', 'links') ?? [
            'eyebrow' => 'Behind the pages',
            'heading' => 'Writing is a way of paying attention.',
            'description' => 'moneyauraa.com EBOOKS is a space for independent books and meaningful ideas. Every edition is a small invitation to pause, explore and see the world differently.',
            'quote' => '“There is always another world waiting between the pages.”',
            'copyright' => '© moneyauraa.com EBOOKS · Concept bookstore | Sample catalogue and simulated checkout',
            'links' => [['label' => 'Explore the books', 'url' => '#books']],
        ];
    }
}


<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    protected $guarded = [];
    protected $hidden = ['cover_image', 'pdf_file', 'pdf_filename'];
    public function category() { return $this->belongsTo(Category::class); }
}


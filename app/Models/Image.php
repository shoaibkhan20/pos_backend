<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Image extends Model
{
    use HasFactory;

    protected $fillable = [
        'image_url',
        'display_order',
        'is_primary',
    ];

    public function imageable()
    {
        return $this->morphTo();
    }
}

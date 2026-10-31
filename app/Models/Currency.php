<?php

// app/Models/Currency.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Currency extends Model
{
    protected $fillable = ['code', 'name', 'symbol', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Currency $currency) {
            if ($currency->is_active) {
                static::where('id', '!=', $currency->id)->update(['is_active' => false]);
            }
        });

        static::saved(fn () => Cache::forget('active_currency'));
        static::deleted(fn () => Cache::forget('active_currency'));
    }

    public static function active(): ?self
    {
        return Cache::rememberForever('active_currency', function () {
            return static::where('is_active', true)->first();
        });
    }
}